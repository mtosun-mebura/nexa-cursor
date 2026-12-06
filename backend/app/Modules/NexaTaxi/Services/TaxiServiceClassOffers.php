<?php

namespace App\Modules\NexaTaxi\Services;

use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Support\TaxiServiceClass;
use App\Modules\NexaTaxi\Support\TaxiServiceClassSchema;
use App\Services\ModuleDatabaseService;
use App\Services\NexaTaxiBookingPricingService;

class TaxiServiceClassOffers
{
    public function __construct(
        private readonly NexaTaxiBookingPricingService $pricing,
        private readonly TaxiOfferSettings $settings,
        private readonly ModuleDatabaseService $moduleDb,
    ) {}

    /**
     * @param  array<string, mixed>  $quotes
     * @param  array<string, mixed>  $sectionConfig
     * @param  array<string, mixed>  $input
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    public function offers(
        array $quotes,
        array $sectionConfig,
        array $input,
        ?int $rateCompanyId,
        array $companyIds
    ): array {
        $passengers = max(1, (int) ($input['passengers'] ?? $quotes['passengers'] ?? 1));
        $needsVan = (bool) ($quotes['baggage_van_upgrade'] ?? false) || $passengers > 4;
        $available = $this->availableKeys($companyIds, $passengers, $needsVan);
        if ($available === []) {
            return [];
        }

        $standardFare = $this->pricing->baseFareForPersonRange(
            $sectionConfig,
            $input,
            Vehicle::PERSON_RANGE_1_4,
            $rateCompanyId
        );
        $vanFare = $this->pricing->baseFareForPersonRange(
            $sectionConfig,
            $input,
            Vehicle::PERSON_RANGE_5_8,
            $rateCompanyId
        );
        $busFare = $this->pricing->baseFareForPersonRange(
            $sectionConfig,
            $input,
            Vehicle::PERSON_RANGE_OVER_8,
            $rateCompanyId
        );
        $markups = $this->settings->markups($rateCompanyId);
        $discount = app(TaxiDispatchSettingsService::class)->bookingDiscountPercent($rateCompanyId);
        $factor = (100 - max(0, min(100, $discount))) / 100;

        $offers = [];
        foreach (TaxiServiceClass::keys() as $key) {
            if (! in_array($key, $available, true)) {
                continue;
            }
            $price = TaxiServiceClass::price($key, $standardFare, $vanFare, $busFare, $markups);
            $charged = $discount > 0 ? round($price * $factor, 2) : $price;
            $offers[] = [
                'id' => 'class_'.$key,
                'service_class' => $key,
                'title' => TaxiServiceClass::label($key),
                'subtitle' => TaxiServiceClass::subtitles()[$key] ?? '',
                'badge' => TaxiServiceClass::label($key),
                'button_text' => 'Selecteer',
                'features' => [TaxiServiceClass::subtitles()[$key] ?? ''],
                'price' => $charged,
                'old_price' => $discount > 0 && $price > $charged ? $price : null,
                'currency' => 'EUR',
                'person_range' => TaxiServiceClass::maxPassengers($key) <= 4
                    ? Vehicle::PERSON_RANGE_1_4
                    : (TaxiServiceClass::maxPassengers($key) <= 8 ? Vehicle::PERSON_RANGE_5_8 : Vehicle::PERSON_RANGE_OVER_8),
                'discount_percent' => $discount,
            ];
        }

        return $offers;
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    public function availableKeys(array $companyIds, int $passengers, bool $needsVan): array
    {
        $companyIds = array_values(array_unique(array_filter(array_map('intval', $companyIds), static fn (int $id) => $id > 0)));
        $conn = $this->moduleDb->getModuleConnectionName('taxi');
        TaxiServiceClassSchema::ensure($conn);

        $found = [];
        $vehicles = collect();
        if ($companyIds !== []) {
            $vehicles = Vehicle::on($conn)
                ->where('active', true)
                ->whereIn('company_id', $companyIds)
                ->get(['service_class', 'type']);
            foreach ($vehicles as $vehicle) {
                $key = TaxiServiceClass::inferredFromVehicle($vehicle->service_class, $vehicle->type);
                if (TaxiServiceClass::fits($key, $passengers, $needsVan)) {
                    $found[$key] = true;
                }
            }
        }

        if ($vehicles->isEmpty()) {
            $fallback = $passengers > 8 ? TaxiServiceClass::BUS : ($needsVan ? TaxiServiceClass::VAN : TaxiServiceClass::STANDARD);
            if (TaxiServiceClass::fits($fallback, $passengers, $needsVan)) {
                $found[$fallback] = true;
            }
        }

        return array_values(array_filter(
            TaxiServiceClass::keys(),
            static fn (string $key) => isset($found[$key])
        ));
    }
}
