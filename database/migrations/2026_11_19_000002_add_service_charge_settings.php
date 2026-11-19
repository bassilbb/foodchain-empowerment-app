<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seed defaults without overwriting an administrator's saved values.
     */
    public function up(): void
    {
        $now = now();

        DB::table('settings')->insertOrIgnore([
            [
                'key' => 'service_charge.lower_threshold',
                'value' => '500',
                'type' => 'decimal',
                'group' => 'service_charge',
                'description' => 'Minimum base price that attracts the lower-band service charge',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'service_charge.upper_threshold',
                'value' => '50000',
                'type' => 'decimal',
                'group' => 'service_charge',
                'description' => 'Base price at and above which the higher-band rate applies',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'service_charge.low_rate_percent',
                'value' => '0',
                'type' => 'decimal',
                'group' => 'service_charge',
                'description' => 'Service charge percentage below the lower threshold',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'service_charge.mid_rate_percent',
                'value' => '5',
                'type' => 'decimal',
                'group' => 'service_charge',
                'description' => 'Service charge percentage from the lower threshold up to the upper threshold',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'service_charge.high_rate_percent',
                'value' => '3',
                'type' => 'decimal',
                'group' => 'service_charge',
                'description' => 'Service charge percentage at and above the upper threshold',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('group', 'service_charge')->delete();
    }
};
