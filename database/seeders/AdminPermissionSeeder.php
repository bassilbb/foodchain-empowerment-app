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

            // Manual (offline) invoices. The service charge is embedded in
            // line prices; these permissions only control invoice access.
            ['name' => 'View Manual Invoices', 'slug' => 'manual_invoice_view', 'module' => 'manual_invoices'],
            ['name' => 'Create Manual Invoices', 'slug' => 'manual_invoice_create', 'module' => 'manual_invoices'],
            ['name' => 'Edit Manual Invoices', 'slug' => 'manual_invoice_edit', 'module' => 'manual_invoices'],
            ['name' => 'Delete Manual Invoices', 'slug' => 'manual_invoice_delete', 'module' => 'manual_invoices'],
            ['name' => 'Send Manual Invoices', 'slug' => 'manual_invoice_send', 'module' => 'manual_invoices'],
            ['name' => 'Record Manual Invoice Payments', 'slug' => 'manual_invoice_record_payment', 'module' => 'manual_invoices'],
            ['name' => 'Cancel Manual Invoices', 'slug' => 'manual_invoice_cancel', 'module' => 'manual_invoices'],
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

        // Sales officers can raise, send and collect on offline invoices. Price
        // overrides, discounts, cancellation and deletion still require the
        // granular permissions an administrator can grant explicitly.
        $this->assignRolePermissions('sales_officer', [
            'manual_invoice_view',
            'manual_invoice_create',
            'manual_invoice_send',
            'manual_invoice_record_payment',
        ]);
    }

    private function assignRolePermissions(string $role, array $slugs): void
    {
        $permissions = DB::table('admin_permissions')->whereIn('slug', $slugs)->get();

        foreach ($permissions as $permission) {
            $exists = DB::table('admin_role_permissions')
                ->where('role', $role)
                ->where('permission_id', $permission->id)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('admin_role_permissions')->insert([
                'role' => $role,
                'permission_id' => $permission->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
