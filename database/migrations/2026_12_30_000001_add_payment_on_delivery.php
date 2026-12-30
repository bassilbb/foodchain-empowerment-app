<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enable Payment on Delivery (bank transfer on arrival) for existing installs
 * and let customers attach their bank transfer reference / receipt to the
 * manual payment they submit for admin verification.
 *
 * Only inserts a missing setting — it never overwrites an admin's choice.
 */
return new class extends Migration
{
    private const SETTING_KEY = 'payment_methods.payment_on_delivery';

    public function up(): void
    {
        if (! DB::table('settings')->where('key', self::SETTING_KEY)->exists()) {
            DB::table('settings')->insert([
                'key' => self::SETTING_KEY,
                'value' => '1',
                'type' => 'boolean',
                'group' => 'payment',
                'description' => 'Customer pays by bank transfer when the goods are delivered, then submits proof for admin verification.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasColumn('manual_payments', 'transfer_reference')) {
            Schema::table('manual_payments', function (Blueprint $table) {
                $table->string('transfer_reference')->nullable()->after('sender_bank_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('manual_payments', 'transfer_reference')) {
            Schema::table('manual_payments', function (Blueprint $table) {
                $table->dropColumn('transfer_reference');
            });
        }

        DB::table('settings')->where('key', self::SETTING_KEY)->delete();
    }
};
