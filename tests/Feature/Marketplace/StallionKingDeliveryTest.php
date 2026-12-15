<?php

namespace Tests\Feature\Marketplace;

use App\Models\AdminUser;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\DeliveryZone;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\StallionDeliveryAxis;
use App\Models\Marketplace\StallionDeliveryRate;
use App\Models\Marketplace\StallionLogisticsSetting;
use App\Models\Marketplace\StallionPickupLocation;
use App\Models\Marketplace\Vendor;
use App\Models\NigerianState;
use App\Models\Setting;
use App\Models\User;
use App\Services\Marketplace\CartService;
use App\Services\Marketplace\MarketplacePricingService;
use App\Services\Marketplace\StallionKingDeliveryService;
use Database\Seeders\StallionKingLogisticsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

/**
 * Stallion King Logistics rate-card delivery.
 *
 * Covers the rate card accuracy, method-based surcharges (Bike 5%, Shuttle 5%,
 * Van 3%), unavailable Bike routes, axis resolution, unconfigured vendors,
 * server-side pricing, order snapshots, historical immutability, the legacy
 * zone-delivery toggle and the permanent Black Butcher exclusion.
 */
class StallionKingDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Vendor $stallionVendor;

    private StallionPickupLocation $iyanaPickup;

    private StallionDeliveryAxis $ikejaAxis;

    private Product $stallionProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetPricingCache();
        $this->seed(StallionKingLogisticsSeeder::class);

        NigerianState::create([
            'name' => 'Lagos',
            'code' => 'LA',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        Setting::set('payment_methods.cash', '1');

        $this->buyer = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
            'wallet_balance' => 0,
            'loyalty_points_balance' => 0,
            'state' => 'Lagos',
        ]);

        $this->iyanaPickup = StallionPickupLocation::where('slug', 'iyana-ejigbo-ikotun-idimu-igando')->firstOrFail();
        $this->ikejaAxis = StallionDeliveryAxis::where('slug', 'ikeja')->firstOrFail();

        $category = Category::create([
            'name' => 'Stallion Goods '.uniqid(),
            'slug' => 'stallion-goods-'.uniqid(),
            'is_active' => true,
        ]);

        $this->stallionVendor = $this->makeVendor('stallion-vendor-'.uniqid(), true, $this->iyanaPickup->id);

        $this->stallionProduct = Product::create([
            'vendor_id' => $this->stallionVendor->id,
            'category_id' => $category->id,
            'name' => 'Stallion Rice 5kg',
            'slug' => 'stallion-rice-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'price' => 12000,
            'stock_quantity' => 100,
            'weight' => 1.0,
            'is_active' => true,
        ]);
    }

    private function resetPricingCache(): void
    {
        $class = new ReflectionClass(MarketplacePricingService::class);
        $class->setStaticPropertyValue('mapCache', []);
        $class->setStaticPropertyValue('nameCache', []);
        $class->setStaticPropertyValue('currentCache', null);
    }

    private function makeVendor(string $slug, bool $stallionEnabled = false, ?int $pickupId = null): Vendor
    {
        $user = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
        ]);

        return Vendor::create([
            'user_id' => $user->id,
            'name' => 'Vendor '.$slug,
            'slug' => $slug,
            'business_name' => 'Vendor '.$slug,
            'status' => 'approved',
            'commission_rate' => 10,
            'stallion_enabled' => $stallionEnabled,
            'stallion_pickup_location_id' => $pickupId,
        ]);
    }

    private function makeProduct(Vendor $vendor, int $price = 12000, float $weight = 1.0): Product
    {
        $category = Category::create([
            'name' => 'Cat '.uniqid(),
            'slug' => 'cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'Product '.uniqid(),
            'slug' => 'product-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'price' => $price,
            'stock_quantity' => 100,
            'weight' => $weight,
            'is_active' => true,
        ]);
    }

    private function addToCart(Product $product, int $quantity = 1): void
    {
        $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->postJson(route('marketplace.cart.add'), [
                'product_id' => $product->id,
                'quantity' => $quantity,
            ])
            ->assertOk();
    }

    private function estimate(array $payload = [])
    {
        return $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->postJson(route('marketplace.checkout.estimate'), array_merge([
                'delivery_type' => 'home_delivery',
                'delivery_state' => 'Lagos',
            ], $payload));
    }

    private function placeOrder(array $payload = [])
    {
        return $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->post(route('marketplace.checkout.store'), array_merge([
                'payment_method' => 'cash',
                'delivery_type' => 'home_delivery',
                'delivery_state' => 'Lagos',
                'delivery_address' => '12 Test Street',
                'delivery_city' => 'Lagos',
            ], $payload));
    }

    // ------------------------------------------------- rate card seeding

    public function test_seeder_creates_the_full_rate_card(): void
    {
        $this->assertSame(8, StallionPickupLocation::count());
        $this->assertSame(12, StallionDeliveryAxis::count());
        $this->assertSame(288, StallionDeliveryRate::count());

        // Bike is deliberately unavailable on Sango, Akute and Mowe (3 × 12).
        $this->assertSame(36, StallionDeliveryRate::where('is_available', false)->count());

        $rate = StallionDeliveryRate::where('stallion_pickup_location_id', $this->iyanaPickup->id)
            ->where('stallion_delivery_axis_id', $this->ikejaAxis->id)
            ->where('delivery_method', StallionDeliveryRate::METHOD_BIKE)
            ->firstOrFail();
        $this->assertSame('3500.00', $rate->base_fee);

        $van = StallionDeliveryRate::where('stallion_pickup_location_id', $this->iyanaPickup->id)
            ->where('stallion_delivery_axis_id', $this->ikejaAxis->id)
            ->where('delivery_method', StallionDeliveryRate::METHOD_VAN)
            ->firstOrFail();
        $this->assertSame('80000.00', $van->base_fee);

        $sango = StallionPickupLocation::where('slug', 'sango')->firstOrFail();
        $sangoBike = StallionDeliveryRate::where('stallion_pickup_location_id', $sango->id)
            ->where('stallion_delivery_axis_id', $this->ikejaAxis->id)
            ->where('delivery_method', StallionDeliveryRate::METHOD_BIKE)
            ->firstOrFail();
        $this->assertFalse((bool) $sangoBike->is_available);
        $this->assertNull($sangoBike->base_fee);
    }

    public function test_default_surcharges_are_bike_five_shuttle_five_van_three(): void
    {
        $this->assertSame(5.0, StallionLogisticsSetting::surchargePercentForMethod('bike'));
        $this->assertSame(5.0, StallionLogisticsSetting::surchargePercentForMethod('shuttle'));
        $this->assertSame(3.0, StallionLogisticsSetting::surchargePercentForMethod('van'));
    }

    // ------------------------------------------------- quotes & surcharge

    public function test_bike_quote_adds_five_percent_surcharge(): void
    {
        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => 'bike',
        ]);

        $this->assertTrue($quote['success']);
        $this->assertSame(3500.0, $quote['base_fee']);
        $this->assertSame(5.0, $quote['surcharge_percent']);
        $this->assertSame(175.0, $quote['surcharge_amount']);
        $this->assertSame(3675.0, $quote['total_fee']);
    }

    public function test_shuttle_quote_adds_five_percent_surcharge(): void
    {
        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => 'shuttle',
        ]);

        $this->assertTrue($quote['success']);
        $this->assertSame(15000.0, $quote['base_fee']);
        $this->assertSame(750.0, $quote['surcharge_amount']);
        $this->assertSame(15750.0, $quote['total_fee']);
    }

    public function test_van_quote_adds_three_percent_surcharge(): void
    {
        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => 'van',
        ]);

        $this->assertTrue($quote['success']);
        $this->assertSame(80000.0, $quote['base_fee']);
        $this->assertSame(3.0, $quote['surcharge_percent']);
        $this->assertSame(2400.0, $quote['surcharge_amount']);
        $this->assertSame(82400.0, $quote['total_fee']);
    }

    public function test_surcharge_is_method_based_not_location_based(): void
    {
        // Same method, different axis => same percentage, different amount.
        $lekki = StallionDeliveryAxis::where('slug', 'lekki')->firstOrFail();

        $ikejaQuote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => 'bike',
        ]);
        $lekkiQuote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $lekki->id,
            'delivery_method' => 'bike',
        ]);

        $this->assertSame(5.0, $ikejaQuote['surcharge_percent']);
        $this->assertSame(5.0, $lekkiQuote['surcharge_percent']);
        $this->assertNotSame($ikejaQuote['base_fee'], $lekkiQuote['base_fee']);
    }

    public function test_bike_unavailable_route_is_disabled_not_zero(): void
    {
        $sango = StallionPickupLocation::where('slug', 'sango')->firstOrFail();

        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $sango->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => 'bike',
        ]);

        $this->assertFalse($quote['success']);
        $this->assertArrayNotHasKey('total_fee', $quote);
        $this->assertFalse($quote['available_methods']['bike']['available']);
        // Shuttle/Van remain available on the same route.
        $this->assertTrue($quote['available_methods']['shuttle']['available']);
        $this->assertTrue($quote['available_methods']['van']['available']);
    }

    public function test_axis_is_resolved_from_neighborhood_name(): void
    {
        $axis = app(StallionKingDeliveryService::class)->resolveAxis(null, 'Lekki Phase 1');
        $this->assertNotNull($axis);
        $this->assertSame('Lekki', $axis->name);

        $axis = app(StallionKingDeliveryService::class)->resolveAxis(null, null, '15 Admiralty Way, Lekki Phase 1');
        $this->assertNotNull($axis);
        $this->assertSame('Lekki', $axis->name);
    }

    public function test_unknown_neighborhood_is_unresolved_without_an_arbitrary_fee(): void
    {
        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'neighborhood' => 'Nowhereville',
            'address' => '1 Unknown Crescent',
            'delivery_method' => 'bike',
        ]);

        $this->assertFalse($quote['success']);
        $this->assertFalse($quote['resolved']);
        $this->assertArrayNotHasKey('total_fee', $quote);
    }

    public function test_selecting_axis_without_method_requests_a_method(): void
    {
        $quote = app(StallionKingDeliveryService::class)->quote([
            'pickup_location_id' => $this->iyanaPickup->id,
            'axis_id' => $this->ikejaAxis->id,
            'delivery_method' => null,
        ]);

        $this->assertFalse($quote['success']);
        $this->assertTrue($quote['requires_method']);
        $this->assertArrayNotHasKey('total_fee', $quote);
    }

    // ------------------------------------------------- checkout estimate

    public function test_estimate_returns_full_stallion_breakdown(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $response = $this->estimate([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'stallion' => [
                'enabled' => true,
                'ready' => true,
                'delivery_fee' => 3675,
            ],
        ]);

        $quote = $response->json('stallion.quotes.0');
        $this->assertSame(3500, $quote['base_fee']);
        $this->assertSame(5, $quote['surcharge_percent']);
        $this->assertSame(175, $quote['surcharge_amount']);
        $this->assertSame(3675, $quote['total_fee']);
        $this->assertSame('Iyana Ejigbo / Ikotun / Idimu / Igando', $quote['pickup_location']['name']);
        $this->assertSame('Ikeja', $quote['axis']['name']);

        // Stallion fee is included in the delivery total, applied once.
        $this->assertSame(3675, (int) $response->json('delivery_fee'));
    }

    public function test_estimate_with_unknown_area_does_not_charge_a_fee(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $response = $this->estimate([
            'delivery_lga' => 'Nowhereville',
            'stallion_delivery_method' => 'bike',
        ]);

        $response->assertOk();
        $this->assertSame(0, (int) $response->json('delivery_fee'));
        $this->assertFalse((bool) $response->json('stallion.ready'));
        $this->assertFalse((bool) $response->json('stallion.quotes.0.success'));
    }

    public function test_unconfigured_stallion_vendor_blocks_estimate(): void
    {
        $brokenVendor = $this->makeVendor('broken-vendor-'.uniqid(), true, null);
        $product = $this->makeProduct($brokenVendor);

        $this->addToCart($product, 1);

        $this->estimate([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
        ])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_unconfigured_stallion_vendor_blocks_order_placement(): void
    {
        $brokenVendor = $this->makeVendor('broken-vendor-'.uniqid(), true, null);
        $product = $this->makeProduct($brokenVendor);

        $this->addToCart($product, 1);

        $response = $this->placeOrder([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, \App\Models\Marketplace\Order::count());
    }

    // ------------------------------------------------- order persistence

    public function test_order_persists_stallion_snapshot_and_charges_fee_once(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $response = $this->placeOrder([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
        ]);
        $response->assertRedirect();

        $order = \App\Models\Marketplace\Order::firstOrFail();

        $this->assertSame('stallion_king', $order->stallion_provider);
        $this->assertSame($this->iyanaPickup->id, $order->stallion_pickup_location_id);
        $this->assertSame('Iyana Ejigbo / Ikotun / Idimu / Igando', $order->stallion_pickup_location_name);
        $this->assertSame($this->ikejaAxis->id, $order->stallion_delivery_axis_id);
        $this->assertSame('Ikeja', $order->stallion_delivery_axis_name);
        $this->assertSame('bike', $order->stallion_delivery_method);
        $this->assertSame('3500.00', $order->stallion_base_fee);
        $this->assertSame('5.00', $order->stallion_surcharge_percent);
        $this->assertSame('175.00', $order->stallion_surcharge_amount);
        $this->assertSame('3675.00', $order->stallion_total_fee);

        // The delivery fee is applied exactly once in the shipping total.
        $this->assertSame(3675.0, (float) $order->shipping_fee);
        $this->assertSame(3675.0, (float) $order->stallion_total_fee);

        $expectedTotal = (float) $order->subtotal + 3675.0 - (float) $order->coupon_discount;
        $this->assertSame(round($expectedTotal, 2), (float) $order->total);

        $this->assertIsArray($order->stallion_meta);
        $this->assertSame('bike', $order->stallion_meta['delivery_method']);
    }

    public function test_backend_ignores_client_supplied_delivery_fee(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $this->placeOrder([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
            // A tampered browser could try to force these; the backend must
            // recompute from the rate card.
            'delivery_fee' => 1,
            'shipping_fee' => 1,
        ])->assertRedirect();

        $order = \App\Models\Marketplace\Order::firstOrFail();
        $this->assertSame(3675.0, (float) $order->shipping_fee);
        $this->assertSame(3675.0, (float) $order->stallion_total_fee);
    }

    public function test_historical_order_is_unaffected_by_later_rate_changes(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $this->placeOrder([
            'stallion_axis_id' => $this->ikejaAxis->id,
            'stallion_delivery_method' => 'bike',
        ])->assertRedirect();

        $order = \App\Models\Marketplace\Order::firstOrFail();

        // Administrator raises the base fee and the surcharge after the sale.
        StallionDeliveryRate::where('stallion_pickup_location_id', $this->iyanaPickup->id)
            ->where('stallion_delivery_axis_id', $this->ikejaAxis->id)
            ->where('delivery_method', 'bike')
            ->update(['base_fee' => 9000]);
        StallionLogisticsSetting::set('surcharge_bike_percent', '20');

        $order->refresh();

        $this->assertSame('3500.00', $order->stallion_base_fee);
        $this->assertSame('5.00', $order->stallion_surcharge_percent);
        $this->assertSame('175.00', $order->stallion_surcharge_amount);
        $this->assertSame('3675.00', $order->stallion_total_fee);
    }

    // ------------------------------------------------- black butcher

    public function test_black_butcher_is_excluded_from_stallion(): void
    {
        // Even when Black Butcher is (incorrectly) flagged as Stallion-enabled
        // with a pickup, it must never be priced by Stallion.
        $bb = $this->makeVendor('black-butcher', true, $this->iyanaPickup->id);
        $bbProduct = $this->makeProduct($bb);

        $this->addToCart($bbProduct, 1);

        $service = app(StallionKingDeliveryService::class);
        $cart = app(CartService::class);

        $this->assertTrue($service->isBlackButcherVendor($bb));
        $this->assertFalse($service->isEligibleVendor($bb));
        $this->assertSame([], $cart->stallionGroups($this->buyer));
        $this->assertTrue($cart->stallionMisconfiguredVendors($this->buyer)->isEmpty());
        $this->assertCount(0, $cart->getStallionCartItems($this->buyer));
        $this->assertTrue($cart->hasBlackButcherProducts($this->buyer));
    }

    public function test_black_butcher_checkout_still_uses_weight_delivery(): void
    {
        $bb = $this->makeVendor('black-butcher', false, null);
        $bbProduct = $this->makeProduct($bb, 5000, 1.0);

        $this->addToCart($bbProduct, 2);

        $response = $this->estimate([
            'black_butcher_delivery_location' => 'island',
        ]);

        $response->assertOk();
        $this->assertSame(6000, (int) $response->json('black_butcher_delivery_fee'));
        $this->assertFalse((bool) $response->json('stallion.enabled'));
    }

    // ------------------------------------------------- legacy zone toggle

    public function test_legacy_zone_delivery_defaults_on_but_can_be_disabled_by_admin(): void
    {
        $legacyVendor = $this->makeVendor('legacy-vendor-'.uniqid(), false, null);
        $legacyProduct = $this->makeProduct($legacyVendor, 12000, 1.0);

        DeliveryZone::create([
            'name' => 'Lagos Mainland',
            'state' => 'Lagos',
            'delivery_fee' => 2500,
            'min_order_amount' => null,
            'estimated_days' => 3,
            'is_active' => true,
        ]);

        $this->addToCart($legacyProduct, 1);

        // Simulate a pre-existing deployment with no saved setting: default is ON.
        StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->delete();
        $this->assertNull(StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->value('value'));

        $enabled = $this->estimate();
        $enabled->assertOk();
        $this->assertSame(2500, (int) $enabled->json('delivery_fee'));

        // Admin disables the zone fee explicitly.
        StallionLogisticsSetting::set('zone_delivery_enabled', '0');

        $disabled = $this->estimate();
        $disabled->assertOk();
        $this->assertSame(0, (int) $disabled->json('delivery_fee'));
    }

    // ------------------------------------------------- checkout UI

    public function test_checkout_page_renders_stallion_selectors(): void
    {
        $this->addToCart($this->stallionProduct, 1);

        $response = $this->actingAs($this->buyer)
            ->withSession(['marketplace_state' => 'Lagos'])
            ->get(route('marketplace.checkout.index'))
            ->assertOk();

        $response->assertSee('stallion-axis-id', false)
            ->assertSee('stallion-method', false)
            ->assertSee('Stallion King Delivery');
    }

    // ------------------------------------------------- admin zone toggle

    private function actingAsAdmin(): self
    {
        $admin = AdminUser::create([
            'name' => 'Logistics Admin',
            'email' => 'logistics-admin-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        return $this->actingAs($admin, 'admin');
    }

    public function test_admin_can_explicitly_toggle_the_legacy_zone_fee(): void
    {
        // Default (no saved row) is ON so legacy vendors keep their zone fee.
        StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->delete();
        $this->assertSame('1', StallionLogisticsSetting::get('zone_delivery_enabled', '1'));
        $this->assertNull(StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->value('value'));

        $this->actingAsAdmin()
            ->post(route('admin.marketplace.logistics.zone-delivery.toggle'))
            ->assertRedirect();
        $this->assertSame('0', StallionLogisticsSetting::get('zone_delivery_enabled', '1'));

        $this->actingAsAdmin()
            ->post(route('admin.marketplace.logistics.zone-delivery.toggle'))
            ->assertRedirect();
        $this->assertSame('1', StallionLogisticsSetting::get('zone_delivery_enabled', '1'));
    }

    public function test_saving_surcharges_does_not_reset_the_zone_fee_switch(): void
    {
        StallionLogisticsSetting::set('zone_delivery_enabled', '1');

        $this->actingAsAdmin()
            ->post(route('admin.marketplace.logistics.settings'), [
                'surcharge_bike_percent' => 5,
                'surcharge_shuttle_percent' => 5,
                'surcharge_van_percent' => 3,
            ])
            ->assertRedirect();

        $this->assertSame('1', StallionLogisticsSetting::get('zone_delivery_enabled', '0'));
    }

    public function test_seeder_does_not_overwrite_an_existing_zone_delivery_choice(): void
    {
        StallionLogisticsSetting::set('zone_delivery_enabled', '0');
        StallionLogisticsSetting::set('surcharge_bike_percent', '9');

        $this->seed(StallionKingLogisticsSeeder::class);

        $this->assertSame('0', StallionLogisticsSetting::get('zone_delivery_enabled', '1'));
        $this->assertSame('9', StallionLogisticsSetting::get('surcharge_bike_percent', '0'));
    }

    public function test_seeder_initializes_zone_delivery_enabled_when_missing(): void
    {
        StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->delete();
        $this->assertNull(StallionLogisticsSetting::query()->where('key', 'zone_delivery_enabled')->value('value'));

        $this->seed(StallionKingLogisticsSeeder::class);

        $this->assertSame('1', StallionLogisticsSetting::get('zone_delivery_enabled', '0'));
    }
}
