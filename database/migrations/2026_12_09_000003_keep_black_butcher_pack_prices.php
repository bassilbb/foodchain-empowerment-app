<?php

use App\Models\Marketplace\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Keep the original per-kilogram price on every Black Butcher pack.
     *
     * The 1kg price is the price the product had before the pack sizes were
     * added, so the 5kg and 10kg packs must reuse it instead of multiplying
     * it by their weight.
     */
    public function up(): void
    {
        $vendorId = DB::table('marketplace_vendors')->where('slug', 'black-butcher')->value('id');

        if (! $vendorId) {
            return;
        }

        $products = Product::where('vendor_id', $vendorId)->get();

        foreach ($products as $variant) {
            if (! preg_match('/\s(?:5|10)kg$/i', (string) $variant->name, $match)) {
                continue;
            }

            $baseName = preg_replace('/\s(?:5|10)kg$/i', '', (string) $variant->name);
            $oneKg = Product::where('vendor_id', $vendorId)
                ->where('name', $baseName.' 1kg')
                ->first();

            if (! $oneKg) {
                continue;
            }

            $target = (float) $oneKg->price;

            $variant->forceFill([
                'price' => $target,
                'discount_price' => null,
                'member_price' => null,
            ])->save();

            // Mirror the 1kg pack's flat state pricing onto this pack size.
            $stateRows = DB::table('product_state_prices')
                ->where('product_id', $oneKg->id)
                ->get();

            foreach ($stateRows as $row) {
                DB::table('product_state_prices')->updateOrInsert(
                    ['product_id' => $variant->id, 'state_id' => $row->state_id],
                    [
                        'price' => $target,
                        'is_active' => $row->is_active,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        // Data-only pricing correction; deliberately left irreversible.
    }
};
