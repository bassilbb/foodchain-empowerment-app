<?php

namespace App\Services\ServiceCharge;

use App\Models\Setting;

/**
 * Resolves the active service-charge rules.
 *
 * Environment/config values are the defaults; an administrator can override
 * them from the service-charge settings page. Overrides affect new
 * transactions only because every ledger row snapshots the rate it used.
 */
class ServiceChargeConfig
{
    private const KEYS = [
        'lower_threshold',
        'upper_threshold',
        'low_rate_percent',
        'mid_rate_percent',
        'high_rate_percent',
    ];

    /** @return array<string, float> */
    public function rules(): array
    {
        $rules = [];

        foreach (self::KEYS as $key) {
            $rules[$key] = $this->value($key);
        }

        // Guard against nonsensical configuration breaking checkout.
        if ($rules['lower_threshold'] < 0) {
            $rules['lower_threshold'] = 0.0;
        }

        if ($rules['upper_threshold'] <= $rules['lower_threshold']) {
            $rules['upper_threshold'] = $rules['lower_threshold'];
        }

        foreach (['low_rate_percent', 'mid_rate_percent', 'high_rate_percent'] as $rateKey) {
            if ($rules[$rateKey] < 0 || $rules[$rateKey] > 100) {
                $rules[$rateKey] = (float) config('service_charge.'.$rateKey, 0);
            }
        }

        return $rules;
    }

    /** @return array<string, float> Raw values including their env defaults. */
    public function defaults(): array
    {
        $defaults = [];
        foreach (self::KEYS as $key) {
            $defaults[$key] = (float) config('service_charge.'.$key, 0);
        }

        return $defaults;
    }

    /**
     * Persist administrator overrides. Values are validated by the controller.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): void
    {
        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            Setting::updateOrCreate(
                ['key' => 'service_charge.'.$key],
                [
                    'value' => (string) $values[$key],
                    'type' => 'decimal',
                    'group' => 'service_charge',
                    'description' => 'Service charge rule: '.$key,
                ]
            );
        }

        Setting::flushMemo();
    }

    private function value(string $key): float
    {
        $stored = Setting::get('service_charge.'.$key);

        if ($stored === null || $stored === '') {
            return (float) config('service_charge.'.$key, 0);
        }

        return (float) $stored;
    }
}
