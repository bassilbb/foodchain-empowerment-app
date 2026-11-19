<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settings keys left behind by features that have been removed.
     *
     * @var array<int, string>
     */
    private array $obsoleteSettings = [
        'membership_fee',
        'starter_pack_price',
        'enable_auto_renewal',
        'renewal_reminder_days',
        'silver_distribution_frequency',
        'gold_distribution_frequency',
        'emerald_distribution_frequency',
        'min_referrals_for_discretionary',
        'max_discretionary_value',
        'enable_quarterly_bonus',
        'distribution_notice_days',
        'notify_on_distribution',
        'notify_on_referral',
        'referral_bonus_amount',
        'min_referral_for_bonus',
        'voucher_expiry_days',
        'min_voucher_amount',
        'max_voucher_amount',
        'voucher_validity_hours',
        'module_referrals',
        'module_distributions',
        'module_food_assistance',
        'module_food_support',
        'module_food_loans',
        'module_unions',
        'module_quarterly_benefits',
        'module_incidents',
    ];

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
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', $this->obsoleteSettings)->delete();
        }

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
