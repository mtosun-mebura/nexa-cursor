<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyBillingProfile;
use App\Models\Module;
use App\Models\NexaSuiteBookingInvoice;
use App\Models\NexaSuiteMarketplaceSetting;
use App\Models\User;
use App\Models\WebsitePage;
use App\Modules\NexaTaxi\Models\DriverAvailability;
use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Services\CustomerMarketplaceBookingService;
use App\Modules\NexaTaxi\Services\RideDispatchService;
use App\Modules\NexaTaxi\Services\TaxiBookingNotificationService;
use App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService;
use App\Modules\NexaTaxi\Services\TaxiRidePaymentService;
use App\Services\ModuleDatabaseService;
use App\Services\NexaSuiteMarketplaceBillingService;
use App\Services\NexaTaxiBookingPricingService;
use App\Services\WebsiteBuilderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NexaSuiteMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'klant', 'guard_name' => 'web']);

        config(['database.connections.module_taxi' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);

        $this->mock(ModuleDatabaseService::class, function ($mock): void {
            $mock->shouldReceive('ensureModuleStorageReady')->with('taxi');
            $mock->shouldReceive('getModuleConnectionName')->with('taxi')->andReturn('module_taxi');
            $mock->shouldReceive('supportsModuleDatabases')->andReturn(true);
        });

        Schema::connection('module_taxi')->create('driver_availability', function (Blueprint $table) {
            $table->unsignedBigInteger('driver_id')->primary();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->boolean('is_online')->default(false);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->timestamp('location_updated_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('module_taxi')->create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('person_range')->nullable();
            $table->string('type')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::connection('module_taxi')->create('ride_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->unsignedBigInteger('customer_user_id')->nullable();
            $table->string('status', 32)->nullable();
            $table->string('source', 24)->default('booking');
            $table->string('payment_method', 32)->nullable();
            $table->string('payment_status', 32)->nullable();
            $table->string('pickup_address');
            $table->string('dropoff_address');
            $table->decimal('pickup_lat', 10, 7)->nullable();
            $table->decimal('pickup_lng', 10, 7)->nullable();
            $table->decimal('dropoff_lat', 10, 7)->nullable();
            $table->decimal('dropoff_lng', 10, 7)->nullable();
            $table->unsignedInteger('distance_meters')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('passengers')->default(1);
            $table->dateTime('pickup_at');
            $table->decimal('quoted_price', 10, 2)->nullable();
            $table->decimal('final_price', 10, 2)->nullable();
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->text('customer_note')->nullable();
            $table->dateTime('trip_started_at')->nullable();
            $table->dateTime('quote_expires_at')->nullable();
            $table->json('booking_payload')->nullable();
            $table->json('selected_offer_payload')->nullable();
            $table->timestamps();
        });
    }

    #[Test]
    public function central_booking_is_offered_to_nearby_tenants_without_claiming_one(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $this->seedOnlineDriversAtCompanyOffices();
        $page = WebsitePage::query()->create([
            'slug' => 'boek',
            'title' => 'Taxi boeken',
            'page_type' => 'custom',
            'company_id' => null,
            'is_active' => true,
        ]);

        $defaultConfig = app(NexaTaxiBookingPricingService::class)->getDefaultSectionConfig();
        $this->mock(WebsiteBuilderService::class, function ($mock) use ($defaultConfig): void {
            $mock->shouldReceive('resolveBookingModuleSection')->andReturn([
                'config' => $defaultConfig,
                'tenant_company_id' => null,
            ]);
        });
        $this->mock(NexaTaxiBookingPricingService::class, function ($mock) use ($defaultConfig, $vehicle): void {
            $mock->shouldReceive('getDefaultSectionConfig')->andReturn($defaultConfig);
            $mock->shouldReceive('mergeSectionConfig')->andReturn($defaultConfig);
            $mock->shouldReceive('buildQuotes')->andReturn([
                'offers' => [[
                    'id' => 'offer-1',
                    'vehicle_id' => $vehicle->id,
                    'price' => 42.5,
                ]],
            ]);
        });
        $this->mockDispatchStack();

        $response = $this->postJson(route('nexataxi.booking.submit'), [
            'page_id' => $page->id,
            'section_key' => 'component:taxi.boekingsmodule',
            'selected_offer_id' => 'offer-1',
            'distance_meters' => 5000,
            'duration_seconds' => 600,
            'passengers' => 1,
            'pickup_address' => 'Dam, Amsterdam',
            'dropoff_address' => 'Centraal Station, Amsterdam',
            'pickup_at' => now()->addHour()->toIso8601String(),
            'pickup_lat' => 52.373,
            'pickup_lng' => 4.893,
            'first_name' => 'Anna',
            'last_name' => 'Klant',
            'phone' => '0612345678',
            'payment_method' => 'driver',
        ]);

        $response->assertOk();
        $ride = RideRequest::on('module_taxi')->first();
        $this->assertNotNull($ride);
        $this->assertNull($ride->company_id);
        $this->assertSame(RideRequest::SOURCE_NEXA_SUITE, $ride->source);
        $this->assertTrue($ride->isNexaSuiteBooking());
        $this->assertTrue($ride->isUnclaimedMarketplaceBooking());
        $this->assertContains($near->id, $ride->marketplaceCandidateCompanyIds());
        $this->assertSame('nexa_suite', $ride->booking_payload['channel'] ?? null);
    }

    #[Test]
    public function algemene_booking_module_assigns_nearest_tenant_even_on_a_tenant_page(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $this->seedOnlineDriversAtCompanyOffices();
        $far = Company::query()->where('name', 'Taxi Maastricht')->first();
        $page = WebsitePage::query()->create([
            'slug' => 'home',
            'title' => 'Tenant site',
            'page_type' => 'home',
            'company_id' => $far->id,
            'is_active' => true,
        ]);
        $this->stubBookingQuotes($vehicle);
        $this->mockDispatchStack();

        $response = $this->postJson(route('nexataxi.booking.submit'), $this->bookingPayload($page->id, 'component:taxi.algemene_boekingsmodule'));

        $response->assertOk();
        $ride = RideRequest::on('module_taxi')->first();
        $this->assertNotNull($ride);
        $this->assertNull($ride->company_id);
        $this->assertContains($near->id, $ride->marketplaceCandidateCompanyIds());
        $this->assertNotContains($far->id, $ride->marketplaceCandidateCompanyIds());
        $this->assertSame(RideRequest::SOURCE_NEXA_SUITE, $ride->source);
    }

    #[Test]
    public function algemene_booking_is_offered_to_multiple_nearby_tenants(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $this->seedOnlineDriversAtCompanyOffices();
        $taxi = Module::query()->where('name', 'taxi')->first();
        $alsoNear = Company::query()->create([
            'name' => 'Taxi Amstelveen',
            'is_active' => true,
            'is_main' => false,
            'latitude' => 52.3089,
            'longitude' => 4.8503,
            'email' => 'amstelveen@taxi.test',
            'accepts_nexa_suite_bookings' => true,
        ]);
        $alsoNear->modules()->attach($taxi->id);
        Vehicle::on('module_taxi')->create([
            'company_id' => $alsoNear->id,
            'name' => 'Sedan West',
            'person_range' => '1-4',
            'active' => true,
        ]);
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 9010,
            'company_id' => $alsoNear->id,
            'is_online' => true,
            'lat' => 52.3089,
            'lng' => 4.8503,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);

        $page = WebsitePage::query()->create([
            'slug' => 'boek-multi',
            'title' => 'Taxi boeken',
            'page_type' => 'custom',
            'company_id' => null,
            'is_active' => true,
        ]);
        $this->stubBookingQuotes($vehicle);
        $this->mockDispatchStack();

        $response = $this->postJson(route('nexataxi.booking.submit'), $this->bookingPayload($page->id, 'component:taxi.algemene_boekingsmodule'));

        $response->assertOk();
        $ride = RideRequest::on('module_taxi')->first();
        $this->assertNotNull($ride);
        $this->assertNull($ride->company_id);
        $this->assertEqualsCanonicalizing(
            [$near->id, $alsoNear->id],
            $ride->marketplaceCandidateCompanyIds()
        );
        $this->assertSame(RideRequest::SOURCE_NEXA_SUITE, $ride->source);
        $this->assertSame(10.0, (float) ($ride->booking_payload['marketplace']['radius_km'] ?? 0));
    }

    #[Test]
    public function algemene_booking_respects_configured_marketplace_radius(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $this->seedOnlineDriversAtCompanyOffices();
        $taxi = Module::query()->where('name', 'taxi')->first();
        $outsideRadius = Company::query()->create([
            'name' => 'Taxi Haarlem',
            'is_active' => true,
            'is_main' => true,
            'latitude' => 52.3874,
            'longitude' => 4.6462,
            'email' => 'haarlem@taxi.test',
            'accepts_nexa_suite_bookings' => true,
        ]);
        $outsideRadius->modules()->attach($taxi->id);
        Vehicle::on('module_taxi')->create([
            'company_id' => $outsideRadius->id,
            'name' => 'Sedan Haarlem',
            'person_range' => '1-4',
            'active' => true,
        ]);
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 9020,
            'company_id' => $outsideRadius->id,
            'is_online' => true,
            'lat' => 52.3874,
            'lng' => 4.6462,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);

        $page = WebsitePage::query()->create([
            'slug' => 'boek-straal',
            'title' => 'Taxi boeken',
            'page_type' => 'custom',
            'company_id' => null,
            'is_active' => true,
        ]);
        $config = app(NexaTaxiBookingPricingService::class)->getDefaultSectionConfig();
        $config['logic']['marketplace_radius_km'] = 10;
        $this->stubBookingQuotes($vehicle, $config);
        $this->mockDispatchStack();

        $response = $this->postJson(route('nexataxi.booking.submit'), $this->bookingPayload($page->id, 'component:taxi.algemene_boekingsmodule'));

        $response->assertOk();
        $ride = RideRequest::on('module_taxi')->first();
        $this->assertNotNull($ride);
        $this->assertContains($near->id, $ride->marketplaceCandidateCompanyIds());
        $this->assertNotContains($outsideRadius->id, $ride->marketplaceCandidateCompanyIds());
        $this->assertSame(10.0, (float) ($ride->booking_payload['marketplace']['radius_km'] ?? 0));
    }

    #[Test]
    public function booking_module_v2_stays_on_the_page_tenant(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $far = Company::query()->where('name', 'Taxi Maastricht')->first();
        $farVehicle = Vehicle::on('module_taxi')->where('company_id', $far->id)->first();
        $page = WebsitePage::query()->create([
            'slug' => 'home',
            'title' => 'Tenant site',
            'page_type' => 'home',
            'company_id' => $far->id,
            'is_active' => true,
        ]);
        $this->stubBookingQuotes($farVehicle);
        $this->mockDispatchStack();

        $response = $this->postJson(route('nexataxi.booking.submit'), $this->bookingPayload($page->id, 'component:taxi.boekingsmodule_v2'));

        $response->assertOk();
        $ride = RideRequest::on('module_taxi')->first();
        $this->assertNotNull($ride);
        $this->assertSame($far->id, (int) $ride->company_id);
        $this->assertNotSame($near->id, (int) $ride->company_id);
        $this->assertNotSame(RideRequest::SOURCE_NEXA_SUITE, $ride->source);
    }

    #[Test]
    public function booking_module_v2_on_central_page_is_rejected(): void
    {
        [, $vehicle] = $this->twoTaxiTenants();
        $page = WebsitePage::query()->create([
            'slug' => 'boek',
            'title' => 'Taxi boeken',
            'page_type' => 'custom',
            'company_id' => null,
            'is_active' => true,
        ]);
        $this->stubBookingQuotes($vehicle);

        $response = $this->postJson(route('nexataxi.booking.submit'), $this->bookingPayload($page->id, 'component:taxi.boekingsmodule_v2'));

        $response->assertStatus(422);
        $this->assertNull(RideRequest::on('module_taxi')->first());
    }

    #[Test]
    public function nearby_taxis_endpoint_returns_idle_online_taxis_for_algemene_module(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 11,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.37,
            'lng' => 4.90,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 12,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.371,
            'lng' => 4.901,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => 12,
            'status' => RideRequest::STATUS_ACCEPTED,
            'pickup_address' => 'A',
            'dropoff_address' => 'B',
            'pickup_at' => \App\Modules\NexaTaxi\Support\ContractTransportTimezone::naiveUtcForWallClockQuery(
                now(\App\Modules\NexaTaxi\Support\ContractTransportTimezone::TIMEZONE)->addHours(3)
            ),
            'customer_name' => 'Later',
        ]);

        $response = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.37,
            'lng' => 4.90,
        ]));

        $response->assertOk();
        $vehicles = $response->json('vehicles');
        // Een rit over een paar uur verbergt de taxi nu niet.
        $this->assertCount(2, $vehicles);
        $this->assertFalse((bool) ($vehicles[0]['busy'] ?? true));
        $this->assertEqualsWithDelta(52.37, (float) $vehicles[0]['lat'], 0.002);
        $this->assertTrue((bool) $response->json('marketplace.dispatch_ready'));
        $this->assertGreaterThanOrEqual(1, (int) $response->json('marketplace.candidate_count'));
        $this->assertSame(3, (int) $response->json('marketplace.check_seconds'));
        $this->assertSame('#ea580c', $response->json('fleet_car_color'));
        $this->assertSame('#ea580c', $response->json('vehicles.0.color'));
    }

    #[Test]
    public function nearby_taxis_keeps_online_driver_with_past_accepted_contract_ride(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-10-25 21:46:00', 'UTC'));
        [$near, $vehicle] = $this->twoTaxiTenants();
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 41,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.2215,
            'lng' => 6.8937,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => 41,
            'status' => RideRequest::STATUS_ACCEPTED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Zeelandstraat 16',
            'dropoff_address' => 'OBS Roombeek',
            'pickup_at' => \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i:s', '2026-10-25 07:42:00', 'UTC'),
            'customer_name' => 'O.B.S. Roombeek',
        ]);

        $response = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.2215,
            'lng' => 6.8937,
            'radius_km' => 50,
        ]));

        $response->assertOk();
        $this->assertCount(1, $response->json('vehicles'));
        \Illuminate\Support\Carbon::setTestNow();
    }

    #[Test]
    public function nearby_taxis_keeps_contractant_driver_with_old_contract_ride_and_hides_an_active_one(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-10-26 09:10:00', 'UTC'));
        Role::firstOrCreate(['name' => 'chauffeur', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'contractant', 'guard_name' => 'web']);
        [$near, $vehicle] = $this->twoTaxiTenants();

        $idle = User::factory()->create(['company_id' => $near->id]);
        $idle->assignRole(['chauffeur', 'contractant']);
        $busy = User::factory()->create(['company_id' => $near->id]);
        $busy->assignRole(['chauffeur', 'contractant']);
        $plain = User::factory()->create(['company_id' => $near->id]);
        $plain->assignRole('chauffeur');

        foreach ([$idle, $busy, $plain] as $index => $driver) {
            DriverAvailability::on('module_taxi')->create([
                'driver_id' => $driver->id,
                'company_id' => $near->id,
                'vehicle_id' => $vehicle->id,
                'is_online' => true,
                'lat' => 52.2215 + ($index * 0.001),
                'lng' => 6.8937,
                'location_updated_at' => now()->subMinutes(30),
                'last_seen_at' => now(),
            ]);
        }

        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $idle->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Zeelandstraat 16',
            'dropoff_address' => 'OBS Roombeek',
            'pickup_at' => '2026-10-26 07:42:00',
            'customer_name' => 'O.B.S. Roombeek',
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $busy->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Maanstraat 58',
            'dropoff_address' => 'OBS Roombeek',
            'pickup_at' => '2026-10-26 07:51:00',
            'trip_started_at' => now()->subMinutes(20),
            'customer_name' => 'O.B.S. Roombeek',
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $plain->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => 'booking',
            'pickup_address' => 'Station',
            'dropoff_address' => 'Centrum',
            'pickup_at' => '2026-10-26 10:00:00',
            'customer_name' => 'Klant',
        ]);

        $response = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.2215,
            'lng' => 6.8937,
            'radius_km' => 50,
        ]));

        $response->assertOk();
        $ids = array_column($response->json('vehicles'), 'id');
        $publicId = substr(hash_hmac('sha256', 'taxi-driver-'.$idle->id, (string) config('app.key')), 0, 16);
        $busyId = substr(hash_hmac('sha256', 'taxi-driver-'.$busy->id, (string) config('app.key')), 0, 16);
        $plainId = substr(hash_hmac('sha256', 'taxi-driver-'.$plain->id, (string) config('app.key')), 0, 16);
        $this->assertContains($publicId, $ids);
        $this->assertNotContains($busyId, $ids);
        $this->assertNotContains($plainId, $ids);
        \Illuminate\Support\Carbon::setTestNow();
    }

    #[Test]
    public function nearby_taxis_shows_free_contract_driver_and_hides_a_current_ride(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-10-26 08:42:00', 'UTC'));
        Role::firstOrCreate(['name' => 'chauffeur', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'chauffeur-inkomsten', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'contractant', 'guard_name' => 'web']);
        [$near, $vehicle] = $this->twoTaxiTenants();

        Schema::connection('module_taxi')->create('ride_stops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ride_request_id');
            $table->string('stop_type', 32)->nullable();
            $table->string('status', 32)->nullable();
            $table->dateTime('planned_at')->nullable();
            $table->timestamps();
        });

        $free = User::factory()->create(['company_id' => $near->id]);
        $free->assignRole(['chauffeur', 'chauffeur-inkomsten', 'contractant']);
        $acceptedNow = User::factory()->create(['company_id' => $near->id]);
        $acceptedNow->assignRole(['chauffeur', 'chauffeur-inkomsten', 'contractant']);
        $contractNow = User::factory()->create(['company_id' => $near->id]);
        $contractNow->assignRole(['chauffeur', 'chauffeur-inkomsten', 'contractant']);

        foreach ([$free, $acceptedNow, $contractNow] as $index => $driver) {
            DriverAvailability::on('module_taxi')->create([
                'driver_id' => $driver->id,
                'company_id' => $near->id,
                'vehicle_id' => $vehicle->id,
                'is_online' => true,
                'lat' => 52.2215 + ($index * 0.001),
                'lng' => 6.8937,
                'location_updated_at' => now()->subHours(2),
                'last_seen_at' => now(),
            ]);
        }

        $finished = RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $free->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Zeelandstraat 16',
            'dropoff_address' => 'OBS Roombeek',
            'pickup_at' => '2026-10-26 07:42:00',
            'trip_started_at' => now()->subHours(2),
            'customer_name' => 'Afgerond',
        ]);
        \Illuminate\Support\Facades\DB::connection('module_taxi')->table('ride_stops')->insert([
            [
                'ride_request_id' => $finished->id,
                'stop_type' => 'pickup',
                'status' => 'completed',
                'planned_at' => '2026-10-26 07:42:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'ride_request_id' => $finished->id,
                'stop_type' => 'destination',
                'status' => 'completed',
                'planned_at' => '2026-10-26 08:05:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $free->id,
            'status' => RideRequest::STATUS_COMPLETED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Ochtend',
            'dropoff_address' => 'School',
            'pickup_at' => '2026-10-26 07:15:00',
            'customer_name' => 'Klaar',
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $free->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Middag',
            'dropoff_address' => 'Thuis',
            'pickup_at' => '2026-10-26 15:30:00',
            'customer_name' => 'Later',
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $acceptedNow->id,
            'status' => RideRequest::STATUS_ACCEPTED,
            'source' => 'booking',
            'pickup_address' => 'Nu',
            'dropoff_address' => 'Centrum',
            'pickup_at' => '2026-10-26 09:40:00',
            'customer_name' => 'Nu',
        ]);
        $currentContract = RideRequest::on('module_taxi')->create([
            'company_id' => $near->id,
            'driver_id' => $contractNow->id,
            'status' => RideRequest::STATUS_ASSIGNED,
            'source' => RideRequest::SOURCE_CONTRACT,
            'pickup_address' => 'Nu contract',
            'dropoff_address' => 'School',
            'pickup_at' => '2026-10-26 09:40:00',
            'customer_name' => 'Contract nu',
        ]);
        \Illuminate\Support\Facades\DB::connection('module_taxi')->table('ride_stops')->insert([
            'ride_request_id' => $currentContract->id,
            'stop_type' => 'pickup',
            'status' => 'planned',
            'planned_at' => '2026-10-26 09:40:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.2215,
            'lng' => 6.8937,
            'radius_km' => 50,
        ]));

        $response->assertOk();
        $ids = array_column($response->json('vehicles'), 'id');
        $publicId = static function (int $driverId): string {
            return substr(hash_hmac('sha256', 'taxi-driver-'.$driverId, (string) config('app.key')), 0, 16);
        };
        $this->assertContains($publicId($free->id), $ids);
        $this->assertNotContains($publicId($acceptedNow->id), $ids);
        $this->assertNotContains($publicId($contractNow->id), $ids);
        \Illuminate\Support\Carbon::setTestNow();
    }

    #[Test]
    public function nearby_taxis_includes_online_driver_with_stale_gps_but_fresh_last_seen(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 21,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.3705,
            'lng' => 4.9005,
            // GPS niet ververst (stilstand / accuracy-reject), wel recent heartbeat.
            'location_updated_at' => now()->subDays(14),
            'last_seen_at' => now()->subSeconds(30),
        ]);

        $response = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.37,
            'lng' => 4.90,
            'radius_km' => 10,
        ]));

        $response->assertOk();
        $this->assertCount(1, $response->json('vehicles'));
    }

    #[Test]
    public function customer_quote_counts_online_taxi_shown_on_map_when_company_has_no_active_vehicles(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        $vehicle->update(['active' => false]);
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 31,
            'company_id' => $near->id,
            'is_online' => true,
            'lat' => 52.371,
            'lng' => 4.901,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);

        $nearby = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.37,
            'lng' => 4.90,
            'radius_km' => 10,
        ]));
        $nearby->assertOk();
        $this->assertCount(1, $nearby->json('vehicles'));

        $quote = $this->customerQuoteAt(52.37, 4.90);
        $this->assertSame(1, $quote['marketplace']['candidate_count']);
        $this->assertTrue($quote['marketplace']['taxi_available']);
    }

    #[Test]
    public function online_taxi_stays_on_map_and_bookable_when_only_website_bookings_are_blocked(): void
    {
        $this->assertMarketplaceTaxiCountWithRestriction('bookings', 1);
    }

    #[Test]
    public function fully_blocked_company_is_hidden_from_map_and_quote(): void
    {
        $this->assertMarketplaceTaxiCountWithRestriction('full', 0);
    }

    private function assertMarketplaceTaxiCountWithRestriction(string $restriction, int $expected): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        CompanyBillingProfile::query()->create([
            'company_id' => $near->id,
            'billing_mode' => 'custom',
            'billing_email' => 'factuur@taxi.test',
            'access_restriction' => $restriction,
        ]);
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 32,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.371,
            'lng' => 4.901,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);

        $nearby = $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.algemene_boekingsmodule',
            'lat' => 52.37,
            'lng' => 4.90,
            'radius_km' => 10,
        ]));
        $nearby->assertOk();
        $this->assertCount($expected, $nearby->json('vehicles'));

        $quote = $this->customerQuoteAt(52.37, 4.90);
        $this->assertSame($expected, $quote['marketplace']['candidate_count']);
    }

    #[Test]
    public function nearby_taxis_endpoint_is_empty_for_tenant_v2_module(): void
    {
        [$near, $vehicle] = $this->twoTaxiTenants();
        DriverAvailability::on('module_taxi')->create([
            'driver_id' => 11,
            'company_id' => $near->id,
            'vehicle_id' => $vehicle->id,
            'is_online' => true,
            'lat' => 52.37,
            'lng' => 4.90,
            'location_updated_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->getJson(route('nexataxi.booking.nearby-taxis', [
            'section_key' => 'component:taxi.boekingsmodule_v2',
            'lat' => 52.37,
            'lng' => 4.90,
        ]))->assertOk()->assertJson(['vehicles' => []]);
    }

    #[Test]
    public function monthly_invoice_uses_fee_percent_and_ride_count_line(): void
    {
        Mail::fake();
        [$company] = $this->twoTaxiTenants();
        CompanyBillingProfile::query()->create([
            'company_id' => $company->id,
            'billing_mode' => 'custom',
            'billing_email' => 'factuur@taxi.test',
        ]);

        RideRequest::on('module_taxi')->create([
            'company_id' => $company->id,
            'status' => RideRequest::STATUS_COMPLETED,
            'source' => RideRequest::SOURCE_NEXA_SUITE,
            'pickup_address' => 'A',
            'dropoff_address' => 'B',
            'pickup_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(3),
            'quoted_price' => 100,
            'final_price' => 100,
            'customer_name' => 'Test',
        ]);
        RideRequest::on('module_taxi')->create([
            'company_id' => $company->id,
            'status' => RideRequest::STATUS_COMPLETED,
            'source' => RideRequest::SOURCE_NEXA_SUITE,
            'pickup_address' => 'C',
            'dropoff_address' => 'D',
            'pickup_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(8),
            'quoted_price' => 50,
            'customer_name' => 'Test 2',
        ]);

        NexaSuiteMarketplaceSetting::current()->update(['fee_percent' => 10, 'tax_rate_percent' => 21]);
        $period = now()->subMonthNoOverflow()->format('Y-m');
        $stats = app(NexaSuiteMarketplaceBillingService::class)->generateForPeriod($period, false, $company->id);

        $this->assertSame(1, $stats['generated']);
        $invoice = NexaSuiteBookingInvoice::query()->first();
        $this->assertNotNull($invoice);
        $this->assertSame(2, $invoice->ride_count);
        $this->assertEquals(150.0, (float) $invoice->rides_subtotal);
        $this->assertEquals(15.0, (float) $invoice->amount);
        $this->assertEquals(3.15, (float) $invoice->tax_amount);
        $this->assertEquals(18.15, (float) $invoice->total_amount);
        $this->assertStringContainsString('2 gereden ritten vanuit NEXA Suite', $invoice->line_items[0]['description'] ?? '');
    }

    #[Test]
    public function super_admin_can_open_nexa_suite_bookings_page_and_update_fee(): void
    {
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole('super-admin');

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.index'))
            ->assertOk()
            ->assertSee('NEXA Suite ritten', false);

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.procedure'))
            ->assertOk()
            ->assertSee('4-cijferige ophaalcode', false)
            ->assertSee('Klant opgehaald — voer code in', false);

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.settings'))
            ->assertOk()
            ->assertSee('Werkwijze marktplaats', false)
            ->assertSee('name="tax_rate_percent"', false)
            ->assertSee('step="1"', false)
            ->assertDontSee('value="21.00"', false);

        $this->actingAs($user)
            ->put(route('admin.nexa-suite-bookings.settings.update'), [
                'fee_percent' => 12,
                'allow_marketplace_network_owner' => 1,
                'auto_generate' => 1,
                'auto_send' => 1,
                'billing_day' => 2,
                'billing_time' => '07:00',
                'tax_rate_percent' => 21,
                'payment_terms_days' => 14,
                'dunning_first_interval_days' => 1,
                'dunning_interval_days' => 14,
                'invoice_number_prefix' => 'NSB',
                'invoice_title' => 'NEXA Suite boekingsfactuur',
            ])
            ->assertRedirect(route('admin.nexa-suite-bookings.settings'));

        $this->assertSame(12, (int) NexaSuiteMarketplaceSetting::current()->fee_percent);
        $this->assertTrue((bool) NexaSuiteMarketplaceSetting::current()->allow_marketplace_network_owner);
        $this->assertSame(21, (int) NexaSuiteMarketplaceSetting::current()->tax_rate_percent);
    }

    #[Test]
    public function super_admin_can_save_fee_minimum_settings_with_inline_validation(): void
    {
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole('super-admin');
        $base = [
            'fee_percent' => 10,
            'billing_day' => 2,
            'billing_time' => '07:00',
            'tax_rate_percent' => 21,
            'payment_terms_days' => 14,
            'dunning_first_interval_days' => 1,
            'dunning_interval_days' => 14,
            'invoice_number_prefix' => 'NSB',
        ];

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.settings'))
            ->assertOk()
            ->assertSee('Minimale fee (Mollie-kosten)', false)
            ->assertSee('name="fee_methods[ideal][fixed]"', false);

        $this->actingAs($user)
            ->from(route('admin.nexa-suite-bookings.settings'))
            ->put(route('admin.nexa-suite-bookings.settings.update'), $base + ['payout_fixed' => -1])
            ->assertSessionHasErrors('payout_fixed');

        $this->actingAs($user)
            ->put(route('admin.nexa-suite-bookings.settings.update'), $base + [
                'fee_minimum_enabled' => 1,
                'payout_fixed' => '0.40',
                'margin_fixed' => '0.05',
                'margin_percent' => '0',
                'fee_methods' => ['ideal' => ['fixed' => '0.35', 'percent' => '0']],
            ])
            ->assertRedirect(route('admin.nexa-suite-bookings.settings'));

        $cfg = app(\App\Services\Payout\MarketplaceFeeCalculator::class)->config();
        $this->assertSame(0.40, $cfg['payout_fixed']);
        $this->assertSame(0.35, $cfg['methods']['ideal']['fixed']);
        $this->assertSame(1.8, $cfg['methods']['creditcard']['percent']);
        // iDEAL 0,35 + 0,40 + 0,05 = 0,80 > 10% van €5.
        $this->assertSame(0.80, app(\App\Services\Payout\MarketplaceFeeCalculator::class)->calculate(5.0, 'ideal')['fee']);
    }

    #[Test]
    public function settings_page_shows_live_fee_overview_with_default_settings(): void
    {
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole('super-admin');
        NexaSuiteMarketplaceSetting::current()->update(['fee_percent' => 10]);

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.settings'))
            ->assertOk()
            ->assertSee('Overzicht fee en wat je overhoudt', false)
            ->assertSee('Bedragen excl. btw', false)
            // €15 iDEAL: fee 1,50 − (0,32 + 0,25) = 0,93 (6,2% van de rit).
            ->assertSee('€0,93', false)
            ->assertSee('6,2% van de rit', false)
            // €15 kaart: 1,50 − (0,52 + 0,25) = 0,73.
            ->assertSee('€0,73', false)
            // €100 kaart: 10,00 − (2,05 + 0,25) = 7,70.
            ->assertSee('€7,70', false)
            ->assertDontSee('eigen bedrag', false);

        // Eigen bedrag €3: minimum iDEAL 0,57 = kosten, dus houdt €0,00 over.
        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.settings', ['bedrag' => '3,00']))
            ->assertOk()
            ->assertSee('eigen bedrag', false)
            ->assertSee('minimum', false)
            ->assertSee('€0,57', false);

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.settings', ['bedrag' => 'abc']))
            ->assertOk()
            ->assertSee('Vul een bedrag in tussen', false);
    }

    #[Test]
    public function period_filter_accepts_month_picker_display_format(): void
    {
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole('super-admin');

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.index', ['period' => '08-2026']))
            ->assertOk()
            ->assertSee('data-kt-date-picker-type="month"', false)
            ->assertSee('ki-filled ki-calendar', false);

        $this->actingAs($user)
            ->get(route('admin.nexa-suite-bookings.invoices', ['period' => '08-2026']))
            ->assertOk()
            ->assertSee('data-kt-date-picker-type="month"', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function customerQuoteAt(float $lat, float $lng): array
    {
        $this->mock(NexaTaxiBookingPricingService::class, function ($mock): void {
            $mock->shouldReceive('getDefaultSectionConfig')->andReturn(['logic' => []]);
            $mock->shouldReceive('buildQuotes')->andReturn(['offers' => [['id' => 'offer-1', 'price' => 20.0]]]);
            $mock->shouldReceive('baseFareForPersonRange')->andReturn(20.0);
        });

        return app(CustomerMarketplaceBookingService::class)->quote([
            'distance_meters' => 5000,
            'duration_seconds' => 600,
            'passengers' => 1,
            'pickup_lat' => $lat,
            'pickup_lng' => $lng,
        ]);
    }

    /**
     * @return array{0: Company, 1: Vehicle}
     */
    private function twoTaxiTenants(): array
    {
        $taxi = Module::query()->create([
            'name' => 'taxi',
            'display_name' => 'Nexa Taxi',
            'version' => '1.0.0',
            'installed' => true,
            'active' => true,
        ]);

        $near = Company::query()->create([
            'name' => 'Taxi Amsterdam',
            'is_active' => true,
            'is_main' => true,
            'latitude' => 52.3676,
            'longitude' => 4.9041,
            'email' => 'amsterdam@taxi.test',
            'accepts_nexa_suite_bookings' => true,
        ]);
        $far = Company::query()->create([
            'name' => 'Taxi Maastricht',
            'is_active' => true,
            'is_main' => false,
            'latitude' => 50.8514,
            'longitude' => 5.6910,
            'accepts_nexa_suite_bookings' => true,
        ]);
        $near->modules()->attach($taxi->id);
        $far->modules()->attach($taxi->id);

        $vehicle = Vehicle::on('module_taxi')->create([
            'company_id' => $near->id,
            'name' => 'Sedan',
            'person_range' => '1-4',
            'active' => true,
        ]);
        Vehicle::on('module_taxi')->create([
            'company_id' => $far->id,
            'name' => 'Sedan Zuid',
            'person_range' => '1-4',
            'active' => true,
        ]);

        return [$near, $vehicle];
    }

    /**
     * Online chauffeurs bij vestigingscoördinaten — marketplace matcht op GPS, niet op kantoor.
     */
    private function seedOnlineDriversAtCompanyOffices(): void
    {
        $near = Company::query()->where('name', 'Taxi Amsterdam')->first();
        $far = Company::query()->where('name', 'Taxi Maastricht')->first();
        if (! $near || ! $far) {
            return;
        }

        $nearVehicle = Vehicle::on('module_taxi')->where('company_id', $near->id)->first();

        DriverAvailability::on('module_taxi')->updateOrCreate(
            ['driver_id' => 9001],
            [
                'company_id' => $near->id,
                'vehicle_id' => $nearVehicle?->id,
                'is_online' => true,
                'lat' => (float) $near->latitude,
                'lng' => (float) $near->longitude,
                'location_updated_at' => now(),
                'last_seen_at' => now(),
            ]
        );
        DriverAvailability::on('module_taxi')->updateOrCreate(
            ['driver_id' => 9002],
            [
                'company_id' => $far->id,
                'is_online' => true,
                'lat' => (float) $far->latitude,
                'lng' => (float) $far->longitude,
                'location_updated_at' => now(),
                'last_seen_at' => now(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    private function stubBookingQuotes(Vehicle $vehicle, ?array $config = null): void
    {
        $defaultConfig = $config ?? app(NexaTaxiBookingPricingService::class)->getDefaultSectionConfig();
        $this->mock(WebsiteBuilderService::class, function ($mock) use ($defaultConfig): void {
            $mock->shouldReceive('resolveBookingModuleSection')->andReturn([
                'config' => $defaultConfig,
                'tenant_company_id' => null,
            ]);
        });
        $this->mock(NexaTaxiBookingPricingService::class, function ($mock) use ($defaultConfig, $vehicle): void {
            $mock->shouldReceive('getDefaultSectionConfig')->andReturn($defaultConfig);
            $mock->shouldReceive('mergeSectionConfig')->andReturn($defaultConfig);
            $mock->shouldReceive('buildQuotes')->andReturn([
                'offers' => [[
                    'id' => 'offer-1',
                    'vehicle_id' => $vehicle->id,
                    'price' => 42.5,
                ]],
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingPayload(int $pageId, string $sectionKey): array
    {
        return [
            'page_id' => $pageId,
            'section_key' => $sectionKey,
            'selected_offer_id' => 'offer-1',
            'distance_meters' => 5000,
            'duration_seconds' => 600,
            'passengers' => 1,
            'pickup_address' => 'Dam, Amsterdam',
            'dropoff_address' => 'Centraal Station, Amsterdam',
            'pickup_at' => now()->addHour()->toIso8601String(),
            'pickup_lat' => 52.373,
            'pickup_lng' => 4.893,
            'first_name' => 'Anna',
            'last_name' => 'Klant',
            'phone' => '0612345678',
            'payment_method' => 'driver',
        ];
    }

    private function mockDispatchStack(): void
    {
        $this->mock(TaxiDispatchSettingsService::class, function ($mock): void {
            $mock->shouldReceive('customerEmailRequiredForBooking')->andReturn(false);
            $mock->shouldReceive('paymentOptionsForTenant')->andReturn([
                'booking' => false,
                'driver' => true,
            ]);
        });
        $this->mock(TaxiRidePaymentService::class, function ($mock): void {
            $mock->shouldReceive('validatePaymentMethodChoice')->andReturn(RideRequest::PAYMENT_METHOD_DRIVER);
        });
        $this->mock(RideDispatchService::class, function ($mock): void {
            $mock->shouldReceive('startDispatch');
            $mock->shouldReceive('startDispatchForCompanies');
        });
        $this->mock(TaxiBookingNotificationService::class, function ($mock): void {
            $mock->shouldReceive('notifyNewRide');
        });
    }
}
