<?php

namespace Tests\Feature\ServiceCharge;

use App\Models\AdminUser;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderItem;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\ServiceChargeTransaction;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceChargeReportTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private Product $rice;

    private Product $beans;

    private Product $oil;

    private Category $grains;

    private Category $oils;

    private User $alice;

    private User $bob;

    private User $charlie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = AdminUser::create([
            'name' => 'SC Report Admin',
            'email' => 'sc-report-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $vendorUser = User::factory()->create(['is_active' => true]);
        $vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name' => 'Report Store',
            'slug' => 'report-store-'.uniqid(),
            'business_name' => 'Report Business',
            'status' => 'approved',
            'commission_rate' => 10,
        ]);

        $this->grains = Category::create([
            'name' => 'Grains '.uniqid(),
            'slug' => 'grains-'.uniqid(),
            'is_active' => true,
        ]);
        $this->oils = Category::create([
            'name' => 'Oils '.uniqid(),
            'slug' => 'oils-'.uniqid(),
            'is_active' => true,
        ]);

        $this->rice = $this->makeProduct($vendor, $this->grains, 'Rice '.uniqid(), 5000);
        $this->beans = $this->makeProduct($vendor, $this->grains, 'Beans '.uniqid(), 6000);
        $this->oil = $this->makeProduct($vendor, $this->oils, 'Oil '.uniqid(), 8000);

        $this->alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Buyer', 'is_active' => true]);
        $this->bob = User::factory()->create(['first_name' => 'Bob', 'last_name' => 'Buyer', 'is_active' => true]);
        $this->charlie = User::factory()->create(['first_name' => 'Charlie', 'last_name' => 'Buyer', 'is_active' => true]);
    }

    private function makeProduct(Vendor $vendor, Category $category, string $name, float $price): Product
    {
        return Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid(),
            'sku' => Product::generateSku(),
            'price' => $price,
            'stock_quantity' => 1000,
            'low_stock_threshold' => 3,
            'is_active' => true,
        ]);
    }

    /**
     * Create a real order/item plus its ledger snapshot so foreign keys hold.
     *
     * @return array{transaction: ServiceChargeTransaction, order: Order}
     */
    private function ledgerRow(array $attrs): array
    {
        $customer = $attrs['customer'] ?? $this->alice;
        $date = $attrs['date'] ?? now();

        $order = Order::create([
            'user_id' => $customer->id,
            'order_number' => $attrs['order_number'] ?? 'ORD-'.strtoupper(uniqid()),
            'status' => $attrs['order_status'] ?? 'paid',
            'subtotal' => $attrs['total_service_charge'] ?? 0,
            'total' => $attrs['total_service_charge'] ?? 0,
            'payment_method' => 'bank_transfer',
            'payment_status' => $attrs['payment_status'] ?? 'paid',
            'delivery_type' => 'home_delivery',
            'created_at' => $date,
            'updated_at' => $date,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $attrs['product']->id,
            'vendor_id' => $attrs['product']->vendor_id,
            'product_name' => $attrs['product']->name,
            'product_sku' => $attrs['product']->sku,
            'unit_price' => $attrs['original_unit_price'] ?? 5000,
            'quantity' => $attrs['quantity'] ?? 1,
            'total_price' => ($attrs['original_unit_price'] ?? 5000) * ($attrs['quantity'] ?? 1),
            'status' => 'delivered',
        ]);

        $transaction = ServiceChargeTransaction::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $attrs['product']->id,
            'product_name' => $attrs['product']->name,
            'product_sku' => $attrs['product']->sku,
            'category_id' => $attrs['product']->category_id,
            'user_id' => $customer->id,
            'original_unit_price' => $attrs['original_unit_price'] ?? 5000,
            'service_charge_rate' => ($attrs['rate'] ?? 5) / 100,
            'rate_percent' => $attrs['rate'] ?? 5,
            'charge_per_unit' => $attrs['total_service_charge'] ?? 0,
            'quantity' => $attrs['quantity'] ?? 1,
            'total_service_charge' => $attrs['total_service_charge'] ?? 0,
            'adjusted_unit_price' => ($attrs['original_unit_price'] ?? 5000) + ($attrs['total_service_charge'] ?? 0),
            'line_total' => (($attrs['original_unit_price'] ?? 5000) + ($attrs['total_service_charge'] ?? 0)) * ($attrs['quantity'] ?? 1),
            'order_number' => $order->order_number,
            'transaction_date' => $date,
            'order_status' => $attrs['order_status'] ?? 'paid',
            'payment_status' => $attrs['payment_status'] ?? 'paid',
            'status' => $attrs['status'] ?? ServiceChargeTransaction::STATUS_EARNED,
            'refunded_amount' => $attrs['refunded_amount'] ?? 0,
        ]);

        return ['transaction' => $transaction, 'order' => $order];
    }

    /** Four rows spanning products, categories, customers, rates and dates. */
    private function seedRows(): void
    {
        $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-1000',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 500, 'payment_status' => 'paid',
        ]);
        $this->ledgerRow([
            'product' => $this->beans, 'customer' => $this->bob, 'order_number' => 'ORD-2000',
            'rate' => 3, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 300, 'payment_status' => 'paid',
        ]);
        $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-3000',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_PENDING,
            'total_service_charge' => 400, 'payment_status' => 'pending',
        ]);
        $this->ledgerRow([
            'product' => $this->oil, 'customer' => $this->charlie, 'order_number' => 'ORD-4000',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 200, 'payment_status' => 'paid',
            'date' => now()->subMonths(3),
        ]);
    }

    private function report(array $params = [])
    {
        return $this->actingAs($this->admin, 'admin')
            ->get(route('admin.reports.service-charge-revenue', $params));
    }

    public function test_report_requires_view_reports_permission(): void
    {
        $support = AdminUser::create([
            'name' => 'Support',
            'email' => 'sc-support-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => 'customer_support',
            'is_active' => true,
        ]);

        $this->actingAs($support, 'admin')
            ->get(route('admin.reports.service-charge-revenue'))
            ->assertForbidden();

        $this->report()->assertOk();
    }

    public function test_stats_calculate_gross_refunds_net_and_rate_bands(): void
    {
        $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-A',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 500,
        ]);
        $this->ledgerRow([
            'product' => $this->beans, 'customer' => $this->bob, 'order_number' => 'ORD-B',
            'rate' => 3, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 300, 'refunded_amount' => 100,
        ]);
        $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-C',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_REFUNDED,
            'total_service_charge' => 200, 'refunded_amount' => 200,
        ]);
        $this->ledgerRow([
            'product' => $this->oil, 'customer' => $this->charlie, 'order_number' => 'ORD-D',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_PENDING,
            'total_service_charge' => 1000,
        ]);

        $this->report()
            ->assertOk()
            ->assertViewHas('stats.gross', 1000.0)
            ->assertViewHas('stats.refunds', 300.0)
            ->assertViewHas('stats.net', 700.0)
            ->assertViewHas('stats.rate_5', 700.0)
            ->assertViewHas('stats.rate_3', 300.0)
            ->assertViewHas('stats.orders', 3)
            ->assertViewHas('stats.today', 700.0)
            ->assertViewHas('stats.week', 700.0)
            ->assertViewHas('stats.month', 700.0);
    }

    public function test_date_custom_range_and_entity_filters_are_applied(): void
    {
        $this->seedRows();
        $allTime = [
            'date_from' => now()->subYear()->toDateString(),
            'date_to' => now()->toDateString(),
        ];

        $this->report($allTime)
            ->assertViewHas('table', fn ($t) => $t->total() === 4);

        $this->report(['date_from' => now()->subDay()->toDateString(), 'date_to' => now()->toDateString()])
            ->assertViewHas('table', fn ($t) => $t->total() === 3);

        $this->report($allTime + ['product_id' => $this->rice->id])
            ->assertViewHas('table', fn ($t) => $t->total() === 2);

        $this->report($allTime + ['category_id' => $this->grains->id])
            ->assertViewHas('table', fn ($t) => $t->total() === 3);

        $this->report($allTime + ['order_number' => 'ORD-2000'])
            ->assertViewHas('table', fn ($t) => $t->total() === 1);

        $this->report($allTime + ['user_id' => $this->alice->id])
            ->assertViewHas('table', fn ($t) => $t->total() === 2);

        $this->report($allTime + ['rate' => '5'])
            ->assertViewHas('table', fn ($t) => $t->total() === 3);

        $this->report($allTime + ['payment_status' => 'paid'])
            ->assertViewHas('table', fn ($t) => $t->total() === 3);

        $this->report($allTime + ['search' => 'Rice'])
            ->assertViewHas('table', fn ($t) => $t->total() === 2);

        $this->report($allTime + ['search' => 'ORD-3000'])
            ->assertViewHas('table', fn ($t) => $t->total() === 1);
    }

    public function test_search_sorting_and_pagination(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->ledgerRow([
                'product' => $this->rice, 'customer' => $this->alice,
                'order_number' => sprintf('ORD-%04d', $i),
                'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
                'total_service_charge' => $i * 10,
            ]);
        }

        $this->report()
            ->assertViewHas('table', fn ($t) => $t->total() === 30
                && $t->perPage() === 25
                && $t->count() === 25);

        $this->report(['page' => 2])
            ->assertViewHas('table', fn ($t) => $t->count() === 5 && $t->currentPage() === 2);

        $this->report(['sort_by' => 'total_service_charge', 'sort_order' => 'asc'])
            ->assertViewHas('table', fn ($t) => (float) $t->first()->total_service_charge === 10.0);

        $this->report(['sort_by' => 'total_service_charge', 'sort_order' => 'desc'])
            ->assertViewHas('table', fn ($t) => (float) $t->first()->total_service_charge === 300.0);

        $this->report(['search' => 'ORD-0025'])
            ->assertViewHas('table', fn ($t) => $t->total() === 1);
    }

    public function test_exports_respect_the_applied_filters(): void
    {
        $this->seedRows();
        $params = [
            'date_from' => now()->subYear()->toDateString(),
            'date_to' => now()->toDateString(),
            'product_id' => $this->rice->id,
        ];

        $csv = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.reports.service-charge-revenue.export', ['format' => 'csv'] + $params))
            ->assertOk();

        $content = $csv->getContent();
        $this->assertStringContainsString('ORD-1000', $content);
        $this->assertStringContainsString('ORD-3000', $content);
        $this->assertStringNotContainsString('ORD-2000', $content);
        $this->assertStringNotContainsString('ORD-4000', $content);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.reports.service-charge-revenue.export', ['format' => 'xlsx'] + $params))
            ->assertOk();

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.reports.service-charge-revenue.export', ['format' => 'pdf'] + $params))
            ->assertOk();
    }

    public function test_settings_update_is_validated_persisted_and_audited(): void
    {
        $payload = [
            'lower_threshold' => 400,
            'upper_threshold' => 60000,
            'low_rate_percent' => 0,
            'mid_rate_percent' => 4,
            'high_rate_percent' => 2,
        ];

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.service-charge.update'), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        Setting::flushMemo();
        $this->assertSame('400', (string) Setting::get('service_charge.lower_threshold'));
        $this->assertSame('4', (string) Setting::get('service_charge.mid_rate_percent'));
        $this->assertSame('2', (string) Setting::get('service_charge.high_rate_percent'));

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'service_charge.settings_updated',
            'admin_user_id' => $this->admin->id,
        ]);
    }

    public function test_settings_update_rejects_invalid_thresholds(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.service-charge.update'), [
                'lower_threshold' => 1000,
                'upper_threshold' => 500,
                'low_rate_percent' => 0,
                'mid_rate_percent' => 5,
                'high_rate_percent' => 3,
            ])
            ->assertSessionHasErrors('upper_threshold');
    }

    public function test_rate_bands_are_derived_from_snapshot_rates(): void
    {
        $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-R4',
            'rate' => 4, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 400,
        ]);
        $this->ledgerRow([
            'product' => $this->beans, 'customer' => $this->bob, 'order_number' => 'ORD-R2',
            'rate' => 2, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 200,
        ]);

        $this->report()
            ->assertOk()
            ->assertViewHas('stats.rate_bands', function (array $bands) {
                $map = collect($bands)->keyBy('rate');

                return $map->has(4.0)
                    && $map->has(2.0)
                    && (float) $map->get(4.0)['net'] === 400.0
                    && (float) $map->get(2.0)['net'] === 200.0
                    && $map->get(4.0)['label'] === '4%'
                    && $map->get(2.0)['label'] === '2%'
                    && $bands[0]['rate'] > $bands[1]['rate'];
            });
    }

    public function test_exports_neutralise_spreadsheet_formulas(): void
    {
        $transaction = $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-F',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 500,
        ])['transaction'];
        $transaction->update([
            'product_name' => '=SUM(1+1)',
            'order_number' => '@cmd',
        ]);

        $csv = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.reports.service-charge-revenue.export', ['format' => 'csv']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("'=SUM(1+1)", $csv);
        $this->assertStringContainsString("'@cmd", $csv);
    }

    public function test_changes_to_settings_do_not_rewrite_existing_snapshots(): void
    {
        $row = $this->ledgerRow([
            'product' => $this->rice, 'customer' => $this->alice, 'order_number' => 'ORD-LOCK',
            'rate' => 5, 'status' => ServiceChargeTransaction::STATUS_EARNED,
            'total_service_charge' => 500,
        ])['transaction'];

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.service-charge.update'), [
                'lower_threshold' => 500,
                'upper_threshold' => 50000,
                'low_rate_percent' => 0,
                'mid_rate_percent' => 9,
                'high_rate_percent' => 7,
            ]);

        $this->assertSame(5.0, (float) $row->fresh()->rate_percent);
        $this->assertSame(500.0, (float) $row->fresh()->total_service_charge);
    }
}
