<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Category;
use App\Models\Marketplace\Vendor;
use App\Models\NigerianState;
use Database\Seeders\BlackButcherImageSeeder;
use Database\Seeders\BlackButcherSeeder;
use Database\Seeders\MembershipTierSeeder;
use Database\Seeders\NigerianStateSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * One-shot, repeatable provisioning of the Black Butcher storefront.
 *
 * Creates (or refreshes) the vendor owner account, the approved vendor, the
 * 1kg / 5kg / 10kg catalogue and the real product photos. Intended for the
 * production deploy so the storefront matches the local catalogue without
 * copying database ids or files by hand.
 */
class ProvisionBlackButcher extends Command
{
    protected $signature = 'marketplace:provision-black-butcher
        {--password= : Set the vendor account password (omit to keep the current / generated one)}
        {--skip-catalogue : Only sync product images, leave products and prices untouched}';

    protected $description = 'Create or refresh the Black Butcher vendor, owner account, catalogue and product images';

    public function handle(): int
    {
        if (! $this->option('skip-catalogue')) {
            $this->ensureMembershipTiers();
            $this->ensureFreshMeatCategory();
            $this->ensureNigerianStates();

            $this->info('Seeding Black Butcher catalogue (vendor, owner account, products)...');

            $this->call('db:seed', [
                '--class' => BlackButcherSeeder::class,
                '--force' => true,
            ]);
        }

        $this->info('Syncing Black Butcher product images...');

        $this->call('db:seed', [
            '--class' => BlackButcherImageSeeder::class,
            '--force' => true,
        ]);

        $vendor = Vendor::where('slug', 'black-butcher')->first();

        if (! $vendor) {
            $this->error('Black Butcher vendor was not created.');

            return self::FAILURE;
        }

        $user = $vendor->user;

        if (($password = (string) $this->option('password')) !== '' && $user) {
            $user->forceFill(['password' => Hash::make($password)])->save();
            $this->info("Password updated for {$user->email}.");
        }

        $products = $vendor->products()->count();
        $images = $vendor->products()->withCount([
            'images as real_images_count' => fn ($query) => $query->where('is_placeholder', false),
        ])->get()->sum('real_images_count');

        $this->newLine();
        $this->line('Vendor:   '.$vendor->name.' (id '.$vendor->id.', status '.$vendor->status.')');
        $this->line('Account:  '.($user?->email ?? 'no linked user'));
        $this->line('Products: '.$products);
        $this->line('Photos:   '.$images);

        if (! $user || (string) $this->option('password') === '') {
            $this->newLine();
            $this->comment('Pass --password="..." to set a known login password.');
        }

        return self::SUCCESS;
    }

    /**
     * Users carry a current_tier_id foreign key, so the tier rows must exist
     * before the vendor owner account can be created on a fresh database.
     */
    private function ensureMembershipTiers(): void
    {
        if (DB::table('membership_tiers')->exists()) {
            return;
        }

        $this->comment('Seeding the membership tiers...');

        $this->call('db:seed', [
            '--class' => MembershipTierSeeder::class,
            '--force' => true,
        ]);
    }

    /**
     * The catalogue seeder refuses to run without the Fresh Meat category.
     */
    private function ensureFreshMeatCategory(): void
    {
        if (Category::where('slug', 'fresh-meat')->exists()) {
            return;
        }

        Category::create([
            'name' => 'Fresh Meat',
            'slug' => 'fresh-meat',
            'is_active' => true,
        ]);

        $this->comment('Created the missing "Fresh Meat" category.');
    }

    /**
     * Per-state pricing needs the Nigerian state list; seed it when missing.
     */
    private function ensureNigerianStates(): void
    {
        if (NigerianState::query()->exists()) {
            return;
        }

        $this->comment('Seeding the Nigerian state list...');

        $this->call('db:seed', [
            '--class' => NigerianStateSeeder::class,
            '--force' => true,
        ]);
    }
}
