<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\CompanyDomain;
use App\Models\FrontendTheme;
use App\Models\WebsitePage;
use App\Services\NexaTaxiWelcomePageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NexaTaxiWelcomePageServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function ensure_creates_booking_bookings_and_contact_pages(): void
    {
        if (! Schema::hasTable('website_pages') || ! Schema::hasTable('companies')) {
            $this->markTestSkipped('website_pages + companies required');
        }

        FrontendTheme::firstOrCreate(
            ['slug' => 'modern'],
            ['name' => 'Modern', 'is_active' => true]
        );

        $company = Company::query()->create([
            'name' => 'Nexa Taxi',
            'slug' => 'nexa-taxi-demo',
            'is_active' => true,
        ]);

        $pages = app(NexaTaxiWelcomePageService::class)->ensureMarketingPagesExist($company);

        $this->assertGreaterThanOrEqual(3, $pages->count());
        $this->assertTrue(
            CompanyDomain::query()->where('company_id', $company->id)->where('host', 'nexataxi.nl')->exists()
        );
        $this->assertTrue(
            CompanyDomain::query()->where('company_id', $company->id)->where('host', 'www.nexataxi.nl')->exists()
        );

        $home = WebsitePage::query()
            ->where('company_id', $company->id)
            ->where('slug', 'home')
            ->first();
        $this->assertNotNull($home);
        $this->assertSame('home', $home->page_type);
        $this->assertSame('Boeken', $home->menu_title);
        $this->assertStringContainsString('Taxi boeken', (string) $home->title);
        $this->assertContains(
            NexaTaxiWelcomePageService::HOME_BOOKING_SECTION_KEY,
            $home->getHomeSections()['section_order'] ?? []
        );
        $booking = $home->getHomeSections()[NexaTaxiWelcomePageService::HOME_BOOKING_SECTION_KEY] ?? [];
        $this->assertTrue(! empty($booking['app_links']['enabled']));

        foreach (['mijn-boekingen', 'contact'] as $slug) {
            $this->assertNotNull(
                WebsitePage::query()->where('company_id', $company->id)->where('slug', $slug)->first(),
                "Missing page {$slug}"
            );
        }

        $contact = WebsitePage::query()
            ->where('company_id', $company->id)
            ->where('slug', 'contact')
            ->first();
        $this->assertContains('email_template', $contact->getHomeSections()['section_order'] ?? []);
    }

    #[Test]
    public function sync_hides_legacy_marketing_pages_from_menu(): void
    {
        if (! Schema::hasTable('website_pages') || ! Schema::hasTable('companies')) {
            $this->markTestSkipped('website_pages + companies required');
        }

        FrontendTheme::firstOrCreate(
            ['slug' => 'modern'],
            ['name' => 'Modern', 'is_active' => true]
        );

        $company = Company::query()->create([
            'name' => 'Nexa Taxi',
            'slug' => 'nexa-taxi-demo',
            'is_active' => true,
        ]);

        $service = app(NexaTaxiWelcomePageService::class);
        $service->ensureMarketingPagesExist($company);
        // Seed a legacy page that used to be in the menu.
        WebsitePage::query()->create([
            'company_id' => $company->id,
            'slug' => 'hoe-het-werkt',
            'title' => 'Hoe het werkt',
            'menu_title' => 'Hoe het werkt',
            'page_type' => 'custom',
            'is_active' => true,
            'show_in_menu' => true,
            'sort_order' => 9,
            'home_sections' => [],
        ]);

        $service->syncDefaultContent($company);

        $legacy = WebsitePage::query()
            ->where('company_id', $company->id)
            ->where('slug', 'hoe-het-werkt')
            ->first();
        $this->assertNotNull($legacy);
        $this->assertFalse((bool) $legacy->show_in_menu);
        $this->assertFalse((bool) $legacy->is_active);

        $this->assertSame(
            0,
            WebsitePage::query()
                ->whereNull('company_id')
                ->where('slug', 'mijn-boekingen')
                ->count()
        );
        $this->assertSame(
            1,
            WebsitePage::query()
                ->where('company_id', $company->id)
                ->where('slug', 'mijn-boekingen')
                ->where('show_in_menu', true)
                ->count()
        );
    }
}
