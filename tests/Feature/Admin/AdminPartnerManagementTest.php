<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\Marketplace\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminPartnerManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(string $role = 'super_admin'): AdminUser
    {
        return AdminUser::create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $role.'-partner@example.com',
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_super_admin_can_view_the_partners_page(): void
    {
        Partner::create([
            'name' => 'Listed Partner',
            'logo_path' => 'partners/demo.png',
            'website_url' => 'https://listed.example.com',
            'description' => 'Rendered in the admin table.',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($this->makeAdmin(), 'admin')
            ->get(route('admin.marketplace.partners.index'))
            ->assertOk()
            ->assertSee('Our Partners')
            ->assertSee('Listed Partner')
            ->assertSee('Remove uploaded logo');
    }

    public function test_super_admin_can_create_a_partner_with_an_uploaded_logo(): void
    {
        $file = UploadedFile::fake()->image('partner.png', 200, 120);

        $this->actingAs($this->makeAdmin(), 'admin')
            ->post(route('admin.marketplace.partners.store'), [
                'name' => 'Acme Foods',
                'logo' => $file,
                'website_url' => 'https://acme.example.com',
                'description' => 'A valued distribution partner.',
                'sort_order' => 3,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $partner = Partner::where('name', 'Acme Foods')->firstOrFail();

        $this->assertSame(3, $partner->sort_order);
        $this->assertTrue($partner->is_active);
        $this->assertNotNull($partner->logo_path);
        $this->assertNull($partner->logo_url);
        $this->assertFileExists(public_path('uploads/'.$partner->logo_path));

        @unlink(public_path('uploads/'.$partner->logo_path));
    }

    public function test_super_admin_can_create_a_partner_with_an_external_logo_url(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')
            ->post(route('admin.marketplace.partners.store'), [
                'name' => 'External Sponsor',
                'logo_url' => 'https://cdn.example.com/sponsor.png',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('marketplace_partners', [
            'name' => 'External Sponsor',
            'logo_path' => null,
            'logo_url' => 'https://cdn.example.com/sponsor.png',
        ]);
    }

    public function test_super_admin_can_update_and_delete_a_partner(): void
    {
        $partner = Partner::create([
            'name' => 'Old Name',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->put(route('admin.marketplace.partners.update', $partner), [
                'name' => 'New Name',
                'website_url' => 'https://new.example.com',
                'sort_order' => 9,
            ])
            ->assertRedirect();

        $partner->refresh();
        $this->assertSame('New Name', $partner->name);
        $this->assertSame(9, $partner->sort_order);
        $this->assertFalse($partner->is_active);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.marketplace.partners.destroy', $partner))
            ->assertRedirect();

        $this->assertDatabaseMissing('marketplace_partners', ['id' => $partner->id]);
    }

    public function test_non_super_admin_roles_cannot_manage_partners(): void
    {
        $partner = Partner::create(['name' => 'Protected Partner', 'is_active' => true]);

        foreach (['inventory_manager', 'customer_support'] as $role) {
            $admin = $this->makeAdmin($role);

            $this->actingAs($admin, 'admin')
                ->get(route('admin.marketplace.partners.index'))
                ->assertForbidden();

            $this->actingAs($admin, 'admin')
                ->post(route('admin.marketplace.partners.store'), ['name' => 'Sneaky'])
                ->assertForbidden();

            $this->actingAs($admin, 'admin')
                ->delete(route('admin.marketplace.partners.destroy', $partner))
                ->assertForbidden();
        }

        $this->assertDatabaseMissing('marketplace_partners', ['name' => 'Sneaky']);
        $this->assertDatabaseHas('marketplace_partners', ['id' => $partner->id]);
    }

    public function test_public_partners_page_lists_active_partners_only(): void
    {
        Partner::create([
            'name' => 'Visible Partner',
            'website_url' => 'https://visible.example.com',
            'description' => 'Shown on the public page.',
            'sort_order' => 1,
            'is_active' => true,
            'status' => 'published',
        ]);

        Partner::create([
            'name' => 'Hidden Partner',
            'sort_order' => 2,
            'is_active' => false,
            'status' => 'draft',
        ]);

        $this->get(route('marketplace.partners'))
            ->assertOk()
            ->assertSee('Our Partners')
            ->assertSee('Visible Partner')
            ->assertDontSee('Hidden Partner');
    }

    public function test_public_homepage_shows_active_partners_only(): void
    {
        Partner::create([
            'name' => 'Homepage Partner',
            'sort_order' => 1,
            'is_active' => true,
            'status' => 'published',
        ]);

        Partner::create([
            'name' => 'Hidden Homepage Partner',
            'sort_order' => 2,
            'is_active' => false,
            'status' => 'draft',
        ]);

        $this->get(route('marketplace.home'))
            ->assertOk()
            ->assertSee('Our Partners')
            ->assertSee('Homepage Partner')
            ->assertDontSee('Hidden Homepage Partner');
    }
}
