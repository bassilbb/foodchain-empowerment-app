<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Immutable per-order-item service charge snapshots.
     *
     * One row is created when an order item is created and never recalculated
     * from current product prices or current configuration. Status changes
     * only update the revenue-recognition fields.
     */
    public function up(): void
    {
        Schema::create('service_charge_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('marketplace_order_items')->cascadeOnDelete();

            // Deliberately not a foreign key: historical rows must survive
            // product deletion and must never be rewritten by catalogue edits.
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name');
            $table->string('product_sku')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();

            $table->decimal('original_unit_price', 14, 2);
            $table->decimal('service_charge_rate', 6, 4)->default(0);
            $table->decimal('rate_percent', 5, 2)->default(0);
            $table->decimal('charge_per_unit', 14, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('total_service_charge', 14, 2)->default(0);
            $table->decimal('adjusted_unit_price', 14, 2);
            $table->decimal('line_total', 14, 2);

            $table->string('order_number')->nullable();
            $table->timestamp('transaction_date');
            $table->string('order_status')->default('pending');
            $table->string('payment_status')->default('pending');
            $table->enum('status', ['pending', 'earned', 'refunded', 'cancelled'])->default('pending');
            $table->decimal('refunded_amount', 14, 2)->default(0);
            $table->text('reversal_reason')->nullable();
            $table->timestamp('confirmed_at')->nullable();

            $table->timestamps();

            // Idempotency: one service charge record per order item, even if
            // payment callbacks, refreshes or status updates are repeated.
            $table->unique('order_item_id', 'uq_service_charge_order_item');
            $table->index(['status', 'transaction_date'], 'idx_service_charge_status_date');
            $table->index(['product_id', 'created_at'], 'idx_service_charge_product_date');
            $table->index(['service_charge_rate', 'created_at'], 'idx_service_charge_rate_date');
            $table->index(['order_number'], 'idx_service_charge_order_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_charge_transactions');
    }
};
