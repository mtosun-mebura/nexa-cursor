<?php

namespace App\Services;

use App\Models\Module;
use App\Modules\NexaTaxi\Models\DefaultRate;
use App\Modules\NexaTaxi\Models\Vehicle;
use App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService;
use Carbon\Carbon;

class NexaTaxiBookingPricingService
{
    /**
     * Standaard accentkleur (rgb(57, 113, 243)) voor de Taxi boekingsmodule: primair + actieve tab, en fallbacks in de UI.
     */
    public const DEFAULT_BRAND_ACCENT_HEX = '#f97316';

    public function __construct(
        protected ModuleDatabaseService $moduleDb,
        protected WebsiteBuilderService $websiteBuilder
    ) {}

    public function getDefaultSectionConfig(): array
    {
        return [
            'title' => 'Boek eenvoudig je taxirit',
            'subtitle' => '',
            'step_labels' => [
                'step1' => 'Bagage',
                'step2' => 'Aanbiedingen',
                'step3' => 'Reisgegevens',
                'step4' => 'Contactgegevens',
                'step5' => 'Bevestiging',
            ],
            'step_order' => ['trip', 'baggage', 'offers', 'contact', 'confirm'],
            'style' => [
                'primary_color' => self::DEFAULT_BRAND_ACCENT_HEX,
                'active_tab_color' => self::DEFAULT_BRAND_ACCENT_HEX,
                'title_color' => self::DEFAULT_BRAND_ACCENT_HEX,
                'tab_font_size_px' => '14',
                'title_font_size_px' => '24',
                'step_heading_font_size_px' => '20',
                'field_heading_font_size_px' => '16',
                'route_map_zoom' => '14',
                'live_map_position' => 'beside_card',
                'background_color' => '#ffffff',
                'text_color' => '#111827',
                'card_bg_color' => '#ffffff',
                'border_radius' => 12,
                'container_max_width' => '100%',
                'container_min_height' => '',
                'align' => 'center',
            ],
            'logic' => [
                'min_passengers' => 1,
                'max_passengers' => 8,
                'default_passengers' => 1,
                'return_enabled_by_default' => false,
                'skip_baggage_step' => false,
                'max_stopovers' => 3,
                'return_price_multiplier' => 2.0,
                'offer_display_mode' => 'vehicle',
                'marketplace_radius_km' => \App\Services\NearestTaxiTenantResolver::MARKETPLACE_RADIUS_KM,
                'marketplace_availability_check_seconds' => 3,
                'person_range_base_price_multiplier' => 1.0,
                'person_range_base_old_price_multiplier' => 1.2,
                'use_evening_night_tariff' => true,
                'baggage_van_upgrade_enabled' => true,
                'baggage_car_max_units' => 4,
                'baggage_upgrade_person_range' => '5-8',
                'show_live_fleet' => false,
                'show_live_fleet_demo' => false,
                'live_fleet_refresh_seconds' => 1,
                'live_fleet_car_color' => '#ea580c',
            ],
            'texts' => [
                'pickup_placeholder' => 'straatnaam met huisnummer',
                'dropoff_placeholder' => 'straatnaam met huisnummer',
                'pickup_datetime_placeholder' => 'Selecteer datum en tijd',
                'return_datetime_placeholder' => 'Selecteer datum en tijd',
                'person_range_feature_text' => 'Tarief op basis van aantal personen',
                'remarks_placeholder' => 'Opmerking(en)',
                'offer_button_text' => 'Selecteer',
                'submit_button_text' => 'Boeking versturen',
                'success_message' => 'Bedankt! Je boeking is ontvangen.',
                'baggage_van_upgrade_message' => 'Vanwege de hoeveelheid bagage tonen we bus- of van-aanbiedingen.',
            ],
            'baggage_items' => [
                ['key' => 'large', 'title' => 'Grote ruimbagage', 'subtitle' => '85cm x 55cm x 35cm', 'icon' => 'ki-filled ki-briefcase', 'price' => 0, 'max_qty' => 6, 'baggage_units' => 2],
                ['key' => 'small', 'title' => 'Kleine ruimbagage', 'subtitle' => '55cm x 45cm x 25cm', 'icon' => 'ki-filled ki-bag', 'price' => 0, 'max_qty' => 6, 'baggage_units' => 1],
                ['key' => 'hand', 'title' => 'Handbagage', 'subtitle' => 'Handtas, rugzak, etc.', 'icon' => 'ki-filled ki-handcart', 'price' => 0, 'max_qty' => 6, 'baggage_units' => 0],
            ],
            'special_items' => [
                ['key' => 'wheelchair', 'title' => 'Opvouwbare rolstoel', 'icon' => 'ki-filled ki-wheelchair', 'price' => 0, 'max_qty' => 4, 'baggage_units' => 2],
                ['key' => 'winter', 'title' => 'Wintersport', 'icon' => 'ki-filled ki-snowflake', 'price' => 0, 'max_qty' => 4, 'baggage_units' => 4],
                ['key' => 'golf', 'title' => 'Golftas', 'icon' => 'ki-filled ki-golf', 'price' => 0, 'max_qty' => 4, 'baggage_units' => 2],
                ['key' => 'stroller', 'title' => 'Kinderwagen', 'icon' => 'ki-filled ki-user', 'price' => 0, 'max_qty' => 4, 'baggage_units' => 2],
                ['key' => 'pets', 'title' => 'Huisdieren', 'icon' => 'ki-filled ki-heart', 'price' => 0, 'max_qty' => 4, 'baggage_units' => 0],
            ],
            'offers' => [],
            'maps' => [
                'country' => 'nl',
                'language' => 'nl',
            ],
            'app_links' => [
                'enabled' => true,
                'heading' => 'Download de Nexa Taxi-app',
                'app_store_url' => (string) config('nexa.app_store_url', ''),
                'play_store_url' => (string) config('nexa.play_store_url', ''),
            ],
        ];
    }

