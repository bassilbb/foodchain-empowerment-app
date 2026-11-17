<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual invoices are deliberately kept in their own tables. They must never
 * create marketplace_orders rows or touch marketplace stock: the marketplace
 * checkout, order fulfilment and inventory ledgers remain untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 32)->unique();
            $table->string('public_token', 64)->unique();
            // Explicit transaction channel so financial reports can separate
            // offline invoices from marketplace orders without guessing.
            $table->string('source', 32)->default('manual_invoice');

            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_phone', 32);
            $table->string('customer_email')->nullable();
            $table->text('delivery_address')->nullable();
            $table->string('delivery_state')->nullable();
            $table->string('delivery_city')->nullable();
            $table->string('delivery_lga')->nullable();
            $table->text('customer_notes')->nullable();

            $table->date('invoice_date');
            $table->date('due_date')->nullable();

            $table->decimal('subtotal', 14, 2)->default(0);
            $table->string('service_charge_type', 16)->default('fixed'); // fixed|percentage
            $table->decimal('service_charge_value', 14, 2)->default(0);
            $table->decimal('service_charge_amount', 14, 2)->default(0);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->string('discount_type', 16)->default('fixed'); // fixed|percentage
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('amount_paid', 14, 2)->default(0);
            $table->decimal('outstanding_balance', 14, 2)->default(0);

            // unpaid|partial|paid|cancelled. "Overdue" is derived from the due
            // date so it can never go stale without a scheduled job.
            $table->string('payment_status', 24)->default('unpaid');
            $table->string('status', 24)->default('issued'); // issued|cancelled

            $table->text('notes')->nullable();
            $table->text('terms')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->string('last_sent_to')->nullable();
            $table->string('last_sent_channel', 24)->nullable();

            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('customer_id');
            $table->index('invoice_date');
            $table->index('due_date');
            $table->index('payment_status');
            $table->index('status');
            $table->index('created_by');
            $table->index(['source', 'invoice_date']);
        });

        Schema::create('manual_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_invoice_id')->constrained('manual_invoices')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('marketplace_products')->nullOnDelete();

            // Snapshot of the catalogue row at invoice time. Later catalogue
            // price or name changes must not rewrite an issued invoice.
            $table->string('product_name');
            $table->string('product_sku')->nullable();
            $table->text('product_image')->nullable();
            $table->string('unit')->nullable();
            $table->decimal('unit_price', 14, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->boolean('is_active_product')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('manual_invoice_id');
            $table->index('product_id');
        });

        Schema::create('manual_invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_invoice_id')->constrained('manual_invoices')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 32)->default('cash');
            $table->string('payment_reference')->nullable();
            $table->date('payment_date');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('status', 24)->default('completed'); // completed|reversed
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->index('manual_invoice_id');
            $table->index('payment_date');
            $table->index('status');
        });

        Schema::create('manual_invoice_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_invoice_id')->constrained('manual_invoices')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('action', 64);
            $table->text('description')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index('manual_invoice_id');
            $table->index('action');
        });

        Schema::create('manual_invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_invoice_activity_logs');
        Schema::dropIfExists('manual_invoice_payments');
        Schema::dropIfExists('manual_invoice_items');
        Schema::dropIfExists('manual_invoices');
        Schema::dropIfExists('manual_invoice_sequences');
    }
};
