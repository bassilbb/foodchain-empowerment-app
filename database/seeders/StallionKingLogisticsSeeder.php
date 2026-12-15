<?php

namespace Database\Seeders;

use App\Models\Marketplace\StallionAxisNeighborhood;
use App\Models\Marketplace\StallionDeliveryAxis;
use App\Models\Marketplace\StallionDeliveryRate;
use App\Models\Marketplace\StallionLogisticsSetting;
use App\Models\Marketplace\StallionPickupLocation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StallionKingLogisticsSeeder extends Seeder
{
    public function run(): void
    {
        // Seed defaults without overwriting values an administrator may have set.
        $this->seedSettingIfMissing('surcharge_bike_percent', '5');
        $this->seedSettingIfMissing('surcharge_shuttle_percent', '5');
        $this->seedSettingIfMissing('surcharge_van_percent', '3');
        $this->seedSettingIfMissing('zone_delivery_enabled', '1');

        $axes = [
            ['name' => 'Ikeja', 'neighborhoods' => ['Ikeja', 'Allen Avenue', 'Opebi', 'Alausa', 'Oregun', 'Maryland', 'Ogba']],
            ['name' => 'Kosofe / Ojota', 'neighborhoods' => ['Ojota', 'Ogudu', 'Ketu', 'Mile 12', 'Magodo', 'Gbagada', 'Kosofe']],
            ['name' => 'Yaba / Shomolu', 'neighborhoods' => ['Yaba', 'Sabo', 'Akoka', 'Bariga', 'Shomolu', 'Ebute Metta']],
            ['name' => 'Surulere / Mushin', 'neighborhoods' => ['Surulere', 'Ojuelegba', 'Mushin', 'Ilupeju']],
            ['name' => 'Oshodi / Isolo', 'neighborhoods' => ['Oshodi', 'Isolo', 'Ejigbo', 'Okota', 'Ago Palace Way']],
            ['name' => 'Agege / Alimosho', 'neighborhoods' => ['Agege', 'Iju', 'Abule Egba', 'Ipaja', 'Ayobo', 'Egbeda', 'Idimu', 'Ikotun', 'Igando', 'Alimosho']],
            ['name' => 'Apapa / Lagos Island', 'neighborhoods' => ['Apapa', 'Ajegunle', 'Tincan', 'Ebute Ero', 'Lagos Island', 'Idumota', 'CMS', 'Marina']],
            ['name' => 'Victoria Island / Ikoyi', 'neighborhoods' => ['Victoria Island', 'Oniru', 'Ikoyi', 'Banana Island', 'Falomo', 'VI']],
            ['name' => 'Lekki', 'neighborhoods' => ['Lekki', 'Lekki Phase 1', 'Lekki Phase 2', 'Chevron', 'Ikate', 'Osapa', 'Osapa London', 'Agungi', 'Igbo Efon', 'Idado']],
            ['name' => 'Ajah / Epe', 'neighborhoods' => ['Ajah', 'Addo', 'Sangotedo', 'Abraham Adesanya', 'Badore', 'Abijo', 'Eleko', 'Bogije', 'Awoyaya', 'Lakowe', 'Epe']],
            ['name' => 'Festac / Ojo', 'neighborhoods' => ['Festac', 'Amuwo Odofin', 'Mile 2', 'Satellite Town', 'Trade Fair', 'Alaba', 'Ojo', 'Badagry']],
            ['name' => 'Ikorodu', 'neighborhoods' => ['Ikorodu', 'Agric', 'Igbogbo', 'Imota', 'Ijede', 'Ogijo']],
        ];

        $axisModels = [];
        foreach ($axes as $i => $axis) {
            $model = StallionDeliveryAxis::updateOrCreate(
                ['slug' => Str::slug($axis['name'])],
                ['name' => $axis['name'], 'is_active' => true, 'sort_order' => $i + 1]
            );
            $axisModels[$axis['name']] = $model;

            foreach ($axis['neighborhoods'] as $name) {
                StallionAxisNeighborhood::updateOrCreate(
                    [
                        'stallion_delivery_axis_id' => $model->id,
                        'normalized_name' => StallionAxisNeighborhood::normalize($name),
                    ],
                    ['name' => $name]
                );
            }
        }

        $pickups = [
            'Iyana Ejigbo / Ikotun / Idimu / Igando',
            'Mushin',
            'Oyingbo',
            'Ebutte-Ero',
            'Sango',
            'Ikorodu',
            'Akute',
            'Mowe',
        ];

        $pickupModels = [];
        foreach ($pickups as $i => $name) {
            $pickupModels[$name] = StallionPickupLocation::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'is_active' => true, 'sort_order' => $i + 1]
            );
        }

        $rateCard = $this->rateCard();
        foreach ($rateCard as $pickupName => $rows) {
            $pickup = $pickupModels[$pickupName];
            foreach ($rows as $axisName => $methods) {
                $axis = $axisModels[$axisName];
                foreach (['bike', 'shuttle', 'van'] as $method) {
                    $fee = $methods[$method] ?? null;
                    StallionDeliveryRate::updateOrCreate(
                        [
                            'stallion_pickup_location_id' => $pickup->id,
                            'stallion_delivery_axis_id' => $axis->id,
                            'delivery_method' => $method,
                        ],
                        [
                            'base_fee' => $fee,
                            'is_available' => $fee !== null,
                        ]
                    );
                }
            }
        }
    }

    private function rateCard(): array
    {
        $n = null; // unavailable
        return [
            'Iyana Ejigbo / Ikotun / Idimu / Igando' => [
                'Ikeja' => ['bike' => 3500, 'shuttle' => 15000, 'van' => 80000],
                'Kosofe / Ojota' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 90000],
                'Yaba / Shomolu' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 90000],
                'Surulere / Mushin' => ['bike' => 4500, 'shuttle' => 12000, 'van' => 100000],
                'Oshodi / Isolo' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 80000],
                'Agege / Alimosho' => ['bike' => 3500, 'shuttle' => 10000, 'van' => 70000],
                'Apapa / Lagos Island' => ['bike' => 5000, 'shuttle' => 10000, 'van' => 120000],
                'Victoria Island / Ikoyi' => ['bike' => 5000, 'shuttle' => 10000, 'van' => 130000],
                'Lekki' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 80000],
                'Ajah / Epe' => ['bike' => 7000, 'shuttle' => 18000, 'van' => 80000],
                'Festac / Ojo' => ['bike' => 5000, 'shuttle' => 15000, 'van' => 80000],
                'Ikorodu' => ['bike' => 6000, 'shuttle' => 15000, 'van' => 80000],
            ],
            'Mushin' => [
                'Ikeja' => ['bike' => 4000, 'shuttle' => 10000, 'van' => 85000],
                'Kosofe / Ojota' => ['bike' => 4000, 'shuttle' => 10000, 'van' => 85000],
                'Yaba / Shomolu' => ['bike' => 3500, 'shuttle' => 8000, 'van' => 70000],
                'Surulere / Mushin' => ['bike' => 3500, 'shuttle' => 10000, 'van' => 70000],
                'Oshodi / Isolo' => ['bike' => 4500, 'shuttle' => 12000, 'van' => 80000],
                'Agege / Alimosho' => ['bike' => 5000, 'shuttle' => 15000, 'van' => 100000],
                'Apapa / Lagos Island' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 100000],
                'Victoria Island / Ikoyi' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 100000],
                'Lekki' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 130000],
                'Ajah / Epe' => ['bike' => 9000, 'shuttle' => 15000, 'van' => 160000],
                'Festac / Ojo' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 150000],
                'Ikorodu' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 150000],
            ],
            'Oyingbo' => [
                'Ikeja' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 85000],
                'Kosofe / Ojota' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 85000],
                'Yaba / Shomolu' => ['bike' => 3500, 'shuttle' => 8000, 'van' => 70000],
                'Surulere / Mushin' => ['bike' => 3500, 'shuttle' => 10000, 'van' => 70000],
                'Oshodi / Isolo' => ['bike' => 4500, 'shuttle' => 12000, 'van' => 80000],
                'Agege / Alimosho' => ['bike' => 5000, 'shuttle' => 15000, 'van' => 100000],
                'Apapa / Lagos Island' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 100000],
                'Victoria Island / Ikoyi' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 100000],
                'Lekki' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 130000],
                'Ajah / Epe' => ['bike' => 9000, 'shuttle' => 15000, 'van' => 160000],
                'Festac / Ojo' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 150000],
                'Ikorodu' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 150000],
            ],
            'Ebutte-Ero' => [
                'Ikeja' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 130000],
                'Kosofe / Ojota' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 130000],
                'Yaba / Shomolu' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 130000],
                'Surulere / Mushin' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 130000],
                'Oshodi / Isolo' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 140000],
                'Agege / Alimosho' => ['bike' => 4500, 'shuttle' => 18000, 'van' => 140000],
                'Apapa / Lagos Island' => ['bike' => 4500, 'shuttle' => 10000, 'van' => 100000],
                'Victoria Island / Ikoyi' => ['bike' => 4000, 'shuttle' => 10000, 'van' => 140000],
                'Lekki' => ['bike' => 4000, 'shuttle' => 10000, 'van' => 140000],
                'Ajah / Epe' => ['bike' => 5000, 'shuttle' => 18000, 'van' => 160000],
                'Festac / Ojo' => ['bike' => 4500, 'shuttle' => 15000, 'van' => 150000],
                'Ikorodu' => ['bike' => 5000, 'shuttle' => 18000, 'van' => 140000],
            ],
            'Sango' => [
                'Ikeja' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Kosofe / Ojota' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Yaba / Shomolu' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Surulere / Mushin' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Oshodi / Isolo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Agege / Alimosho' => ['bike' => $n, 'shuttle' => 17000, 'van' => 130000],
                'Apapa / Lagos Island' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Victoria Island / Ikoyi' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Lekki' => ['bike' => $n, 'shuttle' => 17000, 'van' => 170000],
                'Ajah / Epe' => ['bike' => $n, 'shuttle' => 20000, 'van' => 220000],
                'Festac / Ojo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 180000],
                'Ikorodu' => ['bike' => $n, 'shuttle' => 15000, 'van' => 200000],
            ],
            'Ikorodu' => [
                'Ikeja' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 130000],
                'Kosofe / Ojota' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 130000],
                'Yaba / Shomolu' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 130000],
                'Surulere / Mushin' => ['bike' => 5000, 'shuttle' => 10000, 'van' => 130000],
                'Oshodi / Isolo' => ['bike' => 5000, 'shuttle' => 10000, 'van' => 130000],
                'Agege / Alimosho' => ['bike' => 5000, 'shuttle' => 10000, 'van' => 140000],
                'Apapa / Lagos Island' => ['bike' => 5000, 'shuttle' => 15000, 'van' => 140000],
                'Victoria Island / Ikoyi' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 140000],
                'Lekki' => ['bike' => 6000, 'shuttle' => 12000, 'van' => 140000],
                'Ajah / Epe' => ['bike' => 8000, 'shuttle' => 15000, 'van' => 160000],
                'Festac / Ojo' => ['bike' => 5000, 'shuttle' => 12000, 'van' => 150000],
                'Ikorodu' => ['bike' => 3500, 'shuttle' => 8000, 'van' => 100000],
            ],
            'Akute' => [
                'Ikeja' => ['bike' => $n, 'shuttle' => 10000, 'van' => 130000],
                'Kosofe / Ojota' => ['bike' => $n, 'shuttle' => 12000, 'van' => 130000],
                'Yaba / Shomolu' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Surulere / Mushin' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Oshodi / Isolo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Agege / Alimosho' => ['bike' => $n, 'shuttle' => 10000, 'van' => 130000],
                'Apapa / Lagos Island' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Victoria Island / Ikoyi' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Lekki' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Ajah / Epe' => ['bike' => $n, 'shuttle' => 20000, 'van' => 150000],
                'Festac / Ojo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Ikorodu' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
            ],
            'Mowe' => [
                'Ikeja' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Kosofe / Ojota' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Yaba / Shomolu' => ['bike' => $n, 'shuttle' => 10000, 'van' => 130000],
                'Surulere / Mushin' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Oshodi / Isolo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 130000],
                'Agege / Alimosho' => ['bike' => $n, 'shuttle' => 12000, 'van' => 130000],
                'Apapa / Lagos Island' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Victoria Island / Ikoyi' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Lekki' => ['bike' => $n, 'shuttle' => 15000, 'van' => 140000],
                'Ajah / Epe' => ['bike' => $n, 'shuttle' => 20000, 'van' => 150000],
                'Festac / Ojo' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
                'Ikorodu' => ['bike' => $n, 'shuttle' => 15000, 'van' => 150000],
            ],
        ];
    }

    private function seedSettingIfMissing(string $key, string $value): void
    {
        if (StallionLogisticsSetting::query()->where('key', $key)->exists()) {
            return;
        }

        StallionLogisticsSetting::set($key, $value);
    }
}
