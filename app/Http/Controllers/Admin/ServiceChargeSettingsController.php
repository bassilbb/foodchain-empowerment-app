<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\ServiceCharge\ServiceChargeConfig;
use Illuminate\Http\Request;

class ServiceChargeSettingsController extends Controller
{
    public function update(Request $request, ServiceChargeConfig $config)
    {
        $data = $request->validate([
            'lower_threshold' => ['required', 'numeric', 'min:0'],
            'upper_threshold' => ['required', 'numeric', 'gt:lower_threshold'],
            'low_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'mid_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'high_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $before = $config->rules();

        $labels = [
            'lower_threshold' => 'Lower price threshold',
            'upper_threshold' => 'Upper price threshold',
            'low_rate_percent' => 'Rate below lower threshold',
            'mid_rate_percent' => 'Rate between thresholds',
            'high_rate_percent' => 'Rate at or above upper threshold',
        ];

        $values = array_map(fn ($value) => (float) $value, $data);
        $config->update($values);
        $after = $config->rules();

        AuditService::log(
            'service_charge.settings_updated',
            null,
            AuditService::changed($before, $after),
            'Updated product-based service charge rules',
        );

        return back()->with('success', 'Service charge rules updated. New orders only are affected.');
    }
}
