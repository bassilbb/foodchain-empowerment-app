<?php

namespace Tests\Feature\ServiceCharge;

use App\Models\BankAccount;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\ServiceChargeTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Services\Marketplace\MarketplacePricingService;
use App\Services\Marketplace\VendorEarningsService;
use App\Services\ServiceCharge\ServiceChargeLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

class ServiceChargeLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Product $product;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        // Legacy zone delivery is admin-gated; these ledger expectations include
        // the ₦1,500 delivery fee, so activate the gate for this suite.
        \App\Models\Marketplace\StallionLogisticsSetting::set('zone_delivery_enabled', '1');

        $this->resetPricingCache();

        $this->buyer = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
            'wallet_balance' => 0,
        ]);

        $vendorUser = User::factory()->create(['is_active' => true]);
        $this->vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name' => 'Ledger Store',
            'slug' => 'ledger-store-'.uniqid(),
            'business_name' => 'Ledger Business',
            'status' => 'approved',
            'commission_rate' => 10,
        ]);

        $category = Category::create([
            'name' => 'Ledger Grains '.uniqid(),
            'slug' => 'ledger-grains-'.uniqid(),
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'vendor_id' => $this->vendor->id,
            'category_id' => $category->id,
            'name' => 'Ledger Rice 5kg',
            'slug' => 'ledger-rice-'.uniqid(),
            'sku' => Product::generateSku(),
            'price' => 5000,
            'stock_quantity' => 100,
            'low_stock_threshold' => 3,
            'is_active' => true,
        ]);

        BankAccount::create([
            'bank_name' => 'Ledger Test Bank',
            'account_number' => '0123456789',
            'account_name' => 'FoodChain',
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function resetPricingCache(): void
    {
        $class = new ReflectionClass(MarketplacePricingService::class);
        $class->setStaticPropertyValue('mapCache', []);
        $class->setStaticPropertyValue('nameCache', []);
        $class->setStaticPropertyValue('currentCache', null);
    }

    /** Place a pending (bank transfer) order and return it. */
    private function placeOrder(int $quantity = 2): Order
    {
        $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->postJson(route('marketplace.cart.add'), ['product_id' => $this->product->id, 'quantity' => $quantity])
            ->assertOk();

        $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->post(route('marketplace.checkout.store'), [
                'payment_method' => 'bank_transfer',
                'delivery_type' => 'home_delivery',
                'delivery_state' => 'Lagos',
            ]);

        return Order::firstOrFail();
    }

    private function firstTransaction(Order $order): ServiceChargeTransaction
    {
        return ServiceChargeTransaction::where('order_id', $order->id)->firstOrFail();
    }

    public function test_paid_order_marks_charge_as_earned(): void
    {
        $order = $this->placeOrder();
        $transaction = $this->firstTransaction($order);

        // 5,000 base -> 5% = 250 per unit, quantity 2 -> 500 total.
        $this->assertSame(ServiceChargeTransaction::STATUS_PENDING, $transaction->status);

        $order->update(['payment_status' => 'paid', 'paid_at' => now()]);

        $transaction = $transaction->fresh();
        $this->assertSame(ServiceChargeTransaction::STATUS_EARNED, $transaction->status);
        $this->assertSame(500.0, (float) $transaction->total_service_charge);
        $this->assertSame(0.0, (float) $transaction->refunded_amount);
        $this->assertNotNull($transaction->confirmed_at);
    }

    public function test_pending_and_failed_payments_do_not_earn_revenue(): void
    {
        $order = $this->placeOrder();
        $transaction = $this->firstTransaction($order);

        $this->assertSame(ServiceChargeTransaction::STATUS_PENDING, $transaction->status);

        // A failed payment keeps the charge pending, never earned.
        $order->update(['payment_status' => 'unpaid']);
        $this->assertSame(ServiceChargeTransaction::STATUS_PENDING, $transaction->fresh()->status);
    }

    public function test_cancelled_order_cancels_the_charge(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'paid']);

        $order->updateStatus('cancelled');

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_CANCELLED, $transaction->status);
        $this->assertSame('Order cancelled', $transaction->reversal_reason);
        $this->assertSame(0.0, $transaction->net_service_charge);
    }

    public function test_full_refund_marks_charge_refunded(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'paid']);

        $order->update([
            'status' => 'refunded',
            'payment_status' => 'refunded',
            'refund_amount' => $order->total,
        ]);

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_REFUNDED, $transaction->status);
        $this->assertSame(500.0, (float) $transaction->refunded_amount);
        $this->assertSame(0.0, $transaction->net_service_charge);
    }

    public function test_partial_refund_reverses_a_proportional_share_of_the_charge(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'paid']);

        // Refund a quarter of the order value. Only the charge-bearing product
        // lines (10,500 of the 12,000 total, the rest is delivery) apportion
        // the 500 charge: 3,000 / 10,500 * 500 = 142.86.
        $partial = round((float) $order->total / 4, 2);
        $order->update([
            'status' => 'refunded',
            'payment_status' => 'refunded',
            'refund_amount' => $partial,
        ]);

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_EARNED, $transaction->status);
        $this->assertSame('Partial order refund', $transaction->reversal_reason);
        $this->assertEqualsWithDelta(142.86, (float) $transaction->refunded_amount, 0.05);
        $this->assertEqualsWithDelta(357.14, $transaction->net_service_charge, 0.05);
    }

    public function test_returned_or_cancelled_items_cancel_only_their_own_charge(): void
    {
        $order = $this->placeOrder(1);
        $order->update(['payment_status' => 'paid']);

        $item = $order->items()->firstOrFail();

        // Saving the item alone (as a vendor cancellation does) must sync the
        // ledger through the OrderItem observer — no parent touch required.
        $item->update(['status' => 'returned']);

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_CANCELLED, $transaction->status);
        $this->assertSame('Order item not fulfilled', $transaction->reversal_reason);
    }

    public function test_recording_and_repeated_callbacks_leave_one_ledger_row(): void
    {
        $order = $this->placeOrder();
        $transaction = $this->firstTransaction($order);

        $ledger = app(ServiceChargeLedgerService::class);
        $item = $order->items()->firstOrFail();

        // Simulate repeated payment callbacks / refresh retries.
        $ledger->record($item, [
            'original_price' => 5000,
            'rate' => 0.05,
            'rate_percent' => 5.0,
            'charge_per_unit' => 250,
            'adjusted_unit_price' => 5250,
            'category_id' => $this->product->category_id,
        ], $order);
        $ledger->syncForOrder($order);
        $ledger->syncForOrder($order);

        $this->assertSame(1, ServiceChargeTransaction::where('order_id', $order->id)->count());
        $this->assertSame($transaction->id, $this->firstTransaction($order)->id);
    }

    public function test_snapshot_is_immutable_after_settings_and_product_price_changes(): void
    {
        $order = $this->placeOrder();
        $transaction = $this->firstTransaction($order);

        $before = [
            'original_unit_price' => (float) $transaction->original_unit_price,
            'rate_percent' => (float) $transaction->rate_percent,
            'charge_per_unit' => (float) $transaction->charge_per_unit,
            'total_service_charge' => (float) $transaction->total_service_charge,
            'adjusted_unit_price' => (float) $transaction->adjusted_unit_price,
        ];

        // Change the configured rate and the live product price, then re-sync.
        Setting::updateOrCreate(
            ['key' => 'service_charge.mid_rate_percent'],
            ['value' => '9', 'type' => 'decimal', 'group' => 'service_charge']
        );
        Setting::flushMemo();

        $this->product->update(['price' => 9000]);
        app(ServiceChargeLedgerService::class)->syncForOrder($order);

        $after = $transaction->fresh();
        $this->assertSame($before['original_unit_price'], (float) $after->original_unit_price);
        $this->assertSame($before['rate_percent'], (float) $after->rate_percent);
        $this->assertSame($before['charge_per_unit'], (float) $after->charge_per_unit);
        $this->assertSame($before['total_service_charge'], (float) $after->total_service_charge);
        $this->assertSame($before['adjusted_unit_price'], (float) $after->adjusted_unit_price);
    }

    public function test_partially_paid_order_keeps_the_charge_pending_until_fully_paid(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'partially_paid']);

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_PENDING, $transaction->status);
        $this->assertNull($transaction->confirmed_at);

        $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
        $this->assertSame(ServiceChargeTransaction::STATUS_EARNED, $transaction->fresh()->status);
        $this->assertNotNull($transaction->fresh()->confirmed_at);
    }

    public function test_cancellation_after_a_refund_preserves_the_recorded_refund(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'paid']);
        $order->update([
            'status' => 'refunded',
            'payment_status' => 'refunded',
            'refund_amount' => $order->total,
        ]);
        $this->assertSame(500.0, (float) $this->firstTransaction($order)->refunded_amount);

        $order->updateStatus('cancelled');

        $transaction = $this->firstTransaction($order);
        $this->assertSame(ServiceChargeTransaction::STATUS_CANCELLED, $transaction->status);
        $this->assertSame(500.0, (float) $transaction->refunded_amount);
    }

    public function test_vendor_earnings_exclude_the_embedded_service_charge(): void
    {
        $order = $this->placeOrder();
        $order->update(['payment_status' => 'paid']);
        $order->updateStatus('delivered');

        // 5,000 x 2 = 10,000 is the vendor's product revenue. The embedded 500
        // charge is platform revenue and must not be paid out at commission.
        $summary = app(VendorEarningsService::class)->summary($this->vendor->fresh());

        $this->assertSame(10000.0, $summary['gross_sales']);
        $this->assertSame(1000.0, $summary['commission_amount']);
        $this->assertSame(9000.0, $summary['net_earnings']);
    }

    public function test_legacy_order_level_charge_fields_remain_zero(): void
    {
        $order = $this->placeOrder();

        $this->assertSame(0.0, (float) $order->service_charge_rate);
        $this->assertSame(0.0, (float) $order->service_charge);
        $this->assertSame(0.0, (float) $order->service_charge_amount);
    }
}
