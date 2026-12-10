<?php

use App\Models\Marketplace\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Flat naira discount applied to the bigger packs. */
    private const PACK_DISCOUNTS = [5 => 1000, 10 => 2000];

    /**
     * Price the 5kg and 10kg packs as per-kg total less a bulk discount
     * (₦1,000 off 5kg, ₦2,000 off 10kg), e.g. Normal Beef at ₦11,000/kg:
     * 5kg = ₦54,000 and 10kg = ₦108,000. The discount is stored as the
     * `discount_price` so the storefront can show the saving.
     */
    public function up(): void
    {
        $vendorId = DB::table('marketplace_vendors')->where('slug', 'black-butcher')->value('id');

        if (! $vendorId) {
            return;
        }

        $products = Product::where('vendor_id', $vendorId)->get();

        foreach ($products as $variant) {
            if (! preg_match('/\s(5|10)kg$/i', (string) $variant->name, $match)) {
                continue;
            }

            $weight = (int) $match[1];
            $baseName = preg_replace('/\s(?:5|10)kg$/i', '', (string) $variant->name);
            $oneKg = Product::where('vendor_id', $vendorId)
                ->where('name', $baseName.' 1kg')
                ->first();

            if (! $oneKg) {
                continue;
            }

            $perKg = (float) $oneKg->price;
            $fullPrice = $perKg * $weight;
            $discount = self::PACK_DISCOUNTS[$weight] ?? 0;
            $sellingPrice = $fullPrice - $discount;

            $variant->forceFill([
                'price' => $fullPrice,
                'discount_price' => $sellingPrice,
                'member_price' => null,
            ])->save();

            // State pricing mirrors the discounted pack price.
            $stateRows = DB::table('product_state_prices')
                ->where('product_id', $oneKg->id)
                ->pluck('is_active', 'state_id');

            DB::table('product_state_prices')
                ->where('product_id', $variant->id)
                ->update(['price' => $sellingPrice, 'updated_at' => now()]);

            // Add any state rows the variant is missing, matching the 1kg pack.
            $existing = DB::table('product_state_prices')
                ->where('product_id', $variant->id)
                ->pluck('state_id')
                ->all();

            $rows = [];
            foreach ($stateRows as $stateId => $isActive) {
                if (in_array($stateId, $existing, true)) {
                    continue;
                }

                $rows[] = [
                    'product_id' => $variant->id,
                    'state_id' => $stateId,
                    'price' => $sellingPrice,
                    'is_active' => $isActive,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($rows, 150) as $chunk) {
                DB::table('product_state_prices')->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        // Data-only pricing correction; deliberately left irreversible.
    }
};
