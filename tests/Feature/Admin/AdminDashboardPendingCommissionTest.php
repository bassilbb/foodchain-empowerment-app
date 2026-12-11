<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\ServiceChargeTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards the "Pending Commission" card on the admin marketplace dashboard.
 *
 * The figure is the vendor commission (their own rate, 10% by default) that
 * the platform will collect once in-progress orders are delivered. It must
 * exclude the embedded service charge (platform revenue already), voided
 * orders, and sales that are already delivered.
 */
class AdminDashboardPendingCommissionTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private User $buyer;

    private Vendor $vendor;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = AdminUser::create([
            'name' => 'Commission Admin',
            'email' => 'commission-admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $vendorUser = User::factory()->create(['is_active' => true]);

        $this->vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name' => 'Black Butcher',
            'slug' => 'black-butcher',
            'business_name' => 'Black Butcher',
            'status' => 'approved',
            'commission_rate' => 10,
        ]);

        $this->buyer = User::factory()->create(['is_active' => true]);

        $this->category = Category::create([
            'name' => 'Fresh Meat',
            'slug' => 'fresh-meat',
            'is_active' => true,
        ]);
    }

    public function test_dashboard_shows_commission_pending_on_in_progress_orders(): void
    {
        $this->orderWithItem('pending', 'pending', 166950.00, 4950.00);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.marketplace.dashboard'))
            ->assertOk();

        $response->assertViewHas('pendingCommission', function (array $commission) {
            // 166,950 customer line - 4,950 embedded service charge = 162,000
            // vendor gross. x 10% = 16,200. The service charge is platform
            // revenue and must not be used as the commission base.
            return $commission['amount'] === 16200.0
                && $commission['orders'] === 1
                && $commission['units'] === 3;
        });

        $response->assertSee('Pending Commission')
            ->assertSee(format_currency(16200));
    }

    public function test_delivered_and_void_orders_do_not_count_as_pending(): void
    {
        // Delivered sale: no longer pending.
        $delivered = $this->orderWithItem('delivered', 'delivered', 100000.00, 0.00);
        // Cancelled sale: never owed.
        $cancelled = $this->orderWithItem('cancelled', 'cancelled', 100000.00, 0.00);
        // Refunded sale: never owed.
        $refunded = $this->orderWithItem('refunded', 'cancelled', 100000.00, 0.00);

        $this->assertNotSame($delivered->id, $cancelled->id);
        $this->assertNotSame($delivered->id, $refunded->id);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.marketplace.dashboard'))
            ->assertOk()
            ->assertViewHas('pendingCommission', fn (array $commission) => $commission['amount'] === 0.0
                && $commission['orders'] === 0);
    }

    private function orderWithItem(string $orderStatus, string $itemStatus, float $total, float $charge): Order
    {
        $product = Product::create([
            'vendor_id' => $this->vendor->id,
            'category_id' => $this->category->id,
            'name' => 'Beef '.uniqid(),
            'slug' => 'beef-'.uniqid(),
            'sku' => Product::generateSku(),
            'price' => $total / 3,
            'stock_quantity' => 50,
            'is_active' => true,
        ]);

        $order = Order::create([
            'user_id' => $this->buyer->id,
            'order_number' => 'FC-C-'.uniqid(),
            'status' => $orderStatus,
            'payment_status' => in_array($orderStatus, ['delivered'], true) ? 'paid' : 'unpaid',
            'subtotal' => $total,
            'total' => $total,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'vendor_id' => $this->vendor->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'unit_price' => $total / 3,
            'quantity' => 3,
            'total_price' => $total,
            'status' => $itemStatus,
        ]);

        ServiceChargeTransaction::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'category_id' => $this->category->id,
            'user_id' => $this->buyer->id,
            'original_unit_price' => $total / 3,
            'service_charge_rate' => 0.03,
            'rate_percent' => 3,
            'charge_per_unit' => $charge / 3,
            'quantity' => 3,
            'total_service_charge' => $charge,
            'adjusted_unit_price' => ($total + $charge) / 3,
            'line_total' => $total + $charge,
            'order_number' => $order->order_number,
            'transaction_date' => now(),
            'order_status' => $orderStatus,
            'payment_status' => $order->payment_status,
            'status' => ServiceChargeTransaction::STATUS_PENDING,
        ]);

        return $order;
    }
}
