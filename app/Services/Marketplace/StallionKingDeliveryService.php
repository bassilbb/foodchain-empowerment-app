<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\StallionAxisNeighborhood;
use App\Models\Marketplace\StallionDeliveryAxis;
use App\Models\Marketplace\StallionDeliveryRate;
use App\Models\Marketplace\StallionLogisticsSetting;
use App\Models\Marketplace\StallionPickupLocation;
use App\Models\Marketplace\Vendor;
use Illuminate\Support\Collection;

class StallionKingDeliveryService
{
    public const PROVIDER = 'stallion_king';

    public function isBlackButcherVendor(?Vendor $vendor): bool
    {
        if (! $vendor) {
            return false;
        }

        $slug = strtolower((string) $vendor->slug);

        if ($slug === 'black-butcher') {
            return true;
        }

        // Safety net in case the slug was never set on an older record: only
        // the Black Butcher vendor may be identified by its business name.
        if ($slug === '') {
            $name = strtolower(trim((string) ($vendor->business_name ?: $vendor->name)));

            return $name === 'black butcher' || str_starts_with($name, 'black butcher ');
        }

        return false;
    }

    public function isEligibleVendor(?Vendor $vendor): bool
    {
        return $vendor
            && ! $this->isBlackButcherVendor($vendor)
            && (bool) $vendor->stallion_enabled
            && ! empty($vendor->stallion_pickup_location_id);
    }

    public function pickupLocations(): Collection
    {
        return StallionPickupLocation::active()->get();
    }

    public function axes(): Collection
    {
        return StallionDeliveryAxis::active()->with('neighborhoods')->get();
    }

    public function resolveAxis(?string $axisId = null, ?string $neighborhood = null, ?string $address = null, ?string $lga = null, ?string $city = null): ?StallionDeliveryAxis
    {
        if ($axisId) {
            return StallionDeliveryAxis::active()->find((int) $axisId);
        }

        $candidates = array_filter([
            $neighborhood,
            $lga,
            $city,
        ], fn ($v) => is_string($v) && trim($v) !== '');

        foreach ($candidates as $candidate) {
            $match = $this->matchNeighborhood($candidate);
            if ($match) {
                return $match;
            }
        }

        // Try to find a known neighbourhood name inside the full address.
        if (is_string($address) && trim($address) !== '') {
            $match = $this->matchInsideText($address);
            if ($match) {
                return $match;
            }
        }

        return null;
    }

    protected function matchNeighborhood(string $value): ?StallionDeliveryAxis
    {
        $normalized = StallionAxisNeighborhood::normalize($value);
        if ($normalized === '') {
            return null;
        }

        $row = StallionAxisNeighborhood::query()
            ->where('normalized_name', $normalized)
            ->first();

        if ($row) {
            return StallionDeliveryAxis::active()->find($row->stallion_delivery_axis_id);
        }

        // Also try matching by axis name itself.
        return StallionDeliveryAxis::active()->get()->first(function ($axis) use ($normalized) {
            return StallionAxisNeighborhood::normalize($axis->name) === $normalized;
        });
    }

    protected function matchInsideText(string $text): ?StallionDeliveryAxis
    {
        $normalizedText = ' '.StallionAxisNeighborhood::normalize($text).' ';
        $rows = StallionAxisNeighborhood::query()->with('axis')->get();

        $best = null;
        $bestLen = 0;
        foreach ($rows as $row) {
            $needle = StallionAxisNeighborhood::normalize($row->name);
            if ($needle === '' || strlen($needle) < 3) {
                continue;
            }
            if (str_contains($normalizedText, ' '.$needle.' ') || str_contains($normalizedText, $needle)) {
                if (strlen($needle) > $bestLen && $row->axis && $row->axis->is_active) {
                    $best = $row->axis;
                    $bestLen = strlen($needle);
                }
            }
        }

        return $best;
    }

