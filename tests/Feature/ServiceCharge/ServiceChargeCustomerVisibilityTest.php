<?php

namespace Tests\Feature\ServiceCharge;

use App\Mail\MarketplaceOrderMail;
use App\Models\BankAccount;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\ServiceChargeTransaction;
use App\Models\User;
use App\Services\Marketplace\MarketplacePricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

class ServiceChargeCustomerVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetPricingCache();

        $this->buyer = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
            'wallet_balance' => 0,
        ]);

        $vendorUser = User::factory()->create(['is_active' => true]);
        $vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name' => 'Visibility Store',
            'slug' => 'visibility-store-'.uniqid(),
            'business_name' => 'Visibility Business',
            'status' => 'approved',
            'commission_rate' => 10,
        ]);

        $category = Category::create([
            'name' => 'Visibility Grains '.uniqid(),
            'slug' => 'visibility-grains-'.uniqid(),
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'Visibility Rice 5kg',
            'slug' => 'visibility-rice-'.uniqid(),
            'sku' => Product::generateSku(),
            'price' => 20000,
            'stock_quantity' => 100,
            'low_stock_threshold' => 3,
            'is_active' => true,
        ]);

        BankAccount::create([
            'bank_name' => 'Visibility Test Bank',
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

    private function addToCart(int $quantity = 1): void
    {
        $this->addProductToCart($this->product, $quantity);
    }

    private function addProductToCart(Product $product, int $quantity = 1): void
    {
        $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->postJson(route('marketplace.cart.add'), ['product_id' => $product->id, 'quantity' => $quantity])
            ->assertOk();
    }

    private function checkout(): void
    {
        $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->post(route('marketplace.checkout.store'), [
                'payment_method' => 'bank_transfer',
                'delivery_type' => 'home_delivery',
                'delivery_state' => 'Lagos',
            ]);
    }

    private function placeOrder(): Order
    {
        $this->addToCart(1);
        $this->checkout();

        return Order::firstOrFail();
    }

    /**
     * @return array<int, string>
     */
    private function forbiddenTerms(): array
    {
        return ['Service Charge', 'service charge', 'commission', 'Processing Fee', 'processing fee'];
    }

    private function assertNoChargeLine(string $html, string $context): void
    {
        $lower = strtolower($html);

        foreach ($this->forbiddenTerms() as $term) {
            $this->assertStringNotContainsString(
                strtolower($term),
                $lower,
                "Customer {$context} must not expose '{$term}'."
            );
        }

        // Belt and braces: a lower-cased scan catches markup entities too.
        $this->assertStringNotContainsString('service charge', $lower, "Customer {$context} must not expose a service charge line.");
    }

    public function test_checkout_hides_the_charge_but_embeds_it_in_the_unit_price(): void
    {
        $this->addToCart(2);

        $response = $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->get(route('marketplace.checkout.index'))
            ->assertOk();

        // 20,000 base -> 5% = 1,000 embedded, so the customer price is 21,000.
        $response->assertViewHas('data.subtotal', 42000.00);
        $this->assertNoChargeLine($response->getContent(), 'checkout page');
    }

    public function test_order_history_and_order_show_hide_the_charge(): void
    {
        $order = $this->placeOrder();

        $history = $this->actingAs($this->buyer)
            ->get(route('account.orders.index'))
            ->assertOk();
        $this->assertNoChargeLine($history->getContent(), 'order history');

        $show = $this->actingAs($this->buyer)
            ->get(route('account.orders.show', $order))
            ->assertOk();
        $this->assertNoChargeLine($show->getContent(), 'order detail');
    }

    public function test_invoice_hides_the_charge_but_shows_the_embedded_price(): void
    {
        $order = $this->placeOrder();

        $response = $this->actingAs($this->buyer)
            ->get(route('account.orders.invoice', $order))
            ->assertOk()
            ->assertSee('₦21,000.00');

        // 20,000 base + 5% hidden charge = the 21,000 unit price on the invoice.
        $this->assertSame('21000.00', (string) $order->items()->firstOrFail()->unit_price);
        $this->assertSame('21000.00', (string) $order->subtotal);
        $this->assertNoChargeLine($response->getContent(), 'invoice');
    }

    public function test_each_item_embeds_its_own_hidden_charge_on_the_order_invoice(): void
    {
        $second = Product::create([
            'vendor_id' => $this->product->vendor_id,
            'category_id' => $this->product->category_id,
            'name' => 'Visibility Beans 2kg',
            'slug' => 'visibility-beans-'.uniqid(),
            'sku' => Product::generateSku(),
            'price' => 10000,
            'stock_quantity' => 100,
            'low_stock_threshold' => 3,
            'is_active' => true,
        ]);

        $this->addProductToCart($this->product, 1);
        $this->addProductToCart($second, 1);
        $this->checkout();

        $order = Order::firstOrFail();

        // Each line is priced from its own original price: 20,000 -> 21,000
        // and 10,000 -> 10,500. The charges are never combined or compounded.
        $items = $order->items()->orderBy('id')->get();
        $this->assertSame('21000.00', (string) $items[0]->unit_price);
        $this->assertSame('10500.00', (string) $items[1]->unit_price);
        $this->assertSame('31500.00', (string) $order->subtotal);

        $invoice = $this->actingAs($this->buyer)
            ->get(route('account.orders.invoice', $order))
            ->assertOk()
            ->assertSee('₦21,000.00')
            ->assertSee('₦10,500.00')
            ->assertSee('₦31,500.00');

        $this->assertNoChargeLine($invoice->getContent(), 'multi-item order invoice');
    }

    public function test_payment_request_view_hides_the_charge(): void
    {
        $order = $this->placeOrder();

        $response = $this->actingAs($this->buyer)
            ->get(route('marketplace.orders.show', $order).'?bank_transfer=1')
            ->assertOk();

        $this->assertNoChargeLine($response->getContent(), 'payment request view');
    }

    public function test_order_email_hides_the_charge(): void
    {
        $order = $this->placeOrder();

        $html = (new MarketplaceOrderMail($order, 'Order placed'))->render();

        $this->assertStringContainsString('₦21,000.00', $html);
        $this->assertNoChargeLine($html, 'order email');
    }

    public function test_ledger_still_records_the_hidden_charge_internally(): void
    {
        $order = $this->placeOrder();

        $transaction = ServiceChargeTransaction::where('order_id', $order->id)->firstOrFail();
        $this->assertSame(20000.0, (float) $transaction->original_unit_price);
        $this->assertSame(5.0, (float) $transaction->rate_percent);
        $this->assertSame(1000.0, (float) $transaction->charge_per_unit);
        $this->assertSame(21000.0, (float) $transaction->adjusted_unit_price);
        $this->assertSame(21000.0, (float) $transaction->line_total);
    }
}
