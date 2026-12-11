<?php

namespace App\Modules\NexaTaxi\Services;

use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Support\TaxiServiceClass;
use App\Services\ModuleDatabaseService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Klantprijs blijft staan. Chauffeurs zien een lager startbedrag
 * (auction_open_percent is hun aandeel van die prijs) dat elke
 * auction_step_minutes omhoog gaat met auction_step_euro.
 * Onder €40 krimpt de platformkorting mee. Het stijgen stopt bij
 * klantprijs min €50 zodra dat plafond nog boven het startbedrag ligt,
 * anders bij de klantprijs. Nooit €0 als de klant meer dan 0 betaalde.
 * Na een half uur stopt het stijgen en geldt de normale wacht/annuleer-vraag.
 */
class TaxiRideAuction
{
    public const PAYLOAD_KEY = 'auction';

    public function __construct(private readonly TaxiOfferSettings $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function openingPayload(float $customerPrice, ?int $companyId = null): array
    {
        $customerPrice = round(max(0, $customerPrice), 2);

        return [
            'customer_price' => $customerPrice,
            'started_at' => now()->toIso8601String(),
            'open_percent' => $this->settings->auctionOpenPercent($companyId),
            'step_euro' => $this->settings->auctionStepEuro($companyId),
            'step_minutes' => $this->settings->auctionStepMinutes($companyId),
            'margin_euro' => TaxiOfferSettings::AUCTION_MARGIN_EURO,
            'give_up_minutes' => TaxiOfferSettings::AUCTION_GIVE_UP_MINUTES,
            'accepted_amount' => null,
        ];
    }

    public function applies(RideRequest $ride): bool
    {
        if ($ride->isContractRide()) {
            return false;
        }

        return $this->payload($ride) !== null;
    }

    public function driverAmount(RideRequest $ride, ?CarbonInterface $now = null): ?float
    {
        if ($ride->isContractRide()) {
            return null;
        }

        $payload = $this->payload($ride);
        if ($payload === null) {
            return null;
        }

        $accepted = $payload['accepted_amount'] ?? null;
        if (is_numeric($accepted) && (float) $accepted > 0) {
            return round((float) $accepted, 2);
        }

        $customer = $this->customerPrice($payload, $ride);
        if ($customer < 0.01) {
            return null;
        }

        $companyId = $ride->company_id ? (int) $ride->company_id : null;
        $openPercent = (int) ($payload['open_percent'] ?? $this->settings->auctionOpenPercent($companyId));
        $stepEuro = (float) ($payload['step_euro'] ?? $this->settings->auctionStepEuro($companyId));
        $stepMinutes = max(1, (int) ($payload['step_minutes'] ?? $this->settings->auctionStepMinutes($companyId)));
        $margin = (float) ($payload['margin_euro'] ?? TaxiOfferSettings::AUCTION_MARGIN_EURO);
        $giveUp = max(1, (int) ($payload['give_up_minutes'] ?? TaxiOfferSettings::AUCTION_GIVE_UP_MINUTES));

        return self::amountAt(
            $customer,
            $this->startedAt($payload, $ride),
            $now ? Carbon::parse($now) : now(),
            $openPercent,
            $stepEuro,
            $stepMinutes,
            $margin,
            $giveUp
        );
    }

    public static function amountAt(
        float $customerPrice,
        CarbonInterface $startedAt,
        CarbonInterface $now,
        int $openPercent,
        float $stepEuro,
        int $stepMinutes,
        float $margin,
        int $giveUpMinutes
    ): float {
        $customer = round(max(0, $customerPrice), 2);
        if ($customer < 0.01) {
            return 0.0;
        }

        $opening = self::openingDriverAmount($customer, $openPercent);
        $marginCeiling = round($customer - max(0, $margin), 2);
        // €50-marge stopt het stijgen alleen als dat plafond nog boven het
        // realistische startbedrag ligt. Anders zou een rit onder €50 op €0 uitkomen.
        $ceiling = ($marginCeiling >= $opening) ? min($customer, $marginCeiling) : $customer;

        $elapsedMinutes = max(0, $startedAt->diffInMinutes($now, false));
        $cappedMinutes = min($elapsedMinutes, max(0, $giveUpMinutes));
        $steps = $stepMinutes > 0 ? intdiv((int) $cappedMinutes, $stepMinutes) : 0;
        $amount = round($opening + ($steps * max(0, $stepEuro)), 2);
        $amount = min($ceiling, max($opening, $amount));

        return round($amount, 2);
    }

    /**
     * auction_open_percent is het startaandeel van de chauffeur (58% van €260 ≈ €150),
     * geen platformkorting. De korting is 100 - percent en krimpt onder €40:
     * effectiveCut = configuredCut * min(1, customer / 40).
     * Minimaal €0,50 zolang de klant minstens dat betaalde, nooit boven de klantprijs.
     */
    public static function openingDriverAmount(float $customerPrice, int $openPercent): float
    {
        $customer = round(max(0, $customerPrice), 2);
        if ($customer < 0.01) {
            return 0.0;
        }

        $share = max(1, min(100, $openPercent));
        $configuredCut = 100 - $share;
        $effectiveCut = $configuredCut * min(1.0, $customer / 40);
        $amount = round($customer * (1 - ($effectiveCut / 100)), 2);
        if ($amount < 0.50) {
            $amount = 0.50;
        }
        if ($amount > $customer) {
            $amount = $customer;
        }

        return round(max(0.01, $amount), 2);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function customerPrice(array $payload, RideRequest $ride): float
    {
        $candidates = [
            $payload['customer_price'] ?? null,
            $ride->quoted_price,
            $ride->final_price,
        ];
        $selected = is_array($ride->selected_offer_payload) ? $ride->selected_offer_payload : [];
        $candidates[] = $selected['price'] ?? null;

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate) && (float) $candidate >= 0.01) {
                return round((float) $candidate, 2);
            }
        }

