<?php

namespace Tests\Feature;

use App\Models\Marketplace\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_landing_page_is_the_homepage(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Our Partners');

        // The marketplace storefront is still reachable alongside the site.
        $this->get('/shop')->assertOk();
    }

    public function test_the_landing_page_shows_admin_managed_partners(): void
    {
        Partner::create([
            'name' => 'Acme Landing Partner',
            'logo_url' => 'https://cdn.example.com/acme.png',
            'website_url' => 'https://acme.example.com',
            'is_active' => true,
            'status' => 'published',
        ]);

        Partner::create([
            'name' => 'Hidden Landing Partner',
            'logo_url' => 'https://cdn.example.com/hidden.png',
            'is_active' => false,
            'status' => 'draft',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Acme Landing Partner')
            ->assertDontSee('Hidden Landing Partner');
    }
}
