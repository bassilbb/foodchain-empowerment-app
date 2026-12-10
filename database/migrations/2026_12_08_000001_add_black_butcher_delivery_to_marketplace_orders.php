<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->string('black_butcher_delivery_location')->nullable()->after('delivery_lga');
            $table->decimal('black_butcher_total_weight', 10, 2)->default(0)->after('black_butcher_delivery_location');
            $table->decimal('black_butcher_delivery_fee', 14, 2)->default(0)->after('black_butcher_total_weight');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->dropColumn([
                'black_butcher_delivery_location',
                'black_butcher_total_weight',
                'black_butcher_delivery_fee',
            ]);
        });
    }
};