<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stallion_pickup_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('stallion_delivery_axes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('stallion_axis_neighborhoods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stallion_delivery_axis_id')->constrained('stallion_delivery_axes')->cascadeOnDelete();
            $table->string('name');
            $table->string('normalized_name');
            $table->timestamps();
            $table->unique(['stallion_delivery_axis_id', 'normalized_name'], 'stallion_axis_neighborhood_unique');
            $table->index('normalized_name');
        });

        Schema::create('stallion_delivery_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stallion_pickup_location_id')->constrained('stallion_pickup_locations')->cascadeOnDelete();
            $table->foreignId('stallion_delivery_axis_id')->constrained('stallion_delivery_axes')->cascadeOnDelete();
            $table->string('delivery_method', 20); // bike, shuttle, van
            $table->decimal('base_fee', 12, 2)->nullable(); // null = unavailable
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->unique(['stallion_pickup_location_id', 'stallion_delivery_axis_id', 'delivery_method'], 'stallion_rate_unique');
        });

        Schema::create('stallion_logistics_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::table('marketplace_vendors', function (Blueprint $table) {
            $table->foreignId('stallion_pickup_location_id')->nullable()->after('status')
                ->constrained('stallion_pickup_locations')->nullOnDelete();
            $table->boolean('stallion_enabled')->default(false)->after('stallion_pickup_location_id');
        });

        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->string('stallion_provider')->nullable()->after('black_butcher_delivery_fee');
            $table->foreignId('stallion_pickup_location_id')->nullable()->after('stallion_provider')
                ->constrained('stallion_pickup_locations')->nullOnDelete();
            $table->string('stallion_pickup_location_name')->nullable()->after('stallion_pickup_location_id');
            $table->foreignId('stallion_delivery_axis_id')->nullable()->after('stallion_pickup_location_name')
                ->constrained('stallion_delivery_axes')->nullOnDelete();
            $table->string('stallion_delivery_axis_name')->nullable()->after('stallion_delivery_axis_id');
            $table->string('stallion_delivery_method', 20)->nullable()->after('stallion_delivery_axis_name');
            $table->decimal('stallion_base_fee', 12, 2)->nullable()->after('stallion_delivery_method');
            $table->decimal('stallion_surcharge_percent', 5, 2)->nullable()->after('stallion_base_fee');
            $table->decimal('stallion_surcharge_amount', 12, 2)->nullable()->after('stallion_surcharge_percent');
            $table->decimal('stallion_total_fee', 12, 2)->nullable()->after('stallion_surcharge_amount');
            $table->json('stallion_meta')->nullable()->after('stallion_total_fee');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stallion_delivery_axis_id');
            $table->dropConstrainedForeignId('stallion_pickup_location_id');
            $table->dropColumn([
                'stallion_provider',
                'stallion_pickup_location_name',
                'stallion_delivery_axis_name',
                'stallion_delivery_method',
                'stallion_base_fee',
                'stallion_surcharge_percent',
                'stallion_surcharge_amount',
                'stallion_total_fee',
                'stallion_meta',
            ]);
        });

        Schema::table('marketplace_vendors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stallion_pickup_location_id');
            $table->dropColumn('stallion_enabled');
        });

        Schema::dropIfExists('stallion_logistics_settings');
        Schema::dropIfExists('stallion_delivery_rates');
        Schema::dropIfExists('stallion_axis_neighborhoods');
        Schema::dropIfExists('stallion_delivery_axes');
        Schema::dropIfExists('stallion_pickup_locations');
    }
};
