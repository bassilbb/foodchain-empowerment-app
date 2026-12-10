<?php

namespace Tests\Feature\Marketplace;

use App\Models\Marketplace\Category;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the Black Butcher pack-size visibility fix.
 *
 * Regression: the 1kg packs were created before the 5kg/10kg packs. The
 * storefront used to sort newest-first with 24 products per page, so page 1
 * only showed 5kg/10kg and every 1kg pack was pushed onto page 2. Visitors
 * (and the vendor dashboard) concluded the 1kg packs had never been created.
 */
class VendorPackVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private User $vendorUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendorUser = User::factory()->create([
            'is_active' => true,
            'membership_expires_at' => now()->addYear(),
        ]);

        $this->vendor = Vendor::create([
            'user_id' => $this->vendorUser->id,
            'name' => 'Black Butcher',
            'slug' => 'black-butcher',
            'business_name' => 'Black Butcher',
            'status' => 'approved',
            'email' => 'blackbutcher@test.com',
            'phone' => '08012345678',
            'address' => 'Oko Oba Abattoir, Lagos',
            'description' => 'Premium meat supplier',
        ]);

        $category = Category::create([
            'name' => 'Fresh Meat',
            'slug' => 'fresh-meat',
            'is_active' => true,
        ]);

        // 16 cuts x 3 pack sizes. The 1kg packs are deliberately older than
        // the 5kg/10kg packs, mirroring the real data that triggered the bug.
        foreach (range(1, 16) as $i) {
            $cut = 'Cut '.str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            foreach ([1 => now()->subDays(2), 5 => now()->subDay(), 10 => now()->subDay()] as $weight => $createdAt) {
                $product = Product::create([
                    'vendor_id' => $this->vendor->id,
                    'category_id' => $category->id,
                    'name' => $cut.' '.$weight.'kg',
                    'slug' => 'cut-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'-'.$weight.'kg',
                    'sku' => 'BB-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'-'.$weight.'KG',
                    'unit' => 'kg',
                    'weight' => $weight,
                    'weight_unit' => 'kg',
                    'price' => 10000 * $weight,
                    'stock_quantity' => 100,
                    'is_active' => true,
                    'approval_status' => 'approved',
                    'approved_at' => now(),
                ]);

                DB::table('marketplace_products')
                    ->where('id', $product->id)
                    ->update(['created_at' => $createdAt]);
            }
        }
    }

    public function test_storefront_page_one_shows_all_pack_sizes(): void
    {
        $response = $this->get(route('marketplace.vendor', $this->vendor->slug));

        $response->assertOk();

        // Every pack size of the first cut must be on the first page.
        $response->assertSee('Cut 01 1kg');
        $response->assertSee('Cut 01 5kg');
        $response->assertSee('Cut 01 10kg');

        // The eighth cut still fits on page one (24 products = 8 cuts).
        $response->assertSee('Cut 08 1kg');
        $response->assertSee('Cut 08 5kg');
        $response->assertSee('Cut 08 10kg');

        // And the remaining cuts continue on page two with their 1kg packs.
        $this->get(route('marketplace.vendor', $this->vendor->slug).'?page=2')
            ->assertOk()
            ->assertSee('Cut 09 1kg')
            ->assertSee('Cut 16 1kg');
    }

    public function test_vendor_dashboard_page_one_shows_all_pack_sizes(): void
    {
        $response = $this->actingAs($this->vendorUser)
            ->get(route('vendor.products.index'));

        $response->assertOk();

        $response->assertSee('Cut 01 1kg');
        $response->assertSee('Cut 01 5kg');
        $response->assertSee('Cut 01 10kg');
    }
}
