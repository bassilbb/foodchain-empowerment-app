<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual invoicing introduces a dedicated sales officer. The original column
 * was an ENUM of three roles, which rejects the new value at the database
 * level. Widening it to a string keeps existing rows intact and lets the
 * application validate the allowed roles (see AdminUserController).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->string('role', 32)->default('customer_support')->change();
        });
    }

    public function down(): void
    {
        // Re-map any sales officer back to support so the narrower ENUM can be
        // restored without truncating or failing on existing rows.
        DB::table('admin_users')
            ->where('role', 'sales_officer')
            ->update(['role' => 'customer_support']);

        Schema::table('admin_users', function (Blueprint $table) {
            $table->enum('role', ['super_admin', 'inventory_manager', 'customer_support'])
                ->default('customer_support')
                ->change();
        });
    }
};