    public function mergeSectionConfig(array $raw): array
    {
        $defaults = $this->getDefaultSectionConfig();
        $section = $defaults;
        $section['title'] = isset($raw['title']) && trim((string) $raw['title']) !== '' ? trim((string) $raw['title']) : $defaults['title'];
        $section['subtitle'] = isset($raw['subtitle']) ? trim((string) $raw['subtitle']) : '';

        $stepLabels = is_array($raw['step_labels'] ?? null) ? $raw['step_labels'] : [];
        foreach ($defaults['step_labels'] as $k => $v) {
            $value = isset($stepLabels[$k]) ? trim((string) $stepLabels[$k]) : $v;
            $section['step_labels'][$k] = $value !== '' ? $value : $v;
        }
        $allowedStepKeys = ['trip', 'baggage', 'offers', 'contact', 'confirm'];
        $rawStepOrder = is_array($raw['step_order'] ?? null) ? array_values($raw['step_order']) : [];
        $normalizedOrder = [];
        foreach ($rawStepOrder as $stepKey) {
            $stepKey = trim((string) $stepKey);
            if ($stepKey !== '' && in_array($stepKey, $allowedStepKeys, true) && ! in_array($stepKey, $normalizedOrder, true)) {
                $normalizedOrder[] = $stepKey;
            }
        }
        foreach ($defaults['step_order'] as $defaultStepKey) {
            if (! in_array($defaultStepKey, $normalizedOrder, true)) {
                $normalizedOrder[] = $defaultStepKey;
            }
        }
        $section['step_order'] = array_slice($normalizedOrder, 0, 5);

        $style = is_array($raw['style'] ?? null) ? $raw['style'] : [];
        foreach ($defaults['style'] as $k => $v) {
            $rawVal = isset($style[$k]) ? trim((string) $style[$k]) : '';
            $section['style'][$k] = $rawVal !== '' ? $rawVal : $v;
        }
        $section['style']['border_radius'] = max(0, min(40, (int) ($section['style']['border_radius'] ?? $defaults['style']['border_radius'])));
        $width = trim((string) ($section['style']['container_max_width'] ?? ''));
        $section['style']['container_max_width'] = preg_match('/^(100|[1-9]\d?)%$/', $width) ? $width : $defaults['style']['container_max_width'];
        $minHeight = strtolower(trim((string) ($section['style']['container_min_height'] ?? '')));
        if ($minHeight === '' || $minHeight === 'auto') {
            $section['style']['container_min_height'] = '';
        } elseif (preg_match('/^(\d{2,4})(px|vh)$/', $minHeight, $mh)) {
            $num = (int) $mh[1];
            $unit = $mh[2];
            if ($unit === 'px' && $num >= 200 && $num <= 2000) {
                $section['style']['container_min_height'] = $num.'px';
            } elseif ($unit === 'vh' && $num >= 20 && $num <= 100) {
                $section['style']['container_min_height'] = $num.'vh';
            } else {
                $section['style']['container_min_height'] = '';
            }
        } else {
            $section['style']['container_min_height'] = '';
        }
        $align = trim((string) ($section['style']['align'] ?? $defaults['style']['align']));
        $section['style']['align'] = in_array($align, ['left', 'center', 'right'], true) ? $align : $defaults['style']['align'];

        $tabFontPx = (int) ($section['style']['tab_font_size_px'] ?? $defaults['style']['tab_font_size_px']);
        $tabFontPx = ($tabFontPx >= 10 && $tabFontPx <= 24 && $tabFontPx % 2 === 0)
            ? $tabFontPx
            : (int) $defaults['style']['tab_font_size_px'];
        $section['style']['tab_font_size_px'] = (string) $tabFontPx;

        $titleColor = trim((string) ($section['style']['title_color'] ?? ''));
        $section['style']['title_color'] = preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $titleColor)
            ? $titleColor
            : $defaults['style']['title_color'];

        $titleFontPx = (int) ($section['style']['title_font_size_px'] ?? $defaults['style']['title_font_size_px']);
        $titleFontPx = ($titleFontPx >= 16 && $titleFontPx <= 72 && $titleFontPx % 2 === 0)
            ? $titleFontPx
            : (int) $defaults['style']['title_font_size_px'];
        $section['style']['title_font_size_px'] = (string) $titleFontPx;

        $stepHeadingFontPx = (int) ($section['style']['step_heading_font_size_px'] ?? $defaults['style']['step_heading_font_size_px']);
        $stepHeadingFontPx = ($stepHeadingFontPx >= 16 && $stepHeadingFontPx <= 48 && $stepHeadingFontPx % 2 === 0)
            ? $stepHeadingFontPx
            : (int) $defaults['style']['step_heading_font_size_px'];
        $section['style']['step_heading_font_size_px'] = (string) $stepHeadingFontPx;

        $fieldHeadingFontPx = (int) ($section['style']['field_heading_font_size_px'] ?? $defaults['style']['field_heading_font_size_px']);
        $fieldHeadingFontPx = ($fieldHeadingFontPx >= 12 && $fieldHeadingFontPx <= 28 && $fieldHeadingFontPx % 2 === 0)
            ? $fieldHeadingFontPx
            : (int) $defaults['style']['field_heading_font_size_px'];
        $section['style']['field_heading_font_size_px'] = (string) $fieldHeadingFontPx;

        $routeMapZoom = (int) ($section['style']['route_map_zoom'] ?? $defaults['style']['route_map_zoom']);
        $routeMapZoom = max(1, min(21, $routeMapZoom));
        $section['style']['route_map_zoom'] = (string) $routeMapZoom;

        $liveMapPosition = strtolower(trim((string) ($section['style']['live_map_position'] ?? $defaults['style']['live_map_position'])));
        $section['style']['live_map_position'] = in_array($liveMapPosition, ['beside_card', 'inside_content'], true)
            ? $liveMapPosition
            : $defaults['style']['live_map_position'];

