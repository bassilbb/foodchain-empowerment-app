<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Black Butcher meat is sold by the kilogram but was seeded with a null
     * weight, so the cart total weight came out as 0kg. Persist the unit
     * weight (1 unit = 1kg) on the existing records.
     */
    public function up(): void
    {
        $vendorId = DB::table('marketplace_vendors')->where('slug', 'black-butcher')->value('id');

        if (! $vendorId) {
            return;
        }

        DB::table('marketplace_products')
            ->where('vendor_id', $vendorId)
            ->where(function ($query) {
                $query->whereNull('weight')->orWhere('weight', '<=', 0);
            })
            ->whereRaw('LOWER(unit) IN (?, ?, ?)', ['kg', 'kilogram', 'kilograms'])
            ->update([
                'weight' => 1,
                'weight_unit' => 'kg',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Data-only backfill; deliberately left irreversible.
    }
};
