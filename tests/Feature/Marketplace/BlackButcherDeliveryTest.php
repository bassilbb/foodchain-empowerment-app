<?php

namespace Tests\Feature\Marketplace;

use App\Models\Marketplace\CartItem;
use App\Models\Marketplace\Category;
use App\Models\NigerianState;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use App\Services\Marketplace\CartService;
use App\Services\Marketplace\MarketplaceDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for Black Butcher vendor weight-based delivery pricing.
 * 
 * Rules:
 * - Island: ₦6,000 flat fee; free delivery on 150kg+
 * - Mainland: ₦4,000 flat fee; free delivery on 150kg+
 */
class BlackButcherDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;
    private Vendor $blackButcherVendor;
    private User $vendorUser;
    private NigerianState $lagos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lagos = NigerianState::create([
            'name' => 'Lagos',
            'code' => 'LA',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->buyer = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
            'wallet_balance' => 500000,
            'loyalty_points_balance' => 0,
            'state' => 'Lagos',
        ]);

        $this->vendorUser = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
            'wallet_balance' => 0,
            'loyalty_points_balance' => 0,
            'state' => 'Lagos',
        ]);

        $this->blackButcherVendor = Vendor::create([
            'user_id' => $this->vendorUser->id,
            'name' => 'Black Butcher',
            'slug' => 'black-butcher',
            'business_name' => 'Black Butcher Ltd',
            'status' => 'approved',
            'email' => 'blackbutcher@test.com',
            'phone' => '08012345678',
            'address' => '123 Test St, Lagos',
            'description' => 'Premium meat supplier',
        ]);

        $category = Category::create([
            'name' => 'Meat',
            'slug' => 'meat',
            'is_active' => true,
        ]);

        // Create Black Butcher products with various weights
        Product::create([
            'vendor_id' => $this->blackButcherVendor->id,
            'category_id' => $category->id,
            'sku' => 'BB-BEEF-1KG',
            'name' => 'Premium Beef 1kg',
            'slug' => 'premium-beef-1kg',
            'description' => 'Premium beef',
            'price' => 5000,
            'stock_quantity' => 100,
            'is_active' => true,
            'is_approved' => true,
            'weight' => 1.0,
        ]);

        Product::create([
            'vendor_id' => $this->blackButcherVendor->id,
            'category_id' => $category->id,
            'sku' => 'BB-BEEF-5KG',
            'name' => 'Premium Beef 5kg',
            'slug' => 'premium-beef-5kg',
            'description' => 'Premium beef bulk',
            'price' => 24000,
            'stock_quantity' => 50,
            'is_active' => true,
            'is_approved' => true,
            'weight' => 5.0,
        ]);
    }

    public function test_island_delivery_fee_below_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('island', 50); // 50kg
        
        $this->assertEquals(6000, $result['delivery_fee']);
        $this->assertFalse($result['is_free']);
        $this->assertEquals('island', $result['location']);
        $this->assertEquals(50, $result['total_weight']);
        $this->assertEquals(100, $result['remaining_for_free']); // 150 - 50
        $this->assertStringContainsString('100kg more', $result['message']);
    }

    public function test_island_delivery_free_at_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('island', 150); // 150kg
        
        $this->assertEquals(0, $result['delivery_fee']);
        $this->assertTrue($result['is_free']);
        $this->assertEquals(150, $result['total_weight']);
        $this->assertEquals(0, $result['remaining_for_free']);
        $this->assertStringContainsString('qualifies for FREE delivery', $result['message']);
    }

    public function test_island_delivery_free_above_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('island', 200); // 200kg
        
        $this->assertEquals(0, $result['delivery_fee']);
        $this->assertTrue($result['is_free']);
        $this->assertEquals(200, $result['total_weight']);
        $this->assertEquals(0, $result['remaining_for_free']);
    }

    public function test_mainland_delivery_fee_below_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('mainland', 100); // 100kg
        
        $this->assertEquals(4000, $result['delivery_fee']);
        $this->assertFalse($result['is_free']);
        $this->assertEquals('mainland', $result['location']);
        $this->assertEquals(100, $result['total_weight']);
        $this->assertEquals(50, $result['remaining_for_free']); // 150 - 100
    }

    public function test_mainland_delivery_free_at_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('mainland', 150); // 150kg
        
        $this->assertEquals(0, $result['delivery_fee']);
        $this->assertTrue($result['is_free']);
    }

    public function test_mainland_delivery_free_above_threshold(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('mainland', 200); // 200kg
        
        $this->assertEquals(0, $result['delivery_fee']);
        $this->assertTrue($result['is_free']);
    }

    public function test_case_insensitive_location(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('ISLAND', 50);
        $this->assertEquals(6000, $result['delivery_fee']);
        
        $result = $service->calculateBlackButcherDeliveryFee('Mainland', 50);
        $this->assertEquals(4000, $result['delivery_fee']);
    }

    public function test_invalid_location_returns_zero(): void
    {
        $service = app(MarketplaceDeliveryService::class);
        
        $result = $service->calculateBlackButcherDeliveryFee('unknown', 100);
        
        $this->assertEquals(0, $result['delivery_fee']);
        $this->assertFalse($result['is_free']);
        $this->assertEquals('unknown', $result['location']);
    }

    public function test_threshold_boundaries_for_both_locations(): void
    {
        $service = app(MarketplaceDeliveryService::class);

        foreach (['island' => 6000.0, 'mainland' => 4000.0] as $location => $baseFee) {
            // 149kg: normal charge, 1kg short of free delivery.
            $below = $service->calculateBlackButcherDeliveryFee($location, 149);
            $this->assertSame($baseFee, (float) $below['delivery_fee'], $location);
            $this->assertFalse($below['is_free'], $location);
            $this->assertSame(1.0, (float) $below['remaining_for_free'], $location);

            // 150kg and above: free regardless of location.
            foreach ([150, 151] as $weight) {
                $free = $service->calculateBlackButcherDeliveryFee($location, $weight);
                $this->assertSame(0.0, (float) $free['delivery_fee'], $location.'@'.$weight.'kg');
                $this->assertTrue($free['is_free'], $location.'@'.$weight.'kg');
                $this->assertSame(0.0, (float) $free['remaining_for_free'], $location.'@'.$weight.'kg');
            }
        }
    }

    public function test_cart_service_calculates_black_butcher_weight(): void
    {
        $cartService = app(CartService::class);
        
        $product1 = Product::where('slug', 'premium-beef-1kg')->first();
        $product5 = Product::where('slug', 'premium-beef-5kg')->first();
        
        $cartService->add($this->buyer, $product1->id, 10); // 10 × 1kg = 10kg
        $cartService->add($this->buyer, $product5->id, 20); // 20 × 5kg = 100kg
        
        $this->assertTrue($cartService->hasBlackButcherProducts($this->buyer));
        $this->assertEquals(110.0, $cartService->getBlackButcherTotalWeight($this->buyer));
    }

    public function test_update_and_remove_return_live_weight_data_for_cart_lines(): void
    {
        // Regression: the cart page must be able to refresh each line's weight
        // ("x kg × qty = total kg") and the running total without a page reload.
        $cartService = app(CartService::class);
        $product1 = Product::where('slug', 'premium-beef-1kg')->firstOrFail();
        $product5 = Product::where('slug', 'premium-beef-5kg')->firstOrFail();

        $cartService->add($this->buyer, $product1->id, 10); // 10kg
        $cartService->add($this->buyer, $product5->id, 20); // 100kg
        $this->assertEquals(110.0, $cartService->getBlackButcherTotalWeight($this->buyer));

        // Reducing a line must immediately report the new line weight and total.
        $updated = $cartService->updateQuantity($this->buyer, $product5->id, 5); // 25kg
        $this->assertTrue($updated['success']);
        $this->assertSame(5, $updated['quantity']);
        $this->assertEquals(35.0, $updated['black_butcher_total_weight']);

        $item = $updated['black_butcher_items'][$product5->id];
        $this->assertEquals(5.0, $item['unit_weight']);
        $this->assertSame(5, $item['quantity']);
        $this->assertEquals(25.0, $item['total_weight']);

        // Removing a line must drop it from the weight map and reduce the total.
        $removed = $cartService->remove($this->buyer, $product5->id);
        $this->assertTrue($removed['success']);
        $this->assertEquals(10.0, $removed['black_butcher_total_weight']);
        $this->assertArrayNotHasKey($product5->id, $removed['black_butcher_items']);
        $this->assertEquals(10.0, $removed['black_butcher_items'][$product1->id]['total_weight']);
    }

    public function test_products_sold_by_the_kilogram_count_quantity_as_weight(): void
    {
        // Black Butcher meat sold by the kg stores unit="kg" with no weight
        // column and no number in the name (e.g. "Normal Beef"). One cart unit
        // is one kilogram, so quantity 12 must yield 12kg — not 0kg.
        $cartService = app(CartService::class);
        $beef5kg = Product::where('slug', 'premium-beef-5kg')->firstOrFail();

        $normalBeef = Product::create([
            'vendor_id' => $beef5kg->vendor_id,
            'category_id' => $beef5kg->category_id,
            'sku' => 'BB-NORMAL-BEEF-KG',
            'name' => 'Normal Beef',
            'slug' => 'normal-beef-kg',
            'description' => 'Beef sold per kilogram',
            'price' => 5000,
            'unit' => 'kg',
            'weight' => null,
            'stock_quantity' => 100,
            'is_active' => true,
            'is_approved' => true,
        ]);

        $cartService->add($this->buyer, $normalBeef->id, 12);

        $this->assertEquals(12.0, $cartService->getBlackButcherTotalWeight($this->buyer));
    }

    public function test_mixed_10kg_and_5kg_products_sum_to_total_weight(): void
    {
        // 10 units of 10kg beef (100kg) + 10 units of 5kg beef (50kg) = 150kg => free delivery everywhere.
        $cartService = app(CartService::class);
        $beef5kg = Product::where('slug', 'premium-beef-5kg')->firstOrFail();

        $beef10kg = Product::create([
            'vendor_id' => $beef5kg->vendor_id,
            'category_id' => $beef5kg->category_id,
            'sku' => 'BB-BEEF-10KG-TEST',
            'name' => 'Premium Beef 10kg',
            'slug' => 'premium-beef-10kg-test',
            'description' => 'Black Butcher beef, 10kg unit',
            'price' => 160000,
            'stock_quantity' => 100,
            'is_active' => true,
            'is_approved' => true,
            'weight' => 10.0,
        ]);

        $cartService->add($this->buyer, $beef10kg->id, 10);
        $cartService->add($this->buyer, $beef5kg->id, 10);

        $weight = $cartService->getBlackButcherTotalWeight($this->buyer);
        $this->assertEquals(150.0, $weight);

        $deliveryService = app(\App\Services\Marketplace\MarketplaceDeliveryService::class);
        foreach (['island', 'mainland'] as $location) {
            $fees = $deliveryService->calculateBlackButcherDeliveryFee($location, $weight);
            $this->assertEquals(0, $fees['delivery_fee'], $location);
            $this->assertTrue($fees['is_free'], $location);
        }
    }

    public function test_cart_service_ignores_non_black_butcher_products(): void
    {
        // Create a different vendor
        $otherVendorUser = User::factory()->create();
        $otherVendor = Vendor::create([
            'user_id' => $otherVendorUser->id,
            'name' => 'Other Vendor',
            'slug' => 'other-vendor',
            'business_name' => 'Other Vendor Ltd',
            'status' => 'approved',
            'email' => 'other@test.com',
            'phone' => '08012345679',
            'address' => '456 Test St, Lagos',
        ]);
        
        $category = Category::where('slug', 'meat')->first();
        
        $otherProduct = Product::create([
            'vendor_id' => $otherVendor->id,
            'category_id' => $category->id,
            'sku' => 'OTHER-PROD-2KG',
            'name' => 'Other Product',
            'slug' => 'other-product',
            'description' => 'Other product',
            'price' => 1000,
            'stock_quantity' => 100,
            'is_active' => true,
            'is_approved' => true,
            'weight' => 2.0,
        ]);
        
        $cartService = app(CartService::class);
        
        // Add non-Black Butcher product
        $cartService->add($this->buyer, $otherProduct->id, 10);
        
        $this->assertFalse($cartService->hasBlackButcherProducts($this->buyer));
        $this->assertEquals(0, $cartService->getBlackButcherTotalWeight($this->buyer));
        
        // Now add Black Butcher product
        $bbProduct = Product::where('slug', 'premium-beef-1kg')->first();
        $cartService->add($this->buyer, $bbProduct->id, 5);
        
        $this->assertTrue($cartService->hasBlackButcherProducts($this->buyer));
        $this->assertEquals(5.0, $cartService->getBlackButcherTotalWeight($this->buyer));
    }

    public function test_end_to_end_checkout_with_black_butcher(): void
    {
        // Add Black Butcher products to cart
        $bbProduct = Product::where('slug', 'premium-beef-5kg')->first(); // 5kg each
        
        $response = $this->actingAs($this->buyer)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ])
            ->post(route('marketplace.cart.add'), [
                'product_id' => $bbProduct->id,
                'quantity' => 30, // 30 × 5kg = 150kg = free delivery threshold for island
            ]);
        
        // Debug: dump response if it fails
        if ($response->getStatusCode() !== 200) {
            dump('Status:', $response->getStatusCode());
            dump('Content:', $response->getContent());
            dump('Route:', route('marketplace.cart.add'));
        }
        $response->assertJson(['success' => true]);
        
        // Checkout with island delivery - should be FREE at 150kg
        $response = $this->actingAs($this->buyer)
            ->post(route('marketplace.checkout.estimate'), [
                'state' => 'Lagos',
                'delivery_type' => 'home_delivery',
                'black_butcher_delivery_location' => 'island',
                'black_butcher_total_weight' => 150,
            ]);
        
        $response->assertJson([
            'black_butcher_delivery_fee' => 0,
            'black_butcher_delivery_location' => 'island',
        ]);
        
        // Check that total delivery includes both regular and black butcher (0 in this case)
        $this->assertEquals(0, $response->json('black_butcher_delivery_fee'));
        
        // The backend cart weight (150kg) is the source of truth: a posted
        // black_butcher_total_weight of 140 cannot downgrade it, so the
        // mainland fee stays free through this estimate call.
        $response = $this->actingAs($this->buyer)
            ->post(route('marketplace.checkout.estimate'), [
                'state' => 'Lagos',
                'delivery_type' => 'home_delivery',
                'black_butcher_delivery_location' => 'mainland',
                'black_butcher_total_weight' => 140,
            ]);

        $this->assertEquals(0, $response->json('black_butcher_delivery_fee'));
    }

    public function test_order_persists_black_butcher_delivery_fields(): void
    {
        // Add Black Butcher products to cart
        $bbProduct = Product::where('slug', 'premium-beef-5kg')->first();
        
        $this->actingAs($this->buyer)
            ->post(route('marketplace.cart.add'), [
                'product_id' => $bbProduct->id,
                'quantity' => 30, // 30 × 5kg = 150kg = free delivery threshold for mainland
            ]);
        
        // Place order with mainland delivery (150kg = free delivery)
        $response = $this->actingAs($this->buyer)
            ->post(route('marketplace.checkout.store'), [
                'payment_method' => 'cash',
                'delivery_type' => 'home_delivery',
                'delivery_state' => 'Lagos',
                'delivery_address' => '123 Test Street',
                'delivery_city' => 'Lagos',
                'black_butcher_delivery_location' => 'mainland',
                'black_butcher_total_weight' => 150,
            ]);
        
        $response->assertRedirect();
        
        // Check order was created with Black Butcher fields
        $order = \App\Models\Marketplace\Order::latest()->first();
        
        $this->assertNotNull($order);
        $this->assertEquals('mainland', $order->black_butcher_delivery_location);
        $this->assertEquals(150.0, $order->black_butcher_total_weight);
        $this->assertEquals(0, $order->black_butcher_delivery_fee); // Free at 150kg mainland
    }
}