        $logic = is_array($raw['logic'] ?? null) ? $raw['logic'] : [];
        $section['logic']['min_passengers'] = max(1, min(8, (int) ($logic['min_passengers'] ?? $defaults['logic']['min_passengers'])));
        $section['logic']['max_passengers'] = max($section['logic']['min_passengers'], min(20, (int) ($logic['max_passengers'] ?? $defaults['logic']['max_passengers'])));
        $section['logic']['default_passengers'] = max($section['logic']['min_passengers'], min($section['logic']['max_passengers'], (int) ($logic['default_passengers'] ?? $defaults['logic']['default_passengers'])));
        $section['logic']['return_enabled_by_default'] = ! empty($logic['return_enabled_by_default']);
        $section['logic']['skip_baggage_step'] = ! empty($logic['skip_baggage_step']);
        $section['logic']['max_stopovers'] = max(0, min(6, (int) ($logic['max_stopovers'] ?? $defaults['logic']['max_stopovers'])));
        $section['logic']['return_price_multiplier'] = max(1, min(3, (float) ($logic['return_price_multiplier'] ?? $defaults['logic']['return_price_multiplier'])));
        $section['logic']['offer_display_mode'] = $this->normalizeOfferDisplayMode(
            $logic['offer_display_mode'] ?? $defaults['logic']['offer_display_mode']
        );
        $section['logic']['marketplace_radius_km'] = NearestTaxiTenantResolver::normalizeRadiusKm(
            $logic['marketplace_radius_km'] ?? $defaults['logic']['marketplace_radius_km']
        );
        $availabilityCheckSeconds = (int) ($logic['marketplace_availability_check_seconds'] ?? $defaults['logic']['marketplace_availability_check_seconds']);
        $section['logic']['marketplace_availability_check_seconds'] = max(
            1,
            min(30, $availabilityCheckSeconds > 0 ? $availabilityCheckSeconds : 3)
        );
        $section['logic']['use_evening_night_tariff'] = ! empty($logic['use_evening_night_tariff']);
        $section['logic']['person_range_base_price_multiplier'] = max(0.1, min(5, (float) ($logic['person_range_base_price_multiplier'] ?? $defaults['logic']['person_range_base_price_multiplier'])));
        $section['logic']['person_range_base_old_price_multiplier'] = max(1, min(5, (float) ($logic['person_range_base_old_price_multiplier'] ?? $defaults['logic']['person_range_base_old_price_multiplier'])));
        $section['logic']['baggage_van_upgrade_enabled'] = ! empty($logic['baggage_van_upgrade_enabled']);
        $section['logic']['show_live_fleet'] = ! empty($logic['show_live_fleet']);
        $section['logic']['show_live_fleet_demo'] = ! empty($logic['show_live_fleet_demo']);
        $refreshSeconds = (int) ($logic['live_fleet_refresh_seconds'] ?? $defaults['logic']['live_fleet_refresh_seconds']);
        $section['logic']['live_fleet_refresh_seconds'] = max(1, min(30, $refreshSeconds > 0 ? $refreshSeconds : 1));
        $fleetColor = trim((string) ($logic['live_fleet_car_color'] ?? $defaults['logic']['live_fleet_car_color']));
        $section['logic']['live_fleet_car_color'] = preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $fleetColor)
            ? $fleetColor
            : $defaults['logic']['live_fleet_car_color'];
        $section['logic']['baggage_car_max_units'] = max(0, min(50, (int) ($logic['baggage_car_max_units'] ?? $defaults['logic']['baggage_car_max_units'])));
        $baggageUpgradeRange = $this->normalizePersonRange($logic['baggage_upgrade_person_range'] ?? null);
        $section['logic']['baggage_upgrade_person_range'] = $baggageUpgradeRange ?? $defaults['logic']['baggage_upgrade_person_range'];

        $texts = is_array($raw['texts'] ?? null) ? $raw['texts'] : [];
        foreach ($defaults['texts'] as $k => $v) {
            $section['texts'][$k] = isset($texts[$k]) ? trim((string) $texts[$k]) : $v;
            if ($section['texts'][$k] === '') {
                $section['texts'][$k] = $v;
            }
        }

        $section['baggage_items'] = $this->normalizePricedItems($raw['baggage_items'] ?? [], $defaults['baggage_items']);
        $section['special_items'] = $this->normalizePricedItems($raw['special_items'] ?? [], $defaults['special_items']);
        $section['offers'] = $this->normalizeOffers($raw['offers'] ?? []);
        $section['maps'] = [
            'country' => isset($raw['maps']['country']) ? strtolower(trim((string) $raw['maps']['country'])) : $defaults['maps']['country'],
            'language' => isset($raw['maps']['language']) ? strtolower(trim((string) $raw['maps']['language'])) : $defaults['maps']['language'],
        ];
        if ($section['maps']['country'] === '') {
            $section['maps']['country'] = $defaults['maps']['country'];
        }
        if ($section['maps']['language'] === '') {
            $section['maps']['language'] = $defaults['maps']['language'];
        }

        $appLinks = is_array($raw['app_links'] ?? null) ? $raw['app_links'] : [];
        $defaultApp = is_array($defaults['app_links'] ?? null) ? $defaults['app_links'] : [];
        $appStoreUrl = trim((string) ($appLinks['app_store_url'] ?? ''));
        $playStoreUrl = trim((string) ($appLinks['play_store_url'] ?? ''));
        if ($appStoreUrl === '') {
            $appStoreUrl = trim((string) ($defaultApp['app_store_url'] ?? ''));
        }
        if ($playStoreUrl === '') {
            $playStoreUrl = trim((string) ($defaultApp['play_store_url'] ?? ''));
        }
        $section['app_links'] = [
            'enabled' => array_key_exists('enabled', $appLinks)
                ? ! empty($appLinks['enabled'])
                : ! empty($defaultApp['enabled']),
            'heading' => trim((string) ($appLinks['heading'] ?? $defaultApp['heading'] ?? 'Download de Nexa Taxi-app'))
                ?: (string) ($defaultApp['heading'] ?? 'Download de Nexa Taxi-app'),
            'app_store_url' => $this->sanitizeHttpUrl($appStoreUrl),
            'play_store_url' => $this->sanitizeHttpUrl($playStoreUrl),
        ];

        return $section;
    }

    private function sanitizeHttpUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (! preg_match('#^https?://#i', $url)) {
            return '';
        }

        return $url;
    }

    /**
     * Bouw tarief-offers voor de boekingsmodule.
     *
     * @param  ?int  $tenantCompanyId  Tenant-website: tarieven en voertuigen van dit bedrijf. Null = NEXA Suite / marketplace (platformtarieven).
     */
    public function buildQuotes(array $sectionConfig, array $input, ?int $tenantCompanyId = null): array
    {
        $passengers = max(
            (int) ($sectionConfig['logic']['min_passengers'] ?? 1),
            min(
                (int) ($sectionConfig['logic']['max_passengers'] ?? 8),
                (int) ($input['passengers'] ?? ($sectionConfig['logic']['default_passengers'] ?? 1))
            )
        );
        $distanceMeters = max(0, (int) ($input['distance_meters'] ?? 0));
        // Ruwe routetijd voor weergave; vloer alleen intern bij tariefberekening.
        $durationSeconds = max(0, (int) ($input['duration_seconds'] ?? 0));
        $returnTrip = ! empty($input['return_trip']);
        $pickupAt = isset($input['pickup_at']) && trim((string) $input['pickup_at']) !== '' ? (string) $input['pickup_at'] : null;
        $waitingMinutes = max(0, (float) ($input['waiting_minutes'] ?? 0));
        $baggageContext = $this->resolveBaggagePersonRangeContext($sectionConfig, $input, $passengers, $tenantCompanyId);
        $range = $baggageContext['person_range'];
        $extraTotal = $this->calculateExtraCosts($sectionConfig, $input);

        $defaultRates = $this->getDefaultRates($range, $tenantCompanyId);
        $vehicleMap = $this->getActiveVehiclesById($range, $tenantCompanyId);
        $allVehicleMap = $this->getAllActiveVehiclesById($tenantCompanyId);
        $offers = is_array($sectionConfig['offers'] ?? null) ? $sectionConfig['offers'] : [];
        $offerDisplayMode = (string) ($sectionConfig['logic']['offer_display_mode'] ?? 'vehicle');
        if (! in_array($offerDisplayMode, ['vehicle', 'person_range'], true)) {
            $offerDisplayMode = 'vehicle';
        }
        $useEveningNightTariff = ! empty($sectionConfig['logic']['use_evening_night_tariff'] ?? true);
        $eveningNight = DefaultRate::eveningNightSettings($defaultRates);

        $resultOffers = [];
        if ($offerDisplayMode === 'person_range') {
            $personRangeVehicle = null;
            if (! empty($vehicleMap)) {
                $personRangeVehicle = collect($vehicleMap)->sortBy('name')->first();
            } elseif (! empty($allVehicleMap)) {
                $personRangeVehicle = collect($allVehicleMap)->sortBy('name')->first();
            }
            $baseRate = $this->resolveRateForVehicle(null, $defaultRates);
            $baseFare = $this->calculateFareFromRate(
                $distanceMeters,
                $durationSeconds,
                $baseRate,
                $returnTrip,
                (float) ($sectionConfig['logic']['return_price_multiplier'] ?? 2.0),
                $pickupAt,
                $waitingMinutes,
                $useEveningNightTariff,
                $eveningNight
            );
            $baseMultiplier = max(0.1, (float) ($sectionConfig['logic']['person_range_base_price_multiplier'] ?? 1.0));
            $baseOldMultiplier = max(1.0, (float) ($sectionConfig['logic']['person_range_base_old_price_multiplier'] ?? 1.2));
            $total = round(($baseFare * $baseMultiplier) + $extraTotal, 2);
            $baseOldTotal = round($total * $baseOldMultiplier, 2);
            $rangeTitle = DefaultRate::formatPersonRangeLabel($range);
            $personRangeImageUrl = $this->resolvePersonRangeImageUrl($vehicleMap) ?: $this->resolvePersonRangeImageUrl($allVehicleMap);
            if ($personRangeImageUrl === null) {
                $personRangeImageUrl = $this->defaultVehicleImageUrlForPersonRange($range);
            }
            $resultOffers[] = [
                'id' => 'person_range_'.str_replace('-', '_', $range),
                'title' => $rangeTitle,
                'badge' => $rangeTitle,
                'button_text' => $sectionConfig['texts']['offer_button_text'] ?? 'Selecteer',
                'features' => [trim((string) ($sectionConfig['texts']['person_range_feature_text'] ?? 'Tarief op basis van aantal personen')) ?: 'Tarief op basis van aantal personen'],
                'vehicle_id' => $personRangeVehicle?->id,
                'vehicle_name' => $personRangeVehicle?->name,
                'seats' => $personRangeVehicle ? max(0, (int) ($personRangeVehicle->seats ?? 0)) : null,
                'image_url' => $personRangeImageUrl,
                'price' => $total,
                'old_price' => $baseOldTotal > $total ? $baseOldTotal : null,
                'currency' => 'EUR',
                'person_range' => $range,
            ];
        } else {
            if (empty($offers)) {
                $offers = $this->buildDefaultOffersFromVehicles(array_values($vehicleMap));
            }
            $seenVehicleIds = [];
            foreach ($offers as $idx => $offer) {
                if (! $this->offerMatchesPersonRange($offer, $range)) {
                    continue;
                }
                $vehicleId = isset($offer['vehicle_id']) && is_numeric($offer['vehicle_id']) ? (int) $offer['vehicle_id'] : null;
                if ($vehicleId !== null) {
                    if (isset($seenVehicleIds[$vehicleId])) {
                        continue;
                    }
                    $seenVehicleIds[$vehicleId] = true;
                }
                if ($tenantCompanyId !== null && $tenantCompanyId > 0 && $vehicleId !== null && ! isset($allVehicleMap[$vehicleId])) {
                    continue;
                }
                $vehicleForRate = $vehicleId !== null && isset($vehicleMap[$vehicleId]) ? $vehicleMap[$vehicleId] : null;
                $vehicleForDisplay = $vehicleId !== null && isset($allVehicleMap[$vehicleId]) ? $allVehicleMap[$vehicleId] : $vehicleForRate;
                $rate = $this->resolveRateForVehicle($vehicleForRate, $defaultRates);
                $baseFare = $this->calculateFareFromRate(
                    $distanceMeters,
                    $durationSeconds,
                    $rate,
                    $returnTrip,
                    (float) ($sectionConfig['logic']['return_price_multiplier'] ?? 2.0),
                    $pickupAt,
                    $waitingMinutes,
                    $useEveningNightTariff,
                    $eveningNight
                );
                $multiplier = max(0.1, (float) ($offer['price_multiplier'] ?? 1.0));
                $surcharge = max(0, (float) ($offer['fixed_surcharge'] ?? 0));
                $total = round(($baseFare * $multiplier) + $surcharge + $extraTotal, 2);
                $oldMultiplier = max(1.0, (float) ($offer['old_price_multiplier'] ?? 1.0));
                $oldTotal = round($total * $oldMultiplier, 2);
                $id = trim((string) ($offer['id'] ?? ('offer_'.($idx + 1))));
                $rawTitle = isset($offer['title']) ? trim((string) $offer['title']) : '';
                $rawBadge = isset($offer['badge']) ? trim((string) $offer['badge']) : '';
                $features = [];
                if (isset($offer['features']) && is_array($offer['features'])) {
                    $features = array_values(array_filter(array_map(static fn ($feature) => trim((string) $feature), $offer['features']), static fn ($feature) => $feature !== ''));
                }
                if (empty($features)) {
                    $features = $this->resolveVehicleFeatures($vehicleForDisplay);
                }
                $offerTitle = $rawTitle !== '' ? $rawTitle : ($vehicleForDisplay?->name ?? ('Aanbieding '.($idx + 1)));
                $imageVehicle = $this->resolveVehicleForOfferImage($vehicleForDisplay, $allVehicleMap, $offerTitle);
                $resultOffers[] = [
                    'id' => $id !== '' ? $id : ('offer_'.($idx + 1)),
                    'title' => $offerTitle,
                    'badge' => $rawBadge,
                    'button_text' => $offer['button_text'] ?? ($sectionConfig['texts']['offer_button_text'] ?? 'Selecteer'),
                    'features' => $features,
                    'vehicle_id' => $vehicleForDisplay?->id,
                    'vehicle_name' => $vehicleForDisplay?->name,
                    'seats' => $vehicleForDisplay ? max(0, (int) ($vehicleForDisplay->seats ?? 0)) : null,
                    'image_url' => $this->resolveVehicleImageUrlForOffer($imageVehicle) ?: $this->defaultVehicleImageUrlForPersonRange($range),
                    'price' => $total,
                    'old_price' => $oldTotal > $total ? $oldTotal : null,
                    'currency' => 'EUR',
                    'person_range' => $range,
                ];
            }
        }

        $discountPercent = app(TaxiDispatchSettingsService::class)
            ->bookingDiscountPercent($tenantCompanyId);
        $resultOffers = $this->applyBookingDiscount($resultOffers, $discountPercent);

        return [
            'passengers' => $passengers,
            'offer_display_mode' => $offerDisplayMode,
            'person_range' => $range,
            'baggage_units' => $baggageContext['baggage_units'],
            'baggage_car_max_units' => $baggageContext['baggage_car_max_units'],
            'baggage_van_upgrade' => $baggageContext['baggage_van_upgrade'],
            'distance_meters' => $distanceMeters,
            'duration_seconds' => $durationSeconds,
            'return_trip' => $returnTrip,
            'extra_total' => round($extraTotal, 2),
            'booking_discount_percent' => $discountPercent,
            'offers' => $resultOffers,
        ];
    }

    /**
     * Tarief voor één personenbereik, inclusief extra's uit de boekingsmodule.
     *
     * @param  array<string, mixed>  $sectionConfig
     * @param  array<string, mixed>  $input
     */
    public function baseFareForPersonRange(
        array $sectionConfig,
        array $input,
        string $personRange,
        ?int $tenantCompanyId = null
    ): float {
        $distanceMeters = max(0, (int) ($input['distance_meters'] ?? 0));
        $durationSeconds = max(0, (int) ($input['duration_seconds'] ?? 0));
        $returnTrip = ! empty($input['return_trip']);
        $pickupAt = isset($input['pickup_at']) && trim((string) $input['pickup_at']) !== ''
            ? (string) $input['pickup_at']
            : null;
        $waitingMinutes = max(0, (float) ($input['waiting_minutes'] ?? 0));
        $defaultRates = $this->getDefaultRates($personRange, $tenantCompanyId);
        $rate = $this->resolveRateForVehicle(null, $defaultRates);
        $useEveningNightTariff = ! empty($sectionConfig['logic']['use_evening_night_tariff'] ?? true);
        $fare = $this->calculateFareFromRate(
            $distanceMeters,
            $durationSeconds,
            $rate,
            $returnTrip,
            (float) ($sectionConfig['logic']['return_price_multiplier'] ?? 2.0),
            $pickupAt,
            $waitingMinutes,
            $useEveningNightTariff,
            DefaultRate::eveningNightSettings($defaultRates)
        );
        $extra = $this->calculateExtraCosts($sectionConfig, $input);
        $multiplier = max(0.1, (float) ($sectionConfig['logic']['person_range_base_price_multiplier'] ?? 1.0));

        return round(($fare * $multiplier) + $extra, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     * @return list<array<string, mixed>>
     */
    private function applyBookingDiscount(array $offers, int $discountPercent): array
    {
        $discountPercent = max(0, min(100, $discountPercent));
        if ($discountPercent <= 0) {
            return $offers;
        }

        $factor = (100 - $discountPercent) / 100;

        return array_map(static function (array $offer) use ($factor, $discountPercent): array {
            $price = isset($offer['price']) && is_numeric($offer['price'])
                ? (float) $offer['price']
                : null;
            if ($price === null) {
                return $offer;
            }
            $existingOld = isset($offer['old_price']) && is_numeric($offer['old_price'])
                ? (float) $offer['old_price']
                : null;
            if ($existingOld === null || $existingOld < $price) {
                $offer['old_price'] = round($price, 2);
            }
            $offer['price'] = round($price * $factor, 2);
            $offer['discount_percent'] = $discountPercent;

            return $offer;
        }, $offers);
    }

    private function normalizePricedItems(mixed $items, array $fallback): array
    {
        if (! is_array($items)) {
            return $fallback;
        }
        $out = [];
        $fallbackByKey = [];
        foreach ($fallback as $fallbackRow) {
            if (! is_array($fallbackRow)) {
                continue;
            }
            $fallbackKey = trim((string) ($fallbackRow['key'] ?? ''));
            if ($fallbackKey !== '') {
                $fallbackByKey[$fallbackKey] = $fallbackRow;
            }
        }
        foreach (array_values($items) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            if ($key === '') {
                $key = \Illuminate\Support\Str::slug($title, '_');
            }
            $out[] = [
                'key' => $key,
                'title' => $title,
                'subtitle' => isset($row['subtitle']) ? trim((string) $row['subtitle']) : '',
                'icon' => isset($row['icon']) ? trim((string) $row['icon']) : '',
                'price' => max(0, (float) ($row['price'] ?? 0)),
                'max_qty' => max(0, min(20, (int) ($row['max_qty'] ?? 4))),
                'baggage_units' => max(0, min(10, (float) ($row['baggage_units'] ?? ($fallbackByKey[$key]['baggage_units'] ?? 1)))),
            ];
        }

        return ! empty($out) ? $out : $fallback;
    }

    /**
     * @return array{baggage_units: float, baggage_car_max_units: int, baggage_van_upgrade: bool, person_range: string}
     */
    public function resolveBaggagePersonRangeContext(array $sectionConfig, array $input, int $passengers, ?int $tenantCompanyId = null): array
    {
        $passengerRange = $this->resolvePersonRangeForPassengers($passengers, $tenantCompanyId);
        $logic = is_array($sectionConfig['logic'] ?? null) ? $sectionConfig['logic'] : [];
        $maxUnits = max(0, (int) ($logic['baggage_car_max_units'] ?? 0));
        $upgradeRange = $this->normalizePersonRange($logic['baggage_upgrade_person_range'] ?? null) ?? '5-8';
        $baggageUnits = $this->calculateTrunkBaggagePieces($sectionConfig, $input);
        $upgradeEnabled = ! empty($logic['baggage_van_upgrade_enabled']);
        $fitRules = app(\App\Modules\NexaTaxi\Services\TaxiBaggageFitRules::class);
        $fitsInCar = $fitRules->fitsInCar($this->selectedBaggageQuantities($sectionConfig, $input));

        $vanUpgrade = $upgradeEnabled && ! $fitsInCar;
        $range = $passengerRange;
        if ($vanUpgrade) {
            $range = $this->higherPersonRange($passengerRange, $upgradeRange);
        }

        return [
            'baggage_units' => round($baggageUnits, 2),
            'baggage_car_max_units' => $maxUnits,
            'baggage_van_upgrade' => $vanUpgrade,
            'person_range' => $range,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function selectedBaggageQuantities(array $sectionConfig, array $input): array
    {
        $selectedBaggage = is_array($input['baggage'] ?? null) ? $input['baggage'] : [];
        $selectedSpecial = is_array($input['special_baggage'] ?? null) ? $input['special_baggage'] : [];
        $quantities = [];
        $listed = [];
        foreach (array_merge($sectionConfig['baggage_items'] ?? [], $sectionConfig['special_items'] ?? []) as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '' || isset($listed[$key])) {
                continue;
            }
            $listed[$key] = true;
            $qty = 0;
            if (array_key_exists($key, $selectedBaggage)) {
                $qty = (int) $selectedBaggage[$key];
            } elseif (array_key_exists($key, $selectedSpecial)) {
                $qty = (int) $selectedSpecial[$key];
            }
            $maxQty = max(0, (int) ($item['max_qty'] ?? 0));
            $qty = max(0, min($maxQty > 0 ? $maxQty : 20, $qty));
            if ($qty > 0) {
                $quantities[$key] = $qty;
            }
        }

        // De algemene combinaties gelden ook voor soorten die niet op deze pagina staan.
        foreach (app(\App\Modules\NexaTaxi\Services\TaxiBaggageFitRules::class)->types() as $type) {
            $key = (string) ($type['key'] ?? '');
            if ($key === '' || isset($listed[$key])) {
                continue;
            }
            $qty = 0;
            if (array_key_exists($key, $selectedBaggage)) {
                $qty = (int) $selectedBaggage[$key];
            } elseif (array_key_exists($key, $selectedSpecial)) {
                $qty = (int) $selectedSpecial[$key];
            }
            $qty = max(0, min(20, $qty));
            if ($qty > 0) {
                $quantities[$key] = $qty;
            }
        }

        return $quantities;
    }

    /**
     * Kofferbak van een normale taxi = 4 eenheden (2 grote koffers).
     * De omzetting naar een busje volgt de algemene combinatieblokken.
     */
    private function calculateTrunkBaggagePieces(array $sectionConfig, array $input): float
    {
        $total = 0.0;
        $quantities = $this->selectedBaggageQuantities($sectionConfig, $input);
        foreach (array_merge($sectionConfig['baggage_items'] ?? [], $sectionConfig['special_items'] ?? []) as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '' || $this->isCabinBaggageKey($key) || ! isset($quantities[$key])) {
                continue;
            }
            $units = max(0, (float) ($item['baggage_units'] ?? 1));
            $total += $quantities[$key] * $units;
        }

        return $total;
    }

    private function isCabinBaggageKey(string $key): bool
    {
        return in_array($key, ['hand', 'pets'], true);
    }

    public function defaultVehicleImageUrlForPersonRange(?string $range): string
    {
        $normalized = $this->normalizePersonRange($range);

        return app(VehicleDummyImageService::class)->publicUrlForType(
            Vehicle::typeForPersonRange($normalized ?: '1-4'),
            $normalized ?: '1-4'
        );
    }

    private function higherPersonRange(string $a, string $b): string
    {
        [, $aEnd] = DefaultRate::parseRangeBounds($a);
        [, $bEnd] = DefaultRate::parseRangeBounds($b);

        return $aEnd >= $bEnd ? $a : $b;
    }

    private function normalizeOffers(mixed $offers): array
    {
        if (! is_array($offers)) {
            return [];
        }
        $out = [];
        foreach (array_values($offers) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $features = [];
            if (isset($row['features']) && is_array($row['features'])) {
                foreach ($row['features'] as $feature) {
                    $feature = trim((string) $feature);
                    if ($feature !== '') {
                        $features[] = $feature;
                    }
                }
            } elseif (isset($row['features_text'])) {
                $lines = preg_split('/\R+/', (string) $row['features_text']) ?: [];
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $features[] = $line;
                    }
                }
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                $id = 'offer_'.($idx + 1);
            }
            $out[] = [
                'id' => $id,
                'title' => $title,
                'badge' => trim((string) ($row['badge'] ?? 'Standaard taxi')),
                'button_text' => trim((string) ($row['button_text'] ?? 'Selecteer')),
                'vehicle_id' => isset($row['vehicle_id']) && $row['vehicle_id'] !== '' && is_numeric($row['vehicle_id']) ? (int) $row['vehicle_id'] : null,
                'person_range' => $this->normalizePersonRange($row['person_range'] ?? null),
                'price_multiplier' => max(0.1, min(5, (float) ($row['price_multiplier'] ?? 1.0))),
                'old_price_multiplier' => max(1, min(5, (float) ($row['old_price_multiplier'] ?? 1.0))),
                'fixed_surcharge' => max(0, (float) ($row['fixed_surcharge'] ?? 0)),
                'features' => $features,
            ];
        }

        return $out;
    }

    /**
     * @param  mixed  $value
     */
    public function normalizeOfferDisplayMode($value): string
    {
        $raw = strtolower(trim((string) $value));
        if (in_array($raw, ['person_range', 'person-range', 'persons', 'passengers'], true)) {
            return 'person_range';
        }
        if (str_contains($raw, 'personen') || str_contains($raw, 'aantal personen')) {
            return 'person_range';
        }
        if (in_array($raw, ['vehicle', 'auto', 'car'], true) || str_contains($raw, 'per auto')) {
            return 'vehicle';
        }

        return 'vehicle';
    }

    private function normalizePersonRange(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }
        if (! preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})$/', $raw, $matches)) {
            return null;
        }
        $start = (int) ($matches[1] ?? 0);
        $end = (int) ($matches[2] ?? 0);
        if ($start <= 0 || $end <= 0 || $start > $end || $end > 50) {
            return null;
        }

        return $start.'-'.$end;
    }

    private function offerMatchesPersonRange(array $offer, string $activeRange): bool
    {
        $offerRange = $this->normalizePersonRange($offer['person_range'] ?? null);
        if ($offerRange === null) {
            return true;
        }

        return $offerRange === $activeRange;
    }

    private function calculateExtraCosts(array $sectionConfig, array $input): float
    {
        $total = 0.0;
        $selectedBaggage = is_array($input['baggage'] ?? null) ? $input['baggage'] : [];
        $selectedSpecial = is_array($input['special_baggage'] ?? null) ? $input['special_baggage'] : [];
        foreach (array_merge($sectionConfig['baggage_items'] ?? [], $sectionConfig['special_items'] ?? []) as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $qty = 0;
            if (array_key_exists($key, $selectedBaggage)) {
                $qty = (int) $selectedBaggage[$key];
            } elseif (array_key_exists($key, $selectedSpecial)) {
                $qty = (int) $selectedSpecial[$key];
            }
            $maxQty = max(0, (int) ($item['max_qty'] ?? 0));
            $qty = max(0, min($maxQty > 0 ? $maxQty : 20, $qty));
            $total += $qty * max(0, (float) ($item['price'] ?? 0));
        }

        return $total;
    }

    private function getDefaultRates(string $personRange, ?int $tenantCompanyId = null): ?DefaultRate
    {
        $conn = $this->getTaxiConnection();
        if ($conn === null) {
            return null;
        }

        return DefaultRate::getByPersonRange($conn, $personRange, $tenantCompanyId)
            ?? DefaultRate::getDefault($conn, $tenantCompanyId);
    }

    /**
     * @return array<int, Vehicle>
     */
    private function getActiveVehiclesById(string $personRange, ?int $tenantCompanyId = null): array
    {
        $conn = $this->getTaxiConnection();
        if ($conn === null) {
            return [];
        }

        $q = Vehicle::on($conn)
            ->where('active', true);
        if ($tenantCompanyId !== null && $tenantCompanyId > 0) {
            $q->where('company_id', $tenantCompanyId);
        }

        return $q
            ->orderBy('name')
            ->get()
            ->filter(fn (Vehicle $vehicle) => $this->vehicleMatchesRange($vehicle, $personRange))
            ->keyBy('id')
            ->all();
    }

    /**
     * @return array<int, Vehicle>
     */
    private function getAllActiveVehiclesById(?int $tenantCompanyId = null): array
    {
        $conn = $this->getTaxiConnection();
        if ($conn === null) {
            return [];
        }

        $q = Vehicle::on($conn)
            ->where('active', true);
        if ($tenantCompanyId !== null && $tenantCompanyId > 0) {
            $q->where('company_id', $tenantCompanyId);
        }

        return $q
            ->orderBy('name')
            ->get()
            ->keyBy('id')
            ->all();
    }

    private function resolvePersonRangeForPassengers(int $passengers, ?int $tenantCompanyId = null): string
    {
        $conn = $this->getTaxiConnection();
        if ($conn === null) {
            return $passengers <= 4 ? '1-4' : '5-8';
        }

        $ranges = DefaultRate::queryForCompany($conn, $tenantCompanyId)->pluck('person_range')->filter()->unique()->values()->all();
        if ($ranges === [] && DefaultRate::normalizeCompanyId($tenantCompanyId) !== null) {
            $ranges = DefaultRate::queryForCompany($conn, null)->pluck('person_range')->filter()->unique()->values()->all();
        }
        if (empty($ranges)) {
            return $passengers <= 4 ? '1-4' : '5-8';
        }
        usort($ranges, function (string $a, string $b) {
            [$aStart, $aEnd] = DefaultRate::parseRangeBounds($a);
            [$bStart, $bEnd] = DefaultRate::parseRangeBounds($b);

            return ($aStart <=> $bStart) ?: ($aEnd <=> $bEnd);
        });

        foreach ($ranges as $range) {
            if ($this->rangeIncludesPassengers($range, $passengers)) {
                return $range;
            }
        }

        return end($ranges) ?: '1-4';
    }

    private function rangeIncludesPassengers(string $range, int $passengers): bool
    {
        [$start, $end] = DefaultRate::parseRangeBounds($range);

        return $passengers >= $start && $passengers <= $end;
    }

    private function vehicleMatchesRange(Vehicle $vehicle, string $personRange): bool
    {
        $vehicleRange = trim((string) ($vehicle->person_range ?? ''));
        if ($vehicleRange !== '') {
            return $vehicleRange === $personRange;
        }

        // Backward compatibility for older rows without person_range.
        $seats = (int) ($vehicle->seats ?? 0);
        [$start, $end] = DefaultRate::parseRangeBounds($personRange);

        return $seats >= $start && $seats <= $end;
    }

    private function resolveRateForVehicle(?Vehicle $vehicle, ?DefaultRate $defaultRate): array
    {
        $defaultBaseFare = (float) ($defaultRate?->base_fare ?? 0);
        $defaultMinFare = (float) ($defaultRate?->min_fare ?? 0);
        $defaultPerKm = (float) ($defaultRate?->price_per_km ?? 0);
        $defaultPerMin = (float) ($defaultRate?->price_per_min ?? 0);

        $vehicleBaseFare = $vehicle?->base_fare;
        $vehicleMinFare = $vehicle?->min_fare;
        $vehiclePerKm = $vehicle?->price_per_km;
        $vehiclePerMin = $vehicle?->price_per_min;

        return [
            // For vehicle overrides, only use positive values; 0/empty falls back to default rates.
            'base_fare' => ($vehicleBaseFare !== null && (float) $vehicleBaseFare > 0) ? (float) $vehicleBaseFare : $defaultBaseFare,
            'min_fare' => ($vehicleMinFare !== null && (float) $vehicleMinFare > 0) ? (float) $vehicleMinFare : $defaultMinFare,
            'price_per_km' => ($vehiclePerKm !== null && (float) $vehiclePerKm > 0) ? (float) $vehiclePerKm : $defaultPerKm,
            'price_per_min' => ($vehiclePerMin !== null && (float) $vehiclePerMin > 0) ? (float) $vehiclePerMin : $defaultPerMin,
        ];
    }

    /**
     * Max. afstand waarvoor de stads-tijdvloer geldt (km).
     * Daarboven (snelweg / luchthaven) is OSRM-tijd betrouwbaar genoeg —
     * 15 km/u over 135 km zou ~9 uur rijtijd en absurde prijzen geven.
     */
    public const CITY_DURATION_FLOOR_MAX_KM = 25.0;

    /**
     * Free-flow routes (OSRM/Google zonder files) onderschatten korte stadsritten.
     * Taximeters tikken mee bij stoplichten; vloer op ~15 km/u — alleen tot 25 km.
     */
    public function ensureTaxiDurationFloor(int $distanceMeters, int $durationSeconds): int
    {
        $durationSeconds = max(0, $durationSeconds);
        if ($distanceMeters <= 0) {
            return $durationSeconds;
        }

        $distanceKm = $distanceMeters / 1000.0;
        if ($distanceKm > self::CITY_DURATION_FLOOR_MAX_KM) {
            return $durationSeconds;
        }

        $minSeconds = (int) round($distanceKm / 15.0 * 3600);

        return max($durationSeconds, $minSeconds);
    }

    private function calculateFareFromRate(
        int $distanceMeters,
        int $durationSeconds,
        array $rate,
        bool $returnTrip,
        float $returnMultiplier,
        ?string $rideDateTime = null,
        float $waitingMinutes = 0,
        bool $useEveningNightTariff = true,
        array $eveningNight = []
    ): float {
        $durationSeconds = $this->ensureTaxiDurationFloor($distanceMeters, $durationSeconds);
        $distanceKm = $distanceMeters / 1000;
        $durationMin = $durationSeconds / 60;
        $settings = $eveningNight !== [] ? $eveningNight : DefaultRate::eveningNightSettings(null);
        $nightMultiplier = 1.0;
        if ($useEveningNightTariff && $this->isNightRide(
            $rideDateTime,
            (int) ($settings['from_hour'] ?? DefaultRate::DEFAULT_EVENING_NIGHT_FROM_HOUR),
            (int) ($settings['until_hour'] ?? DefaultRate::DEFAULT_EVENING_NIGHT_UNTIL_HOUR)
        )) {
            $nightMultiplier = max(1.0, (float) ($settings['multiplier'] ?? DefaultRate::DEFAULT_EVENING_NIGHT_MULTIPLIER));
        }
        $baseFare = (float) ($rate['base_fare'] ?? 0);
        $pricePerKm = (float) ($rate['price_per_km'] ?? 0) * $nightMultiplier;
        $pricePerMin = (float) ($rate['price_per_min'] ?? 0) * $nightMultiplier;
        $waitPerMin = (((float) ($rate['min_fare'] ?? 0)) / 60) * $nightMultiplier;

        $fare = $baseFare
            + ($distanceKm * $pricePerKm)
            + ($durationMin * $pricePerMin)
            + (max(0, $waitingMinutes) * $waitPerMin);

        if ($returnTrip) {
            $fare *= max(1, $returnMultiplier);
        }

        return round(max(0, $fare), 2);
    }

    private function isNightRide(
        ?string $rideDateTime,
        int $fromHour = DefaultRate::DEFAULT_EVENING_NIGHT_FROM_HOUR,
        int $untilHour = DefaultRate::DEFAULT_EVENING_NIGHT_UNTIL_HOUR
    ): bool {
        try {
            $dt = $rideDateTime ? Carbon::parse($rideDateTime) : now();
        } catch (\Throwable $e) {
            $dt = now();
        }

        return DefaultRate::isEveningNightHour((int) $dt->format('G'), $fromHour, $untilHour);
    }

    private function resolveVehicleImageUrl(?Vehicle $vehicle): ?string
    {
        if (! $vehicle || ! (bool) ($vehicle->show_photo ?? false) || empty($vehicle->image_url)) {
            return null;
        }
        $displayUrl = $this->websiteBuilder->storageUrlToDisplayUrl(trim((string) $vehicle->image_url));

        return $displayUrl === '' ? null : $displayUrl;
    }

    /**
     * For manually configured offer cards we always show selected vehicle image.
     */
    private function resolveVehicleImageUrlForOffer(?Vehicle $vehicle): ?string
    {
        if (! $vehicle || empty($vehicle->image_url)) {
            return null;
        }
        $displayUrl = $this->websiteBuilder->storageUrlToDisplayUrl(trim((string) $vehicle->image_url));

        return $displayUrl === '' ? null : $displayUrl;
    }

    /**
     * Koppel een voertuigfoto ook als de aanbieding geen vehicle_id heeft, via de titel.
     *
     * @param  array<int, Vehicle>  $allVehicleMap
     */
    private function resolveVehicleForOfferImage(?Vehicle $preferred, array $allVehicleMap, string $title): ?Vehicle
    {
        if ($preferred && ! empty($preferred->image_url)) {
            return $preferred;
        }
        $needle = strtolower(trim($title));
        if ($needle !== '') {
            foreach ($allVehicleMap as $vehicle) {
                if (strtolower(trim((string) $vehicle->name)) === $needle && ! empty($vehicle->image_url)) {
                    return $vehicle;
                }
            }
        }

        return $preferred;
    }

    /**
     * @param  array<int, Vehicle>  $vehicleMap
     */
    private function resolvePersonRangeImageUrl(array $vehicleMap): ?string
    {
        foreach ($vehicleMap as $vehicle) {
            $imageUrl = $this->resolveVehicleImageUrl($vehicle);
            if ($imageUrl !== null) {
                return $imageUrl;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function resolveVehicleFeatures(?Vehicle $vehicle): array
    {
        if (! $vehicle) {
            return ['Altijd een prive-taxi'];
        }

        $notes = trim((string) ($vehicle->notes ?? ''));
        if ($notes === '') {
            return ['Altijd een prive-taxi'];
        }

        $lines = preg_split('/\R+/', $notes) ?: [];
        $features = [];
        foreach ($lines as $line) {
            $normalized = trim((string) $line);
            if ($normalized === '') {
                continue;
            }
            $normalized = ltrim($normalized, "-*• \t");
            $normalized = ltrim($normalized, '✓');
            $normalized = trim($normalized);
            if ($normalized !== '') {
                $features[] = $normalized;
            }
        }

        return ! empty($features) ? array_slice($features, 0, 4) : ['Altijd een prive-taxi'];
    }

    private function getTaxiConnection(): ?string
    {
        if (! Module::where('installed', true)->where('active', true)->whereRaw('LOWER(name) = ?', ['taxi'])->exists()) {
            return null;
        }
        try {
            return $this->moduleDb->getModuleConnectionName('taxi');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Of er minstens één actief voertuig is voor de boekingsmodule (tenant of platform).
     */
    public function hasActiveVehiclesForBooking(?int $tenantCompanyId = null): bool
    {
        return ! empty($this->getAllActiveVehiclesById($tenantCompanyId));
    }

    /**
     * @param  array<int, Vehicle>  $vehicles
     * @return array<int, array<string, mixed>>
     */
    private function buildDefaultOffersFromVehicles(array $vehicles): array
    {
        if (empty($vehicles)) {
            return [
                [
                    'id' => 'offer_1',
                    'title' => 'Standaard retour',
                    'badge' => '',
                    'button_text' => 'Selecteer',
                    'vehicle_id' => null,
                    'price_multiplier' => 1.0,
                    'old_price_multiplier' => 1.0,
                    'fixed_surcharge' => 0,
                    'features' => ['Altijd een prive-taxi', 'Bagage gratis mee'],
                ],
            ];
        }
        $defaults = [];
        foreach (array_slice($vehicles, 0, 4) as $index => $vehicle) {
            $defaults[] = [
                'id' => 'offer_'.($index + 1),
                'title' => $vehicle->name,
                'badge' => '',
                'button_text' => 'Selecteer',
                'vehicle_id' => (int) $vehicle->id,
                'price_multiplier' => 1.0,
                'old_price_multiplier' => 1.0,
                'fixed_surcharge' => 0,
                'features' => $this->resolveVehicleFeatures($vehicle),
            ];
        }

        return $defaults;
    }
}
