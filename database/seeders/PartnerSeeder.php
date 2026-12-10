<?php

namespace Database\Seeders;

use App\Models\Marketplace\Partner;
use Illuminate\Database\Seeder;

class PartnerSeeder extends Seeder
{
    public function run(): void
    {
        $partners = [
            [
                'name' => 'Main Partner',
                'logo_url' => 'assets/landing/images/partnermain.jpeg',
                'description' => 'Key community partner supporting food security and distribution.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 1,
                'is_active' => true,
                'status' => 'published',
            ],
            [
                'name' => 'SE Empowerment Network',
                'logo_url' => 'assets/landing/images/imagesse.png',
                'description' => 'Regional empowerment network providing agricultural support.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 2,
                'is_active' => true,
                'status' => 'published',
            ],
            [
                'name' => 'Lands Food Alliance',
                'logo_url' => 'assets/landing/images/imagelands.jpg',
                'description' => 'Alliance focusing on sustainable land use and farming.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 3,
                'is_active' => true,
                'status' => 'published',
            ],
            [
                'name' => 'Land Initiative',
                'logo_url' => 'assets/landing/images/imagesland.png',
                'description' => 'Community-driven agricultural and land empowerment initiative.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 4,
                'is_active' => true,
                'status' => 'published',
            ],
            [
                'name' => 'LEDS Community Development',
                'logo_url' => 'assets/landing/images/imagesleds.png',
                'description' => 'Local economic development initiative supporting local vendors.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 5,
                'is_active' => true,
                'status' => 'published',
            ],
            [
                'name' => 'Global Agro Partners',
                'logo_url' => 'assets/landing/images/imageslogo.png',
                'description' => 'Strategic partner advancing sustainable food distribution.',
                'website_url' => 'https://foodchain.ng',
                'sort_order' => 6,
                'is_active' => true,
                'status' => 'published',
            ],
        ];

        foreach ($partners as $partnerData) {
            Partner::updateOrCreate(
                ['name' => $partnerData['name']],
                $partnerData
            );
        }
    }
}
