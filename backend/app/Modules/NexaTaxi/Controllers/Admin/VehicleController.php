<?php

namespace App\Modules\NexaTaxi\Controllers\Admin;

use App\Http\Controllers\Admin\Traits\TenantFilter;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\NexaTaxi\Models\DefaultRate;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Support\NexaTaxiSchema;
use App\Modules\NexaTaxi\Traits\UsesModuleDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\JsonResponse;

class VehicleController extends Controller
{
    use TenantFilter, UsesModuleDatabase;

    public function index(Request $request)
    {
        $this->authorizeOrPermission('vehicles.view');

        $conn = $this->moduleConnection();
        if (! NexaTaxiSchema::coreTablesExist($conn)) {
            abort(503, __('Taxi-tabellen ontbreken op de module-database. Voer op de server uit: php artisan modules:ensure-databases taxi'));
        }

        $query = Vehicle::on($conn)->with('company');
        $this->applyTenantFilter($query);

        if ($request->filled('active')) {
            if ($request->string('active')->toString() === '1') {
                $query->where('active', true);
            } elseif ($request->string('active')->toString() === '0') {
                $query->where('active', false);
            }
        }
        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }
        if ($request->filled('company')) {
            $query->where('company_id', $request->integer('company'));
        }
        if ($request->filled('search')) {
            $s = $request->string('search')->toString();
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('license_plate', 'like', "%{$s}%");
            });
        }

        $sortBy = $request->get('sort', 'name');
        $sortDir = $request->get('direction', 'asc');
        if (! in_array($sortBy, ['name', 'type', 'license_plate', 'created_at'])) {
            $sortBy = 'name';
        }
        if (! in_array($sortDir, ['asc', 'desc'])) {
            $sortDir = 'asc';
        }
        $query->orderBy($sortBy, $sortDir);

        $perPage = (int) $request->get('per_page', 15);
        $perPage = $perPage >= 5 && $perPage <= 100 ? $perPage : 15;
        $vehicles = $query->paginate($perPage)->withQueryString();

        // Bedrijven staan op de hoofd-DB; module-DB bevat alleen taxi-data.
        $companies = auth()->user()->hasRole('super-admin')
            ? Company::query()->orderBy('name')->get()
            : Company::query()->where('id', $this->getTenantId())->get();

        $typeLabels = Vehicle::typeLabels();
        $baseQuery = Vehicle::on($conn);
        $this->applyTenantFilter($baseQuery);
        $activeCount = (clone $baseQuery)->where('active', true)->count();
        $inactiveCount = (clone $baseQuery)->where('active', false)->count();

        return view('taxi::admin.vehicles.index', compact('vehicles', 'companies', 'typeLabels', 'activeCount', 'inactiveCount'));
    }

    /**
     * Upload voertuigafbeelding (AJAX); retourneert URL voor hidden field.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        if (! auth()->user()->hasRole('super-admin') && ! auth()->user()->can('vehicles.create') && ! auth()->user()->can('vehicles.update')) {
            return response()->json(['success' => false, 'message' => __('Geen rechten.')], 403);
        }
        $request->validate([
            'image' => 'required|file|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ], [
            'image.required' => __('Selecteer een afbeelding.'),
            'image.mimes' => __('Alleen JPEG, PNG, JPG, GIF en WebP zijn toegestaan.'),
            'image.max' => __('Het bestand mag maximaal 5MB groot zijn.'),
        ]);

        $file = $request->file('image');
        $cutout = app(\App\Services\VehiclePhotoCutoutService::class)->process($file);
        $file = $cutout['file'];
        $dir = 'vehicles';
        if (! Storage::disk('public')->exists($dir)) {
            Storage::disk('public')->makeDirectory($dir);
        }
        $path = $file->store($dir, 'public');
        $url = '/storage/'.ltrim($path, '/');

        return response()->json([
            'success' => true,
            'url' => $url,
            'cutout' => (bool) $cutout['cutout'],
            'cutout_driver' => $cutout['driver'] ?? null,
        ]);
    }

    public function create()
    {
        $this->authorizeOrPermission('vehicles.create');

        $conn = $this->moduleConnection();
        $user = auth()->user();
        $resolvedCompanyId = $user->hasRole('super-admin')
            ? session('selected_tenant')
            : $user->company_id;
        $superAdminNeedsTenant = $user->hasRole('super-admin') && ! session('selected_tenant');
        $typeLabels = Vehicle::typeLabels();
        $personRangeLabels = $this->personRangeLabelsForForm($conn, $resolvedCompanyId);
        $defaultRatesByPersonRange = $this->defaultRatesByPersonRangeForForm($conn, $resolvedCompanyId, $personRangeLabels);

        return view('taxi::admin.vehicles.create', compact('resolvedCompanyId', 'superAdminNeedsTenant', 'typeLabels', 'personRangeLabels', 'defaultRatesByPersonRange'));
    }

    public function store(Request $request)
    {
        $this->authorizeOrPermission('vehicles.create');

        $conn = $this->moduleConnection();
        \App\Modules\NexaTaxi\Support\TaxiServiceClassSchema::ensure($conn);
        $user = auth()->user();

        if ($user->hasRole('super-admin')) {
            $tenantId = session('selected_tenant');
            if (! $tenantId) {
                return redirect()->back()->withInput()->withErrors([
                    'company_id' => __('Selecteer eerst een tenant in de tenant-kiezer bovenaan.'),
                ]);
            }
            $companyId = (int) $tenantId;
        } else {
            $companyId = (int) $user->company_id;
        }
        $request->merge(['company_id' => $companyId]);
        $request->merge([
            'license_plate' => strtoupper(trim((string) $request->input('license_plate', ''))),
        ]);

        $personRanges = array_keys($this->personRangeLabelsForForm($conn, $companyId));
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
            'name' => 'required|string|max:255',
            'type' => 'required|in:car,van,bus',
            'license_plate' => 'required|string|max:20',
            'person_range' => ['required', Rule::in($personRanges)],
            'service_class' => ['nullable', Rule::in(array_keys(\App\Modules\NexaTaxi\Support\TaxiServiceClass::labels()))],
            'active' => 'boolean',
            'base_fare' => 'nullable|numeric|min:0',
            'price_per_km' => 'nullable|numeric|min:0',
            'price_per_min' => 'nullable|numeric|min:0',
            'min_fare' => 'nullable|numeric|min:0',
            'cleaning_costs' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'image_url' => 'nullable|string|max:500',
            'show_photo' => 'boolean',
        ], [
            'company_id.required' => __('Selecteer een bedrijf.'),
            'company_id.integer' => __('Selecteer een geldig bedrijf.'),
            'name.required' => __('Vul een naam in voor het voertuig.'),
            'license_plate.required' => __('Vul een kenteken in.'),
        ]);
        $validated['active'] = $request->boolean('active', true);
        $validated['show_photo'] = $request->boolean('show_photo', false);
        $validated['seats'] = $this->seatsForPersonRange((string) $validated['person_range']);
        $validated = $this->normalizeVehiclePriceFields($validated);

        $this->ensureTenantAccess($validated['company_id']);
        Vehicle::on($conn)->create($validated);

        return redirect()->route('admin.taxi.vehicles.index')->with('success', __('Voertuig is aangemaakt.'));
    }

    public function show(Vehicle $vehicle)
    {
        $this->authorizeOrPermission('vehicles.view');
        $this->ensureCanAccess($vehicle);

        $vehicle->load(['company', 'rideRequests' => fn ($q) => $q->latest('pickup_at')->limit(10)]);

        $conn = $this->moduleConnection();
        $defaultRates = DefaultRate::getByPersonRange($conn, (string) ($vehicle->person_range ?? ''), $vehicle->company_id)
            ?? DefaultRate::getDefault($conn, $vehicle->company_id);

        return view('taxi::admin.vehicles.show', compact('vehicle', 'defaultRates'));
    }

    public function edit(Vehicle $vehicle)
    {
        $this->authorizeOrPermission('vehicles.update');
        $this->ensureCanAccess($vehicle);

        $conn = $this->moduleConnection();
        $user = auth()->user();
        $resolvedCompanyId = $user->hasRole('super-admin')
            ? (session('selected_tenant') ?: $vehicle->company_id)
            : $user->company_id;
        $superAdminNeedsTenant = $user->hasRole('super-admin') && ! session('selected_tenant');
        $typeLabels = Vehicle::typeLabels();
        $personRangeLabels = $this->personRangeLabelsForForm($conn, $resolvedCompanyId);
        $defaultRatesByPersonRange = $this->defaultRatesByPersonRangeForForm($conn, $resolvedCompanyId, $personRangeLabels);

        return view('taxi::admin.vehicles.edit', compact('vehicle', 'resolvedCompanyId', 'superAdminNeedsTenant', 'typeLabels', 'personRangeLabels', 'defaultRatesByPersonRange'));
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $this->authorizeOrPermission('vehicles.update');
        $this->ensureCanAccess($vehicle);

        $conn = $this->moduleConnection();
        \App\Modules\NexaTaxi\Support\TaxiServiceClassSchema::ensure($conn);
        $user = auth()->user();

        if ($user->hasRole('super-admin')) {
            $tenantId = session('selected_tenant');
            if (! $tenantId) {
                return redirect()->back()->withInput()->withErrors([
                    'company_id' => __('Selecteer eerst een tenant in de tenant-kiezer bovenaan.'),
                ]);
            }
            if ((int) $vehicle->company_id !== (int) $tenantId) {
                return redirect()->back()->withInput()->withErrors([
                    'company_id' => __('Dit voertuig hoort bij een andere tenant. Selecteer de juiste tenant in de balk bovenaan.'),
                ]);
            }
            $companyId = (int) $tenantId;
        } else {
            $companyId = (int) $user->company_id;
        }
        $request->merge(['company_id' => $companyId]);
        $request->merge([
            'license_plate' => strtoupper(trim((string) $request->input('license_plate', ''))),
        ]);

        $personRanges = array_keys($this->personRangeLabelsForForm($conn, $companyId));
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
            'name' => 'required|string|max:255',
            'type' => 'required|in:car,van,bus',
            'license_plate' => 'required|string|max:20',
            'person_range' => ['required', Rule::in($personRanges)],
            'service_class' => ['nullable', Rule::in(array_keys(\App\Modules\NexaTaxi\Support\TaxiServiceClass::labels()))],
            'active' => 'boolean',
            'base_fare' => 'nullable|numeric|min:0',
            'price_per_km' => 'nullable|numeric|min:0',
            'price_per_min' => 'nullable|numeric|min:0',
            'min_fare' => 'nullable|numeric|min:0',
            'cleaning_costs' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
            'image_url' => 'nullable|string|max:500',
            'show_photo' => 'boolean',
        ], [
            'company_id.required' => __('Selecteer een bedrijf.'),
            'company_id.integer' => __('Selecteer een geldig bedrijf.'),
            'name.required' => __('Vul een naam in voor het voertuig.'),
            'license_plate.required' => __('Vul een kenteken in.'),
        ]);
        $validated['active'] = $request->boolean('active', true);
        $validated['show_photo'] = $request->boolean('show_photo', false);
        $validated['seats'] = $this->seatsForPersonRange((string) $validated['person_range']);
        $validated = $this->normalizeVehiclePriceFields($validated);

        $this->ensureTenantAccess($validated['company_id']);
        $vehicle->update($validated);

        return redirect()->route('admin.taxi.vehicles.index')->with('success', __('Voertuig is bijgewerkt.'));
    }

    public function destroy(Vehicle $vehicle)
    {
        $this->authorizeOrPermission('vehicles.delete');
        $this->ensureCanAccess($vehicle);

        if ($vehicle->rideRequests()->exists()) {
            return redirect()->route('admin.taxi.vehicles.index')
                ->with('error', __('Dit voertuig heeft ritten. Verwijder eerst de ritten of wijzig het voertuig bij die ritten.'));
        }
        $vehicle->delete();

        return redirect()->route('admin.taxi.vehicles.index')->with('success', __('Voertuig is verwijderd.'));
    }

    private function authorizeOrPermission(string $ability): void
    {
        if (auth()->user()->hasRole('super-admin')) {
            return;
        }
        if (! auth()->user()->can($ability)) {
            abort(403, __('Geen rechten voor deze actie.'));
        }
    }

    private function ensureTenantAccess($companyId): void
    {
        if (auth()->user()->hasRole('super-admin')) {
            return;
        }
        if ((int) $companyId !== (int) auth()->user()->company_id) {
            abort(403, __('Geen toegang tot dit bedrijf.'));
        }
    }

    /**
     * Velden die in de DB NOT NULL zijn (met default 0) vullen met 0 als ze null/leeg zijn.
     */
    private function normalizeVehiclePriceFields(array $validated): array
    {
        foreach (['price_per_km', 'price_per_min', 'min_fare'] as $key) {
            if (! array_key_exists($key, $validated) || $validated[$key] === null || $validated[$key] === '') {
                $validated[$key] = 0;
            }
        }

        return $validated;
    }

    private function ensureCanAccess(Vehicle $vehicle): void
    {
        if (! $this->canAccessResource($vehicle)) {
            abort(403, __('Geen toegang tot dit voertuig.'));
        }
    }

    /**
     * @return array<string, string>
     */
    private function personRangeLabelsForForm(string $conn, mixed $companyId): array
    {
        $labels = DefaultRate::getPersonRangeOptions($conn, $companyId);
        $labels[Vehicle::PERSON_RANGE_OVER_8] = Vehicle::personRangeLabels()[Vehicle::PERSON_RANGE_OVER_8];

        return $labels;
    }

    /**
     * Standaardtarieven per personenbereik (zelfde fallback als pricing: range → company default → platform).
     *
     * @param  array<string, string>  $personRangeLabels
     * @return array<string, array{label: string, available: bool, base_fare: string, min_fare: string, price_per_km: string, price_per_min: string, cleaning_costs: string}>
     */
    private function defaultRatesByPersonRangeForForm(string $conn, mixed $companyId, array $personRangeLabels): array
    {
        $out = [];
        foreach ($personRangeLabels as $range => $label) {
            $rate = DefaultRate::getByPersonRange($conn, (string) $range, $companyId)
                ?? DefaultRate::getDefault($conn, $companyId);
            $out[(string) $range] = [
                'label' => __($label),
                'available' => $rate !== null,
                'base_fare' => $this->formatDefaultRateAmount($rate?->base_fare),
                'min_fare' => $this->formatDefaultRateAmount($rate?->min_fare),
                'price_per_km' => $this->formatDefaultRateAmount($rate?->price_per_km),
                'price_per_min' => $this->formatDefaultRateAmount($rate?->price_per_min),
                'cleaning_costs' => $this->formatDefaultRateAmount($rate?->cleaning_costs),
            ];
        }

        return $out;
    }

    private function formatDefaultRateAmount(mixed $amount): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        return '€ '.number_format((float) $amount, 2, ',', '.');
    }

    private function seatsForPersonRange(string $range): int
    {
        if ($range === Vehicle::PERSON_RANGE_OVER_8) {
            return 9;
        }

        [, $max] = DefaultRate::parseRangeBounds($range);

        return max(1, $max);
    }
}
