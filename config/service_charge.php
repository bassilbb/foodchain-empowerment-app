<?php

return [
    /*
     * Service charge rules are evaluated against the original (pre-charge)
     * price of each individual product, never against the order total.
     *
     * Values may be overridden at runtime from the admin service-charge
     * settings page. Those overrides are stored in the `settings` table via
     * keys such as `service_charge.lower_threshold`.
     */
    'lower_threshold' => env('SERVICE_CHARGE_LOWER_THRESHOLD', '500'),
    'upper_threshold' => env('SERVICE_CHARGE_UPPER_THRESHOLD', '50000'),
    'low_rate_percent' => env('SERVICE_CHARGE_LOW_RATE_PERCENT', '0'),
    'mid_rate_percent' => env('SERVICE_CHARGE_MID_RATE_PERCENT', '5'),
    'high_rate_percent' => env('SERVICE_CHARGE_HIGH_RATE_PERCENT', '3'),
];
