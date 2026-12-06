<?php

namespace App\Modules\NexaTaxi\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    protected $table = 'vehicles';

    protected $fillable = [
        'company_id',
        'name',
        'type',
        'service_class',
        'license_plate',
        'seats',
        'person_range',
        'active',
        'base_fare',
        'price_per_km',
        'price_per_min',
        'min_fare',
        'cleaning_costs',
        'notes',
        'image_url',
        'show_photo',
        'driver_photo_path',
    ];

    protected $casts = [
        'active' => 'boolean',
        'show_photo' => 'boolean',
        'base_fare' => 'decimal:2',
        'price_per_km' => 'decimal:2',
        'price_per_min' => 'decimal:2',
        'min_fare' => 'decimal:2',
        'cleaning_costs' => 'decimal:2',
    ];

    public const TYPE_CAR = 'car';

    public const TYPE_VAN = 'van';

    public const TYPE_BUS = 'bus';

    public const PERSON_RANGE_1_4 = '1-4';

    public const PERSON_RANGE_5_8 = '5-8';

    /** Geen vast maximum in de tarieven; een bus valt hieronder. */
    public const PERSON_RANGE_OVER_8 = '9+';

    public static function typeLabels(): array
    {
        return [
            self::TYPE_CAR => 'Auto',
            self::TYPE_VAN => 'Busje',
            self::TYPE_BUS => 'Bus',
        ];
    }

    public static function personRangeLabels(): array
    {
        return [
            self::PERSON_RANGE_1_4 => 't/m 4 personen',
            self::PERSON_RANGE_5_8 => '5 t/m 8 personen',
            self::PERSON_RANGE_OVER_8 => 'meer dan 8 personen',
        ];
    }

    public static function personRangeForType(string $type): string
    {
        return match ($type) {
            self::TYPE_VAN => self::PERSON_RANGE_5_8,
            self::TYPE_BUS => self::PERSON_RANGE_OVER_8,
            default => self::PERSON_RANGE_1_4,
        };
    }

    public static function typeForPersonRange(string $range): string
    {
        return match ($range) {
            self::PERSON_RANGE_5_8 => self::TYPE_VAN,
            self::PERSON_RANGE_OVER_8 => self::TYPE_BUS,
            default => self::TYPE_CAR,
        };
    }

    public static function rangeFitsPassengers(string $range, int $passengers): bool
    {
        if ($passengers <= 4) {
            return true;
        }
        if ($passengers <= 8) {
            return $range === self::PERSON_RANGE_5_8;
        }

        return $range === self::PERSON_RANGE_OVER_8;
    }

    /**
     * Relatief pad of absolute URL van de gekozen dummy voor dit type/range.
     * Prefer {@see placeholderUrl()} voor weergave.
     */
    public static function placeholderAsset(?string $personRange, ?string $type = null): string
    {
        return app(\App\Services\VehicleDummyImageService::class)
            ->relativeAssetForType($type, $personRange);
    }

    public static function placeholderUrl(?string $type = null, ?string $personRange = null): string
    {
        return app(\App\Services\VehicleDummyImageService::class)
            ->publicUrlForType($type, $personRange);
    }

    public static function placeholderBackgroundColor(): ?string
    {
        return app(\App\Services\VehicleDummyImageService::class)->backgroundColor();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function rideRequests(): HasMany
    {
        return $this->hasMany(RideRequest::class, 'vehicle_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->type] ?? $this->type;
    }

    public function fleetLabel(): string
    {
        $plate = trim((string) ($this->license_plate ?? ''));
        $name = trim((string) ($this->name ?? ''));
        if ($plate !== '' && $name !== '') {
            return $plate.' · '.$name;
        }

        if ($plate !== '') {
            return $plate;
        }

        return $name !== '' ? $name : 'Voertuig '.$this->id;
    }
}
