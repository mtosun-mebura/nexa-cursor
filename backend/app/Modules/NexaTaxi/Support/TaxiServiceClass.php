<?php

namespace App\Modules\NexaTaxi\Support;

use App\Modules\NexaTaxi\Models\Vehicle;

/**
 * Aanbiedingscategorie van een voertuig. Los van auto/busje/bus:
 * die blijven het personenbereik bepalen, deze klasse bepaalt welke
 * kaart de klant ziet.
 */
class TaxiServiceClass
{
    public const STANDARD = 'standard';

    public const LUXURY = 'luxury';

    public const VAN = 'van';

    public const VIP = 'vip';

    public const ELECTRIC = 'electric';

    public const WHEELCHAIR = 'wheelchair';

    public const BUS = 'bus';

    /** @return list<string> */
    public static function keys(): array
    {
        return [
            self::STANDARD,
            self::LUXURY,
            self::VAN,
            self::VIP,
            self::ELECTRIC,
            self::WHEELCHAIR,
            self::BUS,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::STANDARD => 'Standaard',
            self::LUXURY => 'Luxe',
            self::VAN => 'Busje',
            self::VIP => 'VIP',
            self::ELECTRIC => 'Elektrisch',
            self::WHEELCHAIR => 'Rolstoeltaxi',
            self::BUS => 'Bus',
        ];
    }

    /** @return array<string, string> */
    public static function subtitles(): array
    {
        return [
            self::STANDARD => '1–4 personen',
            self::LUXURY => 'Extra comfort',
            self::VAN => 'Tot 8 personen',
            self::VIP => 'Privé en ruim',
            self::ELECTRIC => 'Elektrisch rijden',
            self::WHEELCHAIR => 'Met oprijplaat',
            self::BUS => 'Meer dan 8 personen',
        ];
    }

    public static function label(string $key): string
    {
        return self::labels()[$key] ?? $key;
    }

    public static function isKnown(?string $key): bool
    {
        return is_string($key) && in_array($key, self::keys(), true);
    }

    /** Klassen waarvan de prijs een percentage bovenop het standaardtarief is. */
    public static function usesStandardMarkup(string $key): bool
    {
        return in_array($key, [self::LUXURY, self::VIP, self::ELECTRIC, self::WHEELCHAIR], true);
    }

    public static function maxPassengers(string $key): int
    {
        return match ($key) {
            self::VAN, self::VIP, self::WHEELCHAIR => 8,
            self::BUS => 60,
            default => 4,
        };
    }

    /** Auto-formaat: past niet meer zodra de bagage een busje eist. */
    public static function isCarSized(string $key): bool
    {
        return in_array($key, [self::STANDARD, self::LUXURY, self::ELECTRIC], true);
    }

    public static function inferredFromVehicle(?string $serviceClass, ?string $type): string
    {
        if (self::isKnown($serviceClass)) {
            return (string) $serviceClass;
        }

        return match ($type) {
            Vehicle::TYPE_VAN => self::VAN,
            Vehicle::TYPE_BUS => self::BUS,
            default => self::STANDARD,
        };
    }

    public static function fits(string $key, int $passengers, bool $needsLargerVehicle): bool
    {
        if ($passengers > self::maxPassengers($key)) {
            return false;
        }
        if ($needsLargerVehicle && self::isCarSized($key)) {
            return false;
        }
        if ($key === self::BUS && $passengers <= 8 && ! $needsLargerVehicle) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, int>  $markups
     */
    public static function price(string $key, float $standardFare, float $vanFare, float $busFare, array $markups): float
    {
        if ($key === self::VAN) {
            return round($vanFare, 2);
        }
        if ($key === self::BUS) {
            return round($busFare, 2);
        }
        if ($key === self::STANDARD) {
            return round($standardFare, 2);
        }

        $percent = max(0, min(300, (int) ($markups[$key] ?? 0)));

        return round($standardFare * (1 + ($percent / 100)), 2);
    }
}
