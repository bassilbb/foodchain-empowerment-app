<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdminPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // User Management
            ['name' => 'View Users', 'slug' => 'view_users', 'module' => 'users'],
            ['name' => 'Create Users', 'slug' => 'create_users', 'module' => 'users'],
            ['name' => 'Edit Users', 'slug' => 'edit_users', 'module' => 'users'],
            ['name' => 'Delete Users', 'slug' => 'delete_users', 'module' => 'users'],
            ['name' => 'View Referral Tree', 'slug' => 'view_referral_tree', 'module' => 'users'],

            // Payment Management
            ['name' => 'View Payments', 'slug' => 'view_payments', 'module' => 'payments'],
            ['name' => 'Verify Payments', 'slug' => 'verify_payments', 'module' => 'payments'],

            // Inventory Management
            ['name' => 'View Inventory', 'slug' => 'view_inventory', 'module' => 'inventory'],
            ['name' => 'Manage Inventory', 'slug' => 'manage_inventory', 'module' => 'inventory'],
            ['name' => 'Add Stock', 'slug' => 'add_stock', 'module' => 'inventory'],
            ['name' => 'Remove Stock', 'slug' => 'remove_stock', 'module' => 'inventory'],

            // Distribution Management
            ['name' => 'View Distributions', 'slug' => 'view_distributions', 'module' => 'distributions'],
            ['name' => 'Approve Distributions', 'slug' => 'approve_distributions', 'module' => 'distributions'],
            ['name' => 'Create Discretionary Distribution', 'slug' => 'create_discretionary_distribution', 'module' => 'distributions'],
            ['name' => 'Manage Distribution Schedule', 'slug' => 'manage_distribution_schedule', 'module' => 'distributions'],

            // Settings & Configuration
            ['name' => 'Manage Settings', 'slug' => 'manage_settings', 'module' => 'settings'],
            ['name' => 'Manage Tiers', 'slug' => 'manage_tiers', 'module' => 'settings'],
            ['name' => 'Manage Locations', 'slug' => 'manage_locations', 'module' => 'settings'],

            // Support
            ['name' => 'View Support Tickets', 'slug' => 'view_support_tickets', 'module' => 'support'],
            ['name' => 'Respond to Tickets', 'slug' => 'respond_to_tickets', 'module' => 'support'],

            // Reports
            ['name' => 'View Reports', 'slug' => 'view_reports', 'module' => 'reports'],
            ['name' => 'Export Data', 'slug' => 'export_data', 'module' => 'reports'],

            // Marketplace bulk price updates
            ['name' => 'View Bulk Price Uploads', 'slug' => 'view_price_imports', 'module' => 'marketplace'],
            ['name' => 'Manage Bulk Price Uploads', 'slug' => 'manage_price_imports', 'module' => 'marketplace'],

            // Manual (offline) invoices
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

        // Inventory Manager permissions
        $inventoryPerms = ['view_inventory', 'manage_inventory', 'add_stock', 'remove_stock',
            'view_distributions', 'manage_distribution_schedule', 'view_users',
            'view_price_imports', 'manage_price_imports'];
        $this->assignRolePermissions('inventory_manager', $inventoryPerms);

        // Customer Support permissions
        $supportPerms = ['view_users', 'view_payments', 'view_distributions',
            'view_support_tickets', 'respond_to_tickets', 'view_reports'];
        $this->assignRolePermissions('customer_support', $supportPerms);

        // Sales Officer permissions — offline/manual invoicing only. Price
        // overrides, line discounts and invoice discounts are deliberately NOT
        // granted here: they require manual_invoice_edit, which an
        // administrator can add per user. Delete and cancel stay with
        // administrators so an issued document is not removed by the officer
        // who raised it.
        $salesOfficerPerms = ['manual_invoice_view', 'manual_invoice_create',
            'manual_invoice_send', 'manual_invoice_record_payment'];
        $this->assignRolePermissions('sales_officer', $salesOfficerPerms);
    }

    private function assignRolePermissions(string $role, array $slugs): void
    {
        $permissions = DB::table('admin_permissions')->whereIn('slug', $slugs)->get();

        foreach ($permissions as $permission) {
            // Idempotent: some permissions (e.g. the bulk-price pair) are also
            // created by their own migration, so a re-run must not collide with
            // the unique (role, permission_id) index.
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
