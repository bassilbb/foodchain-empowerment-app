<?php

namespace Tests\Feature\Marketplace;

use App\Models\Marketplace\Category;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\ProductPriceHistory;
use App\Models\Marketplace\ProductStatePrice;
use App\Models\Marketplace\Vendor;
use App\Models\NigerianState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateFumiPricesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_changes_without_writing(): void
    {
        [$vendor, $category] = $this->fumiVendor();
        $this->seedStates();

        $product = $this->product($vendor, $category, 'Ami Chicken 12 x 144', 1000.00);

        $snapshot = $this->snapshot([
            ['product_name' => 'Ami Chicken 12 x 144', 'excel_sku' => 'AMI CHICKEN BY 144', 'price' => 26000],
        ]);

        $this->artisan('marketplace:update-fumi-prices', ['--file' => $snapshot])
            ->expectsOutputToContain('MODE: DRY-RUN')
            ->assertExitCode(0);

        $product->refresh();
        $this->assertSame('1000.00', (string) $product->price);
        $this->assertSame('900.00', (string) $product->member_price);
        $this->assertSame(0, ProductStatePrice::where('product_id', $product->id)->count());
        $this->assertSame(0, ProductPriceHistory::count());
    }

    public function test_apply_updates_price_member_state_prices_and_history(): void
    {
        [$vendor, $category] = $this->fumiVendor();
        $this->seedStates();

        $product = $this->product($vendor, $category, 'Golden Terra Soya Oil 25L', 22000.00);

        $snapshot = $this->snapshot([
            ['product_name' => 'Golden Terra Soya Oil 25L', 'excel_sku' => 'TERRA SOYA OIL 25 LTRS', 'price' => 64500],
        ]);

        $this->artisan('marketplace:update-fumi-prices', ['--file' => $snapshot, '--apply' => true])
            ->expectsOutputToContain('MODE: APPLY')
            ->assertExitCode(0);

        $product->refresh();
        $this->assertSame('64500.00', (string) $product->price);
        $this->assertSame('58050.00', (string) $product->member_price);

        $lagos = NigerianState::where('name', 'Lagos')->firstOrFail();
        $abuja = NigerianState::where('name', 'FCT Abuja')->firstOrFail();

        $this->assertSame('61920.00', (string) ProductStatePrice::where('product_id', $product->id)->where('state_id', $lagos->id)->value('price'));
        $this->assertSame('65790.00', (string) ProductStatePrice::where('product_id', $product->id)->where('state_id', $abuja->id)->value('price'));
        $this->assertSame(2, ProductStatePrice::where('product_id', $product->id)->count());

        $history = ProductPriceHistory::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(ProductPriceHistory::SOURCE_BULK_IMPORT, $history->source);
        $this->assertSame(ProductPriceHistory::STATUS_APPLIED, $history->status);
        $this->assertSame('22000.00', (string) $history->old_price);
        $this->assertSame('64500.00', (string) $history->new_price);
        $this->assertStringContainsString('Fumi Store Dec-2026', (string) $history->note);
    }

    public function test_unmatched_products_are_left_unchanged_and_duplicates_are_updated(): void
    {
        [$vendor, $category] = $this->fumiVendor();
        $this->seedStates();

        $a = $this->product($vendor, $category, 'Terra Chicken 4g x 15pcs x50packs', 1000.00);
        $b = $this->product($vendor, $category, 'Terra Chicken 4g x 15pcs x50packs', 1000.00);
        $unmatched = $this->product($vendor, $category, 'Addme Chicken 16g x 40', 1000.00);

        $snapshot = $this->snapshot([
            ['product_name' => 'Terra Chicken 4g x 15pcs x50packs', 'excel_sku' => 'TERRA CHICKEN 50 X 20 (SAVER PACK)', 'price' => 14700],
        ]);

        $this->artisan('marketplace:update-fumi-prices', ['--file' => $snapshot, '--apply' => true])
            ->assertExitCode(0);

        $a->refresh();
        $b->refresh();
        $unmatched->refresh();

        $this->assertSame('14700.00', (string) $a->price);
        $this->assertSame('14700.00', (string) $b->price);
        $this->assertSame('1000.00', (string) $unmatched->price);
        $this->assertSame(0, ProductPriceHistory::where('product_id', $unmatched->id)->count());
        $this->assertSame(2, ProductPriceHistory::where('vendor_id', $vendor->id)->count());
    }

    public function test_it_targets_existing_vendor_by_slug_when_email_is_null(): void
    {
        $this->seedStates();

        $user = User::factory()->create(['is_active' => true]);
        $vendor = Vendor::create([
            'user_id' => $user->id,
            'name' => 'Fumi Store',
            'slug' => 'fumi-store',
            'business_name' => 'Fumi Store',
            'status' => 'approved',
            'email' => null,
            'commission_rate' => 10,
        ]);
        $category = Category::create(['name' => 'Groceries', 'slug' => 'groceries', 'is_active' => true]);

        $product = $this->product($vendor, $category, 'Ami Chicken 12 x 144', 1000.00);

        $snapshot = $this->snapshot([
            ['product_name' => 'Ami Chicken 12 x 144', 'excel_sku' => 'AMI CHICKEN BY 144', 'price' => 26000],
        ]);

        $this->artisan('marketplace:update-fumi-prices', ['--file' => $snapshot, '--apply' => true])
            ->expectsOutputToContain('slug: fumi-store')
            ->assertExitCode(0);

        $product->refresh();
        $vendor->refresh();

        $this->assertSame('26000.00', (string) $product->price);
        $this->assertSame('23400.00', (string) $product->member_price);
        $this->assertNull($vendor->email);
        $this->assertSame(1, Vendor::where('slug', 'fumi-store')->count());
    }

    public function test_it_does_not_touch_other_vendors_products(): void
    {
        [$fumi, $category] = $this->fumiVendor();
        $this->seedStates();

        $otherUser = User::factory()->create(['is_active' => true]);
        $otherVendor = Vendor::create([
            'user_id' => $otherUser->id,
            'name' => 'Other Vendor',
            'slug' => 'other-vendor',
            'business_name' => 'Other Vendor',
            'status' => 'approved',
            'email' => 'other@example.com',
            'commission_rate' => 10,
        ]);

        $fumiProduct = $this->product($fumi, $category, 'Ami Chicken 12 x 144', 1000.00);
        $otherProduct = $this->product($otherVendor, $category, 'Ami Chicken 12 x 144', 5000.00);

        $snapshot = $this->snapshot([
            ['product_name' => 'Ami Chicken 12 x 144', 'excel_sku' => 'AMI CHICKEN BY 144', 'price' => 26000],
        ]);

        $this->artisan('marketplace:update-fumi-prices', ['--file' => $snapshot, '--apply' => true])
            ->assertExitCode(0);

        $fumiProduct->refresh();
        $otherProduct->refresh();

        $this->assertSame('26000.00', (string) $fumiProduct->price);
        $this->assertSame('5000.00', (string) $otherProduct->price);
        $this->assertSame('4500.00', (string) $otherProduct->member_price);
        $this->assertSame(0, ProductPriceHistory::where('product_id', $otherProduct->id)->count());
        $this->assertSame(2, ProductStatePrice::where('product_id', $fumiProduct->id)->count());
        $this->assertSame(0, ProductStatePrice::where('product_id', $otherProduct->id)->count());
    }

    /**
     * @return array{0: Vendor, 1: Category}
     */
    private function fumiVendor(): array
    {
        $user = User::factory()->create(['is_active' => true]);

        $vendor = Vendor::create([
            'user_id' => $user->id,
            'name' => 'Fumi Store',
            'slug' => 'fumi-store',
            'business_name' => 'Fumi Store',
            'status' => 'approved',
            'email' => null,
            'commission_rate' => 10,
        ]);

        $category = Category::create([
            'name' => 'Groceries',
            'slug' => 'groceries',
            'is_active' => true,
        ]);

        return [$vendor, $category];
    }

    private function seedStates(): void
    {
        NigerianState::create(['name' => 'FCT Abuja', 'code' => 'FC', 'region' => 'North-Central', 'sort_order' => 1, 'is_active' => true]);
        NigerianState::create(['name' => 'Lagos', 'code' => 'LA', 'region' => 'South-West', 'sort_order' => 2, 'is_active' => true]);
    }

    private function product(Vendor $vendor, Category $category, string $name, float $price): Product
    {
        return Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => $name,
            'slug' => str($name)->slug()->value().'-'.uniqid(),
            'sku' => 'FUMI-TEST-'.strtoupper(substr(md5($name.uniqid()), 0, 8)),
            'price' => $price,
            'member_price' => round($price * 0.9, 2),
            'stock_quantity' => 10,
            'is_active' => true,
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function snapshot(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fumi-price-').'.json';
        file_put_contents($path, json_encode([
            'vendor_email' => 'fumistore@foodchain.ng',
            'source' => 'test',
            'generated' => '2026-12-11',
            'entries' => $entries,
        ], JSON_PRETTY_PRINT));

        return $path;
    }
}
