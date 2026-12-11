<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions required by the remaining marketplace administration screens.
     *
     * @var array<string, array{name: string, module: string}>
     */
    private array $permissions = [
        'view_payments' => ['name' => 'View Payments', 'module' => 'payments'],
        'verify_payments' => ['name' => 'Verify Payments', 'module' => 'payments'],
        'manage_settings' => ['name' => 'Manage Settings', 'module' => 'settings'],
        'view_reports' => ['name' => 'View Reports', 'module' => 'reports'],
        'export_data' => ['name' => 'Export Data', 'module' => 'reports'],
        'view_price_imports' => ['name' => 'View Bulk Price Uploads', 'module' => 'marketplace'],
        'manage_price_imports' => ['name' => 'Manage Bulk Price Uploads', 'module' => 'marketplace'],
        'view_image_research' => ['name' => 'View Image Research', 'module' => 'marketplace'],
        'manage_image_research' => ['name' => 'Manage Image Research', 'module' => 'marketplace'],
    ];

    public function up(): void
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

            $exists = DB::table('admin_role_permissions')
                ->where('role', 'super_admin')
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $exists) {
                DB::table('admin_role_permissions')->insert([
                    'role' => 'super_admin',
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: these rows supported removed features.
    }
};
