<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FrontendTheme;
use App\Models\WebsitePage;
use App\Services\NexaTaxiWelcomePageService;
use App\Services\PublicSitemapBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NexaTaxiTenantWebsiteTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('website_pages') || ! Schema::hasTable('companies')) {
            $this->markTestSkipped('website_pages + companies required');
        }

        config([
            'app.url' => 'http://localhost:8085',
            'tenancy.central_domains' => ['localhost'],
            'nexa.app_store_url' => 'https://apps.apple.com/app/nexa-taxi/id000',
            'nexa.play_store_url' => 'https://play.google.com/store/apps/details?id=nl.nexataxi',
        ]);

        FrontendTheme::firstOrCreate(
            ['slug' => 'modern'],
            ['name' => 'Modern', 'is_active' => true]
        );

        $this->company = Company::query()->create([
            'name' => 'Nexa Taxi',
            'slug' => 'nexa-taxi-demo',
            'is_active' => true,
        ]);

        app(NexaTaxiWelcomePageService::class)->syncDefaultContent($this->company);
    }

    #[Test]
    public function nexataxi_host_serves_booking_home_with_seo_and_store_buttons(): void
    {
        $response = $this->get('http://nexataxi.nl/');

        $response->assertOk();
        $response->assertSee('Taxi boeken online', false);
        $response->assertSee('Boek direct een taxi.', false);
        $response->assertSee('data-nexataxi-app-booking-tip', false);
        $response->assertSee('Live status in de Nexa Taxi-app', false);
        $response->assertSee('updates per WhatsApp en e-mail', false);
        $response->assertSee('data-nexataxi-booking-module', false);
        $response->assertSee('data-booking-app-store-bar', false);
        $response->assertSee('lg:hidden', false);
        $response->assertSee('App Store', false);
        $response->assertSee('Google Play', false);
        $response->assertSee('Mijn boekingen', false);
        $response->assertSee('/login?intended=', false);
        $response->assertDontSee('Direct taxi boeken', false);
        $response->assertSee('rel="canonical"', false);
        $response->assertSee('nexataxi.nl/', false);
        $response->assertSee('application/ld+json', false);
        $home = WebsitePage::query()
            ->where('company_id', $this->company->id)
            ->where('slug', 'home')
            ->first();
        $this->assertNotNull($home);
        $this->assertSame('Boeken', $home->menu_title);
        $this->assertStringContainsString('taxi', mb_strtolower((string) $home->meta_description));
        $sections = $home->getHomeSections();
        $hero = $sections['hero'] ?? [];
        $this->assertSame('', (string) ($hero['cta_primary_text'] ?? ''));
        $this->assertStringContainsString('hero-banner-light.jpg', (string) ($hero['background_image_url'] ?? ''));
        $this->assertStringContainsString('hero-banner-dark.jpg', (string) ($hero['background_image_url_dark'] ?? ''));
        $booking = $sections['component:taxi.algemene_boekingsmodule'] ?? [];
        $this->assertSame('90%', (string) data_get($booking, 'style.container_max_width'));
        $response->assertSee('name="description"', false);
    }

    #[Test]
    public function mijn_boekingen_redirects_guests_to_login(): void
    {
        $this->get('http://nexataxi.nl/mijn-boekingen')
            ->assertRedirect(NexaTaxiWelcomePageService::bookingsLoginUrl());
    }

    #[Test]
    public function contact_page_is_available(): void
    {
        $contact = $this->get('http://nexataxi.nl/contact');
        $contact->assertOk();
        $contact->assertSee('Contact', false);
        $contact->assertSee('email_template', false);
    }

    #[Test]
    public function sitemap_on_nexataxi_lists_lean_menu_pages(): void
    {
        app()->instance('resolved_tenant_id', $this->company->id);

        $xml = app(PublicSitemapBuilder::class)->toXml($this->company->id);

        $this->assertStringContainsString('/mijn-boekingen', $xml);
        $this->assertStringContainsString('/contact', $xml);
        $this->assertStringNotContainsString('/hoe-het-werkt', $xml);
        $this->assertStringNotContainsString('/aansluiten', $xml);
        $this->assertStringNotContainsString('/contractvervoer', $xml);
        $this->assertStringNotContainsString('/prijzen', $xml);
    }
}
