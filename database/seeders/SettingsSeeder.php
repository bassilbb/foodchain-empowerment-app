<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // General Settings
            ['key' => 'app_name', 'value' => 'FoodChain Community Empowerment Initiative', 'type' => 'string', 'group' => 'general', 'description' => 'Application name'],
            ['key' => 'company_name', 'value' => 'Doorstep Farms Limited', 'type' => 'string', 'group' => 'general', 'description' => 'Company name'],
            ['key' => 'contact_email', 'value' => 'foodempower@gmail.com', 'type' => 'string', 'group' => 'general', 'description' => 'Contact email address'],
            ['key' => 'contact_phone', 'value' => '+234 816 801 8123', 'type' => 'string', 'group' => 'general', 'description' => 'Contact phone number'],
            ['key' => 'currency_symbol', 'value' => '₦', 'type' => 'string', 'group' => 'general', 'description' => 'Currency symbol'],
            ['key' => 'timezone', 'value' => 'Africa/Lagos', 'type' => 'string', 'group' => 'general', 'description' => 'Application timezone'],
            ['key' => 'date_format', 'value' => 'Y-m-d', 'type' => 'string', 'group' => 'general', 'description' => 'Date format'],
            ['key' => 'maintenance_mode', 'value' => 'false', 'type' => 'boolean', 'group' => 'general', 'description' => 'Enable maintenance mode'],
            ['key' => 'require_kyc', 'value' => 'true', 'type' => 'boolean', 'group' => 'general', 'description' => 'Require KYC verification for users'],
            ['key' => 'session_timeout', 'value' => '60', 'type' => 'integer', 'group' => 'general', 'description' => 'Session timeout in minutes'],
            ['key' => 'max_login_attempts', 'value' => '5', 'type' => 'integer', 'group' => 'general', 'description' => 'Maximum login attempts before lockout'],
            ['key' => 'site_favicon', 'value' => '', 'type' => 'string', 'group' => 'general', 'description' => 'Site favicon'],

            // Marketplace payment gateways
            ['key' => 'paystack_public_key', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Paystack public key'],
            ['key' => 'paystack_secret_key', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Paystack secret key'],
            ['key' => 'paystack_test_mode', 'value' => 'true', 'type' => 'boolean', 'group' => 'payment', 'description' => 'Enable Paystack test mode'],
            ['key' => 'flutterwave_secret_key', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Flutterwave secret key'],
            ['key' => 'flutterwave_secret_hash', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Flutterwave webhook hash'],
            ['key' => 'mono_secret_key', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Mono secret key'],
            ['key' => 'mono_webhook_secret', 'value' => '', 'type' => 'string', 'group' => 'payment', 'description' => 'Mono webhook secret'],

            // Notifications
            ['key' => 'enable_email_notifications', 'value' => 'true', 'type' => 'boolean', 'group' => 'notifications', 'description' => 'Enable email notifications'],
            ['key' => 'enable_sms_notifications', 'value' => 'false', 'type' => 'boolean', 'group' => 'notifications', 'description' => 'Enable SMS notifications'],
            ['key' => 'require_email_verification', 'value' => 'true', 'type' => 'boolean', 'group' => 'notifications', 'description' => 'Require email verification for new users'],
            ['key' => 'notify_on_payment', 'value' => 'true', 'type' => 'boolean', 'group' => 'notifications', 'description' => 'Send notification on successful payment'],

            // Marketplace modules
            ['key' => 'module_marketplace', 'value' => 'true', 'type' => 'boolean', 'group' => 'modules', 'description' => 'Enable the marketplace storefront'],
            ['key' => 'module_wallets', 'value' => 'true', 'type' => 'boolean', 'group' => 'modules', 'description' => 'Enable customer and vendor wallets'],
            ['key' => 'module_delivery', 'value' => 'true', 'type' => 'boolean', 'group' => 'modules', 'description' => 'Enable delivery and fulfilment'],
            ['key' => 'module_loyalty', 'value' => 'true', 'type' => 'boolean', 'group' => 'modules', 'description' => 'Enable loyalty points, coupons and flash sales'],
            ['key' => 'module_manual_payments', 'value' => 'true', 'type' => 'boolean', 'group' => 'modules', 'description' => 'Enable bank transfer checkout'],

            // Product service charge settings
            ['key' => 'service_charge.lower_threshold', 'value' => '500', 'type' => 'decimal', 'group' => 'service_charge', 'description' => 'Minimum base price that attracts the lower-band service charge'],
            ['key' => 'service_charge.upper_threshold', 'value' => '50000', 'type' => 'decimal', 'group' => 'service_charge', 'description' => 'Base price at and above which the higher-band rate applies'],
            ['key' => 'service_charge.low_rate_percent', 'value' => '0', 'type' => 'decimal', 'group' => 'service_charge', 'description' => 'Service charge percentage below the lower threshold'],
            ['key' => 'service_charge.mid_rate_percent', 'value' => '5', 'type' => 'decimal', 'group' => 'service_charge', 'description' => 'Service charge percentage from the lower threshold up to the upper threshold'],
            ['key' => 'service_charge.high_rate_percent', 'value' => '3', 'type' => 'decimal', 'group' => 'service_charge', 'description' => 'Service charge percentage at and above the upper threshold'],
        ];

        foreach ($settings as $setting) {
            $values = array_merge($setting, [
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (str_starts_with($setting['key'], 'service_charge.')) {
                // Audited admin configuration must never be silently reset by a seed run.
                DB::table('settings')->insertOrIgnore($values);

                continue;
            }

            DB::table('settings')->updateOrInsert(
                ['key' => $setting['key']],
                $values
            );
        }

        DB::table('settings')->whereIn('key', [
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
        ])->delete();
    }
}