        return 0.0;
    }

    public function giveUpAt(RideRequest $ride): ?CarbonInterface
    {
        if ($ride->isContractRide() || ! $ride->isNexaSuiteBooking() || $ride->driver_id) {
            return null;
        }

        $payload = $this->payload($ride);
        if ($payload === null) {
            return null;
        }
        $minutes = max(1, (int) ($payload['give_up_minutes'] ?? TaxiOfferSettings::AUCTION_GIVE_UP_MINUTES));

        return $this->startedAt($payload, $ride)->copy()->addMinutes($minutes);
    }

    /** Seconden tot de volgende stap, of null als de veiling stilstaat (normale aanbiedtijd). */
    public function offerTtlSeconds(RideRequest $ride): ?int
    {
        if (! $ride->isNexaSuiteBooking() || $ride->isContractRide() || $ride->driver_id || $this->payload($ride) === null) {
            return null;
        }

        $giveUp = $this->giveUpAt($ride);
        if ($giveUp && now()->greaterThanOrEqualTo($giveUp)) {
            return null;
        }

        $payload = $this->payload($ride) ?? [];
        $companyId = $ride->company_id ? (int) $ride->company_id : null;
        $minutes = max(1, (int) ($payload['step_minutes'] ?? $this->settings->auctionStepMinutes($companyId)));

        return $minutes * 60;
    }

    public function lockAcceptedAmount(string $conn, RideRequest $ride): RideRequest
    {
        $amount = $this->driverAmount($ride);
        if ($amount === null) {
            return $ride;
        }

        $fresh = RideRequest::on($conn)->find($ride->id) ?? $ride;
        $booking = is_array($fresh->booking_payload) ? $fresh->booking_payload : [];
        $auction = is_array($booking[self::PAYLOAD_KEY] ?? null) ? $booking[self::PAYLOAD_KEY] : $this->openingPayload($amount);
        $auction['accepted_amount'] = $amount;
        $auction['accepted_at'] = now()->toIso8601String();
        $booking[self::PAYLOAD_KEY] = $auction;
        $fresh->update(['booking_payload' => $booking]);

        return $fresh->fresh() ?? $fresh;
    }

    public function serviceClass(RideRequest $ride): ?string
    {
        $booking = is_array($ride->booking_payload) ? $ride->booking_payload : [];
        $fromBooking = $booking['service_class'] ?? null;
        if (TaxiServiceClass::isKnown(is_string($fromBooking) ? $fromBooking : null)) {
            return $fromBooking;
        }

        $selected = is_array($ride->selected_offer_payload) ? $ride->selected_offer_payload : [];
        $fromOffer = $selected['service_class'] ?? null;

        return TaxiServiceClass::isKnown(is_string($fromOffer) ? $fromOffer : null) ? $fromOffer : null;
    }

    public function vehicleMatches(?Vehicle $vehicle, ?string $serviceClass): bool
    {
        if (! TaxiServiceClass::isKnown($serviceClass)) {
            return true;
        }

        if (! $vehicle) {
            return $serviceClass === TaxiServiceClass::STANDARD;
        }

        return TaxiServiceClass::inferredFromVehicle(
            $vehicle->service_class ?? null,
            $vehicle->type ?? null
        ) === $serviceClass;
    }

    public function moduleConnection(): string
    {
        return app(ModuleDatabaseService::class)->getModuleConnectionName('taxi');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function startedAt(array $payload, RideRequest $ride): CarbonInterface
    {
        $raw = $payload['started_at'] ?? null;
        if (is_string($raw) && $raw !== '') {
            try {
                return Carbon::parse($raw);
            } catch (\Throwable) {
                // val terug op aanmaaktijd
            }
        }

        return $ride->created_at ? $ride->created_at->copy() : now();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payload(RideRequest $ride): ?array
    {
        $booking = is_array($ride->booking_payload) ? $ride->booking_payload : [];
        $auction = $booking[self::PAYLOAD_KEY] ?? null;

        return is_array($auction) ? $auction : null;
    }
}
