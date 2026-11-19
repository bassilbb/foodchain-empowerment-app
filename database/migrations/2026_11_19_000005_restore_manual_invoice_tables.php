<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual invoices were removed with the other non-marketplace features, then
 * explicitly restored as an offline sales channel. This migration recreates
 * their tables for databases that already ran 000003 and re-registers the
 * granular permissions that migration removed.
 */
return new class extends Migration
{
    /** @var array<string, array{name: string, module: string}> */
    private array $permissions = [
        'manual_invoice_view' => ['name' => 'View Manual Invoices', 'module' => 'manual_invoices'],
        'manual_invoice_create' => ['name' => 'Create Manual Invoices', 'module' => 'manual_invoices'],
        'manual_invoice_edit' => ['name' => 'Edit Manual Invoices', 'module' => 'manual_invoices'],
        'manual_invoice_delete' => ['name' => 'Delete Manual Invoices', 'module' => 'manual_invoices'],
        'manual_invoice_send' => ['name' => 'Send Manual Invoices', 'module' => 'manual_invoices'],
        'manual_invoice_record_payment' => ['name' => 'Record Manual Invoice Payments', 'module' => 'manual_invoices'],
        'manual_invoice_cancel' => ['name' => 'Cancel Manual Invoices', 'module' => 'manual_invoices'],
    ];

    public function up(): void
    {
        $this->createTables();
        $this->restorePermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_invoice_activity_logs');
        Schema::dropIfExists('manual_invoice_payments');
        Schema::dropIfExists('manual_invoice_items');
        Schema::dropIfExists('manual_invoices');
        Schema::dropIfExists('manual_invoice_sequences');
    }

    private function createTables(): void
    {
        if (! Schema::hasTable('manual_invoices')) {
            Schema::create('manual_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 32)->unique();
                $table->string('public_token', 64)->unique();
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
                // Kept for schema compatibility only. Manual invoices embed the
                // charge in line prices, so these columns remain zero.
                $table->string('service_charge_type', 16)->default('fixed');
                $table->decimal('service_charge_value', 14, 2)->default(0);
                $table->decimal('service_charge_amount', 14, 2)->default(0);
                $table->decimal('delivery_fee', 14, 2)->default(0);
                $table->string('discount_type', 16)->default('fixed');
                $table->decimal('discount_value', 14, 2)->default(0);
                $table->decimal('discount_amount', 14, 2)->default(0);
                $table->decimal('grand_total', 14, 2)->default(0);
                $table->decimal('amount_paid', 14, 2)->default(0);
                $table->decimal('outstanding_balance', 14, 2)->default(0);

                $table->string('payment_status', 24)->default('unpaid');
                $table->string('status', 24)->default('issued');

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
        }

        if (! Schema::hasTable('manual_invoice_items')) {
            Schema::create('manual_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('manual_invoice_id')->constrained('manual_invoices')->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('marketplace_products')->nullOnDelete();

                $table->string('product_name');
                $table->string('product_sku')->nullable();
                $table->text('product_image')->nullable();
                $table->string('unit')->nullable();
                $table->decimal('unit_price', 14, 2);
                $table->unsignedInteger('quantity');
                $table->decimal('discount_amount', 14, 2)->default(0);
                $table->decimal('line_total', 14, 2);
                $table->boolean('is_active_product')->default(true);
                // Internal service-charge snapshots live here, never on the
                // customer-facing invoice document.
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index('manual_invoice_id');
                $table->index('product_id');
            });
        }

        if (! Schema::hasTable('manual_invoice_payments')) {
            Schema::create('manual_invoice_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('manual_invoice_id')->constrained('manual_invoices')->cascadeOnDelete();
                $table->decimal('amount', 14, 2);
                $table->string('payment_method', 32)->default('cash');
                $table->string('payment_reference')->nullable();
                $table->date('payment_date');
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->string('status', 24)->default('completed');
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reversed_by')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->text('reversal_reason')->nullable();
                $table->timestamps();

                $table->index('manual_invoice_id');
                $table->index('payment_date');
                $table->index('status');
            });
        }

        if (! Schema::hasTable('manual_invoice_activity_logs')) {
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
        }

        if (! Schema::hasTable('manual_invoice_sequences')) {
            Schema::create('manual_invoice_sequences', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }
    }

    private function restorePermissions(): void
    {
        if (! Schema::hasTable('admin_permissions') || ! Schema::hasTable('admin_role_permissions')) {
            return;
        }

        foreach ($this->permissions as $slug => $permission) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name' => $permission['name'],
                    'slug' => $slug,
                    'module' => $permission['module'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->assign('super_admin', (int) $permissionId);
        }

        $salesOfficerSlugs = [
            'manual_invoice_view',
            'manual_invoice_create',
            'manual_invoice_send',
            'manual_invoice_record_payment',
        ];

        $salesOfficerIds = DB::table('admin_permissions')
            ->whereIn('slug', $salesOfficerSlugs)
            ->pluck('id');

        foreach ($salesOfficerIds as $permissionId) {
            $this->assign('sales_officer', (int) $permissionId);
        }
    }

    private function assign(string $role, int $permissionId): void
    {
        $exists = DB::table('admin_role_permissions')
            ->where('role', $role)
            ->where('permission_id', $permissionId)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('admin_role_permissions')->insert([
            'role' => $role,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
