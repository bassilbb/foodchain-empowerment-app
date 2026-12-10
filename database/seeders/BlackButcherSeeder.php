<?php

namespace Database\Seeders;

use App\Models\Marketplace\Product;
use App\Models\Marketplace\ProductStatePrice;
use App\Models\Marketplace\Vendor;
use App\Models\NigerianState;
use App\Models\User;
use App\Support\ProductPlaceholder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds the Black Butcher storefront.
 *
 * Prices are stored exactly as the vendor supplied them. The marketplace
 * pricing layer embeds the product service charge on top of each price at
 * read time, so the base prices here are never inflated by hand.
 */
class BlackButcherSeeder extends Seeder
{
    private const EMAIL = 'Sayoade114@gmail.com';

    /** Every cut is stocked in 1kg, 5kg and 10kg packs. */
    private const WEIGHT_VARIANTS = [1, 5, 10];

    /** Flat naira discount applied to the bigger packs. */
    private const PACK_DISCOUNTS = [5 => 1000, 10 => 2000];

    private const PHONE = '+234 707 414 7180';

    private const DESCRIPTION = 'The Black Butcher is a Nigerian meat supply company specialising in the sourcing, processing and distribution of high-quality beef and cow products.

Based at Oko Oba Abattoir, Lagos, we supply a wide range of fresh beef cuts and meat products, including topside, brisket, fillet, rump, T-bone, ribeye, sirloin, ribs, oxtail, cow liver, tripe, beef heart and other specialised cuts.

We serve restaurants, hotels, catering companies, supermarkets, food businesses and individual customers, offering reliable supply, competitive pricing, quality products and convenient delivery across Lagos.

Our commitment is to provide customers with quality meat products, consistent supply and dependable service.';

    /**
     * @var array<int, array{name: string, slug: string, price: float, unit: string, description: string}>
     */
    private array $products = [
        [
            'name' => 'Normal Beef',
            'slug' => 'normal-beef',
            'price' => 11000,
            'unit' => 'kg',
            'description' => 'Fresh Nigerian beef, cleaned and cut, sold by the kilogram. Sourced and processed at Oko Oba Abattoir, Lagos.',
        ],
        [
            'name' => 'Beef Topside',
            'slug' => 'beef-topside',
            'price' => 12000,
            'unit' => 'kg',
            'description' => 'Lean, boneless beef topside cut, ideal for roasts, grills and stir-fries. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Brisket',
            'slug' => 'beef-brisket',
            'price' => 13000,
            'unit' => 'kg',
            'description' => 'Fresh beef brisket with a rich flavour, perfect for slow cooking, smoking and pot roasts. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Fillet',
            'slug' => 'beef-fillet',
            'price' => 12000,
            'unit' => 'kg',
            'description' => 'Premium tender beef fillet (tenderloin), great for steaks and special cuts. Sold per kilogram.',
        ],
        [
            'name' => 'T-Bone',
            'slug' => 't-bone',
            'price' => 12000,
            'unit' => 'kg',
            'description' => 'Classic T-bone steak cut with fillet and sirloin on the bone. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Ossobuco (Shank)',
            'slug' => 'beef-ossobuco-shank',
            'price' => 11000,
            'unit' => 'kg',
            'description' => 'Meaty beef shank cut for ossobuco, braises and rich stews. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Ribs',
            'slug' => 'beef-ribs',
            'price' => 12000,
            'unit' => 'kg',
            'description' => 'Fresh beef ribs, well marbled and ideal for grilling, smoking and stews. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Rib-eye',
            'slug' => 'beef-rib-eye',
            'price' => 13000,
            'unit' => 'kg',
            'description' => 'Well-marbled rib-eye with a deep beefy flavour, perfect for steaks and grills. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Sirloin',
            'slug' => 'beef-sirloin',
            'price' => 13000,
            'unit' => 'kg',
            'description' => 'Tender beef sirloin cut, suited to steaks, grills and quick pan-frying. Sold per kilogram.',
        ],
        [
            'name' => 'Sharki (Tripe)',
            'slug' => 'sharki-tripe',
            'price' => 13000,
            'unit' => 'kg',
            'description' => 'Cleaned cow tripe (sharki), a Nigerian favourite for pepper soup and stews. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Heart',
            'slug' => 'beef-heart',
            'price' => 15000,
            'unit' => 'kg',
            'description' => 'Fresh beef heart, lean and rich, ideal for grills, stews and pepper soup. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Tongue',
            'slug' => 'beef-tongue',
            'price' => 14000,
            'unit' => 'kg',
            'description' => 'Fresh beef tongue, cleaned and trimmed, ready for boiling, grilling or stewing. Sold per kilogram.',
        ],
        [
            'name' => 'Cow Tail',
            'slug' => 'cow-tail',
            'price' => 10000,
            'unit' => 'kg',
            'description' => 'Fresh cow tail, ideal for oxtail-style stews, pepper soup and slow braises. Sold per kilogram.',
        ],
        [
            'name' => 'Goat Meat',
            'slug' => 'goat-meat',
            'price' => 13000,
            'unit' => 'kg',
            'description' => 'Fresh goat meat, cleaned and cut, perfect for pepper soup, stews and grills. Sold per kilogram.',
        ],
        [
            'name' => 'Cow Leg',
            'slug' => 'cow-leg',
            'price' => 11000,
            'unit' => 'kg',
            'description' => 'Fresh cow leg (cow foot), cleaned and cut for pepper soup and traditional stews. Sold per kilogram.',
        ],
        [
            'name' => 'Beef Carcass',
            'slug' => 'beef-carcass',
            'price' => 8000,
            'unit' => 'kg',
            'description' => 'Whole fresh beef carcass sourced and processed at Oko Oba Abattoir, Lagos. Priced per kilogram.',
        ],
    ];

