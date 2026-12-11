<?php

namespace Database\Seeders;

use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Attaches the real Black Butcher product photos to the seeded catalogue.
 *
 * The catalogue seeder creates products id and placeholder SVGs; the real
 * photos live in storage/app/public/marketplace/products/{legacy-id}/ and are
 * tracked in git. Product ids differ between environments, so the images are
 * matched to products by name (with the slug as a fallback) via the manifest
 * in database/seeders/data/black-butcher-images.json.
 *
 * Safe to run repeatedly: it only removes generated placeholders, never a
 * real image, and it keeps an existing primary image if one is already set.
 */
class BlackButcherImageSeeder extends Seeder
{
    private const MANIFEST = 'database/seeders/data/black-butcher-images.json';

    private const VENDOR_SLUG = 'black-butcher';

    public function run(): void
    {
        $manifest = $this->manifest();

        if ($manifest === []) {
            $this->command?->error('Black Butcher image manifest is missing or empty: '.self::MANIFEST);

            return;
        }

        $vendor = Vendor::where('slug', self::VENDOR_SLUG)->first();

        if (! $vendor) {
            $this->command?->error('Black Butcher vendor not found; run BlackButcherSeeder first.');

            return;
        }

        $synced = 0;
        $missingProducts = [];
        $missingFiles = [];

        DB::transaction(function () use ($manifest, $vendor, &$synced, &$missingProducts, &$missingFiles): void {
            foreach ($manifest as $name => $entry) {
                $product = $this->findProduct($vendor, (string) $name, $entry['slug'] ?? null);

                if (! $product) {
                    $missingProducts[] = $name;

                    continue;
                }

                $images = collect($entry['images'] ?? [])
                    ->filter(function (array $image) use (&$missingFiles): bool {
                        $path = $image['path'] ?? null;

                        if (! is_string($path) || $path === '' || ! File::exists(storage_path('app/public/'.$path))) {
                            $missingFiles[] = $path ?? '(empty path)';

                            return false;
                        }

                        return true;
                    })
                    ->values();

                if ($images->isEmpty()) {
                    continue;
                }

                // The catalogue seeder's generated SVG is only a fallback: drop
                // it once we know a real photo for this product exists.
                $product->images()->where('is_placeholder', true)->delete();

                foreach ($images as $index => $image) {
                    $record = $product->images()->firstOrCreate(
                        ['image_path' => $image['path']],
                        [
                            'is_primary' => false,
                            'is_placeholder' => false,
                            'sort_order' => (int) ($image['sort_order'] ?? $index + 1),
                        ]
                    );

                    $record->fill([
                        'is_placeholder' => false,
                        'sort_order' => (int) ($image['sort_order'] ?? $index + 1),
                    ]);

                    if ($record->isDirty()) {
                        $record->save();
                    }

                    $synced++;
                }

                // Promote the manifest's primary image only when the product
                // has no primary real image yet (never demote an admin choice).
                $hasPrimary = $product->images()
                    ->where('is_placeholder', false)
                    ->where('is_primary', true)
                    ->exists();

                if (! $hasPrimary) {
                    $preferred = $images->firstWhere('is_primary', true) ?? $images->first();

                    $product->images()
                        ->where('image_path', $preferred['path'])
                        ->update(['is_primary' => true]);
                }
            }
        });

        $this->command?->info("Black Butcher images synced: {$synced} image(s) across ".count($manifest).' products.');

        if ($missingProducts !== []) {
            $this->command?->warn('No matching product for: '.implode(', ', $missingProducts));
        }

        if ($missingFiles !== []) {
            $this->command?->warn('Image files not found on disk: '.implode(', ', array_unique($missingFiles)));
        }
    }

    private function findProduct(Vendor $vendor, string $name, ?string $slug): ?Product
    {
        $product = Product::where('vendor_id', $vendor->id)->where('name', $name)->first();

        if ($product) {
            return $product;
        }

        if (is_string($slug) && $slug !== '') {
            return Product::where('vendor_id', $vendor->id)->where('slug', $slug)->first();
        }

        return null;
    }

    /**
     * @return array<string, array{slug?: string, images?: array<int, array{path: string, is_primary?: bool, sort_order?: int}>}>
     */
    private function manifest(): array
    {
        $path = base_path(self::MANIFEST);

        if (! File::exists($path)) {
            return [];
        }

        $data = json_decode((string) File::get($path), true);

        return is_array($data) ? $data : [];
    }
}
