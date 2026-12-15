<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\StallionAxisNeighborhood;
use App\Models\Marketplace\StallionDeliveryAxis;
use App\Models\Marketplace\StallionDeliveryRate;
use App\Models\Marketplace\StallionLogisticsSetting;
use App\Models\Marketplace\StallionPickupLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StallionLogisticsController extends Controller
{
    public function index()
    {
        $pickups = StallionPickupLocation::orderBy('sort_order')->orderBy('name')->get();
        $axes = StallionDeliveryAxis::with('neighborhoods')->orderBy('sort_order')->orderBy('name')->get();
        $rates = StallionDeliveryRate::all()->keyBy(fn ($rate) => $rate->stallion_pickup_location_id.'.'.$rate->stallion_delivery_axis_id.'.'.$rate->delivery_method);

        return view('admin.marketplace.logistics', [
            'pickups' => $pickups,
            'axes' => $axes,
            'rates' => $rates,
            'methods' => StallionDeliveryRate::METHODS,
            'settings' => [
                'surcharge_bike_percent' => StallionLogisticsSetting::get('surcharge_bike_percent', '5'),
                'surcharge_shuttle_percent' => StallionLogisticsSetting::get('surcharge_shuttle_percent', '5'),
                'surcharge_van_percent' => StallionLogisticsSetting::get('surcharge_van_percent', '3'),
                'zone_delivery_enabled' => StallionLogisticsSetting::get('zone_delivery_enabled', '1'),
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'surcharge_bike_percent' => 'required|numeric|min:0|max:100',
            'surcharge_shuttle_percent' => 'required|numeric|min:0|max:100',
            'surcharge_van_percent' => 'required|numeric|min:0|max:100',
        ]);

        StallionLogisticsSetting::set('surcharge_bike_percent', $data['surcharge_bike_percent']);
        StallionLogisticsSetting::set('surcharge_shuttle_percent', $data['surcharge_shuttle_percent']);
        StallionLogisticsSetting::set('surcharge_van_percent', $data['surcharge_van_percent']);

        return back()->with('success', 'Stallion pricing settings updated.');
    }

    /**
     * Explicit on/off switch for the legacy (pre-Stallion) zone delivery fee.
     * Kept separate from the surcharge form so saving surcharges can never
     * silently change whether non-Stallion vendors are charged a zone fee.
     */
    public function toggleZoneDelivery()
    {
        $enabled = StallionLogisticsSetting::get('zone_delivery_enabled', '1') === '1';
        StallionLogisticsSetting::set('zone_delivery_enabled', $enabled ? '0' : '1');

        return back()->with(
            'success',
            'Legacy zone delivery fee '.($enabled ? 'disabled' : 'enabled').'.'
        );
    }

    public function storePickup(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        StallionPickupLocation::firstOrCreate(
            ['slug' => Str::slug($data['name'])],
            ['name' => $data['name'], 'is_active' => true, 'sort_order' => $data['sort_order'] ?? 0]
        );

        return back()->with('success', 'Pickup location added.');
    }

    public function togglePickup(StallionPickupLocation $pickup)
    {
        $pickup->update(['is_active' => ! $pickup->is_active]);

        return back()->with('success', 'Pickup location '.($pickup->is_active ? 'activated' : 'deactivated').'.');
    }

    public function storeAxis(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'sort_order' => 'nullable|integer|min:0',
            'neighborhoods' => 'nullable|string|max:2000',
        ]);

        $axis = StallionDeliveryAxis::firstOrCreate(
            ['slug' => Str::slug($data['name'])],
            ['name' => $data['name'], 'is_active' => true, 'sort_order' => $data['sort_order'] ?? 0]
        );

        $this->syncNeighborhoods($axis, $data['neighborhoods'] ?? '');

        return back()->with('success', 'Delivery axis saved.');
    }

    public function toggleAxis(StallionDeliveryAxis $axis)
    {
        $axis->update(['is_active' => ! $axis->is_active]);

        return back()->with('success', 'Delivery axis '.($axis->is_active ? 'activated' : 'deactivated').'.');
    }

    public function storeNeighborhood(Request $request, StallionDeliveryAxis $axis)
    {
        $data = $request->validate(['name' => 'required|string|max:120']);

        StallionAxisNeighborhood::updateOrCreate(
            [
                'stallion_delivery_axis_id' => $axis->id,
                'normalized_name' => StallionAxisNeighborhood::normalize($data['name']),
            ],
            ['name' => $data['name']]
        );

        return back()->with('success', 'Neighborhood mapped to '.$axis->name.'.');
    }

    public function destroyNeighborhood(StallionAxisNeighborhood $neighborhood)
    {
        $neighborhood->delete();

        return back()->with('success', 'Neighborhood mapping removed.');
    }

    public function updateRates(Request $request)
    {
        $data = $request->validate([
            'rates' => 'required|array',
            'rates.*.*.*.base_fee' => 'nullable|numeric|min:0|max:100000000',
            'rates.*.*.*.available' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['rates'] as $pickupId => $axes) {
                foreach ($axes as $axisId => $methods) {
                    foreach (StallionDeliveryRate::METHODS as $method) {
                        if (! isset($methods[$method])) {
                            continue;
                        }

                        $row = $methods[$method];
                        $fee = $row['base_fee'] ?? null;
                        $fee = ($fee === null || $fee === '') ? null : round((float) $fee, 2);
                        $available = (bool) ($row['available'] ?? false) && $fee !== null;

                        StallionDeliveryRate::updateOrCreate(
                            [
                                'stallion_pickup_location_id' => (int) $pickupId,
                                'stallion_delivery_axis_id' => (int) $axisId,
                                'delivery_method' => $method,
                            ],
                            [
                                'base_fee' => $fee,
                                'is_available' => $available,
                            ]
                        );
                    }
                }
            }
        });

        return back()->with('success', 'Stallion rate card updated.');
    }

    private function syncNeighborhoods(StallionDeliveryAxis $axis, string $raw): void
    {
        $names = preg_split('/[\r\n,]+/', $raw) ?: [];

        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }

            StallionAxisNeighborhood::updateOrCreate(
                [
                    'stallion_delivery_axis_id' => $axis->id,
                    'normalized_name' => StallionAxisNeighborhood::normalize($name),
                ],
                ['name' => $name]
            );
        }
    }
}
