<?php

namespace App\Modules\NexaTaxi\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\NexaTaxi\Models\DefaultRate;
use App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService;
use App\Modules\NexaTaxi\Services\TaxiOfferSettings;
use App\Modules\NexaTaxi\Support\DefaultRateSchema;
use App\Modules\NexaTaxi\Traits\UsesModuleDatabase;
use App\Support\Admin\AdminTenantScope;
use Illuminate\Http\Request;

class TarievenController extends Controller
{
    use UsesModuleDatabase;

    public function edit()
    {
        $this->abortIfMarketplace();
        $this->authorizeOrPermissionAny(['rates.view', 'vehicles.view']);

        $conn = $this->moduleConnection();
        $scopeCompanyId = app(AdminTenantScope::class)->selectedTenantId();
        $rates = DefaultRate::getRatesForEdit($conn, $scopeCompanyId);
        $eveningNight = DefaultRate::eveningNightSettings($rates->first());
        $platformRatesForImport = $this->platformRatesForImport($conn, $scopeCompanyId);

        $offerSettings = app(TaxiOfferSettings::class);

        return view('taxi::admin.tarieven.edit', [
            'rates' => $rates,
            'eveningNight' => $eveningNight,
            'scopeCompanyId' => $scopeCompanyId,
            'scopeCompanyName' => $this->scopeCompanyName($scopeCompanyId),
            'platformRatesForImport' => $platformRatesForImport,
            'bookingDiscountPercent' => app(TaxiDispatchSettingsService::class)->bookingDiscountPercent($scopeCompanyId),
            'offerMarkups' => $offerSettings->markups($scopeCompanyId),
            'auctionOpenPercent' => $offerSettings->auctionOpenPercent($scopeCompanyId),
            'auctionStepEuro' => $offerSettings->auctionStepEuro($scopeCompanyId),
            'auctionStepMinutes' => $offerSettings->auctionStepMinutes($scopeCompanyId),
        ]);
    }

    /**
     * NEXA Suite (company_id null) rate rows for tenant import UI. Empty when already on platform scope.
     *
     * @return list<array{person_range: string, base_fare: mixed, min_fare: mixed, price_per_km: mixed, price_per_min: mixed, cleaning_costs: mixed}>
     */
    private function platformRatesForImport(string $conn, ?int $scopeCompanyId): array
    {
        if ($scopeCompanyId === null || ! DefaultRate::hasCompanyIdColumn($conn)) {
            return [];
        }

        return DefaultRate::queryForCompany($conn, null)
            ->get()
            ->sortBy(function (DefaultRate $rate) {
                [$start, $end] = DefaultRate::parseRangeBounds((string) $rate->person_range);

                return ($start * 1000) + $end;
            })
            ->values()
            ->map(fn (DefaultRate $rate) => [
                'person_range' => (string) $rate->person_range,
                'base_fare' => $rate->base_fare,
                'min_fare' => $rate->min_fare,
                'price_per_km' => $rate->price_per_km,
                'price_per_min' => $rate->price_per_min,
                'cleaning_costs' => $rate->cleaning_costs,
            ])
            ->all();
    }

