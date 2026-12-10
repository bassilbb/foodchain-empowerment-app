<?php

use App\Models\Marketplace\Product;
use App\Models\Marketplace\ProductImage;
use App\Models\Marketplace\ProductStatePrice;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Every Black Butcher cut is stocked in these pack sizes. */
    private const WEIGHT_VARIANTS = [1, 5, 10];

    /**
     * The 16 Black Butcher cuts were seeded once each, priced per kilogram.
     * Convert each legacy single product into a 1kg variant (keeping its id,
     * image and state prices) and add 5kg and 10kg variants that keep the
     * same per-kilogram price as the original product.
     */
    public function up(): void
    {
        $vendorId = DB::table('marketplace_vendors')->where('slug', 'black-butcher')->value('id');

        if (! $vendorId) {
            return;
        }

        // Legacy products are the ones whose name does not already finish
        // with a pack weight, e.g. "Normal Beef" (not "Normal Beef 1kg").
        $legacyProducts = Product::withTrashed()
            ->where('vendor_id', $vendorId)
            ->whereRaw("LOWER(name) NOT LIKE '%kg'")
            ->get();

        foreach ($legacyProducts as $legacy) {
            $perKg = (float) $legacy->price;
            $baseName = trim((string) $legacy->name);
            $baseSlug = (string) ($legacy->slug ?: \Illuminate\Support\Str::slug($baseName));

            // 1. Rename the existing row into the 1kg variant.
            $legacy->forceFill([
                'name' => $baseName.' 1kg',
                'slug' => $this->uniqueSlug($baseSlug.'-1kg', (int) $vendorId),
                'sku' => $this->uniqueSku($this->variantSku($baseSlug, 1)),
                'weight' => 1,
                'weight_unit' => 'kg',
            ])->save();

            $images = ProductImage::where('product_id', $legacy->id)->get();
            $statePrices = ProductStatePrice::where('product_id', $legacy->id)->get();

            // 2. Create the 5kg and 10kg variants.
            foreach (self::WEIGHT_VARIANTS as $weight) {
                if ($weight === 1) {
                    continue;
                }

                // Skip if this variant already exists (idempotent re-runs).
                if (Product::withTrashed()
                    ->where('vendor_id', $vendorId)
                    ->where('name', $baseName.' '.$weight.'kg')
                    ->exists()) {
                    continue;
                }

                $variant = $legacy->replicate();
                $variant->name = $baseName.' '.$weight.'kg';
                $variant->slug = $this->uniqueSlug($baseSlug.'-'.$weight.'kg', (int) $vendorId);
                $variant->sku = $this->uniqueSku($this->variantSku($baseSlug, $weight));
                $variant->weight = $weight;
                $variant->weight_unit = 'kg';
                // Every pack size keeps the original per-kilogram price.
                $variant->price = $perKg;
                $variant->discount_price = null;
                $variant->member_price = null;
                $variant->sold_count = 0;
                $variant->views_count = 0;
                $variant->deleted_at = null;
                $variant->save();

                // Copy the catalogue imagery onto the new pack size.
                foreach ($images as $image) {
                    ProductImage::create([
                        'product_id' => $variant->id,
                        'image_path' => $image->image_path,
                        'is_primary' => $image->is_primary,
                        'is_placeholder' => $image->is_placeholder,
                        'sort_order' => $image->sort_order,
                    ]);
                }

                // Copy the flat state pricing at the same per-kilogram price.
                $rows = $statePrices->map(fn ($row) => [
                    'product_id' => $variant->id,
                    'state_id' => $row->state_id,
                    'price' => (float) $row->price,
                    'is_active' => $row->is_active,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();

                foreach (array_chunk($rows, 150) as $chunk) {
                    ProductStatePrice::upsert($chunk, ['product_id', 'state_id'], ['price', 'is_active', 'updated_at']);
                }
            }
        }
    }

    public function down(): void
    {
        // Data-only expansion; deliberately left irreversible.
    }

    private function variantSku(string $baseSlug, int $weight): string
    {
        return 'BB-'.strtoupper(preg_replace('/[^a-z0-9]+/i', '-', $baseSlug)).'-'.$weight.'KG';
    }

    private function uniqueSku(string $sku): string
    {
        $candidate = $sku;
        $suffix = 0;

        while (Product::withTrashed()->where('sku', $candidate)->exists()) {
            $candidate = $sku.'-'.(++$suffix);
        }

        return $candidate;
    }

    private function uniqueSlug(string $slug, int $vendorId): string
    {
        $candidate = $slug;
        $suffix = 1;

        while (Product::withTrashed()
            ->where('slug', $candidate)
            ->where('vendor_id', '!=', $vendorId)
            ->exists()) {
            $candidate = $slug.'-'.(++$suffix);
        }

        return $candidate;
    }
};