    public function quote(array $data): array
    {
        $pickupLocationId = $data['pickup_location_id'] ?? null;
        $method = strtolower(trim((string) ($data['delivery_method'] ?? '')));
        $axis = $this->resolveAxis(
            $data['axis_id'] ?? null,
            $data['neighborhood'] ?? null,
            $data['address'] ?? null,
            $data['lga'] ?? null,
            $data['city'] ?? null,
        );

        if (! $pickupLocationId) {
            return $this->error('Stallion pickup location is not configured for this vendor.');
        }

        $pickup = StallionPickupLocation::active()->find((int) $pickupLocationId);
        if (! $pickup) {
            return $this->error('Selected Stallion pickup location is invalid or inactive.');
        }

        if (! $axis) {
            return [
                'success' => false,
                'resolved' => false,
                'pickup_location' => ['id' => $pickup->id, 'name' => $pickup->name],
                'available_methods' => $this->availableMethodsForPickup($pickup->id),
                'message' => 'We could not match the delivery address to a Stallion delivery axis. Please select a delivery area.',
            ];
        }

        $availableMethods = $this->availableMethods($pickup->id, $axis->id);

        // The customer may have picked an area but not a method yet. Return the
        // availability matrix so the UI can enable/disable methods without
        // ever inventing a price.
        if (! in_array($method, StallionDeliveryRate::METHODS, true)) {
            return [
                'success' => false,
                'resolved' => true,
                'requires_method' => true,
                'pickup_location' => ['id' => $pickup->id, 'name' => $pickup->name],
                'axis' => ['id' => $axis->id, 'name' => $axis->name],
                'available_methods' => $availableMethods,
                'message' => 'Please select a delivery method (Bike, Shuttle or Van).',
            ];
        }

        $rate = StallionDeliveryRate::query()
            ->where('stallion_pickup_location_id', $pickup->id)
            ->where('stallion_delivery_axis_id', $axis->id)
            ->where('delivery_method', $method)
            ->first();

        if (! $rate || ! $rate->is_available || $rate->base_fee === null) {
            return [
                'success' => false,
                'resolved' => true,
                'message' => ucfirst($method).' delivery is not available for '.$pickup->name.' to '.$axis->name.'. Please choose another delivery method.',
                'pickup_location' => ['id' => $pickup->id, 'name' => $pickup->name],
                'axis' => ['id' => $axis->id, 'name' => $axis->name],
                'available_methods' => $availableMethods,
            ];
        }

        $baseFee = round((float) $rate->base_fee, 2);
        $surchargePercent = StallionLogisticsSetting::surchargePercentForMethod($method);
        $surchargeAmount = round($baseFee * ($surchargePercent / 100), 2);
        $totalFee = round($baseFee + $surchargeAmount, 2);

        return [
            'success' => true,
            'resolved' => true,
            'provider' => self::PROVIDER,
            'pickup_location' => ['id' => $pickup->id, 'name' => $pickup->name],
            'axis' => ['id' => $axis->id, 'name' => $axis->name],
            'delivery_method' => $method,
            'base_fee' => $baseFee,
            'surcharge_percent' => $surchargePercent,
            'surcharge_amount' => $surchargeAmount,
            'total_fee' => $totalFee,
            'available_methods' => $availableMethods,
            'message' => null,
        ];
    }

    public function availableMethods(int $pickupLocationId, int $axisId): array
    {
        $rates = StallionDeliveryRate::query()
            ->where('stallion_pickup_location_id', $pickupLocationId)
            ->where('stallion_delivery_axis_id', $axisId)
            ->get()
            ->keyBy('delivery_method');

        $result = [];
        foreach (StallionDeliveryRate::METHODS as $method) {
            $rate = $rates->get($method);
            $available = $rate && $rate->is_available && $rate->base_fee !== null;
            $base = $available ? round((float) $rate->base_fee, 2) : null;
            $percent = StallionLogisticsSetting::surchargePercentForMethod($method);
            $surcharge = $available ? round($base * ($percent / 100), 2) : null;
            $result[$method] = [
                'method' => $method,
                'available' => $available,
                'base_fee' => $base,
                'surcharge_percent' => $percent,
                'surcharge_amount' => $surcharge,
                'total_fee' => $available ? round($base + $surcharge, 2) : null,
            ];
        }

        return $result;
    }

    public function availableMethodsForPickup(int $pickupLocationId): array
    {
        // When axis unresolved, show methods generally (bike may be unavailable for some pickups like Sango/Akute/Mowe all bike rows unavailable).
        $rates = StallionDeliveryRate::query()
            ->where('stallion_pickup_location_id', $pickupLocationId)
            ->where('is_available', true)
            ->whereNotNull('base_fee')
            ->get()
            ->groupBy('delivery_method');

        $result = [];
        foreach (StallionDeliveryRate::METHODS as $method) {
            $result[$method] = [
                'method' => $method,
                'available' => $rates->has($method) && $rates->get($method)->isNotEmpty(),
                'surcharge_percent' => StallionLogisticsSetting::surchargePercentForMethod($method),
            ];
        }
        return $result;
    }

    private function error(string $message): array
    {
        return ['success' => false, 'resolved' => false, 'message' => $message];
    }
}
