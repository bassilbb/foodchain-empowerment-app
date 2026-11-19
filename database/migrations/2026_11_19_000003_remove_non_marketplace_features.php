<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables belonging to retired, non-marketplace features.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'account_transactions',
        'activity_logs',
        'branches',
        'clearance_requests',
        'contribution_plans',
        'departments',
        'food_assistance_plan_installments',
        'food_assistance_plan_tiers',
        'food_assistance_plans',
        'food_distribution_items',
        'food_distributions',
        'food_items',
        'food_loans',
        'food_package_items',
        'food_packages',
        'food_support_plan_contributions',
        'food_support_plans',
        'incident_attachments',
        'incident_comments',
        'incident_escalations',
        'incidents',
        'inventories',
        'inventory_transactions',
        'loan_repayments',
        'manual_invoice_activity_logs',
        'manual_invoice_items',
        'manual_invoice_payments',
        'manual_invoice_sequences',
        'manual_invoices',
        'membership_renewals',
        'page_contents',
        'posts',
        'quarterly_benefit_eligibilities',
        'referral_activities',
        'referral_stats',
        'savings_plan_options',
        'savings_plans',
        'staff',
        'starter_packs',
        'support_tickets',
        'team_members',
        'ticket_replies',
        'tier_progression_logs',
        'union_members',
        'unions',
        'user_accounts',
        'vouchers',
    ];

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        // Remove permissions for features that no longer exist.
        if (Schema::hasTable('admin_permissions') && Schema::hasTable('admin_role_permissions')) {
            $keep = [
                'view_payments', 'verify_payments', 'manage_settings',
                'view_reports', 'export_data',
                'view_price_imports', 'manage_price_imports',
                'view_image_research', 'manage_image_research',
            ];

            $obsoleteIds = DB::table('admin_permissions')
                ->whereNotIn('slug', $keep)
                ->pluck('id');

            if ($obsoleteIds->isNotEmpty()) {
                DB::table('admin_role_permissions')->whereIn('permission_id', $obsoleteIds)->delete();
                DB::table('admin_permissions')->whereIn('id', $obsoleteIds)->delete();
            }
        }

        // Drop legacy columns from tables the marketplace still uses.
        if (Schema::hasTable('payments')) {
            $this->dropForeignKeys('payments', ['union_id', 'food_loan_id']);

            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasColumn('payments', 'union_id')) {
                    $table->dropColumn('union_id');
                }
                if (Schema::hasColumn('payments', 'food_loan_id')) {
                    $table->dropColumn('food_loan_id');
                }
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'last_benefit_qualification_date')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('last_benefit_qualification_date');
            });
        }

        if (Schema::hasTable('settings') && Schema::hasColumn('settings', 'voucher_validity_hours')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('voucher_validity_hours');
            });
        }

        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        // Intentionally irreversible: these tables and columns belonged to
        // features that have been removed from the application.
    }

    /**
     * Drop foreign keys by column before removing the columns. MySQL refuses
     * to drop a column that still participates in a constraint even when
     * foreign key checks are disabled.
     *
     * @param  array<int, string>  $columns
     */
    private function dropForeignKeys(string $table, array $columns): void
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            if (! $this->hasForeignKey($table, $column)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropForeign([$column]);
            });
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return DB::selectOne(
                'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?
                   AND REFERENCED_TABLE_NAME IS NOT NULL
                 LIMIT 1',
                [DB::getDatabaseName(), $table, $column]
            ) !== null;
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (DB::select('PRAGMA foreign_key_list("'.$table.'")') as $foreignKey) {
                if (($foreignKey->from ?? null) === $column) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
