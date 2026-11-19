<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdminPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'View Payments', 'slug' => 'view_payments', 'module' => 'payments'],
            ['name' => 'Verify Payments', 'slug' => 'verify_payments', 'module' => 'payments'],
            ['name' => 'Manage Settings', 'slug' => 'manage_settings', 'module' => 'settings'],
            ['name' => 'View Reports', 'slug' => 'view_reports', 'module' => 'reports'],
            ['name' => 'Export Data', 'slug' => 'export_data', 'module' => 'reports'],

            // Marketplace bulk price updates
            ['name' => 'View Bulk Price Uploads', 'slug' => 'view_price_imports', 'module' => 'marketplace'],
            ['name' => 'Manage Bulk Price Uploads', 'slug' => 'manage_price_imports', 'module' => 'marketplace'],
            ['name' => 'View Image Research', 'slug' => 'view_image_research', 'module' => 'marketplace'],
            ['name' => 'Manage Image Research', 'slug' => 'manage_image_research', 'module' => 'marketplace'],
        ];

        foreach ($permissions as $permission) {
            $existing = DB::table('admin_permissions')->where('slug', $permission['slug'])->first();
            if ($existing) {
                continue;
            }
            $permId = DB::table('admin_permissions')->insertGetId([
                'name' => $permission['name'],
                'slug' => $permission['slug'],
                'module' => $permission['module'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Super admin gets all permissions
            DB::table('admin_role_permissions')->insert([
                'role' => 'super_admin',
                'permission_id' => $permId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
