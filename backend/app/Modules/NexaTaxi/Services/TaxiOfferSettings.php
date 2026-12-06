<?php

namespace App\Modules\NexaTaxi\Services;

use App\Models\GeneralSetting;
use App\Modules\NexaTaxi\Support\TaxiServiceClass;

/**
 * Opslagpercentages en veilingstappen. Zelfde bereik als de tarievenpagina:
 * platform (company null) met optionele tenant-override.
 */
class TaxiOfferSettings
{
    public const KEY_MARKUP_LUXURY = 'taxi_offer_markup_luxury';

    public const KEY_MARKUP_VIP = 'taxi_offer_markup_vip';

    public const KEY_MARKUP_ELECTRIC = 'taxi_offer_markup_electric';

    public const KEY_MARKUP_WHEELCHAIR = 'taxi_offer_markup_wheelchair';

    public const KEY_AUCTION_OPEN_PERCENT = 'taxi_offer_auction_open_percent';

    public const KEY_AUCTION_STEP_EURO = 'taxi_offer_auction_step_euro';

    public const KEY_AUCTION_STEP_MINUTES = 'taxi_offer_auction_step_minutes';

    public const DEFAULT_MARKUP_LUXURY = 20;

    public const DEFAULT_MARKUP_VIP = 35;

    public const DEFAULT_MARKUP_ELECTRIC = 10;

    public const DEFAULT_MARKUP_WHEELCHAIR = 45;

    /** 260 → ongeveer 150, zoals het veilingvoorbeeld. */
    public const DEFAULT_AUCTION_OPEN_PERCENT = 58;

    public const DEFAULT_AUCTION_STEP_EURO = 5.0;

    public const DEFAULT_AUCTION_STEP_MINUTES = 3;

    public const AUCTION_MARGIN_EURO = 50.0;

    public const AUCTION_GIVE_UP_MINUTES = 30;

    /** @return array<string, int> */
    public function markups(?int $companyId = null): array
    {
        return [
            TaxiServiceClass::LUXURY => $this->intSetting(self::KEY_MARKUP_LUXURY, self::DEFAULT_MARKUP_LUXURY, $companyId, 0, 300),
            TaxiServiceClass::VIP => $this->intSetting(self::KEY_MARKUP_VIP, self::DEFAULT_MARKUP_VIP, $companyId, 0, 300),
            TaxiServiceClass::ELECTRIC => $this->intSetting(self::KEY_MARKUP_ELECTRIC, self::DEFAULT_MARKUP_ELECTRIC, $companyId, 0, 300),
            TaxiServiceClass::WHEELCHAIR => $this->intSetting(self::KEY_MARKUP_WHEELCHAIR, self::DEFAULT_MARKUP_WHEELCHAIR, $companyId, 0, 300),
        ];
    }

    public function auctionOpenPercent(?int $companyId = null): int
    {
        return $this->intSetting(self::KEY_AUCTION_OPEN_PERCENT, self::DEFAULT_AUCTION_OPEN_PERCENT, $companyId, 1, 100);
    }

    public function auctionStepEuro(?int $companyId = null): float
    {
        $raw = GeneralSetting::get(self::KEY_AUCTION_STEP_EURO, null, $companyId);
        $value = ($raw === null || $raw === '') ? self::DEFAULT_AUCTION_STEP_EURO : (float) $raw;

        return max(0.5, min(100, round($value, 2)));
    }

    public function auctionStepMinutes(?int $companyId = null): int
    {
        return $this->intSetting(self::KEY_AUCTION_STEP_MINUTES, self::DEFAULT_AUCTION_STEP_MINUTES, $companyId, 1, 30);
    }

    /**
     * @param  array{
     *   markup_luxury?: int,
     *   markup_vip?: int,
     *   markup_electric?: int,
     *   markup_wheelchair?: int,
     *   auction_open_percent?: int,
     *   auction_step_euro?: float,
     *   auction_step_minutes?: int
     * }  $values
     */
    public function save(array $values, ?int $companyId = null): void
    {
        $this->putInt(self::KEY_MARKUP_LUXURY, (int) ($values['markup_luxury'] ?? self::DEFAULT_MARKUP_LUXURY), $companyId, 0, 300);
        $this->putInt(self::KEY_MARKUP_VIP, (int) ($values['markup_vip'] ?? self::DEFAULT_MARKUP_VIP), $companyId, 0, 300);
        $this->putInt(self::KEY_MARKUP_ELECTRIC, (int) ($values['markup_electric'] ?? self::DEFAULT_MARKUP_ELECTRIC), $companyId, 0, 300);
        $this->putInt(self::KEY_MARKUP_WHEELCHAIR, (int) ($values['markup_wheelchair'] ?? self::DEFAULT_MARKUP_WHEELCHAIR), $companyId, 0, 300);
        $this->putInt(self::KEY_AUCTION_OPEN_PERCENT, (int) ($values['auction_open_percent'] ?? self::DEFAULT_AUCTION_OPEN_PERCENT), $companyId, 1, 100);
        $step = round((float) ($values['auction_step_euro'] ?? self::DEFAULT_AUCTION_STEP_EURO), 2);
        GeneralSetting::set(self::KEY_AUCTION_STEP_EURO, (string) max(0.5, min(100, $step)), $companyId);
        $this->putInt(self::KEY_AUCTION_STEP_MINUTES, (int) ($values['auction_step_minutes'] ?? self::DEFAULT_AUCTION_STEP_MINUTES), $companyId, 1, 30);
    }

    private function intSetting(string $key, int $default, ?int $companyId, int $min, int $max): int
    {
        $raw = GeneralSetting::get($key, null, $companyId);
        $value = ($raw === null || $raw === '') ? $default : (int) $raw;

        return max($min, min($max, $value));
    }

    private function putInt(string $key, int $value, ?int $companyId, int $min, int $max): void
    {
        GeneralSetting::set($key, (string) max($min, min($max, $value)), $companyId);
    }
}
