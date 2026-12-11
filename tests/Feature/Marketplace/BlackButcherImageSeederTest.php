<?php

namespace Tests\Feature\Marketplace;

use App\Models\Marketplace\Category;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use Database\Seeders\BlackButcherImageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards the Black Butcher image provisioning used by the production deploy.
 *
 * The manifest maps the local product names to the real photos that are
 * tracked in git. Product ids differ between environments, so the seeder must
 * match by name (slug fallback), replace the generated placeholder and never
 * delete a real photo.
 */
class BlackButcherImageSeederTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['is_active' => true]);

        $this->vendor = Vendor::create([
            'user_id' => $user->id,
            'name' => 'Black Butcher',
            'slug' => 'black-butcher',
            'business_name' => 'Black Butcher',
            'status' => 'approved',
            'email' => 'Sayoade114@gmail.com',
            'phone' => '+234 707 414 7180',
            'address' => 'Oko Oba Abattoir, Lagos',
        ]);

        $this->category = Category::create([
            'name' => 'Fresh Meat',
            'slug' => 'fresh-meat',
            'is_active' => true,
        ]);
    }

    public function test_manifest_points_at_real_tracked_images(): void
    {
        $manifest = $this->manifest();

        $this->assertCount(48, $manifest, 'Expected 48 Black Butcher products in the image manifest.');

        foreach ($manifest as $name => $entry) {
            $this->assertNotEmpty($entry['images'] ?? [], "{$name} has no images in the manifest.");

            foreach ($entry['images'] as $image) {
                $this->assertStringStartsWith('marketplace/products/', $image['path']);
                $this->assertFileExists(
                    storage_path('app/public/'.$image['path']),
                    "Tracked image missing for {$name}: {$image['path']}"
                );
            }
        }
    }

    public function test_it_attaches_real_images_and_removes_the_placeholder(): void
    {
        [$name, $entry] = $this->firstManifestEntry();
        $product = $this->product($name, $entry['slug']);

        $product->images()->create([
            'image_path' => 'images/products/black-butcher-placeholder.svg',
            'is_primary' => true,
            'is_placeholder' => true,
            'sort_order' => 1,
        ]);

        $this->seed(BlackButcherImageSeeder::class);

        $images = $product->images()->get();

        $this->assertCount(count($entry['images']), $images);
        $this->assertFalse($images->contains('is_placeholder', true), 'Generated placeholder was not removed.');
        $this->assertSame(1, $images->where('is_primary', true)->count(), 'Expected exactly one primary image.');
        $this->assertSame(
            $entry['images'][0]['path'],
            $images->firstWhere('is_primary', true)->image_path,
            'The manifest primary image should be promoted.'
        );

        $product->refresh();
        $this->assertStringContainsString('marketplace/products/', (string) $product->image);
    }

    public function test_it_is_idempotent_and_keeps_an_admin_chosen_primary(): void
    {
        [$name, $entry] = $this->firstManifestEntry();
        $product = $this->product($name, $entry['slug']);

        $this->seed(BlackButcherImageSeeder::class);
        $this->seed(BlackButcherImageSeeder::class);

        $images = $product->images()->get();

        $this->assertCount(count($entry['images']), $images, 'Re-running should not duplicate images.');
        $this->assertSame(1, $images->where('is_primary', true)->count());

        // An administrator promoting another real image must survive a re-run.
        $second = $images->firstWhere('is_primary', false);

        if ($second) {
            $images->each(fn ($image) => $image->update(['is_primary' => $image->is($second)]));

            $this->seed(BlackButcherImageSeeder::class);

            $this->assertSame(
                $second->image_path,
                $product->images()->where('is_primary', true)->value('image_path')
            );
        }
    }

    /**
     * @return array{0: string, 1: array{slug?: string, images: array<int, array{path: string}>}}
     */
    private function firstManifestEntry(): array
    {
        $manifest = $this->manifest();

        $name = array_key_first($manifest);

        return [(string) $name, $manifest[$name]];
    }

    /**
     * @return array<string, array{slug?: string, images: array<int, array{path: string, is_primary?: bool, sort_order?: int}>}>
     */
    private function manifest(): array
    {
        $path = base_path('database/seeders/data/black-butcher-images.json');

        $this->assertFileExists($path);

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($data);

        return $data;
    }

    private function product(string $name, ?string $slug): Product
    {
        return Product::create([
            'vendor_id' => $this->vendor->id,
            'category_id' => $this->category->id,
            'name' => $name,
            'slug' => $slug ?: str($name)->slug()->value(),
            'sku' => 'BB-TEST-'.str($name)->slug()->upper()->value(),
            'unit' => 'kg',
            'weight' => 1,
            'weight_unit' => 'kg',
            'price' => 10000,
            'stock_quantity' => 100,
            'is_active' => true,
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);
    }
}
