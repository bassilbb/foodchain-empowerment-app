<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;

class StallionLogisticsSetting extends Model
{
    protected $table = 'stallion_logistics_settings';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();
        return $row ? $row->value : $default;
    }

    public static function set(string $key, $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value === null ? null : (string) $value]);
    }

    public static function surchargePercentForMethod(string $method): float
    {
        $method = strtolower(trim($method));
        $key = match ($method) {
            StallionDeliveryRate::METHOD_VAN => 'surcharge_van_percent',
            StallionDeliveryRate::METHOD_SHUTTLE => 'surcharge_shuttle_percent',
            StallionDeliveryRate::METHOD_BIKE => 'surcharge_bike_percent',
            default => null,
        };

        if ($key === null) {
            return 0.0;
        }

        $default = match ($method) {
            StallionDeliveryRate::METHOD_VAN => 3.0,
            default => 5.0,
        };

        return (float) static::get($key, $default);
    }
}