    public function update(Request $request)
    {
        $this->abortIfMarketplace();
        $this->authorizeOrPermissionAny(['rates.update', 'vehicles.update']);

        $conn = $this->moduleConnection();
        DefaultRateSchema::ensureColumns($conn);
        $scopeCompanyId = app(AdminTenantScope::class)->selectedTenantId();
        $normalize = function (array $arr) {
            $optional = ['base_fare', 'cleaning_costs', 'person_range'];
            foreach ($arr as $k => $v) {
                if ($v === '') {
                    $arr[$k] = in_array($k, $optional, true) ? null : 0;
                }
            }

            return $arr;
        };
        $rates = array_map($normalize, (array) $request->input('rates', []));
        $request->merge(['rates' => $rates]);

        $request->validate([
            'rates' => 'required|array|min:1',
            'rates.*.person_range' => ['required', 'regex:/^\d+\s*-\s*\d+$/'],
            'rates.*.base_fare' => 'nullable|numeric|min:0',
            'rates.*.min_fare' => 'nullable|numeric|min:0',
            'rates.*.price_per_km' => 'nullable|numeric|min:0',
            'rates.*.price_per_min' => 'nullable|numeric|min:0',
            'rates.*.cleaning_costs' => 'nullable|numeric|min:0',
            'evening_night_multiplier' => 'required|numeric|min:1|max:5',
            'evening_night_from_hour' => 'required|integer|min:0|max:23',
            'evening_night_until_hour' => 'required|integer|min:0|max:23',
            'booking_discount_percent' => 'nullable|integer|min:0|max:100',
            'markup_luxury' => 'nullable|integer|min:0|max:300',
            'markup_vip' => 'nullable|integer|min:0|max:300',
            'markup_electric' => 'nullable|integer|min:0|max:300',
            'markup_wheelchair' => 'nullable|integer|min:0|max:300',
            'auction_open_percent' => 'nullable|integer|min:1|max:100',
            'auction_step_euro' => 'nullable|numeric|min:0.5|max:100',
            'auction_step_minutes' => 'nullable|integer|min:1|max:30',
        ]);

        $eveningNight = [
            'evening_night_multiplier' => round((float) $request->input('evening_night_multiplier'), 2),
            'evening_night_from_hour' => DefaultRate::normalizeHour($request->input('evening_night_from_hour')),
            'evening_night_until_hour' => DefaultRate::normalizeHour($request->input('evening_night_until_hour')),
        ];

        $normalized = [];
        foreach ($rates as $row) {
            $range = preg_replace('/\s+/', '', (string) ($row['person_range'] ?? ''));
            if (! preg_match('/^\d+-\d+$/', $range)) {
                continue;
            }
            [$start, $end] = DefaultRate::parseRangeBounds($range);
            $normalizedRange = $start . '-' . $end;
            $payload = [
                'person_range' => $normalizedRange,
                'base_fare' => ($row['base_fare'] ?? null) === '' ? null : ($row['base_fare'] ?? null),
                'min_fare' => ($row['min_fare'] ?? 0) === '' ? 0 : ($row['min_fare'] ?? 0),
                'price_per_km' => ($row['price_per_km'] ?? 0) === '' ? 0 : ($row['price_per_km'] ?? 0),
                'price_per_min' => ($row['price_per_min'] ?? 0) === '' ? 0 : ($row['price_per_min'] ?? 0),
                'cleaning_costs' => ($row['cleaning_costs'] ?? null) === '' ? null : ($row['cleaning_costs'] ?? null),
                ...$eveningNight,
            ];
            if (DefaultRate::hasCompanyIdColumn($conn)) {
                $payload['company_id'] = $scopeCompanyId;
            }
            $normalized[$normalizedRange] = $payload;
        }
        if (empty($normalized)) {
            return back()->withErrors(['rates' => __('Voeg minimaal 1 geldig personenbereik toe.')])->withInput();
        }

        $existing = DefaultRate::queryForCompany($conn, $scopeCompanyId)->get()->keyBy('person_range');
        foreach ($normalized as $range => $payload) {
            $rate = $existing->get($range);
            if ($rate) {
                $rate->update($payload);
            } else {
                DefaultRate::on($conn)->create($payload);
            }
        }
        $toDelete = $existing->keys()->diff(array_keys($normalized))->all();
        if (! empty($toDelete)) {
            DefaultRate::queryForCompany($conn, $scopeCompanyId)->whereIn('person_range', $toDelete)->delete();
        }

        app(TaxiDispatchSettingsService::class)->setBookingDiscountPercent(
            (int) $request->input('booking_discount_percent', 0),
            $scopeCompanyId
        );
        app(TaxiOfferSettings::class)->save([
            'markup_luxury' => (int) $request->input('markup_luxury', TaxiOfferSettings::DEFAULT_MARKUP_LUXURY),
            'markup_vip' => (int) $request->input('markup_vip', TaxiOfferSettings::DEFAULT_MARKUP_VIP),
            'markup_electric' => (int) $request->input('markup_electric', TaxiOfferSettings::DEFAULT_MARKUP_ELECTRIC),
            'markup_wheelchair' => (int) $request->input('markup_wheelchair', TaxiOfferSettings::DEFAULT_MARKUP_WHEELCHAIR),
            'auction_open_percent' => (int) $request->input('auction_open_percent', TaxiOfferSettings::DEFAULT_AUCTION_OPEN_PERCENT),
            'auction_step_euro' => (float) $request->input('auction_step_euro', TaxiOfferSettings::DEFAULT_AUCTION_STEP_EURO),
            'auction_step_minutes' => (int) $request->input('auction_step_minutes', TaxiOfferSettings::DEFAULT_AUCTION_STEP_MINUTES),
        ], $scopeCompanyId);

        if ($scopeCompanyId) {
            \App\Support\TenantPublicCache::bump($scopeCompanyId);
        }

        return redirect()->route('admin.taxi.tarieven.edit')->with('success', __('Tarieven zijn bijgewerkt.'));
    }

    private function scopeCompanyName(?int $scopeCompanyId): ?string
    {
        if ($scopeCompanyId === null) {
            return null;
        }

        return Company::query()->whereKey($scopeCompanyId)->value('name');
    }

    private function abortIfMarketplace(): void
    {
        $user = auth()->user();
        if ($user && ($user->isSuperAdmin() || $user->hasRole('super-admin'))) {
            return;
        }
        $companyId = app(AdminTenantScope::class)->selectedTenantId();
        $company = $companyId ? Company::query()->find($companyId) : null;
        $package = strcasecmp((string) ($company->package_key ?? ''), \App\Services\MarketplaceCompanyRegistrationService::PACKAGE_KEY) === 0;
        if ($package || ($user && $user->hasRole('marketplace'))) {
            abort(403, __('Tarieven zijn niet beschikbaar voor marketplace-bedrijven.'));
        }
    }

    private function authorizeOrPermissionAny(array $abilities): void
    {
        if (auth()->user()->hasRole('super-admin')) {
            return;
        }
        foreach ($abilities as $ability) {
            if (auth()->user()->can($ability)) {
                return;
            }
        }
        abort(403, __('Geen rechten voor deze actie.'));
    }
}
