<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\WebsitePage;
use App\Modules\NexaTaxi\Controllers\TaxiBookingPaymentController;
use App\Modules\NexaTaxi\Jobs\NotifyNewTaxiBookingJob;
use App\Modules\NexaTaxi\Jobs\StartRideDispatchJob;
use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Services\TaxiBookingNotificationService;
use App\Modules\NexaTaxi\Services\TaxiCustomerLoginCodeService;
use App\Modules\NexaTaxi\Support\RidePlaceName;
use App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService;
use App\Modules\NexaTaxi\Services\TaxiRidePaymentService;
use App\Services\CompanyEntitlementService;
use App\Services\ModuleDatabaseService;
use App\Services\NearestTaxiTenantResolver;
use App\Services\NexaTaxiBookingPricingService;
use App\Services\PlatformBilling\TenantBillingAccessService;
use App\Services\WebsiteBuilderService;
use App\Support\TenantPackageCapability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class NexaTaxiBookingController extends Controller
{
    public function __construct(
        protected NexaTaxiBookingPricingService $pricing,
        protected ModuleDatabaseService $moduleDb,
        protected WebsiteBuilderService $websiteBuilder
    ) {}

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page_id' => 'nullable|integer',
            'section_key' => 'nullable|string|max:120',
            'module' => 'nullable|string|max:64',
            'distance_meters' => 'required|integer|min:0',
            'duration_seconds' => 'required|integer|min:0',
            'passengers' => 'required|integer|min:1|max:20',
            'return_trip' => 'nullable|boolean',
            'pickup_at' => 'nullable|date',
            'waiting_minutes' => 'nullable|numeric|min:0',
            'baggage' => 'nullable|array',
            'baggage.*' => 'nullable|integer|min:0|max:20',
            'special_baggage' => 'nullable|array',
            'special_baggage.*' => 'nullable|integer|min:0|max:20',
            'pickup_lat' => 'nullable|numeric',
            'pickup_lng' => 'nullable|numeric',
        ]);

        $resolved = $this->resolveSectionConfig(
            isset($data['page_id']) ? (int) $data['page_id'] : null,
            isset($data['section_key']) ? (string) $data['section_key'] : 'component:taxi.boekingsmodule',
            isset($data['module']) ? trim((string) $data['module']) : null
        );
        // Prijsindicatie mag zonder online taxi (HQ-/platformtarief); boeken eist wél chauffeurs.
        $marketplace = $this->resolveMarketplaceAssignment($resolved, $data, requireOnlineDrivers: false);
        if ($marketplace['error']) {
            return $marketplace['error'];
        }
        $resolved = $marketplace['resolved'];
        $companyId = $resolved['tenant_company_id'] ?? null;
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;
        $bookingBlock = $this->bookingAccessDeniedResponse($company);
        if ($bookingBlock) {
            return $bookingBlock;
        }
        // Marktplaats-rit blijft unclaimed (tenant_company_id null); prijsindicatie gebruikt tarieven van de dichtstbijzijnde kandidaat.
        $quotes = $this->pricing->buildQuotes(
            $resolved['config'],
            $data,
            $this->pricingCompanyIdForQuotes($resolved)
        );

        $entitlements = app(CompanyEntitlementService::class);
        if (! $entitlements->allows($company, TenantPackageCapability::WEBSITE_BOOKING)) {
            return $entitlements->jsonDenied($company, TenantPackageCapability::WEBSITE_BOOKING);
        }
        $paymentOptions = app(TaxiDispatchSettingsService::class)
            ->paymentOptionsForTenant(is_numeric($companyId) ? (int) $companyId : null);

        $payload = [
            'success' => true,
            'data' => $quotes,
            'payment' => $paymentOptions,
        ];
        if (! empty($resolved['marketplace'])) {
            $payload['marketplace'] = $resolved['marketplace'];
        }

        return response()->json($payload);
    }

    public function nearbyTaxis(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'radius_km' => 'nullable|numeric|min:1|max:200',
            'section_key' => 'nullable|string|max:120',
            'page_id' => 'nullable|integer',
            'module' => 'nullable|string|max:64',
        ]);
        $sectionKey = isset($data['section_key']) ? (string) $data['section_key'] : '';

        $lat = isset($data['lat']) && is_numeric($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) && is_numeric($data['lng']) ? (float) $data['lng'] : null;
        if (($lat === null) !== ($lng === null)) {
            $lat = null;
            $lng = null;
        }
        $resolved = $this->resolveSectionConfig(
            isset($data['page_id']) ? (int) $data['page_id'] : null,
            $sectionKey,
            isset($data['module']) ? trim((string) $data['module']) : null
        );
        $company = ! empty($resolved['tenant_company_id'])
            ? Company::query()->find((int) $resolved['tenant_company_id'])
            : null;
        $fleet = app(\App\Services\TenantBookingLiveFleetService::class);
        $isMarketplace = $fleet->isMarketplaceSection($sectionKey);
        $dispatchSettings = app(\App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService::class);
        // Marktplaats-kaart: admin Dispatch → Marktplaats kaart-radius (los van network radius).
        $mapRadiusKm = (float) $dispatchSettings->marketplaceMapRadiusKm(
            $company?->id
        );
        $requestRadiusKm = isset($data['radius_km']) && is_numeric($data['radius_km'])
            ? \App\Services\NearestTaxiTenantResolver::normalizeRadiusKm($data['radius_km'])
            : null;
        $configRadiusKm = NearestTaxiTenantResolver::normalizeRadiusKm(
            $resolved['config']['logic']['marketplace_radius_km'] ?? null
        );
        if ($isMarketplace) {
            $radiusKm = $mapRadiusKm;
        } elseif ($requestRadiusKm !== null) {
            $radiusKm = $requestRadiusKm;
        } else {
            $radiusKm = $configRadiusKm;
        }
        $fleetCarColor = $this->normalizeBookingFleetCarColor(
            $resolved['config']['logic']['live_fleet_car_color'] ?? null
        );
        if ($isMarketplace) {
            $vehicles = app(\App\Services\NearbyAvailableTaxiFleetService::class)->vehicles($lat, $lng, $radiusKm);
            $vehicles = array_map(static function (array $vehicle) use ($fleetCarColor): array {
                $vehicle['color'] = $fleetCarColor;

                return $vehicle;
            }, $vehicles);
        } else {
            $vehicles = $fleet->vehiclesForSection(
                $sectionKey,
                $resolved['config'] ?? [],
                $company,
                $lat,
                $lng
            );
        }

        $appDemo = app(\App\Modules\NexaTaxi\Services\TaxiAppDemoModeService::class);
        $demoMode = $appDemo->isEnabled();
        if ($demoMode) {
            $demoVehicles = $appDemo->vehiclesForNearby($lat, $lng, $radiusKm ?? 80.0);
            $seen = [];
            foreach ($vehicles as $vehicle) {
                $seen[(string) ($vehicle['id'] ?? '')] = true;
            }
            foreach ($demoVehicles as $demoVehicle) {
                $id = (string) ($demoVehicle['id'] ?? '');
                if ($id === '' || isset($seen[$id])) {
                    continue;
                }
                $demoVehicle['color'] = $fleetCarColor;
                $vehicles[] = $demoVehicle;
                $seen[$id] = true;
            }
        }

        $payload = [
            'vehicles' => $vehicles,
            'radius_km' => $radiusKm,
            'fleet_car_color' => $fleetCarColor,
            'server_now' => now()->toIso8601String(),
            'demo_mode' => $demoMode,
        ];

        if ($isMarketplace) {
            $dispatchReady = false;
            $candidateCount = 0;
            if ($lat !== null && $lng !== null) {
                $matches = app(NearestTaxiTenantResolver::class)->resolveNearby(
                    $lat,
                    $lng,
                    NearestTaxiTenantResolver::MARKETPLACE_MAX_TENANTS,
                    $configRadiusKm
                );
                $candidateCount = count($matches);
                $dispatchReady = $candidateCount > 0;
            }
            $payload['marketplace'] = [
                'dispatch_ready' => $dispatchReady,
                'candidate_count' => $candidateCount,
                'radius_km' => $configRadiusKm,
                'check_seconds' => max(
                    1,
                    min(30, (int) ($resolved['config']['logic']['marketplace_availability_check_seconds'] ?? 3))
                ),
            ];
        }

        return response()->json($payload);
    }

    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page_id' => 'nullable|integer',
            'section_key' => 'nullable|string|max:120',
            'module' => 'nullable|string|max:64',
            'return_url' => 'nullable|string|max:2000',
            'selected_offer_id' => 'required|string|max:120',
            'distance_meters' => 'required|integer|min:0',
            'duration_seconds' => 'required|integer|min:0',
            'passengers' => 'required|integer|min:1|max:20',
            'return_trip' => 'nullable|boolean',
            'pickup_address' => 'required|string|max:500',
            'dropoff_address' => 'required|string|max:500',
            'pickup_place_name' => 'nullable|string|max:160',
            'dropoff_place_name' => 'nullable|string|max:160',
            'pickup_at' => 'required|date',
            'pickup_lat' => 'nullable|numeric',
            'pickup_lng' => 'nullable|numeric',
            'dropoff_lat' => 'nullable|numeric',
            'dropoff_lng' => 'nullable|numeric',
            'remarks' => 'nullable|string|max:2000',
            'first_name' => 'required|string|min:2|max:100',
            'last_name' => 'required|string|min:2|max:100',
            'email' => 'nullable|email|max:255',
            'create_account' => 'nullable|boolean',
            'phone' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! $this->isBookingPhoneValid(trim($value))) {
                        $fail('Het telefoonnummer is ongeldig.');
                    }
                },
            ],
            'baggage' => 'nullable|array',
            'baggage.*' => 'nullable|integer|min:0|max:20',
            'special_baggage' => 'nullable|array',
            'special_baggage.*' => 'nullable|integer|min:0|max:20',
            'stopovers' => 'nullable|array',
            'stopovers.*' => 'nullable|string|max:500',
            'return_at' => 'nullable|date',
            'payment_method' => 'nullable|string|in:booking,driver',
        ]);

        $resolved = $this->resolveSectionConfig(
            isset($data['page_id']) ? (int) $data['page_id'] : null,
            isset($data['section_key']) ? (string) $data['section_key'] : 'component:taxi.boekingsmodule',
            isset($data['module']) ? trim((string) $data['module']) : null
        );
        $marketplace = $this->resolveMarketplaceAssignment($resolved, $data);
        if ($marketplace['error']) {
            return $marketplace['error'];
        }
        $resolved = $marketplace['resolved'];
        $bookingCompany = ! empty($resolved['tenant_company_id'])
            ? Company::query()->find((int) $resolved['tenant_company_id'])
            : null;
        $bookingBlock = $this->bookingAccessDeniedResponse($bookingCompany);
        if ($bookingBlock) {
            return $bookingBlock;
        }
        $entitlements = app(CompanyEntitlementService::class);
        if (! $entitlements->allows($bookingCompany, TenantPackageCapability::WEBSITE_BOOKING)) {
            return $entitlements->jsonDenied($bookingCompany, TenantPackageCapability::WEBSITE_BOOKING);
        }
        $sectionConfig = $resolved['config'];
        $quotes = $this->pricing->buildQuotes(
            $sectionConfig,
            $data,
            $this->pricingCompanyIdForQuotes($resolved)
        );
        $selected = collect($quotes['offers'] ?? [])->firstWhere('id', (string) $data['selected_offer_id']);
        if (! $selected) {
            return response()->json([
                'success' => false,
                'message' => 'De geselecteerde aanbieding is niet meer geldig.',
            ], 422);
        }

        $conn = $this->moduleDb->getModuleConnectionName('taxi');
        $customerName = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
        $vehicleId = isset($selected['vehicle_id']) && is_numeric($selected['vehicle_id'])
            ? (int) $selected['vehicle_id']
            : null;
        $isMarketplace = ! empty($resolved['marketplace']);

        // Fallback: bij person-range kan vehicle_id ontbreken; kies dan een actief voertuig in die range.
        // Altijd scopen op de tenant van de website waarop geboekt wordt, anders kan hier per ongeluk
        // een voertuig (en dus company_id) van een andere tenant gekozen worden.
        // Marketplace: geen auto toewijzen tot een centrale de rit accepteert.
        if (! $isMarketplace && $vehicleId === null) {
            $personRange = isset($selected['person_range']) ? trim((string) $selected['person_range']) : '';
            $vehicleQuery = Vehicle::on($conn)->where('active', true);
            if (! empty($resolved['tenant_company_id'])) {
                $vehicleQuery->where('company_id', (int) $resolved['tenant_company_id']);
            }
            if ($personRange !== '') {
                $vehicleQuery->where('person_range', $personRange);
            }
            $fallbackVehicle = $vehicleQuery->orderBy('name')->first();
            if ($fallbackVehicle) {
                $vehicleId = (int) $fallbackVehicle->id;
            }
        }

        $resolvedVehicle = (! $isMarketplace && $vehicleId) ? Vehicle::on($conn)->find($vehicleId) : null;
        $companyId = $resolvedVehicle?->company_id ? (int) $resolvedVehicle->company_id : null;
        if (($companyId === null || $companyId <= 0) && ! $isMarketplace && ! empty($resolved['tenant_company_id'])) {
            $companyId = (int) $resolved['tenant_company_id'];
        }
        if ($isMarketplace) {
            $vehicleId = null;
            $companyId = null;
        }

        $dispatchSettings = app(TaxiDispatchSettingsService::class);
        $submittedEmail = trim((string) ($data['email'] ?? ''));
        $wantsAccount = $request->boolean('create_account');
        $notificationCompanyId = $this->resolveNotificationCompanyId($companyId, $resolved);
        $bookingAsLoggedInCustomer = $this->bookingActsAsLoggedInCustomer($notificationCompanyId);
        $email = $submittedEmail;

        if ($bookingAsLoggedInCustomer) {
            $authEmail = trim((string) (auth()->user()->email ?? ''));
            if ($authEmail !== '') {
                $email = $authEmail;
            }
        }

        if ($dispatchSettings->customerEmailRequiredForBooking($companyId) && $email === '' && ! $bookingAsLoggedInCustomer) {
            return response()->json([
                'success' => false,
                'message' => 'E-mailadres is verplicht.',
                'errors' => ['email' => ['E-mailadres is verplicht.']],
            ], 422);
        }

        if ($wantsAccount && $submittedEmail === '' && ! $bookingAsLoggedInCustomer) {
            return response()->json([
                'success' => false,
                'message' => 'E-mailadres is verplicht om een account aan te maken.',
                'errors' => ['email' => ['E-mailadres is verplicht om een account aan te maken.']],
            ], 422);
        }

        $accountEmail = $bookingAsLoggedInCustomer ? $email : $submittedEmail;
        $existingUser = $this->findExistingCustomerByEmail($accountEmail, $notificationCompanyId);

        $createdCustomer = null;
        $linkedExistingCustomer = null;
        $loginCodeEmailSent = false;
        $pendingLoginCodeSend = null;
        $loginUrl = route('login', [
            'code_login' => 1,
            'email' => $accountEmail,
            'intended' => route('taxi.portal.dashboard'),
        ]);

        if (! $bookingAsLoggedInCustomer && $wantsAccount && $accountEmail !== '') {
            if ($existingUser) {
                $linkedExistingCustomer = $existingUser;
                $pendingLoginCodeSend = [
                    'user' => $existingUser,
                    'company_id' => $notificationCompanyId,
                    'login_url' => $loginUrl,
                    'mail_type' => \App\Models\TenantCustomerEmail::TYPE_LOGIN_CODE,
                ];
            } else {
                $createdCustomer = User::query()->create([
                    'first_name' => (string) ($data['first_name'] ?? ''),
                    'last_name' => (string) ($data['last_name'] ?? ''),
                    'email' => $accountEmail,
                    'phone' => (string) ($data['phone'] ?? ''),
                    'company_id' => $notificationCompanyId,
                    'password' => Str::password(64),
                    'password_must_be_set' => true,
                    'email_verified_at' => null,
                    'is_active' => true,
                ]);

                $role = Role::firstOrCreate(['name' => 'klant', 'guard_name' => 'web']);
                $registrar = app(PermissionRegistrar::class);
                $previousTeamId = $registrar->getPermissionsTeamId();
                $registrar->setPermissionsTeamId($notificationCompanyId);
                $createdCustomer->assignRole($role);
                $createdCustomer->unsetRelation('roles');
                $registrar->setPermissionsTeamId($previousTeamId);
                $registrar->forgetCachedPermissions();

                $pendingLoginCodeSend = [
                    'user' => $createdCustomer,
                    'company_id' => $notificationCompanyId,
                    'login_url' => $loginUrl,
                    'mail_type' => \App\Models\TenantCustomerEmail::TYPE_WELCOME,
                ];
            }
        }

        $customerUserForRide = $bookingAsLoggedInCustomer
            ? auth()->user()
            : ($createdCustomer ?? $linkedExistingCustomer);

        $paymentService = app(TaxiRidePaymentService::class);
        try {
            $paymentMethod = $paymentService->validatePaymentMethodChoice(
                isset($data['payment_method']) ? (string) $data['payment_method'] : null,
                $companyId
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'errors' => $e->errors(),
            ], 422);
        }

        $payAtBooking = $paymentMethod === RideRequest::PAYMENT_METHOD_BOOKING;
        $initialStatus = $payAtBooking
            ? RideRequest::STATUS_PENDING_PAYMENT
            : RideRequest::STATUS_PENDING_DISPATCH;
        $paymentStatus = $payAtBooking
            ? RideRequest::PAYMENT_STATUS_PENDING
            : ($paymentMethod === RideRequest::PAYMENT_METHOD_DRIVER
                ? RideRequest::PAYMENT_STATUS_NOT_REQUIRED
                : null);
        $stopovers = array_values(array_filter(array_map(
            fn ($s) => is_string($s) ? trim($s) : '',
            $data['stopovers'] ?? []
        )));

        $routeAddresses = array_values(array_filter([
            trim((string) ($data['pickup_address'] ?? '')),
            ...$stopovers,
            trim((string) ($data['dropoff_address'] ?? '')),
        ]));

        $payload = [
            'stopovers' => $stopovers,
            'route_addresses' => $routeAddresses,
            'step_data' => [
                'distance_meters' => $data['distance_meters'],
                'duration_seconds' => $data['duration_seconds'],
                'return_trip' => ! empty($data['return_trip']),
                'return_at' => $data['return_at'] ?? null,
                'baggage' => $data['baggage'] ?? [],
                'special_baggage' => $data['special_baggage'] ?? [],
                'remarks' => $data['remarks'] ?? '',
                'stopovers' => $stopovers,
                'route_addresses' => $routeAddresses,
            ],
            'pricing' => $quotes,
        ];
        $pickupPlace = RidePlaceName::distinct($data['pickup_place_name'] ?? null, $data['pickup_address'] ?? '');
        $dropoffPlace = RidePlaceName::distinct($data['dropoff_place_name'] ?? null, $data['dropoff_address'] ?? '');
        if ($pickupPlace !== null) {
            $payload['pickup_place_name'] = $pickupPlace;
        }
        if ($dropoffPlace !== null) {
            $payload['dropoff_place_name'] = $dropoffPlace;
        }
        if (! empty($resolved['marketplace'])) {
            $payload['channel'] = RideRequest::SOURCE_NEXA_SUITE;
            $marketplace = $resolved['marketplace'];
            if (! isset($marketplace['channel']) || trim((string) $marketplace['channel']) === '') {
                $marketplace['channel'] = 'website';
            }
            $payload['marketplace'] = $marketplace;
        }

        $rideCompanyId = ($companyId !== null && $companyId > 0) ? $companyId : $notificationCompanyId;

        $rideCustomerEmail = $bookingAsLoggedInCustomer ? $email : $submittedEmail;

        $rideData = [
            'company_id' => $rideCompanyId,
            'vehicle_id' => $vehicleId,
            'driver_id' => null,
            'status' => $initialStatus,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'pickup_address' => $data['pickup_address'],
            'dropoff_address' => $data['dropoff_address'],
            'pickup_lat' => $data['pickup_lat'] ?? null,
            'pickup_lng' => $data['pickup_lng'] ?? null,
            'dropoff_lat' => $data['dropoff_lat'] ?? null,
            'dropoff_lng' => $data['dropoff_lng'] ?? null,
            'distance_meters' => $data['distance_meters'],
            'duration_seconds' => $data['duration_seconds'],
            'passengers' => $data['passengers'],
            'pickup_at' => $data['pickup_at'],
            'quoted_price' => $selected['price'] ?? null,
            'customer_name' => $customerName,
            'customer_email' => $rideCustomerEmail !== '' ? $rideCustomerEmail : null,
            'customer_phone' => $data['phone'],
            'customer_note' => $data['remarks'] ?? null,
            'quote_expires_at' => now()->addHours(12),
            'booking_payload' => $payload,
            'selected_offer_payload' => $selected,
        ];
        if (Schema::connection($conn)->hasColumn('ride_requests', 'source')) {
            $rideData['source'] = ! empty($resolved['marketplace'])
                ? RideRequest::SOURCE_NEXA_SUITE
                : RideRequest::SOURCE_BOOKING;
        }
        if (Schema::connection($conn)->hasColumn('ride_requests', 'customer_user_id')) {
            $rideData['customer_user_id'] = $customerUserForRide ? (int) $customerUserForRide->id : null;
        }
        if (! empty($data['return_trip']) && ! empty($data['return_at'])
            && Schema::connection($conn)->hasColumn('ride_requests', 'return_at')) {
            $rideData['return_at'] = $data['return_at'];
        }
        $ride = RideRequest::on($conn)->create($rideData);

        // Succes: eventuele bewaarde boeking opruimen.
        $request->session()->forget('nexataxi.pending_booking');

        $marketplaceCompanyIds = array_values(array_filter(array_map(
            'intval',
            $resolved['marketplace']['candidate_company_ids'] ?? []
        )));
        if (! $payAtBooking) {
            if ($marketplaceCompanyIds !== []) {
                StartRideDispatchJob::dispatchWhenCommitted($conn, (int) $ride->id, 0, $marketplaceCompanyIds, false);
            } elseif ($rideCompanyId && $rideCompanyId > 0) {
                StartRideDispatchJob::dispatchWhenCommitted($conn, (int) $ride->id, (int) $rideCompanyId);
            }
        }

        $checkoutUrl = null;
        if ($payAtBooking) {
            try {
                $price = (float) ($selected['price'] ?? 0);
                if ($price < 0.01) {
                    throw new \RuntimeException('Ongeldig bedrag voor betaling.');
                }
                $paymentResult = $paymentService->createBookingPayment($conn, $ride, $price);
                $checkoutUrl = $paymentResult['checkout_url'];
            } catch (\Throwable $e) {
                Log::warning('Boeking opgeslagen, Mollie-betaling mislukt.', [
                    'ride_request_id' => $ride->id,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'De betaling kon niet worden gestart. Probeer het opnieuw of kies betalen in de taxi.',
                ], 422);
            }
        }

        $loginCodeEmailSent = false;
        if ($pendingLoginCodeSend !== null) {
            // Direct versturen: klant moet de code meteen in de inbox hebben.
            try {
                app(TaxiCustomerLoginCodeService::class)->issueAndSend(
                    $pendingLoginCodeSend['user'],
                    $pendingLoginCodeSend['company_id'],
                    $pendingLoginCodeSend['login_url'],
                    null,
                    $pendingLoginCodeSend['mail_type'] ?? \App\Models\TenantCustomerEmail::TYPE_LOGIN_CODE
                );
                $loginCodeEmailSent = true;
            } catch (\Throwable $e) {
                Log::warning('Boeking opgeslagen, inlogcode-e-mail mislukt.', [
                    'user_id' => $pendingLoginCodeSend['user']->id ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Klantbevestiging direct; WhatsApp/chauffeurs na de response (Meta mag de popup niet blokkeren).
        if (! $payAtBooking) {
            $notificationContext = [
                'stopovers' => $stopovers,
                'return_at' => $data['return_at'] ?? null,
                'section_config' => $sectionConfig,
                'settings_company_id' => $notificationCompanyId,
            ];
            try {
                app(TaxiBookingNotificationService::class)->notifyCustomerBookingEmail(
                    $conn,
                    $ride,
                    $notificationContext
                );
            } catch (\Throwable $e) {
                Log::warning('Klant-boekingsmail direct versturen mislukt.', [
                    'ride_request_id' => $ride->id ?? null,
                    'error' => $e->getMessage(),
                ]);
            }

            NotifyNewTaxiBookingJob::dispatch((int) $ride->id, array_merge($notificationContext, [
                'skip_customer_email' => true,
            ]))->afterResponse();
        }

        $receivedMessage = $sectionConfig['texts']['success_message'] ?? 'Bedankt! Je boeking is ontvangen.';
        if ($createdCustomer) {
            if ($loginCodeEmailSent) {
                $receivedMessage .= ' We hebben een account voor u aangemaakt. Controleer uw e-mail voor een eenmalige inlogcode van '.TaxiCustomerLoginCodeService::CODE_LENGTH.' cijfers om Mijn Taxi te gebruiken.';
            } else {
                $receivedMessage .= ' We hebben een account voor u aangemaakt. De inlogcode kon niet per e-mail worden verstuurd — vraag op de inlogpagina een nieuwe code aan of neem contact op met de taxi.';
            }
        } elseif ($linkedExistingCustomer && $pendingLoginCodeSend !== null) {
            if ($loginCodeEmailSent) {
                $receivedMessage .= ' Controleer uw e-mail voor een eenmalige inlogcode van '.TaxiCustomerLoginCodeService::CODE_LENGTH.' cijfers om Mijn Taxi te gebruiken.';
            } else {
                $receivedMessage .= ' De inlogcode kon niet per e-mail worden verstuurd — vraag op de inlogpagina een nieuwe code aan of neem contact op met de taxi.';
            }
        }

        $successMessage = $payAtBooking
            ? 'Je wordt doorgestuurd naar de betaling.'
            : $receivedMessage;

        $response = [
            'success' => true,
            'message' => $successMessage,
            'after_payment_message' => $receivedMessage,
            'ride_request_id' => $ride->id,
            'payment_required' => $payAtBooking,
            'checkout_url' => $checkoutUrl,
            'account_created' => $createdCustomer !== null,
            'account_linked' => $linkedExistingCustomer !== null,
            'login_code_email_sent' => $loginCodeEmailSent,
        ];

        if (! auth()->check()) {
            $loginParams = [
                'intended' => route('taxi.portal.dashboard'),
            ];
            if (($createdCustomer !== null || $linkedExistingCustomer !== null) && $accountEmail !== '') {
                $loginParams['code_login'] = 1;
                $loginParams['email'] = $accountEmail;
            }
            $response['portal_login_url'] = route('login', $loginParams);
        }

        if ($payAtBooking && $checkoutUrl) {
            $paymentReturn = [
                'return_url' => TaxiBookingPaymentController::safeReturnUrl(
                    is_string($request->input('return_url')) ? $request->input('return_url') : null,
                    $request,
                    $rideCompanyId
                ),
                'message' => $receivedMessage,
                'portal_login_url' => $response['portal_login_url'] ?? null,
            ];
            $request->session()->put('nexataxi.booking_payment.'.$ride->id, $paymentReturn);
            $payload = is_array($ride->booking_payload) ? $ride->booking_payload : [];
            $payload['payment_return'] = $paymentReturn;
            $ride->update(['booking_payload' => $payload]);
        }

        return response()->json($response);
    }

    /**
     * Publieke boeking als ingelogde klant (Mijn Taxi); niet voor admin/chauffeur op de website.
     */
    protected function bookingActsAsLoggedInCustomer(?int $companyId = null): bool
    {
        if (! auth()->check()) {
            return false;
        }

        $user = auth()->user();
        $roleNames = array_map(static fn (string $role): string => mb_strtolower(trim($role)), $user->webRoleNames());
        $staffRoles = ['super-admin', 'admin', 'staff', 'chauffeur', 'dispatcher', 'manager'];

        foreach ($staffRoles as $staffRole) {
            if (in_array($staffRole, $roleNames, true)) {
                return false;
            }
        }

        if (in_array('klant', $roleNames, true)) {
            return true;
        }

        $teamCompanyId = $companyId;
        if (($teamCompanyId === null || $teamCompanyId <= 0) && $user->company_id) {
            $teamCompanyId = (int) $user->company_id;
        }
        if (($teamCompanyId === null || $teamCompanyId <= 0) && app()->bound('resolved_tenant_id')) {
            $resolvedTenantId = (int) app('resolved_tenant_id');
            if ($resolvedTenantId > 0) {
                $teamCompanyId = $resolvedTenantId;
            }
        }

        if ($teamCompanyId === null || $teamCompanyId <= 0) {
            return false;
        }

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($teamCompanyId);

        try {
            return $user->hasRole('klant');
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }

    protected function findExistingCustomerByEmail(string $email, ?int $companyId): ?User
    {
        if ($email === '') {
            return null;
        }

        $query = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)]);
        if ($companyId !== null && $companyId > 0) {
            $query->where('company_id', $companyId);
        }

        return $query->first();
    }

    protected function bookingAccessDeniedResponse(?Company $company): ?JsonResponse
    {
        if (! $company && app()->bound('resolved_tenant') && app('resolved_tenant') instanceof Company) {
            $company = app('resolved_tenant');
        }

        $access = app(TenantBillingAccessService::class);
        if (! $access->isBookingBlocked($company)) {
            return null;
        }

        return $access->jsonBookingDenied();
    }

    /**
     * @param  array{tenant_company_id?: int|null, config?: array<string, mixed>}  $resolved
     */
    protected function resolveNotificationCompanyId(?int $companyId, array $resolved): ?int
    {
        if ($companyId !== null && $companyId > 0) {
            return $companyId;
        }

        $tenantCompanyId = $resolved['tenant_company_id'] ?? null;
        if ($tenantCompanyId !== null && (int) $tenantCompanyId > 0) {
            return (int) $tenantCompanyId;
        }

        if (app()->bound('resolved_tenant_id')) {
            $resolvedTenantId = (int) app('resolved_tenant_id');
            if ($resolvedTenantId > 0) {
                return $resolvedTenantId;
            }
        }

        return null;
    }

    public function pending(Request $request): JsonResponse
    {
        $pending = $request->session()->get('nexataxi.pending_booking');
        if (! is_array($pending)) {
            return response()->json(['pending' => false]);
        }

        if (! auth()->check()) {
            return response()->json(['pending' => false], 401);
        }

        $pendingEmail = trim((string) ($pending['email'] ?? ''));
        $authEmail = trim((string) (auth()->user()->email ?? ''));
        if ($pendingEmail !== '' && $authEmail !== '' && mb_strtolower($pendingEmail) !== mb_strtolower($authEmail)) {
            return response()->json(['pending' => false], 403);
        }

        return response()->json([
            'pending' => true,
            'payload' => $pending['payload'] ?? null,
            'resume_url' => $pending['resume_url'] ?? null,
        ]);
    }

    /**
     * Proxy voor Nominatim address search (voorkomt CORS en 429 door server-side cache).
     */
    public function addressSearch(Request $request): JsonResponse
    {
        $lat = $request->input('lat');
        $lon = $request->input('lon');
        if (is_numeric($lat) && is_numeric($lon)) {
            return $this->reverseAddressSearch((float) $lat, (float) $lon);
        }

        $q = $request->input('q', '');
        $q = is_string($q) ? trim($q) : '';
        if ($q === '') {
            return response()->json([]);
        }
        $q = $this->normalizeAddressSearchQuery($q);
        // Leeg of een wildcard (*/all/worldwide) = geen landbeperking -> wereldwijd zoeken (ook buiten NL).
        $countrycodes = $request->input('countrycodes', '');
        $countrycodes = is_string($countrycodes) ? strtolower(trim($countrycodes)) : '';
        if (in_array($countrycodes, ['*', 'all', 'worldwide', 'world'], true)) {
            $countrycodes = '';
        }
        $limit = (int) $request->input('limit', 8);
        $limit = max(1, min(20, $limit));
        $format = $request->input('format', 'jsonv2');
        $addressdetails = $request->input('addressdetails', '1');
        $dedupe = $request->input('dedupe', '1');
        $acceptLanguage = $request->input('accept-language', 'nl');

        $placesKey = $this->placesSearchKey();
        $cacheKey = 'address_search:v4:'.md5($q.'|'.$countrycodes.'|'.$limit.'|'.$addressdetails.'|'.($placesKey !== '' ? 'biz' : 'geo'));
        $data = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($q, $countrycodes, $limit, $format, $addressdetails, $dedupe, $acceptLanguage, $placesKey) {
            $query = [
                'format' => $format,
                'addressdetails' => $addressdetails,
                'limit' => $limit,
                'dedupe' => $dedupe,
                'accept-language' => $acceptLanguage,
                'q' => $q,
            ];
            // Alleen beperken op land(en) als er expliciet een landcode is meegegeven; anders wereldwijd.
            if ($countrycodes !== '') {
                $query['countrycodes'] = $countrycodes;
            }
            $url = 'https://nominatim.openstreetmap.org/search?'.http_build_query($query);
            $response = Http::withHeaders([
                'User-Agent' => config('app.name', 'NexaTaxiBooking').'/1.0 (address search)',
            ])->timeout(8)->get($url);
            $nominatim = $response->successful() && is_array($response->json()) ? $response->json() : [];

            return $this->mergeBusinessPlaces(
                $this->searchBusinessPlaces($q, $placesKey, $countrycodes),
                $nominatim
            );
        });

        if (! is_array($data)) {
            $data = [];
        }

        $ranked = $this->rankAddressSearchResults($q, $data);
        $formatted = [];
        $enriched = 0;
        foreach ($ranked as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ($placesKey !== '' && $enriched < 4) {
                $before = trim((string) ($row['name'] ?? ''));
                $row = $this->enrichRowWithNearbyEstablishment($row, $placesKey);
                if (trim((string) ($row['name'] ?? '')) !== $before) {
                    $enriched++;
                }
            }
            $formatted[] = $this->formatReverseGeocodePayload($row);
        }

        return response()->json($formatted);
    }

    private function reverseAddressSearch(float $lat, float $lon): JsonResponse
    {
        $lat = round($lat, 6);
        $lon = round($lon, 6);

        $cacheKey = 'nominatim_reverse:v4:'.$lat.':'.$lon;
        $data = Cache::remember($cacheKey, now()->addMinutes(30), function () use ($lat, $lon) {
            $url = 'https://nominatim.openstreetmap.org/reverse?'.http_build_query([
                'format' => 'jsonv2',
                'lat' => $lat,
                'lon' => $lon,
                'zoom' => 18,
                'addressdetails' => 1,
                'accept-language' => 'nl',
            ]);
            $response = Http::withHeaders([
                'User-Agent' => config('app.name', 'NexaTaxiBooking').'/1.0 (address reverse)',
            ])->timeout(8)->get($url);
            if (! $response->successful()) {
                return null;
            }
            $body = $response->json();

            return is_array($body) ? $body : null;
        });

        if (! is_array($data)) {
            return response()->json(['display_name' => null], 404);
        }

        $payload = $this->formatReverseGeocodePayload($data);
        $placesKey = $this->placesSearchKey();
        if ($placesKey !== '') {
            $payload = $this->enrichRowWithNearbyEstablishment($payload, $placesKey);
            $payload = $this->formatReverseGeocodePayload($payload);
        }

        return response()->json($payload);
    }

    /**
     * Nominatim geeft vaak "155, Deurningerstraat, …"; NL-weergave is "Deurningerstraat 155, …".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function formatReverseGeocodePayload(array $data): array
    {
        if (isset($data['address']) && is_array($data['address'])) {
            unset($data['address']['postcode']);
            foreach (['city', 'town', 'village', 'municipality', 'suburb', 'neighbourhood', 'hamlet'] as $key) {
                if (isset($data['address'][$key]) && is_string($data['address'][$key])) {
                    $data['address'][$key] = $this->stripPostcodeFromPart($data['address'][$key]);
                }
            }
        }

        $label = $this->formatNominatimAddressLabel($data);
        if ($label !== '') {
            $data['display_name'] = $label;
            $road = trim((string) ($data['address']['road'] ?? ''));
            $number = trim((string) ($data['address']['house_number'] ?? ''));
            $streetLine = trim($road.' '.$number);
            $existingName = trim((string) ($data['name'] ?? ''));
            $nameIsAddress = $existingName === ''
                || strcasecmp($existingName, $label) === 0
                || preg_match('/\d{4}\s*[A-Z]{2}/i', $existingName) === 1
                || ($streetLine !== '' && str_starts_with(mb_strtolower($existingName), mb_strtolower($streetLine)));
            if ($nameIsAddress) {
                $data['name'] = $streetLine !== '' ? $streetLine : $label;
            }
        }

        return $data;
    }

    private function stripPostcodeFromPart(string $part): string
    {
        $clean = trim((string) preg_replace('/\b\d{4}\s*[A-Z]{2}\b/i', ' ', $part));
        $clean = trim((string) preg_replace('/\s{2,}/', ' ', $clean));

        return trim($clean, " \t,");
    }

    private function stripPostcodeFromLabel(string $label): string
    {
        $parts = array_values(array_filter(array_map(
            fn (string $part) => $this->stripPostcodeFromPart($part),
            explode(',', $label)
        ), fn (string $part) => $part !== ''));

        $unique = [];
        foreach ($parts as $part) {
            $key = mb_strtolower($part);
            if (isset($unique[$key])) {
                continue;
            }
            $unique[$key] = $part;
        }

        return implode(', ', array_values($unique));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function formatNominatimAddressLabel(array $row): string
    {
        $displayName = trim((string) ($row['display_name'] ?? ''));
        $poiName = trim((string) ($row['name'] ?? ''));
        $address = $row['address'] ?? null;
        if (! is_array($address)) {
            return $this->normalizeNlAddressLabel($poiName !== '' ? $poiName : $displayName);
        }

        $street = (string) (
            $address['road']
            ?? $address['pedestrian']
            ?? $address['footway']
            ?? $address['cycleway']
            ?? $address['path']
            ?? $address['railway']
            ?? ''
        );
        $number = trim((string) ($address['house_number'] ?? ''));
        $city = (string) (
            $address['city']
            ?? $address['town']
            ?? $address['village']
            ?? $address['hamlet']
            ?? $address['city_district']
            ?? $address['suburb']
            ?? $address['municipality']
            ?? ''
        );
        $addressType = strtolower((string) ($row['addresstype'] ?? ''));
        $category = strtolower((string) ($row['category'] ?? $row['class'] ?? ''));
        $placeType = strtolower((string) ($row['type'] ?? ''));
        $streetPart = trim(implode(' ', array_filter([$street, $number], fn ($v) => trim((string) $v) !== '')));
        $poiLooksLikeStreet = $poiName === ''
            || strcasecmp($poiName, $street) === 0
            || strcasecmp($poiName, $streetPart) === 0
            || ($number !== '' && strcasecmp($poiName, $number) === 0)
            || ($streetPart !== '' && str_starts_with(mb_strtolower($poiName), mb_strtolower($streetPart)));

        if ($category === 'railway' || in_array($placeType, ['station', 'halt'], true)) {
            if ($poiName !== '') {
                $lead = preg_match('/^station\b/i', $poiName) ? $poiName : ('Station '.$poiName);
            } else {
                $lead = $streetPart !== '' ? $streetPart : $displayName;
            }
        } elseif ($poiName !== '' && ! $poiLooksLikeStreet) {
            // Bedrijf/POI ook tonen bij huisnummer (bijv. Mebura B.V. op Deurningerstraat 155).
            $lead = $streetPart !== '' ? ($poiName.', '.$streetPart) : $poiName;
        } else {
            $lead = $streetPart;
        }

        $second = $this->stripPostcodeFromPart(trim((string) $city));
        $value = trim(implode(', ', array_filter([$lead, $second], fn ($v) => trim((string) $v) !== '')));
        $value = $this->stripPostcodeFromLabel($value);

        return $value !== '' ? $value : $this->stripPostcodeFromLabel($this->normalizeNlAddressLabel($poiName !== '' ? $poiName : $displayName));
    }

    private function normalizeNlAddressLabel(string $raw): string
    {
        $text = trim($raw);
        if ($text === '') {
            return '';
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $text)), fn ($p) => $p !== ''));
        if ($parts === []) {
            return $text;
        }

        $first = $parts[0] ?? '';
        $second = $parts[1] ?? '';
        if (preg_match('/^\d+[a-zA-Z\-]*$/', $first) && $second !== '' && ! preg_match('/^\d/', $second)) {
            $parts[0] = $second.' '.$first;
            array_splice($parts, 1, 1);
        } elseif ($second !== '' && preg_match('/^\d+[a-zA-Z\-]*$/', $second) && $first !== '' && ! preg_match('/\d/', $first)) {
            $parts[0] = $first.' '.$second;
            array_splice($parts, 1, 1);
        }

        return implode(', ', $parts);
    }

    /**
     * In tests alleen een expliciete key, zodat een echte Maps-key in .env de suite niet naar Google stuurt.
     */
    private function placesSearchKey(): string
    {
        if (app()->runningUnitTests()) {
            return trim((string) config('maps.address_business_search_key', ''));
        }

        return trim(app(\App\Services\EnvService::class)->getGoogleMapsApiKey());
    }

    /**
     * Bedrijven (tandarts, winkel, …) via Google Places. Nominatim kent die vaak niet.
     *
     * @return list<array<string, mixed>>
     */
    private function searchBusinessPlaces(string $query, string $apiKey, string $countrycodes): array
    {
        $query = trim($query);
        if ($apiKey === '' || mb_strlen($query) < 3) {
            return [];
        }

        $params = [
            'query' => $query,
            'language' => 'nl',
            'key' => $apiKey,
        ];
        if ($countrycodes === '' || $countrycodes === 'nl') {
            $params['region'] = 'nl';
        }

        try {
            $response = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/place/textsearch/json', $params);
        } catch (\Throwable) {
            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $results = $response->json('results');
        if (! is_array($results)) {
            return [];
        }

        $rows = [];
        foreach (array_slice($results, 0, 5) as $place) {
            if (! is_array($place)) {
                continue;
            }
            $row = $this->mapGooglePlaceRow($place);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>|null
     */
    private function mapGooglePlaceRow(array $place): ?array
    {
        $name = trim((string) ($place['name'] ?? ''));
        $lat = $place['geometry']['location']['lat'] ?? null;
        $lng = $place['geometry']['location']['lng'] ?? null;
        if ($name === '' || ! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        $formatted = trim((string) ($place['formatted_address'] ?? ''));
        $formatted = trim((string) (preg_replace('/,?\s*(Netherlands|Nederland)\s*$/iu', '', $formatted) ?? $formatted));
        $address = $this->addressFromFormattedPlace($formatted, $name);

        return [
            'lat' => (string) $lat,
            'lon' => (string) $lng,
            'name' => $name,
            'display_name' => $formatted !== '' && ! str_starts_with(mb_strtolower($formatted), mb_strtolower($name))
                ? $name.', '.$formatted
                : ($formatted !== '' ? $formatted : $name),
            'category' => 'amenity',
            'type' => 'business',
            'class' => 'amenity',
            'address' => $address,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function addressFromFormattedPlace(string $formatted, string $name): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $formatted)), fn ($part) => $part !== ''));
        $parts = array_values(array_filter($parts, function (string $part): bool {
            return ! preg_match('/^(nederland|netherlands|the netherlands)$/i', $part);
        }));

        $street = '';
        $city = '';
        foreach ($parts as $part) {
            if (preg_match('/^\d{4}\s*[A-Z]{2}\s+(.+)$/i', $part, $postcodeCity)) {
                $city = trim($postcodeCity[1]);
                continue;
            }
            if (preg_match('/^\d{4}\s*[A-Z]{2}$/i', $part)) {
                continue;
            }
            if ($street === '' && preg_match('/\d/', $part)) {
                $street = $part;
                continue;
            }
        }
        if ($city === '') {
            for ($i = count($parts) - 1; $i >= 0; $i--) {
                $candidate = $this->stripPostcodeFromPart($parts[$i]);
                if ($candidate === '' || strcasecmp($candidate, $street) === 0) {
                    continue;
                }
                if (strcasecmp($candidate, $name) === 0 && $street !== '') {
                    continue;
                }
                $city = $candidate;
                break;
            }
        }
        if ($street === '' && isset($parts[0])) {
            $fallback = $this->stripPostcodeFromPart($parts[0]);
            if ($fallback !== '' && strcasecmp($fallback, $city) !== 0) {
                $street = $fallback;
            }
        }

        $road = $street;
        $house = '';
        if (preg_match('/^(.*\D)\s+(\d+\s*[a-zA-Z\-]*)$/u', $street, $match)) {
            $road = trim($match[1]);
            $house = trim($match[2]);
        }

        return array_filter([
            'road' => $road,
            'house_number' => $house,
            'city' => $city,
        ], fn ($value) => $value !== '');
    }

    /**
     * Als Google/Nominatim alleen het straatadres als naam geeft, zoek het bedrijf/POI op die plek.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function enrichRowWithNearbyEstablishment(array $row, string $apiKey): array
    {
        if ($apiKey === '') {
            return $row;
        }

        $lat = isset($row['lat']) ? (float) $row['lat'] : null;
        $lon = isset($row['lon']) ? (float) $row['lon'] : null;
        if ($lat === null || $lon === null || ! is_finite($lat) || ! is_finite($lon)) {
            return $row;
        }

        $address = is_array($row['address'] ?? null) ? $row['address'] : [];
        $road = trim((string) ($address['road'] ?? ''));
        $number = trim((string) ($address['house_number'] ?? ''));
        $streetLine = trim($road.($number !== '' ? ' '.$number : ''));
        $name = trim((string) ($row['name'] ?? ''));
        $category = strtolower((string) ($row['category'] ?? $row['class'] ?? ''));
        $placeType = strtolower((string) ($row['type'] ?? ''));

        if ($category === 'railway' || in_array($placeType, ['station', 'halt'], true)) {
            if ($name !== '' && ! preg_match('/^station\b/i', $name)) {
                $row['name'] = 'Station '.$name;
            }

            return $row;
        }

        $nameLooksLikeStreet = $name === ''
            || ($streetLine !== '' && strcasecmp($name, $streetLine) === 0)
            || ($road !== '' && str_starts_with(mb_strtolower($name), mb_strtolower($road)));

        if (! $nameLooksLikeStreet) {
            return $row;
        }

        $nearby = $this->nearbyEstablishmentName($lat, $lon, $apiKey, $streetLine);
        if ($nearby !== null && $nearby !== '') {
            $row['name'] = $nearby;
            if (($row['type'] ?? '') === '' || ($row['type'] ?? '') === 'house' || ($row['type'] ?? '') === 'business') {
                $row['type'] = 'business';
                $row['category'] = $row['category'] ?? 'amenity';
                $row['class'] = $row['class'] ?? 'amenity';
            }
        }

        return $row;
    }

    private function nearbyEstablishmentName(
        float $lat,
        float $lng,
        string $apiKey,
        string $streetLine = ''
    ): ?string {
        $cacheKey = 'places_nearby_est:v1:'.md5(round($lat, 5).'|'.round($lng, 5));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }

        try {
            $response = Http::timeout(5)->get('https://maps.googleapis.com/maps/api/place/nearbysearch/json', [
                'location' => $lat.','.$lng,
                'radius' => 45,
                'language' => 'nl',
                'key' => $apiKey,
            ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $results = $response->json('results');
        if (! is_array($results)) {
            Cache::put($cacheKey, '', now()->addMinutes(20));

            return null;
        }

        $geoOnlyTypes = [
            'street_address',
            'route',
            'political',
            'locality',
            'sublocality',
            'postal_code',
            'country',
            'administrative_area_level_1',
            'administrative_area_level_2',
            'administrative_area_level_3',
            'plus_code',
            'neighborhood',
            'parking',
        ];

        foreach ($results as $place) {
            if (! is_array($place)) {
                continue;
            }
            $types = array_map('strval', is_array($place['types'] ?? null) ? $place['types'] : []);
            $isPoi = in_array('establishment', $types, true)
                || in_array('point_of_interest', $types, true)
                || in_array('premise', $types, true)
                || in_array('subway_station', $types, true)
                || in_array('train_station', $types, true)
                || in_array('transit_station', $types, true);
            if (! $isPoi) {
                $onlyGeo = $types !== [] && count(array_diff($types, $geoOnlyTypes)) === 0;
                if ($onlyGeo) {
                    continue;
                }
            }

            $candidate = trim((string) ($place['name'] ?? ''));
            if ($candidate === '') {
                continue;
            }
            if ($streetLine !== '' && strcasecmp($candidate, $streetLine) === 0) {
                continue;
            }
            if ($streetLine !== '' && str_starts_with(mb_strtolower($candidate), mb_strtolower($streetLine))) {
                continue;
            }

            Cache::put($cacheKey, $candidate, now()->addMinutes(30));

            return $candidate;
        }

        Cache::put($cacheKey, '', now()->addMinutes(20));

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $businesses
     * @param  list<mixed>  $nominatim
     * @return list<mixed>
     */
    private function mergeBusinessPlaces(array $businesses, array $nominatim): array
    {
        $seen = [];
        $merged = [];
        foreach (array_merge($businesses, $nominatim) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lat = isset($row['lat']) ? round((float) $row['lat'], 4) : null;
            $lon = isset($row['lon']) ? round((float) $row['lon'], 4) : null;
            $name = mb_strtolower(trim((string) ($row['name'] ?? '')));
            $key = ($lat !== null && $lon !== null) ? $lat.','.$lon : $name;
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $merged[] = $row;
        }

        return $merged;
    }

    /**
     * Normaliseer gangbare NL-zoektermen zodat Nominatim POI's (station, winkels) vindt.
     */
    private function normalizeAddressSearchQuery(string $query): string
    {
        $normalized = trim($query);
        if ($normalized === '') {
            return $normalized;
        }

        // Synoniemen voor treinstations. "Centraal station" mag NIET worden
        // ingekort tot alleen "station" — dan vindt Nominatim busstops i.p.v. CS.
        $replacements = [
            '/\btreinstations?\b/ui' => 'station',
            '/\btrein\s+station\b/ui' => 'station',
            '/\bns\s+station\b/ui' => 'station',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $normalized = preg_replace($pattern, $replacement, $normalized) ?? $normalized;
        }

        $normalized = preg_replace('/\s+/u', ' ', trim($normalized)) ?? $normalized;

        return $normalized !== '' ? $normalized : $query;
    }

    /**
     * Sorteer Nominatim-hits zodat "centraal station" / treinstations boven busstops komen.
     *
     * @param  array<int, mixed>  $results
     * @return array<int, mixed>
     */
    private function rankAddressSearchResults(string $query, array $results): array
    {
        if (count($results) < 2) {
            return $results;
        }

        $ql = mb_strtolower($query);
        $wantsStation = str_contains($ql, 'station')
            || str_contains($ql, 'centraal')
            || (bool) preg_match('/\bcs\b/u', $ql);
        if (! $wantsStation) {
            return $results;
        }

        usort($results, function ($a, $b) use ($ql) {
            $scoreA = is_array($a) ? $this->addressSearchStationScore($a, $ql) : 0;
            $scoreB = is_array($b) ? $this->addressSearchStationScore($b, $ql) : 0;

            return $scoreB <=> $scoreA;
        });

        return $results;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function addressSearchStationScore(array $item, string $queryLower): int
    {
        $score = 0;
        $type = mb_strtolower((string) ($item['type'] ?? ''));
        $category = mb_strtolower((string) ($item['category'] ?? ''));
        $name = mb_strtolower((string) ($item['name'] ?? ''));
        $display = mb_strtolower((string) ($item['display_name'] ?? ''));

        if ($category === 'railway' || in_array($type, ['station', 'halt', 'stop'], true)) {
            $score += 80;
        }
        if (str_contains($name, 'centraal') || str_contains($display, 'centraal station')) {
            $score += 60;
        }
        if ($name === 'centraal station' || str_starts_with($name, 'centraal station')) {
            $score += 40;
        }
        if (in_array($type, ['bus_stop', 'platform'], true) && $category === 'highway') {
            $score -= 30;
        }
        if ($name === 'station' && ! str_contains($name, 'centraal')) {
            $score -= 20;
        }
        // Strafpunten voor typische verkeerde "Station"-hits buiten de stadskern.
        foreach (['glanerbrug', 'busstation'] as $penaltyNeedle) {
            if (str_contains($display, $penaltyNeedle) && str_contains($queryLower, 'centraal')) {
                $score -= 50;
            }
        }

        return $score;
    }

    /**
     * Bedrijf waarvan tarieven/voertuigen voor de prijsindicatie komen.
     * Marktplaats houdt tenant_company_id null (unclaimed), maar quote gebruikt de dichtstbijzijnde kandidaat.
     *
     * @param  array{tenant_company_id?: int|null, marketplace?: array<string, mixed>}  $resolved
     */
    protected function pricingCompanyIdForQuotes(array $resolved): ?int
    {
        $tenantId = isset($resolved['tenant_company_id']) ? (int) $resolved['tenant_company_id'] : 0;
        if ($tenantId > 0) {
            return $tenantId;
        }
        $nearestId = isset($resolved['marketplace']['company_id']) && is_numeric($resolved['marketplace']['company_id'])
            ? (int) $resolved['marketplace']['company_id']
            : 0;

        return $nearestId > 0 ? $nearestId : null;
    }

    /**
     * Centrale nexasuite.nl-boeking: koppel de rit aan de dichtstbijzijnde taxi-tenant.
     * Algemene boekingsmodule: altijd marketplace. Boekingsmodule v2: alleen de tenant van de pagina.
     *
     * @param  array{config: array, tenant_company_id: ?int, marketplace?: array}  $resolved
     * @param  array<string, mixed>  $data
     * @return array{resolved: array, error: ?JsonResponse}
     */
    protected function resolveMarketplaceAssignment(array $resolved, array $data, bool $requireOnlineDrivers = true): array
    {
        $sectionKey = isset($data['section_key']) ? (string) $data['section_key'] : '';

        if ($this->isTenantOnlyBookingModule($sectionKey)) {
            unset($resolved['marketplace']);
            $tenantCompanyId = isset($resolved['tenant_company_id']) ? (int) $resolved['tenant_company_id'] : 0;
            if ($tenantCompanyId <= 0 && app()->bound('resolved_tenant_id')) {
                $boundId = (int) app('resolved_tenant_id');
                if ($boundId > 0) {
                    $tenantCompanyId = $boundId;
                    $resolved['tenant_company_id'] = $boundId;
                }
            }
            if ($tenantCompanyId <= 0) {
                return [
                    'resolved' => $resolved,
                    'error' => response()->json([
                        'success' => false,
                        'message' => 'Deze boekingsmodule verstuurt ritten alleen naar het taxibedrijf van deze website. Gebruik de Algemene boekingsmodule voor NEXA Suite.',
                    ], 422),
                ];
            }

            return ['resolved' => $resolved, 'error' => null];
        }

        $forceMarketplace = $this->isMarketplaceBookingModule($sectionKey);
        $tenantCompanyId = isset($resolved['tenant_company_id']) ? (int) $resolved['tenant_company_id'] : 0;
        if (! $forceMarketplace) {
            if ($tenantCompanyId > 0) {
                return ['resolved' => $resolved, 'error' => null];
            }
            if (app()->bound('resolved_tenant_id') && (int) app('resolved_tenant_id') > 0) {
                return ['resolved' => $resolved, 'error' => null];
            }
        }

        $lat = isset($data['pickup_lat']) && is_numeric($data['pickup_lat']) ? (float) $data['pickup_lat'] : null;
        $lng = isset($data['pickup_lng']) && is_numeric($data['pickup_lng']) ? (float) $data['pickup_lng'] : null;
        if ($lat === null || $lng === null) {
            return [
                'resolved' => $resolved,
                'error' => response()->json([
                    'success' => false,
                    'message' => 'Kies een ophaallocatie, zodat we de dichtstbijzijnde taxi\'s kunnen koppelen.',
                ], 422),
            ];
        }

        $radiusKm = NearestTaxiTenantResolver::normalizeRadiusKm(
            $resolved['config']['logic']['marketplace_radius_km'] ?? null
        );
        $resolver = app(NearestTaxiTenantResolver::class);
        $matches = $resolver->resolveNearby(
            $lat,
            $lng,
            NearestTaxiTenantResolver::MARKETPLACE_MAX_TENANTS,
            $radiusKm
        );
        if ($matches === []) {
            if ($requireOnlineDrivers) {
                return [
                    'resolved' => $resolved,
                    'error' => response()->json([
                        'success' => false,
                        'message' => 'Er zijn momenteel geen taxi\'s beschikbaar in de buurt van deze ophaallocatie.',
                    ], 422),
                ];
            }

            // Quote zonder online taxi: tarief via dichtstbijzijnde vestiging (of platformdefault).
            $hq = $resolver->nearestByHeadquarters($lat, $lng, $radiusKm)
                ?? $resolver->nearestByHeadquarters($lat, $lng, null);
            $resolved['tenant_company_id'] = null;
            $resolved['config']['logic']['offer_display_mode'] = 'person_range';
            $resolved['marketplace'] = [
                'source' => RideRequest::SOURCE_NEXA_SUITE,
                'label' => 'NEXA Suite',
                'company_id' => $hq ? (int) $hq['company']->id : null,
                'company_name' => $hq ? (string) $hq['company']->name : null,
                'distance_km' => $hq ? $hq['distance_km'] : null,
                'radius_km' => $radiusKm,
                'candidate_company_ids' => [],
                'candidates' => [],
                'taxi_available' => false,
            ];

            return ['resolved' => $resolved, 'error' => null];
        }

        $candidates = [];
        $candidateIds = [];
        foreach ($matches as $match) {
            /** @var Company $company */
            $company = $match['company'];
            $candidateIds[] = (int) $company->id;
            $candidates[] = [
                'company_id' => (int) $company->id,
                'company_name' => $company->name,
                'distance_km' => $match['distance_km'],
            ];
        }

        $nearest = $candidates[0];
        $resolved['tenant_company_id'] = null;
        $resolved['config']['logic']['offer_display_mode'] = 'person_range';
        $resolved['marketplace'] = [
            'source' => RideRequest::SOURCE_NEXA_SUITE,
            'label' => 'NEXA Suite',
            'company_id' => $nearest['company_id'],
            'company_name' => $nearest['company_name'],
            'distance_km' => $nearest['distance_km'],
            'radius_km' => $radiusKm,
            'candidate_company_ids' => $candidateIds,
            'candidates' => $candidates,
            'taxi_available' => true,
        ];

        return ['resolved' => $resolved, 'error' => null];
    }

    /**
     * @return array{config: array, tenant_company_id: ?int}
     */
    private function resolveSectionConfig(?int $pageId, string $sectionKey, ?string $moduleName = null): array
    {
        $default = $this->pricing->getDefaultSectionConfig();

        if ($pageId) {
            $query = $moduleName && $this->moduleDb->supportsModuleDatabases()
                ? WebsitePage::on($this->moduleDb->getModuleConnectionName($moduleName))
                : WebsitePage::query();
            $page = $query->find($pageId);
            if ($page) {
                $tenantCompanyId = $page->company_id !== null && (int) $page->company_id > 0
                    ? (int) $page->company_id
                    : null;
                $homeSections = $page->getHomeSections();
                $raw = $homeSections[$sectionKey] ?? [];
                $config = is_array($raw) && $raw !== []
                    ? $this->pricing->mergeSectionConfig($raw)
                    : $default;

                if ($tenantCompanyId && (! is_array($raw) || $raw === []) && $this->isTaxiBookingModuleSectionKey($sectionKey)) {
                    $module = ($moduleName !== null && trim($moduleName) !== '') ? trim($moduleName) : 'taxi';
                    $resolved = $this->websiteBuilder->resolveBookingModuleSection($sectionKey, $module);

                    return [
                        'config' => $resolved['config'],
                        'tenant_company_id' => $resolved['tenant_company_id'] ?: $tenantCompanyId,
                    ];
                }

                return [
                    'config' => $config,
                    'tenant_company_id' => $tenantCompanyId,
                ];
            }
        }

        if ($this->isTaxiBookingModuleSectionKey($sectionKey)) {
            $module = ($moduleName !== null && trim($moduleName) !== '') ? trim($moduleName) : 'taxi';
            $resolved = $this->websiteBuilder->resolveBookingModuleSection($sectionKey, $module);

            return [
                'config' => $resolved['config'],
                'tenant_company_id' => $resolved['tenant_company_id'],
            ];
        }

        return ['config' => $default, 'tenant_company_id' => null];
    }

    private function normalizeBookingFleetCarColor(mixed $value): string
    {
        $raw = trim((string) ($value ?? ''));
        if (preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $raw)) {
            if (strlen($raw) === 4) {
                return '#'.$raw[1].$raw[1].$raw[2].$raw[2].$raw[3].$raw[3];
            }

            return strtolower($raw);
        }

        return '#ea580c';
    }

    private function isTaxiBookingModuleSectionKey(string $sectionKey): bool
    {
        return in_array($sectionKey, [
            'component:taxi.boekingsmodule',
            'component:taxiroyaal.boekingsmodule',
            'component:taxi.boekingsmodule_v2',
            'component:taxi.algemene_boekingsmodule',
        ], true)
            || (str_contains($sectionKey, 'taxi') && str_contains($sectionKey, 'boekingsmodule'));
    }

    private function isMarketplaceBookingModule(string $sectionKey): bool
    {
        return str_contains(strtolower($sectionKey), 'algemene_boekingsmodule');
    }

    private function isTenantOnlyBookingModule(string $sectionKey): bool
    {
        return str_contains(strtolower($sectionKey), 'boekingsmodule_v2');
    }

    private function isBookingPhoneValid(string $value): bool
    {
        if ($value === '' || ! preg_match('/^[+.\d\s()\-]+$/', $value)) {
            return false;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (str_starts_with($digits, '06')) {
            return (bool) preg_match('/^06\d{8}$/', $digits);
        }
        if ($this->isExplicitlyDutchBookingPhone($value, $digits)) {
            return $this->isValidDutchBookingPhoneDigits($digits);
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15;
    }

    private function isExplicitlyDutchBookingPhone(string $value, string $digits): bool
    {
        $t = trim($value);
        if (str_starts_with($t, '+31')) {
            return true;
        }
        if (preg_match('/^0031/i', $t)) {
            return true;
        }
        if (str_starts_with($digits, '0031')) {
            return true;
        }
        if (preg_match('/^31\d{9}$/', $digits)) {
            return true;
        }

        return false;
    }

    private function isValidDutchBookingPhoneDigits(string $digits): bool
    {
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^0[1-9]\d{8}$/', $digits)) {
            return true;
        }
        if (preg_match('/^31[1-9]\d{8}$/', $digits)) {
            return true;
        }

        return false;
    }
}
