<?php

namespace App\Modules\NexaTaxi\Services;

use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Support\TaxiServiceClass;
use App\Services\ModuleDatabaseService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Klantprijs blijft staan. Chauffeurs zien een lager startbedrag dat
 * elke stap omhoog gaat, nooit dichter dan €50 bij wat de klant betaalt.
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

        return $this->payload($ride) !== null || ($ride->isNexaSuiteBooking() && (float) ($ride->quoted_price ?? 0) >= 0.01);
    }

    public function driverAmount(RideRequest $ride, ?CarbonInterface $now = null): ?float
    {
        if ($ride->isContractRide()) {
            return null;
        }

        $payload = $this->payload($ride);
        if ($payload === null) {
            if (! $ride->isNexaSuiteBooking()) {
                return null;
            }
            $customer = (float) ($ride->quoted_price ?? $ride->final_price ?? 0);
            if ($customer < 0.01) {
                return null;
            }
            $payload = [
                'customer_price' => $customer,
                'started_at' => ($ride->created_at ?? now())->toIso8601String(),
            ];
        }

        $accepted = $payload['accepted_amount'] ?? null;
        if (is_numeric($accepted) && (float) $accepted > 0) {
            return round((float) $accepted, 2);
        }

        $customer = (float) ($payload['customer_price'] ?? $ride->quoted_price ?? 0);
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
        $ceiling = round(max(0, $customerPrice - $margin), 2);
        $opening = round($customerPrice * (max(1, min(100, $openPercent)) / 100), 2);
        if ($opening > $ceiling) {
            $opening = $ceiling;
        }
        if ($opening < 0) {
            $opening = 0;
        }

        $elapsedMinutes = max(0, $startedAt->diffInMinutes($now, false));
        $cappedMinutes = min($elapsedMinutes, max(0, $giveUpMinutes));
        $steps = $stepMinutes > 0 ? intdiv((int) $cappedMinutes, $stepMinutes) : 0;
        $amount = round($opening + ($steps * max(0, $stepEuro)), 2);

        return min($ceiling, max(0, $amount));
    }

    public function giveUpAt(RideRequest $ride): ?CarbonInterface
    {
        if ($ride->isContractRide() || ! $ride->isNexaSuiteBooking()) {
            return null;
        }
        if ($ride->driver_id) {
            return null;
        }

        $payload = $this->payload($ride) ?? [];
        $minutes = max(1, (int) ($payload['give_up_minutes'] ?? TaxiOfferSettings::AUCTION_GIVE_UP_MINUTES));

        return $this->startedAt($payload, $ride)->copy()->addMinutes($minutes);
    }

    /** Seconden tot de volgende stap, of null als de veiling stilstaat (normale aanbiedtijd). */
    public function offerTtlSeconds(RideRequest $ride): ?int
    {
        if (! $ride->isNexaSuiteBooking() || $ride->isContractRide() || $ride->driver_id) {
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