    public function run(): void
    {
        $category = \App\Models\Marketplace\Category::where('slug', 'fresh-meat')->first();

        if (! $category) {
            $this->command?->error('Fresh Meat category is missing; run the marketplace category seeder first.');

            return;
        }

        $temporaryPassword = DB::transaction(function () use ($category) {
            $temporaryPassword = null;

            $vendorUser = User::where('email', self::EMAIL)->first();

            if (! $vendorUser) {
                $temporaryPassword = Str::random(16);

                $vendorUser = User::create([
                    'first_name' => 'Solomon',
                    'last_name' => 'Ayoade',
                    'email' => self::EMAIL,
                    'phone' => self::PHONE,
                    'password' => bcrypt($temporaryPassword),
                    'referral_code' => $this->uniqueReferralCode(),
                    'email_verified_at' => now(),
                    'is_active' => true,
                    'address' => 'Oko Oba Abattoir, Lagos',
                    'city' => 'Lagos',
                    'state' => 'Lagos',
                    'country' => 'Nigeria',
                ]);
            } else {
                $vendorUser->fill([
                    'first_name' => 'Solomon',
                    'last_name' => 'Ayoade',
                    'phone' => self::PHONE,
                    'is_active' => true,
                    'address' => 'Oko Oba Abattoir, Lagos',
                    'city' => 'Lagos',
                    'state' => 'Lagos',
                ])->save();
            }

            $vendor = Vendor::updateOrCreate(
                ['slug' => 'black-butcher'],
                [
                    'user_id' => $vendorUser->id,
                    'name' => 'Black Butcher',
                    'business_name' => 'Black Butcher',
                    'email' => self::EMAIL,
                    'phone' => self::PHONE,
                    'description' => self::DESCRIPTION,
                    'address' => 'Oko Oba Abattoir, Lagos',
                    'city' => 'Lagos',
                    'state' => 'Lagos',
                    'status' => 'approved',
                    'commission_rate' => 10.0,
                    'wallet_balance' => 0,
                ]
            );

            $states = NigerianState::active()->get(['id']);

            foreach ($this->products as $entry) {
                // Convert any legacy single-weight product ("Normal Beef")
                // into its 1kg variant so re-seeding does not leave a
                // duplicate behind. Its id, image and state prices survive.
                $legacy = Product::where('vendor_id', $vendor->id)
                    ->where('name', $entry['name'])
                    ->first();

                if ($legacy) {
                    $legacy->update([
                        'name' => $entry['name'].' 1kg',
                        'slug' => $this->uniqueSlug($entry['slug'].'-1kg', $vendor->id),
                        'sku' => 'BB-'.strtoupper(preg_replace('/[^a-z0-9]+/i', '-', $entry['slug'])).'-1KG',
                        'weight' => 1,
                        'weight_unit' => 'kg',
                    ]);
                }

                foreach (self::WEIGHT_VARIANTS as $weight) {
                    $name = $entry['name'].' '.$weight.'kg';
                    $slug = $this->uniqueSlug($entry['slug'].'-'.$weight.'kg', $vendor->id);
                    // Pack price = per-kg price × weight, less a flat bulk
                    // discount (₦1,000 on 5kg, ₦2,000 on 10kg).
                    $fullPrice = $entry['price'] * $weight;
                    $discount = self::PACK_DISCOUNTS[$weight] ?? 0;
                    $unitPrice = $fullPrice - $discount;

                    $product = Product::updateOrCreate(
                        ['vendor_id' => $vendor->id, 'name' => $name],
                        [
                            'category_id' => $category->id,
                            'slug' => $slug,
                            'sku' => 'BB-'.strtoupper(preg_replace('/[^a-z0-9]+/i', '-', $entry['slug'])).'-'.$weight.'KG',
                            'unit' => 'kg',
                            'weight' => $weight,
                            'weight_unit' => 'kg',
                            'price' => $fullPrice,
                            'discount_price' => $discount > 0 ? $unitPrice : null,
                            'member_price' => null,
                            'stock_quantity' => 100,
                            'low_stock_threshold' => 10,
                            'description' => $entry['description'],
                            'storage_instructions' => 'Keep refrigerated below 4°C and cook thoroughly before eating.',
                            'country_of_origin' => 'Nigeria',
                            'is_active' => true,
                            'is_featured' => false,
                            'approval_status' => 'approved',
                            'approved_at' => now(),
                        ]
                    );

                    // Never overwrite an uploaded photo; only refresh the
                    // generated placeholder that ships with the catalogue.
                    if (! $product->images()->where('is_placeholder', false)->exists()) {
                        $product->images()->where('is_placeholder', true)->delete();

                        $product->images()->create([
                            'image_path' => ProductPlaceholder::store($product->slug, $product->name, $category->slug),
                            'is_primary' => true,
                            'is_placeholder' => true,
                            'sort_order' => 1,
                        ]);
                    }

                    // Flat state pricing: the owner supplied one national price
                    // list, so every state resolves to the same base price.
                    $rows = $states->map(fn ($state) => [
                        'product_id' => $product->id,
                        'state_id' => $state->id,
                        'price' => $unitPrice,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])->all();

                    foreach (array_chunk($rows, 150) as $chunk) {
                        ProductStatePrice::upsert($chunk, ['product_id', 'state_id'], ['price', 'is_active', 'updated_at']);
                    }
                }
            }

            return $temporaryPassword;
        });

        $this->command?->info('Black Butcher seeded: '.(count($this->products) * count(self::WEIGHT_VARIANTS)).' products (vendor slug: black-butcher).');

        if ($temporaryPassword) {
            $this->command?->warn('Vendor login: '.self::EMAIL.' / temporary password: '.$temporaryPassword);
            $this->command?->warn('Ask the vendor to change this password after their first login.');
        }
    }

    private function uniqueSlug(string $slug, int $vendorId): string
    {
        $candidate = $slug;
        $suffix = 1;

        while (Product::withTrashed()->where('slug', $candidate)->where('vendor_id', '!=', $vendorId)->exists()) {
            $candidate = $slug.'-'.(++$suffix);
        }

        return $candidate;
    }

    private function uniqueSku(int $position): string
    {
        $sku = 'BB-'.str_pad((string) $position, 3, '0', STR_PAD_LEFT);
        $suffix = 0;

        while (Product::withTrashed()->where('sku', $sku)->exists()) {
            $sku = 'BB-'.str_pad((string) $position, 3, '0', STR_PAD_LEFT).'-'.(++$suffix);
        }

        return $sku;
    }

    private function uniqueReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (User::withTrashed()->where('referral_code', $code)->exists());

        return $code;
    }
}
