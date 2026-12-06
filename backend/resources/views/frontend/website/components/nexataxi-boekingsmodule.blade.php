@php
    $sectionConfigRaw = (isset($sectionKey) && isset($homeSections) ? ($homeSections[$sectionKey] ?? $homeSections['component:taxiroyaal.boekingsmodule'] ?? []) : []);
    $bookingConfig = (isset($bookingConfig) && is_array($bookingConfig))
        ? $bookingConfig
        : app(\App\Services\NexaTaxiBookingPricingService::class)->mergeSectionConfig(is_array($sectionConfigRaw) ? $sectionConfigRaw : []);
    $bookingMarketplacePersonRange = ! empty($bookingMarketplacePersonRange)
        || (isset($sectionKey) && str_contains((string) $sectionKey, 'algemene_boekingsmodule'));
    if ($bookingMarketplacePersonRange) {
        $bookingConfig['logic']['offer_display_mode'] = 'person_range';
    }
    $bookingPageId = isset($page) ? ($page->id ?? null) : null;
    $mapsApiKey = trim((string) ($googleMapsApiKey ?? ''));
    $sectionStyle = $bookingConfig['style'] ?? [];
    $bookingDefaultAccent = \App\Services\NexaTaxiBookingPricingService::DEFAULT_BRAND_ACCENT_HEX;
    $stepLabels = $bookingConfig['step_labels'] ?? [];
    $texts = $bookingConfig['texts'] ?? [];
    $logic = $bookingConfig['logic'] ?? [];
    $skipOffersStep = ($logic['offer_display_mode'] ?? '') === 'person_range';
    $stepOrder = $bookingConfig['step_order'] ?? ['trip', 'baggage', 'offers', 'contact', 'confirm'];
    if (!is_array($stepOrder) || count($stepOrder) !== 5) {
        $stepOrder = ['trip', 'baggage', 'offers', 'contact', 'confirm'];
    }
    $stepLabelByLogical = [
        'trip' => $stepLabels['step3'] ?? 'Reisgegevens',
        'baggage' => $stepLabels['step1'] ?? 'Bagage',
        'offers' => $stepLabels['step2'] ?? 'Aanbiedingen',
        'contact' => $stepLabels['step4'] ?? 'Contactgegevens',
        'confirm' => $stepLabels['step5'] ?? 'Bevestiging',
    ];
    $moduleAlign = $sectionStyle['align'] ?? 'center';
    $moduleAlignClass = $moduleAlign === 'left' ? 'justify-start' : ($moduleAlign === 'right' ? 'justify-end' : 'justify-center');
    $moduleSplitAlignClass = $moduleAlign === 'left'
        ? 'booking-module-v2-split--align-left'
        : ($moduleAlign === 'right' ? 'booking-module-v2-split--align-right' : 'booking-module-v2-split--align-center');
    $moduleOuterStyleParts = ['width: 100%'];
    if (! empty($sectionStyle['container_min_height'])) {
        $moduleOuterStyleParts[] = 'min-height: '.$sectionStyle['container_min_height'];
    }
    $moduleOuterStyle = $moduleOuterStyleParts !== [] ? implode('; ', $moduleOuterStyleParts).';' : '';
    $bookingCardRadiusPx = (int) ($sectionStyle['border_radius'] ?? 12);
    $shellStyleParts = [
        'border-color: rgba(148, 163, 184, 0.45);',
        '--booking-card-radius: ' . $bookingCardRadiusPx . 'px;',
        'border-radius: var(--booking-card-radius);',
    ];
    $moduleShellStyle = implode(' ', $shellStyleParts);
    $bookingTenantCompanyId = null;
    if (app()->bound('resolved_tenant_id')) {
        $rtid = app('resolved_tenant_id');
        if (is_numeric($rtid) && (int) $rtid > 0) {
            $bookingTenantCompanyId = (int) $rtid;
        }
    }
    $bookingAccessBlocked = false;
    if ($bookingTenantCompanyId) {
        $bookingAccessCompany = \App\Models\Company::query()->find($bookingTenantCompanyId);
        $bookingAccessBlocked = app(\App\Services\PlatformBilling\TenantBillingAccessService::class)
            ->isBookingBlocked($bookingAccessCompany);
    }
    $bookingNoVehicles = false;
    if (empty($bookingAccessBlocked)) {
        try {
            // Marktplaats (algemene boekingsmodule): platformtarieven/voertuigen, niet die van de host-tenant.
            $vehicleScopeCompanyId = ! empty($bookingMarketplacePersonRange) ? null : $bookingTenantCompanyId;
            $bookingNoVehicles = ! app(\App\Services\NexaTaxiBookingPricingService::class)
                ->hasActiveVehiclesForBooking($vehicleScopeCompanyId);
        } catch (\Throwable $e) {
            report($e);
            $bookingNoVehicles = true;
        }
    }
    $whatsappClickToChatNumber = '';
    $whatsappServerAutoSend = false;
    $whatsappClientClickToChat = false;
    $bookingConfig['address_search_url'] = url('/nexa-taxi/booking/address-search');
    $bookingConfig['payment'] = ['booking' => false, 'driver' => false, 'mollie_configured' => false];
    $bookingConfig['contact'] = ['email_required' => false];
    try {
        $dispatchSettings = app(\App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService::class);
        $bookingNotifications = app(\App\Modules\NexaTaxi\Services\TaxiBookingNotificationService::class);
        $whatsappClickToChatNumber = $dispatchSettings->bookingWhatsappNumber($bookingTenantCompanyId);
        $whatsappServerAutoSend = $bookingNotifications->whatsappAutoSendEnabled($bookingTenantCompanyId);
        $whatsappClientClickToChat = $bookingNotifications->whatsappClientClickToChatEnabled($bookingTenantCompanyId);
        $bookingConfig['address_search_url'] = url()->route('nexataxi.booking.address-search');
        $bookingConfig['payment'] = $dispatchSettings->paymentOptionsForTenant($bookingTenantCompanyId);
        $bookingConfig['contact'] = [
            'email_required' => $dispatchSettings->customerEmailRequiredForBooking($bookingTenantCompanyId),
        ];
    } catch (\Throwable $e) {
        report($e);
    }
    $contactEmailRequired = ! empty($bookingConfig['contact']['email_required']);
    $bookingCustomerPrefill = is_array($bookingCustomerPrefill ?? null) ? $bookingCustomerPrefill : [];
    $bookingPortalMode = ! empty($bookingPortalMode);
    $bookingReturnUrl = trim((string) ($bookingReturnUrl ?? ''));
    $bookingPortalCancelAccent = '#64748b';
    if ($bookingPortalMode) {
        $moduleAlignClass = 'justify-stretch';
        $moduleOuterStyleParts = ['width: 100%', '--booking-module-max-width: 100%'];
        if (! empty($sectionStyle['container_min_height'])) {
            $moduleOuterStyleParts[] = 'min-height: '.$sectionStyle['container_min_height'];
        }
        $moduleOuterStyle = implode('; ', $moduleOuterStyleParts).';';
    }
    $tabFontPxVal = (int) ($sectionStyle['tab_font_size_px'] ?? 14);
    $titleFontPxVal = (int) ($sectionStyle['title_font_size_px'] ?? 24);
    $titleFontPxVal = max(16, min(72, $titleFontPxVal));
    $stepHeadingFontPxVal = (int) ($sectionStyle['step_heading_font_size_px'] ?? 20);
    $stepHeadingFontPxVal = max(16, min(48, $stepHeadingFontPxVal));
    $titleColorRaw = trim((string) ($sectionStyle['title_color'] ?? ''));
    $titleColor = preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $titleColorRaw)
        ? $titleColorRaw
        : $bookingDefaultAccent;
    $fieldHeadingFontPxVal = (int) ($sectionStyle['field_heading_font_size_px'] ?? 16);
    $fieldHeadingFontPxVal = max(12, min(28, $fieldHeadingFontPxVal));
    $stepHeadingStyle = 'color: '.e($sectionStyle['primary_color'] ?? $bookingDefaultAccent).';';
    $routeMapZoomVal = max(1, min(21, (int) ($sectionStyle['route_map_zoom'] ?? 14)));
    $routeMapImgScale = 0.68 + ($routeMapZoomVal - 1) * (0.64 / 20);
    $routeMapImgScale = round(max(0.65, min(1.35, $routeMapImgScale)), 4);
    $bookingPortalLoginUrl = auth()->check()
        ? ''
        : route('login', ['intended' => route('taxi.portal.dashboard')]);
    $bookingSplitMapV2 = ! empty($bookingSplitMapV2) && ! $bookingPortalMode;
    $bookingLiveFleetCompany = $bookingTenantCompanyId
        ? \App\Models\Company::query()->find($bookingTenantCompanyId)
        : null;
    $bookingLiveFleetService = app(\App\Services\TenantBookingLiveFleetService::class);
    $bookingShowTenantLiveFleet = $bookingSplitMapV2 && $bookingLiveFleetService->shouldShowOnBookingMap(
        (string) ($sectionKey ?? 'component:taxi.boekingsmodule'),
        $bookingConfig,
        $bookingLiveFleetCompany
    );
    $bookingLiveFleetShowsStatus = $bookingSplitMapV2 && $bookingLiveFleetService->showsOccupancyStatus(
        (string) ($sectionKey ?? 'component:taxi.boekingsmodule'),
        $bookingConfig,
        $bookingLiveFleetCompany
    );
    $bookingMarketplaceFleet = (! empty($bookingMarketplaceFleet) || $bookingShowTenantLiveFleet) && $bookingSplitMapV2;
    $bookingTaxiCarUrls = $bookingMarketplaceFleet
        ? [
            'sedan' => asset('images/gps/car-sedan.png'),
            'van' => asset('images/gps/car-van.png'),
            'bus' => asset('images/gps/car-bus.png'),
        ]
        : [];
    $nearbyTaxisUrl = ($bookingMarketplaceFleet || $bookingMarketplacePersonRange)
        ? route('nexataxi.booking.nearby-taxis')
        : '';
    $bookingLiveMapPosition = 'beside_card';
    if ($bookingSplitMapV2) {
        $rawLiveMapPosition = strtolower(trim((string) ($sectionStyle['live_map_position'] ?? 'beside_card')));
        $bookingLiveMapPosition = in_array($rawLiveMapPosition, ['inside_content', 'beside_card'], true)
            ? $rawLiveMapPosition
            : 'beside_card';
    }
    $bookingSplitMapBesideCard = $bookingSplitMapV2 && $bookingLiveMapPosition === 'beside_card';
    $bookingSplitMapInsideContent = $bookingSplitMapV2 && $bookingLiveMapPosition === 'inside_content';
    $bookingSectionStyleParts = [
        '--booking-tab-font-size: '.$tabFontPxVal.'px',
        '--booking-route-map-img-scale: '.$routeMapImgScale,
        '--booking-title-size-max: '.$titleFontPxVal.'px',
        '--booking-title-color: '.$titleColor,
        '--booking-step-heading-size-max: '.$stepHeadingFontPxVal.'px',
        '--booking-field-heading-size: '.$fieldHeadingFontPxVal.'px',
        '--booking-card-radius: '.$bookingCardRadiusPx.'px',
    ];
    if (! $bookingPortalMode && ! empty($sectionStyle['container_max_width'])) {
        $bookingSectionStyleParts[] = '--booking-module-max-width: '.$sectionStyle['container_max_width'];
    }
    if ($bookingSplitMapInsideContent) {
        $bookingSectionStyleParts[] = '--booking-v2-inside-map-offset: calc(var(--booking-step-heading-size-max) * 1.25 + 1rem)';
    }
    $bookingSectionStyle = implode('; ', $bookingSectionStyleParts).';';
    // Skin volgt website light/dark (html.dark). Preview: volg preview-theme; live: JS synct meteen.
    $bookingSkinInitial = isset($previewDark)
        ? (! empty($previewDark) ? 'dark' : 'light')
        : 'dark';
@endphp

@if(! empty($bookingAccessBlocked))
<section id="boek-rit" class="booking-module-scroll-reveal scroll-reveal-section is-in-view w-full {{ $bookingPortalMode ? 'booking-module--portal py-0' : 'py-6 md:py-12' }}" style="{{ $bookingSectionStyle ?? '' }}">
    @include('frontend.website.components.partials.nexataxi-boekingsmodule-blocked')
</section>
@else

<section id="boek-rit" class="booking-module-scroll-reveal scroll-reveal-section is-in-view w-full {{ $bookingPortalMode ? 'booking-module--portal py-0' : 'py-6 md:py-12' }}" data-nexataxi-booking-module data-booking-skin="{{ $bookingSkinInitial }}" data-scroll-reveal data-booking-module-scroll-reveal @if(!empty($bookingNoVehicles)) data-booking-no-vehicles="1" @endif @if($bookingSplitMapV2) data-booking-split-map-v2 data-booking-map-position="{{ $bookingLiveMapPosition }}" @endif @if($bookingMarketplaceFleet) data-booking-marketplace-fleet @endif @unless(auth()->check()) data-portal-login-url="{{ $bookingPortalLoginUrl }}" @endunless style="{{ $bookingSectionStyle }}">
    {{-- Direct sync met website-theme om flits van verkeerde skin te voorkomen --}}
    <script>
    (function () {
        var root = document.currentScript && document.currentScript.parentElement;
        if (!root || !root.hasAttribute('data-nexataxi-booking-module')) return;
        var dark = document.documentElement.classList.contains('dark')
            || (document.body && document.body.classList.contains('dark'));
        root.setAttribute('data-booking-skin', dark ? 'dark' : 'light');
    })();
    </script>
    <div class="booking-module-layout w-full max-w-full {{ $bookingPortalMode ? 'booking-module-layout--portal' : 'website-section-inner website-section-inner--flush' }}">
    @if($bookingSplitMapBesideCard)
    <div class="booking-module-v2-split {{ $moduleSplitAlignClass }}">
    <div class="booking-module-v2-form-col min-w-0">
    @endif
    <div class="flex {{ $moduleAlignClass }} w-full">
    <div class="booking-module-outer w-full" @if($moduleOuterStyle !== '') style="{{ $moduleOuterStyle }}" @endif>
    @include('frontend.website.components.partials.nexataxi-boekingsmodule-app-store-buttons')
    <div class="booking-module-card booking-module-reveal-item rounded-xl border p-0 shadow-sm bg-neutral-primary text-heading"
        style="{{ $moduleShellStyle }}">
        @if(! empty($bookingNoVehicles))
        <div class="booking-no-vehicles-modal" data-booking-no-vehicles-modal role="alertdialog" aria-modal="true" aria-labelledby="booking-no-vehicles-title" aria-describedby="booking-no-vehicles-text">
            <div class="booking-no-vehicles-modal__backdrop" aria-hidden="true"></div>
            <div class="booking-no-vehicles-modal__panel">
                <div class="booking-no-vehicles-modal__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" d="M3.5 16.5h17M5 16.5V10l2.2-4.5h9.6L19 10v6.5M7.5 16.5a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 0 0 0-3.5Zm9 0a1.75 1.75 0 1 0 0 3.5 1.75 1.75 0 0 0 0-3.5ZM5 10h14"/>
                    </svg>
                </div>
                <h4 id="booking-no-vehicles-title" class="booking-no-vehicles-modal__title">Geen voertuigen beschikbaar</h4>
                <p id="booking-no-vehicles-text" class="booking-no-vehicles-modal__text">
                    Er zijn momenteel geen voertuigen opgevoerd in het systeem. Online boeken is daardoor niet mogelijk.
                </p>
            </div>
        </div>
        @endif
        <div class="booking-module-header px-4 py-3 sm:px-5 sm:py-3.5 border-b bg-neutral-secondary-soft" style="border-color: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }}33;">
            <div class="min-w-0">
                <h2 class="booking-module-title font-bold leading-tight" style="color: {{ e($titleColor) }};">{{ e($bookingConfig['title'] ?? 'Boek eenvoudig je taxirit') }}</h2>
                @if(!empty($bookingConfig['subtitle']))
                <p class="mt-1 text-sm text-body">{{ e($bookingConfig['subtitle']) }}</p>
                @endif
            </div>
        </div>

        <div class="booking-module-tabs px-3 pt-1.5 border-b bg-neutral-primary" style="border-color: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }}22; border-bottom: 0 !important;">
            <div class="border-b border-default">
                <div class="booking-steps-select-mobile" data-booking-step-select-mobile>
                    <label for="booking-steps-select" class="sr-only">Selecteer stap</label>
                    <div class="relative" data-booking-step-select-wrap>
                        <button type="button" class="booking-step-select-btn bg-neutral-secondary-soft border-0 border-b border-default text-heading text-sm rounded-t-base focus:ring-brand block w-full p-2.5 flex items-center justify-between gap-3" data-booking-step-select-btn aria-haspopup="listbox" aria-expanded="false">
                            <span class="booking-step-select-btn__label" data-booking-step-select-btn-label></span>
                            <svg class="w-4 h-4 flex-shrink-0 opacity-80" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/>
                            </svg>
                        </button>
                        <div class="booking-step-select-menu hidden absolute left-0 right-0 z-40 mt-1.5 rounded-xl border border-default bg-neutral-primary shadow-lg overflow-hidden" data-booking-step-select-menu role="listbox" tabindex="-1" aria-label="Selecteer stap">
                            @foreach($stepOrder as $stepKey)
                                <button type="button"
                                    class="booking-step-select-menu-item w-full text-left px-4 py-2 text-sm text-heading hover:bg-neutral-secondary-soft disabled:opacity-40 disabled:cursor-not-allowed"
                                    data-booking-step-key="{{ $stepKey }}"
                                    @if(($stepKey === 'baggage' && !empty($logic['skip_baggage_step'])) || ($stepKey === 'offers' && !empty($skipOffersStep))) hidden disabled @endif>
                                    {{ e($stepLabelByLogical[$stepKey] ?? 'Stap') }}
                                </button>
                            @endforeach
                        </div>

                        <select id="booking-steps-select" data-booking-step-select class="sr-only">
                        @foreach($stepOrder as $stepKey)
                            <option value="{{ $stepKey }}" @if(($stepKey === 'baggage' && !empty($logic['skip_baggage_step'])) || ($stepKey === 'offers' && !empty($skipOffersStep))) hidden disabled @endif>{{ e($stepLabelByLogical[$stepKey] ?? 'Stap') }}</option>
                        @endforeach
                        </select>
                    </div>
                </div>
                <ul class="booking-steps-nav flex flex-wrap -mb-px text-sm font-medium text-center text-body" data-booking-steps-nav role="tablist">
                    @foreach($stepOrder as $idx => $stepKey)
                    <li class="me-2 @if(($stepKey === 'baggage' && !empty($logic['skip_baggage_step'])) || ($stepKey === 'offers' && !empty($skipOffersStep))) hidden @endif">
                        <button
                            id="booking-tab-{{ $stepKey }}"
                            data-step-index="{{ $idx + 1 }}"
                            data-step-key="{{ $stepKey }}"
                            data-tabs-target="#booking-panel-{{ $stepKey }}"
                            type="button"
                            tabindex="-1"
                            role="tab"
                            aria-controls="booking-panel-{{ $stepKey }}"
                            aria-selected="{{ $idx === 0 ? 'true' : 'false' }}"
                            class="booking-step-tab inline-flex items-center justify-center p-4 border-b-2 border-transparent rounded-t-base cursor-default"
                            aria-label="{{ e($stepLabelByLogical[$stepKey] ?? ('Stap ' . ($idx + 1))) }}">
                            @if($stepKey === 'trip')
                                <svg class="w-4 h-4 me-2" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-10a7 7 0 1 0-14 0c0 5.65 7 10 7 10Z"/>
                                    <circle cx="12" cy="11" r="2.5" stroke="currentColor" stroke-width="2"/>
                                </svg>
                            @elseif($stepKey === 'baggage')
                                <svg class="w-4 h-4 me-2" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7V6a3 3 0 0 1 6 0v1m-9 0h12a1 1 0 0 1 1 1v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V8a1 1 0 0 1 1-1Z"/>
                                </svg>
                            @elseif($stepKey === 'offers')
                                <svg class="w-4 h-4 me-2" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h7l5 5-7 7-5-5V7Z"/>
                                    <circle cx="10" cy="10" r="1.5" fill="currentColor"/>
                                </svg>
                            @elseif($stepKey === 'contact')
                                <svg class="w-4 h-4 me-2" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z"/>
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 21a8 8 0 0 1 16 0"/>
                                </svg>
                            @else
                                <svg class="w-4 h-4 me-2" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 13 4 4L19 7"/>
                                </svg>
                            @endif
                            {{ e($stepLabelByLogical[$stepKey] ?? ('Stap ' . ($idx + 1))) }}
                        </button>
                    </li>
                    @endforeach
                    <span class="booking-step-tab-indicator" aria-hidden="true"></span>
                </ul>
            </div>
        </div>
        <style>
            /* Tabbladen: gladde kleur/rand-overgang + een schuivende accent-streep die van tab
               naar tab beweegt, plus een korte "pop" op de nieuw actieve tab. Eigen, losstaande
               choreografie t.o.v. de rest van de site — dit is interactie, geen scroll-reveal. */
            [data-nexataxi-booking-module] [data-booking-steps-nav] {
                position: relative;
            }
            [data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab {
                transition: color 0.35s ease, border-color 0.35s ease, transform 0.15s ease;
                color: var(--booking-skin-muted, #9aa8bd) !important;
            }
            /* Ingevulde/bereikbare stappen: wit (skin-tekst), altijd klikbaar */
            [data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--reachable,
            [data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--filled,
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--reachable,
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--filled,
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--reachable.text-body,
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab.booking-step-tab--reachable.text-heading {
                color: var(--booking-skin-text, #f3f6fb) !important;
            }
            [data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab:not(.booking-step-tab--reachable),
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab:not(.booking-step-tab--reachable),
            [data-nexataxi-booking-module][data-booking-skin="dark"] [data-booking-steps-nav] .booking-step-tab:not(.booking-step-tab--reachable).text-body {
                color: var(--booking-skin-muted, #9aa8bd) !important;
                opacity: 0.85;
            }
            [data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab:active {
                transform: scale(0.96);
            }
            [data-nexataxi-booking-module] .booking-step-panels-shell {
                min-height: var(--booking-panels-min-height, 0px);
            }
            /* Mobiel: geen vaste paneelhoogte — anders lege ruimte onder korte stappen (bagage, etc.). */
            @media (max-width: 767.98px) {
                [data-nexataxi-booking-module] .booking-step-panels-shell {
                    min-height: 0 !important;
                }
            }
            @keyframes booking-step-tab-pop {
                0% { transform: scale(1); }
                40% { transform: scale(1.07); }
                100% { transform: scale(1); }
            }
            [data-nexataxi-booking-module] .booking-step-tab.active {
                animation: booking-step-tab-pop 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
            }
            [data-nexataxi-booking-module] .booking-step-tab-indicator {
                position: absolute;
                top: 0;
                left: 0;
                height: 2.5px;
                width: 0;
                border-radius: 999px;
                background: var(--booking-cta, #f97316);
                box-shadow: 0 0 10px 1px color-mix(in srgb, var(--booking-cta, #f97316) 65%, transparent);
                opacity: 0;
                transform: translate(0, 0);
                transition: transform 0.4s cubic-bezier(0.65, 0, 0.35, 1), width 0.4s cubic-bezier(0.65, 0, 0.35, 1), opacity 0.25s ease;
                pointer-events: none;
            }
            [data-nexataxi-booking-module] .booking-step-tab-indicator.is-ready {
                opacity: 1;
            }
            @media (prefers-reduced-motion: reduce) {
                [data-nexataxi-booking-module] .booking-step-tab.active {
                    animation: none;
                }
                [data-nexataxi-booking-module] .booking-step-tab-indicator {
                    transition: opacity 0.2s ease;
                }
            }
        </style>

        @if($bookingSplitMapInsideContent)
        <div class="booking-module-body p-4 sm:p-5 bg-neutral-secondary-soft booking-module-v2-card-content-pad">
        <div class="booking-module-v2-card-body-split">
        <div class="booking-module-v2-card-content-col min-w-0">
        @else
        <div class="booking-module-body p-4 sm:p-5 bg-neutral-secondary-soft">
        @endif
            <div class="booking-module-body-main">
            <div class="space-y-4">
                <style>
                    /* Stap-wissel: het nieuw getoonde paneel vliegt in vanaf de richting waarin
                       genavigeerd wordt (vooruit = van rechts, terug = van links). Werkt puur op
                       CSS-animatie i.p.v. transition, omdat een paneel van display:none naar
                       zichtbaar gaat (transitions kunnen daar niet overheen animeren, een
                       @keyframes-animatie start wél opnieuw zodra het element gerenderd wordt). */
                    @keyframes booking-step-panel-in-forward {
                        from { opacity: 0; transform: translateX(26px); }
                        to { opacity: 1; transform: translateX(0); }
                    }
                    @keyframes booking-step-panel-in-backward {
                        from { opacity: 0; transform: translateX(-26px); }
                        to { opacity: 1; transform: translateX(0); }
                    }
                    [data-nexataxi-booking-module] [data-step-panel]:not(.hidden) {
                        animation: booking-step-panel-in-forward 0.5s cubic-bezier(0.16, 1, 0.3, 1);
                    }
                    [data-nexataxi-booking-module] [data-booking-step-panels-shell][data-step-direction="backward"] [data-step-panel]:not(.hidden) {
                        animation-name: booking-step-panel-in-backward;
                    }
                    @media (prefers-reduced-motion: reduce) {
                        [data-nexataxi-booking-module] [data-step-panel]:not(.hidden) {
                            animation: none !important;
                        }
                    }
                </style>
                <div class="booking-step-panels-shell w-full" data-booking-step-panels-shell>
                <div class="hidden" id="booking-panel-baggage" role="tabpanel" aria-labelledby="booking-tab-baggage" data-step-panel="baggage">
                    <h3 class="booking-module-step-heading font-semibold mb-4" style="{{ $stepHeadingStyle }}">{{ e($stepLabelByLogical['baggage'] ?? 'Bagage') }}</h3>
                    <p class="hidden mb-4 text-sm font-bold text-yellow-400 dark:text-yellow-300" data-baggage-van-upgrade-notice role="status"></p>
                    <div class="booking-baggage-layout">
                        <div class="space-y-4">
                            <p class="text-sm text-body">Kies je bagage en geef per type het aantal door.</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                                @foreach(($bookingConfig['baggage_items'] ?? []) as $row)
                                @php $key = $row['key'] ?? ''; @endphp
                                <div class="booking-baggage-card rounded-xl border p-4 bg-neutral-primary shadow-xs flex flex-col h-full" style="border-color: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }}22;">
                                    <div class="booking-baggage-card__copy space-y-1 min-h-0">
                                        <div class="text-base font-semibold text-heading">{{ e($row['title'] ?? '') }}</div>
                                        @if(!empty($row['subtitle']))<div class="text-sm text-body">{{ e($row['subtitle']) }}</div>@endif
                                        @if(!empty($row['price']) && (float)$row['price'] > 0)<div class="text-xs text-body">+ € {{ number_format((float)$row['price'], 2, ',', '.') }}</div>@endif
                                    </div>
                                    <div class="booking-baggage-qty inline-flex items-center gap-1.5 self-start">
                                        <button type="button" class="booking-qty-btn inline-flex items-center justify-center rounded-md border h-7 w-7 border-default-medium bg-neutral-primary text-heading hover:bg-neutral-secondary-soft transition-colors" data-target="baggage.{{ e($key) }}" data-delta="-1">-</button>
                                        <span class="min-w-4 text-center font-semibold text-sm leading-none text-heading" data-qty-display="baggage.{{ e($key) }}">0</span>
                                        <button type="button" class="booking-qty-btn inline-flex items-center justify-center rounded-md border h-7 w-7 border-default-medium bg-neutral-primary text-heading hover:bg-neutral-secondary-soft transition-colors" data-target="baggage.{{ e($key) }}" data-delta="1" data-max="{{ (int)($row['max_qty'] ?? 4) }}">+</button>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="rounded-xl border p-4 bg-neutral-primary shadow-xs booking-baggage-special" style="border-color: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }}22;">
                            <label class="inline-flex cursor-pointer select-none items-center gap-2.5">
                                <input type="checkbox" role="switch" class="kt-switch kt-switch-sm shrink-0" data-toggle-special-baggage>
                                <span class="text-base font-semibold text-heading">Wil je bijzondere bagage meenemen?</span>
                            </label>
                            <p class="text-sm text-body mt-2">Zet aan en selecteer hieronder het aantal per type.</p>
                            <div class="hidden mt-3 grid grid-cols-1 gap-2" data-special-baggage-wrap>
                                @foreach(($bookingConfig['special_items'] ?? []) as $row)
                                @php $key = $row['key'] ?? ''; @endphp
                                <div class="booking-special-baggage-row rounded-lg border py-2 px-2.5 flex items-center justify-between gap-2 bg-neutral-secondary-medium" style="border-color: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }}22;">
                                    <div class="min-w-0 pe-2">
                                        <div class="text-sm font-semibold text-heading leading-snug">{{ e($row['title'] ?? '') }}</div>
                                        @if(!empty($row['price']) && (float)$row['price'] > 0)<div class="text-[0.6875rem] text-body leading-tight mt-0.5">+ € {{ number_format((float)$row['price'], 2, ',', '.') }}</div>@endif
                                    </div>
                                    <div class="booking-special-baggage-qty inline-flex items-center gap-1.5 px-1 py-0.5 rounded-md bg-neutral-primary shadow-xs shrink-0">
                                        <button type="button" class="booking-qty-btn inline-flex items-center justify-center rounded-md border h-7 w-7 border-default-medium bg-neutral-primary text-heading hover:bg-neutral-secondary-soft transition-colors" data-target="special_baggage.{{ e($key) }}" data-delta="-1">-</button>
                                        <span class="min-w-4 text-center font-semibold text-sm leading-none text-heading" data-qty-display="special_baggage.{{ e($key) }}">0</span>
                                        <button type="button" class="booking-qty-btn inline-flex items-center justify-center rounded-md border h-7 w-7 border-default-medium bg-neutral-primary text-heading hover:bg-neutral-secondary-soft transition-colors" data-target="special_baggage.{{ e($key) }}" data-delta="1" data-max="{{ (int)($row['max_qty'] ?? 4) }}">+</button>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hidden" id="booking-panel-offers" role="tabpanel" aria-labelledby="booking-tab-offers" data-step-panel="offers">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="booking-module-step-heading font-semibold" style="{{ $stepHeadingStyle }}">{{ e($stepLabelByLogical['offers'] ?? 'Aanbiedingen') }}</h3>
                        <div class="text-sm text-slate-600 dark:text-slate-300">Passagiers: <span data-summary-passengers>1</span></div>
                    </div>
                    <p class="hidden mb-4 text-sm font-bold text-yellow-400 dark:text-yellow-300" data-baggage-van-upgrade-notice role="status"></p>
                    <p class="hidden mb-4 text-sm text-slate-600 dark:text-slate-300" data-marketplace-note role="status"></p>
                    <p class="hidden mb-4 text-sm text-slate-600 dark:text-slate-300" data-marketplace-availability role="status"></p>
                    <div class="space-y-4" data-offers-list></div>
                    <p class="text-sm mt-3 text-slate-600 dark:text-slate-300 hidden" data-offers-empty>Geen aanbiedingen beschikbaar voor de huidige invoer.</p>
                </div>

                <div class="hidden" id="booking-panel-trip" role="tabpanel" aria-labelledby="booking-tab-trip" data-step-panel="trip">
                    <h3 class="booking-module-step-heading font-semibold mb-4" style="{{ $stepHeadingStyle }}">{{ e($stepLabelByLogical['trip'] ?? 'Reisgegevens') }}</h3>
                    <p class="hidden mb-4 text-sm text-slate-600 dark:text-slate-300" data-marketplace-availability role="status"></p>
                    <div class="booking-trip-layout">
                        <div class="booking-trip-left space-y-5">
                            <label class="booking-module-field-heading block font-semibold text-heading">Waar wil je heen?</label>
                            <div class="booking-route-wrap">
                                <div class="booking-route-icons text-fg-brand shrink-0">
                                    <div class="booking-route-icons-list" data-route-icons-list></div>
                                </div>
                                <div class="booking-route-fields flex-1">
                                    <div class="relative booking-route-field-row" data-route-row="pickup">
                                        <div class="relative w-full min-w-0" data-route-icon-align-target>
                                            <span class="absolute left-5 top-1/2 -translate-y-1/2 text-fg-brand text-base font-semibold leading-none z-[1] pointer-events-none" data-route-field-label>van</span>
                                            <input type="text" style="padding-left: 70px;" class="booking-route-input-short booking-route-input-short--with-locate bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full py-3.5 shadow-xs placeholder:text-body" data-field="pickup_address" name="pickup_address" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="{{ e($texts['pickup_placeholder'] ?? 'straatnaam met huisnummer') }}">
                                            <button type="button"
                                                    class="booking-route-clear-btn"
                                                    data-route-address-clear="pickup"
                                                    aria-label="Ophaaladres wissen"
                                                    tabindex="-1">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none">
                                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"></circle>
                                                    <path d="M9 9l6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"></path>
                                                    <path d="M15 9l-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"></path>
                                                </svg>
                                            </button>
                                            <button type="button"
                                                    class="booking-route-locate-btn"
                                                    data-pickup-locate-btn
                                                    aria-label="Gebruik mijn huidige locatie"
                                                    title="Gebruik mijn huidige locatie">
                                                <svg class="w-6 h-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 11.25a2.25 2.25 0 1 0 0-4.5 2.25 2.25 0 0 0 0 4.5Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2.25c-2.899 0-5.25 2.351-5.25 5.25 0 4.125 5.25 10.5 5.25 10.5s5.25-6.375 5.25-10.5C17.25 4.601 14.899 2.25 12 2.25Z"/>
                                                </svg>
                                            </button>
                                        </div>
                                        <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300 w-full" data-booking-field-error="pickup_address" role="alert"></p>
                                        <p class="hidden mt-1.5 text-sm text-amber-700 dark:text-amber-400 w-full" data-booking-field-hint="pickup_address" role="status"></p>
                                    </div>
                                    <div class="booking-route-middle booking-route-field-row flex items-center justify-between" data-route-row="middle">
                                        <span class="inline-flex items-center text-fg-brand text-xs md:text-sm font-medium" data-stopover-text>
                                            tussenstop toevoegen
                                        </span>
                                        <button type="button" class="booking-route-swap-btn inline-flex items-center justify-center w-9 h-9 rounded-full text-fg-brand hover:bg-neutral-secondary-soft transition-colors ms-auto" aria-label="Wissel van en naar om">
                                            <svg class="w-7 h-7" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.25 15 12 18.75 15.75 15m-3.75 3.75V5.25M15.75 9 12 5.25 8.25 9"/>
                                            </svg>
                                        </button>
                                    </div>
                                    <div data-stopovers-list></div>
                                    <div class="relative booking-route-field-row" data-route-row="dropoff">
                                        <div class="relative w-full min-w-0" data-route-icon-align-target>
                                            <span class="absolute left-5 top-1/2 -translate-y-1/2 text-fg-brand text-base font-semibold leading-none z-[1] pointer-events-none" data-route-field-label>naar</span>
                                            <input type="text" style="padding-left: 70px;" class="booking-route-input-short booking-route-input-short--with-clear bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full py-3.5 shadow-xs placeholder:text-body" data-field="dropoff_address" name="dropoff_address" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="{{ e($texts['dropoff_placeholder'] ?? 'straatnaam met huisnummer') }}">
                                            <button type="button"
                                                    class="booking-route-clear-btn"
                                                    data-route-address-clear="dropoff"
                                                    aria-label="Bestemming wissen"
                                                    tabindex="-1">
                                                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none">
                                                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"></circle>
                                                    <path d="M9 9l6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"></path>
                                                    <path d="M15 9l-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"></path>
                                                </svg>
                                            </button>
                                        </div>
                                        <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300 w-full" data-booking-field-error="dropoff_address" role="alert"></p>
                                    </div>
                                </div>
                            </div>
                            <div class="pt-1">
                                @if(empty($logic['skip_baggage_step']))
                                <label class="booking-module-field-heading block mb-2.5 font-semibold text-heading">Reis je met bagage?</label>
                                <div class="booking-baggage-choice flex flex-wrap items-center gap-4 text-xs md:text-sm font-medium text-heading">
                                    <label class="inline-flex items-center gap-1.5">
                                        <input type="radio" name="booking_has_baggage_ui" value="yes" class="w-3 h-3 border border-default-medium rounded-full bg-neutral-secondary-medium text-fg-brand focus:ring-2 focus:ring-brand-soft" data-has-baggage-choice="yes" checked>
                                        <span>Ja</span>
                                    </label>
                                    <label class="inline-flex items-center gap-1.5">
                                        <input type="radio" name="booking_has_baggage_ui" value="no" class="w-3 h-3 border border-default-medium rounded-full bg-neutral-secondary-medium text-fg-brand focus:ring-2 focus:ring-brand-soft" data-has-baggage-choice="no">
                                        <span>Nee, ik heb geen bagage</span>
                                    </label>
                                </div>
                                @endif
                                <div class="booking-trip-distance-wrap booking-trip-price-card hidden mt-3" data-trip-distance-wrap aria-live="polite">
                                    <div class="booking-trip-price-card__title">Rit &amp; prijs</div>
                                    <div class="booking-trip-price-card__stats" role="group" aria-label="Ritgegevens">
                                        <div class="booking-trip-price-card__stat">
                                            <span class="booking-trip-price-card__icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none"><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5 12 4.5l7.5 15-7.2-3.15L12 12l-.3 4.35L4.5 19.5Z"/></svg>
                                            </span>
                                            <div class="booking-trip-price-card__value tabular-nums" data-trip-distance-total>—</div>
                                            <div class="booking-trip-price-card__label">afstand</div>
                                        </div>
                                        <div class="booking-trip-price-card__stat">
                                            <span class="booking-trip-price-card__icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.25" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" d="M12 8.25V12l2.75 1.75"/></svg>
                                            </span>
                                            <div class="booking-trip-price-card__value tabular-nums" data-trip-duration>—</div>
                                            <div class="booking-trip-price-card__label">rijtijd</div>
                                        </div>
                                        <div class="booking-trip-price-card__stat">
                                            <span class="booking-trip-price-card__icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none"><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M16.5 20.25v-1.5a3.75 3.75 0 0 0-3.75-3.75h-4.5A3.75 3.75 0 0 0 4.5 18.75v1.5"/><circle cx="10.5" cy="7.5" r="2.75" stroke="currentColor" stroke-width="1.75"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M19.5 20.25v-1.2a3 3 0 0 0-2.1-2.85"/><path stroke="currentColor" stroke-width="1.75" stroke-linecap="round" d="M15.75 4.88a2.75 2.75 0 0 1 0 5.24"/></svg>
                                            </span>
                                            <div class="booking-trip-price-card__value tabular-nums" data-trip-passengers>—</div>
                                            <div class="booking-trip-price-card__label" data-trip-passengers-label>persoon</div>
                                        </div>
                                    </div>
                                    <div class="booking-trip-price-card__price-row">
                                        <div class="booking-trip-price-card__price tabular-nums" data-trip-price>—</div>
                                    </div>
                                    <p class="booking-trip-price-card__status hidden" data-trip-price-status data-marketplace-availability role="status"></p>
                                    <p class="booking-trip-distance-legs hidden mt-2 text-xs leading-snug text-center" data-trip-distance-legs></p>
                                </div>
                                <div class="mt-3 hidden booking-route-details-banner" data-route-details-banner style="--booking-primary: {{ e($sectionStyle['primary_color'] ?? $bookingDefaultAccent) }};">
                                    <div class="rounded-2xl border border-slate-200/90 dark:border-slate-600/40 bg-stone-100/90 dark:bg-slate-950/40 shadow-[0_2px_12px_rgba(15,23,42,0.06)] overflow-hidden w-full booking-trip-route-card">
                                        <div class="px-4 pt-4 pb-2.5">
                                            <div class="text-sm sm:text-base font-black uppercase tracking-[0.15em] text-slate-500 dark:text-slate-400 text-center w-full">Route</div>
                                        </div>
                                        <div class="px-4 pb-3">
                                            <div class="min-h-[4.5rem] flex flex-col justify-center">
                                                <div class="hidden items-center justify-center gap-2 py-2" data-route-details-loading>
                                                    <span class="booking-route-details-spinner" aria-hidden="true"></span>
                                                    <span class="text-sm font-medium booking-route-details-loading-text">Route wordt berekend…</span>
                                                </div>
                                                <div class="hidden grid grid-cols-2 gap-3 sm:gap-4" data-route-details-stats aria-live="polite">
                                                    <div class="rounded-xl border border-slate-200/90 dark:border-slate-600/40 bg-neutral-primary px-3 py-2.5 sm:py-3 text-center shadow-sm">
                                                        <div class="text-[0.55rem] sm:text-[0.6rem] font-black uppercase tracking-[0.1em] text-slate-500 dark:text-slate-400 mb-0.5">Afstand</div>
                                                        <div class="text-lg sm:text-xl md:text-2xl font-bold text-heading tabular-nums leading-tight tracking-tight" data-route-details-km>—</div>
                                                    </div>
                                                    <div class="rounded-xl border border-slate-200/90 dark:border-slate-600/40 bg-neutral-primary px-3 py-2.5 sm:py-3 text-center shadow-sm">
                                                        <div class="text-[0.55rem] sm:text-[0.6rem] font-black uppercase tracking-[0.1em] text-slate-500 dark:text-slate-400 mb-0.5">Reistijd</div>
                                                        <div class="text-lg sm:text-xl md:text-2xl font-bold text-heading tabular-nums leading-tight tracking-tight" data-route-details-min>—</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <div class="booking-trip-route-map booking-route-map-viewport relative w-full shrink-0 overflow-hidden border-t border-slate-200/90 dark:border-slate-600/35 bg-slate-200/50 dark:bg-slate-800/50" data-trip-route-map-wrap>
                                        <div class="absolute inset-0 z-30 hidden flex-col items-center justify-center gap-3 bg-slate-200/85 dark:bg-slate-800/85 p-4 text-center" data-trip-route-map-loading aria-hidden="true">
                                            <span class="booking-route-map-spinner" aria-hidden="true"></span>
                                            <span class="text-xs sm:text-sm font-medium booking-route-details-loading-text">Kaart laden…</span>
                                        </div>
                                        <img src="" alt="" class="absolute inset-0 z-0 hidden h-full w-full object-cover" loading="eager" decoding="async" data-trip-route-map-static>
                                        <iframe
                                            title="Route op de kaart (alleen weergave)"
                                            class="absolute inset-0 z-0 hidden h-full w-full border-0"
                                            loading="eager"
                                            referrerpolicy="no-referrer-when-downgrade"
                                            data-trip-route-map-iframe
                                        ></iframe>
                                        <div class="absolute inset-0 z-10 hidden cursor-default bg-transparent" data-trip-route-map-blocker aria-hidden="true"></div>
                                        <div class="absolute inset-0 z-20 hidden flex items-center justify-center p-3 text-center text-xs sm:text-sm text-slate-500 dark:text-slate-400" data-trip-route-map-empty>
                                            Route wordt getoond zodra vertrek- en bestemming zijn ingevuld.
                                        </div>
                                        <div class="absolute inset-0 z-20 hidden flex-col items-center justify-center p-4 text-center text-xs sm:text-sm text-slate-600 dark:text-slate-300" data-trip-route-map-fallback>
                                            <a href="#" class="font-semibold text-fg-brand underline hover:no-underline" data-trip-route-map-link target="_blank" rel="noopener noreferrer">Route openen in Google Maps</a>
                                        </div>
                                    </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="booking-trip-right space-y-5">
                            <div>
                                <label class="booking-module-field-heading block mb-2.5 font-semibold text-heading" for="booking-field-pickup_at">Ophaalmoment taxi</label>
                                <div class="relative mt-1 booking-datetime-wrap" data-datetime-wrap="pickup_at">
                                    <div class="booking-datetime-control" aria-hidden="true">
                                        <span class="booking-datetime-icon-wrap">
                                            <svg class="booking-datetime-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M8 2v3m8-3v3M3.5 9.5h17M6 5h12a1.5 1.5 0 0 1 1.5 1.5v12A1.5 1.5 0 0 1 18 20H6a1.5 1.5 0 0 1-1.5-1.5v-12A1.5 1.5 0 0 1 6 5Z"/>
                                                <path stroke="currentColor" stroke-linecap="round" stroke-width="1.6" d="M8.5 13h.01M12 13h.01M15.5 13h.01M8.5 16.5h.01M12 16.5h.01"/>
                                            </svg>
                                        </span>
                                        <span class="booking-datetime-copy">
                                            <span class="booking-datetime-placeholder" data-datetime-placeholder-for="pickup_at">{{ e($texts['pickup_datetime_placeholder'] ?? 'Selecteer datum en tijd') }}</span>
                                            <span class="booking-datetime-filled hidden" data-datetime-filled-for="pickup_at">
                                                <span class="booking-datetime-date" data-datetime-date-for="pickup_at"></span>
                                                <span class="booking-datetime-sep" aria-hidden="true"></span>
                                                <span class="booking-datetime-time" data-datetime-time-for="pickup_at"></span>
                                            </span>
                                        </span>
                                        <span class="booking-datetime-meta">
                                            <svg class="booking-datetime-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="m5.5 7.5 4.5 4.5 4.5-4.5"/>
                                            </svg>
                                        </span>
                                    </div>
                                    <input id="booking-field-pickup_at" type="text" inputmode="none" autocomplete="off" readonly class="booking-datetime-input" data-field="pickup_at" data-datetime-input data-placeholder-target="pickup_at" placeholder="{{ e($texts['pickup_datetime_placeholder'] ?? '') }}" aria-label="Ophaalmoment taxi" aria-haspopup="dialog" aria-expanded="false">
                                </div>
                                <p class="hidden mt-2 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="pickup_at" role="alert"></p>
                                <div class="hidden mt-2 text-sm text-red-600 dark:text-red-400" data-pickup-datetime-future-error role="alert">
                                    Kies een ophaalmoment in de toekomst.
                                </div>
                            </div>
                            <div>
                                <label class="inline-flex cursor-pointer select-none items-center gap-2.5">
                                    <input type="checkbox" role="switch" class="kt-switch kt-switch-sm shrink-0" data-field="return_trip" {{ !empty($logic['return_enabled_by_default']) ? 'checked' : '' }}>
                                    <span class="booking-module-field-heading text-heading font-semibold">Retour</span>
                                </label>
                                <div class="relative mt-3 booking-datetime-wrap booking-return-datetime-wrap" data-datetime-wrap="return_at">
                                    <div class="booking-datetime-control" aria-hidden="true">
                                        <span class="booking-datetime-icon-wrap">
                                            <svg class="booking-datetime-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M8 2v3m8-3v3M3.5 9.5h17M6 5h12a1.5 1.5 0 0 1 1.5 1.5v12A1.5 1.5 0 0 1 18 20H6a1.5 1.5 0 0 1-1.5-1.5v-12A1.5 1.5 0 0 1 6 5Z"/>
                                                <path stroke="currentColor" stroke-linecap="round" stroke-width="1.6" d="M8.5 13h.01M12 13h.01M15.5 13h.01M8.5 16.5h.01M12 16.5h.01"/>
                                            </svg>
                                        </span>
                                        <span class="booking-datetime-copy">
                                            <span class="booking-datetime-placeholder" data-datetime-placeholder-for="return_at">Selecteer datum en tijd</span>
                                            <span class="booking-datetime-filled hidden" data-datetime-filled-for="return_at">
                                                <span class="booking-datetime-date" data-datetime-date-for="return_at"></span>
                                                <span class="booking-datetime-sep" aria-hidden="true"></span>
                                                <span class="booking-datetime-time" data-datetime-time-for="return_at"></span>
                                            </span>
                                        </span>
                                        <span class="booking-datetime-meta">
                                            <svg class="booking-datetime-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="m5.5 7.5 4.5 4.5 4.5-4.5"/>
                                            </svg>
                                        </span>
                                    </div>
                                    <input id="booking-field-return_at" type="text" inputmode="none" autocomplete="off" readonly class="booking-datetime-input" data-field="return_at" data-datetime-input data-placeholder-target="return_at" placeholder="Selecteer datum en tijd" aria-label="Retourmoment" aria-haspopup="dialog" aria-expanded="false" {{ !empty($logic['return_enabled_by_default']) ? '' : 'disabled' }}>
                                </div>
                                <p class="hidden mt-2 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="return_at" role="alert"></p>
                            </div>
                            <div>
                                <label class="block mb-2.5 text-sm font-medium text-heading">Aantal reizigers</label>
                                <div class="booking-trip-passenger-stepper mt-1 inline-flex h-10 min-h-[2.5rem] box-border items-center gap-1.5 px-2 rounded-lg border border-default-medium bg-neutral-secondary-medium shadow-xs">
                                    <button type="button" class="booking-passenger-btn inline-flex items-center justify-center rounded-md h-8 w-8 text-sm text-heading hover:bg-neutral-secondary-soft transition-colors" data-delta="-1">-</button>
                                    <span class="min-w-[1.25rem] text-center font-semibold text-sm tabular-nums leading-none text-heading" data-passengers-display>{{ (int)($logic['default_passengers'] ?? 1) }}</span>
                                    <button type="button" class="booking-passenger-btn inline-flex items-center justify-center rounded-md h-8 w-8 text-sm text-fg-brand hover:bg-neutral-secondary-soft transition-colors" data-delta="1">+</button>
                                </div>
                            </div>
                            <div>
                                <label class="block mb-2.5 text-sm font-medium text-heading">Opmerking(en)</label>
                                <textarea class="mt-1 bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full px-3 py-2.5 shadow-xs placeholder:text-body" rows="3" data-field="remarks" placeholder="{{ e($texts['remarks_placeholder'] ?? '') }}"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hidden" id="booking-panel-contact" role="tabpanel" aria-labelledby="booking-tab-contact" data-step-panel="contact">
                    <h3 class="booking-module-step-heading font-semibold mb-4" style="{{ $stepHeadingStyle }}">{{ e($stepLabelByLogical['contact'] ?? 'Contactgegevens') }}</h3>
                    <div class="flex flex-col gap-4">
                        <div>
                            <label class="block mb-2.5 text-sm font-medium text-heading" for="booking-field-first_name">Voornaam <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span></label>
                            <input id="booking-field-first_name" type="text" class="mt-1 bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full px-3 py-2.5 shadow-xs placeholder:text-body" data-field="first_name" autocomplete="given-name" aria-required="true">
                            <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="first_name" role="alert"></p>
                        </div>
                        <div>
                            <label class="block mb-2.5 text-sm font-medium text-heading" for="booking-field-last_name">Achternaam <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span></label>
                            <input id="booking-field-last_name" type="text" class="mt-1 bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full px-3 py-2.5 shadow-xs placeholder:text-body" data-field="last_name" autocomplete="family-name" aria-required="true">
                            <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="last_name" role="alert"></p>
                        </div>
                        <div>
                            <label class="block mb-2.5 text-sm font-medium text-heading" for="booking-field-phone">Telefoonnummer <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span></label>
                            <input id="booking-field-phone" type="text" class="mt-1 bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full px-3 py-2.5 shadow-xs placeholder:text-body" data-field="phone" autocomplete="tel" aria-required="true">
                            <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="phone" role="alert"></p>
                        </div>
                        <div>
                            <label class="block mb-2.5 text-sm font-medium text-heading" for="booking-field-email">
                                E-mailadres
                                @if($contactEmailRequired)
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                @endif
                            </label>
                            <input id="booking-field-email" type="email" class="mt-1 bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full px-3 py-2.5 shadow-xs placeholder:text-body" data-field="email" autocomplete="email" inputmode="email" @if($contactEmailRequired) aria-required="true" required @endif>
                            <p class="hidden mt-1.5 text-sm font-medium text-red-600 dark:text-red-300" data-booking-field-error="email" role="alert"></p>
                            @unless($bookingPortalMode)
                            <label class="mt-3 inline-flex items-center gap-3 select-none cursor-pointer">
                                <input type="checkbox" role="switch" class="kt-switch kt-switch-sm shrink-0" data-field="create_account">
                                <span class="text-sm text-body">
                                    Account aanmaken om je ritten en facturen in te zien
                                </span>
                            </label>
                            <p class="mt-1.5 text-xs text-body">Met een account ontvang je direct per e-mail een eenmalige code. Zonder account kun je later op de inlogpagina met je e-mailadres een code aanvragen om Mijn Taxi te gebruiken.</p>
                            @endunless
                        </div>
                    </div>
                    <p class="mt-6 text-sm text-body text-left" role="note"><span class="text-red-600 dark:text-red-400 font-medium" aria-hidden="true">*</span> Verplicht veld</p>
                </div>

                <div class="hidden w-full" id="booking-panel-confirm" role="tabpanel" aria-labelledby="booking-tab-confirm" data-step-panel="confirm">
                    <div class="booking-confirm-root w-full max-w-none mx-0">
                        <h3 class="booking-module-step-heading font-semibold mb-2" style="{{ $stepHeadingStyle }}">{{ e($stepLabelByLogical['confirm'] ?? 'Bevestiging') }}</h3>
                        <p class="hidden mb-3 text-sm text-slate-600 dark:text-slate-300" data-marketplace-note role="status"></p>
                        <p class="hidden mb-3 text-sm text-slate-600 dark:text-slate-300" data-marketplace-availability role="status"></p>

                        <div class="booking-confirm-wireframe rounded-2xl border bg-stone-100/90 dark:bg-slate-950/40 shadow-[0_2px_12px_rgba(15,23,42,0.06)] overflow-hidden w-full">
                            {{-- Route volle breedte; daaronder voertuig links + details rechts — compact, zonder interne scroll --}}
                            <div class="booking-confirm-layout min-w-0">
                                <div class="booking-confirm-route-band p-2.5 sm:p-3 bg-stone-50/90 dark:bg-slate-900/40 border-b border-slate-200/90 dark:border-slate-600/35">
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary p-2.5 sm:p-3 min-w-0 w-full max-w-full overflow-hidden text-center">
                                        <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-1">Route</div>
                                        <div class="booking-confirm-route-stack booking-confirm-route-stack--compact" data-summary-route-stacked></div>
                                        <div class="booking-confirm-route-distance hidden mt-1.5 pt-1.5 border-t border-slate-200/80 dark:border-slate-600/35 text-center" data-summary-route-distance-wrap aria-live="polite">
                                            <p class="text-sm font-semibold tabular-nums text-fg-brand" data-summary-route-distance-total>—</p>
                                            <p class="booking-confirm-route-distance-legs hidden mt-0.5 text-[0.6875rem] leading-snug text-slate-500 dark:text-slate-400" data-summary-route-distance-legs></p>
                                        </div>
                                    </div>
                                </div>

                                <div class="booking-confirm-grid grid grid-cols-1 lg:grid-cols-2 gap-0 min-w-0 divide-y lg:divide-y-0 lg:divide-x divide-slate-200/90 dark:divide-slate-600/35">
                                <div class="p-2.5 sm:p-3 space-y-2.5 min-w-0 bg-stone-50/90 dark:bg-slate-900/40 booking-confirm-col-left">
                                    <div class="booking-confirm-surface booking-confirm-map-surface rounded-xl border bg-neutral-primary p-0 min-w-0 overflow-hidden">
                                        <div class="booking-confirm-map-host booking-route-map-viewport relative w-full">
                                        <div class="booking-summary-route-map booking-confirm-summary-route-map overflow-hidden bg-slate-200/50 dark:bg-slate-800/50" data-summary-route-map-wrap>
                                            <div class="absolute inset-0 z-30 hidden flex-col items-center justify-center gap-3 bg-slate-200/85 dark:bg-slate-800/85 p-4 text-center" data-summary-route-map-loading aria-hidden="true">
                                                <span class="booking-route-map-spinner" aria-hidden="true"></span>
                                                <span class="text-sm font-medium booking-route-details-loading-text">Kaart laden…</span>
                                            </div>
                                            <img src="" alt="" class="absolute inset-0 z-0 hidden h-full w-full object-cover" loading="eager" decoding="async" data-summary-route-map-static>
                                            <iframe
                                                title="Route op de kaart (alleen weergave)"
                                                class="absolute inset-0 z-0 hidden h-full w-full border-0"
                                                loading="eager"
                                                referrerpolicy="no-referrer-when-downgrade"
                                                data-summary-route-map-iframe
                                            ></iframe>
                                            <div class="absolute inset-0 z-10 hidden cursor-default bg-transparent" data-summary-route-map-blocker aria-hidden="true"></div>
                                            <div class="absolute inset-0 z-20 hidden flex items-center justify-center p-4 text-center text-sm text-slate-500 dark:text-slate-400" data-summary-route-map-empty>
                                                Route wordt getoond zodra vertrek- en bestemming zijn ingevuld.
                                            </div>
                                            <div class="absolute inset-0 z-20 hidden flex-col items-center justify-center p-6 text-center text-sm text-slate-600 dark:text-slate-300" data-summary-route-map-fallback>
                                                <a href="#" class="font-semibold text-fg-brand underline hover:no-underline" data-summary-route-map-link target="_blank" rel="noopener noreferrer">Route openen in Google Maps</a>
                                            </div>
                                        </div>
                                        </div>
                                    </div>
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary shadow-sm overflow-hidden text-center">
                                        <div class="px-2.5 pt-2 pb-0.5">
                                            <div class="booking-confirm-label text-slate-500 dark:text-slate-400" data-summary-offer-label>{{ !empty($skipOffersStep) ? 'Tarief' : 'Voertuig / aanbieding' }}</div>
                                        </div>
                                        <div class="hidden w-full" data-summary-vehicle-image-wrap>
                                            <div class="flex flex-col items-center justify-center gap-1 px-2 py-1.5 min-h-[6.5rem] sm:min-h-[7.5rem]" data-summary-vehicle-image-frame>
                                                <img src="" alt="" class="w-full max-h-32 sm:max-h-36 h-auto object-contain object-center block" data-summary-vehicle-image>
                                                <span class="booking-vehicle-placeholder-badge hidden" data-summary-vehicle-placeholder-badge hidden>{{ __('Geen foto') }}</span>
                                            </div>
                                        </div>
                                        <div class="px-2.5 py-1.5">
                                            <div class="text-sm font-bold text-heading leading-snug" data-summary-offer>—</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-2.5 sm:p-3 min-w-0 bg-stone-50/90 dark:bg-slate-900/40 booking-confirm-col-right">
                                    <div class="booking-confirm-details-grid grid grid-cols-2 gap-2">
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary p-2 shadow-sm text-center">
                                        <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-0.5">Ophaalmoment</div>
                                        <div class="text-sm font-bold text-heading tabular-nums tracking-tight leading-snug" data-summary-pickup-at>—</div>
                                    </div>
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary p-2 shadow-sm text-center">
                                        <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-0.5">Passagiers</div>
                                        <div class="text-sm font-bold text-heading tabular-nums leading-snug" data-summary-confirm-passengers>—</div>
                                    </div>
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary p-2 shadow-sm col-span-2 text-center">
                                        <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-0.5">Bagage</div>
                                        <div class="flex flex-wrap items-start justify-center gap-1 text-sm" data-summary-baggage-list>
                                            <span class="text-sm text-body">—</span>
                                        </div>
                                    </div>
                                    <div class="booking-confirm-surface rounded-xl border bg-neutral-primary p-2 shadow-sm col-span-2 text-center">
                                        <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-0.5">Opmerking</div>
                                        <p class="text-sm text-body whitespace-pre-wrap break-words min-w-0 line-clamp-3" data-summary-remarks>—</p>
                                    </div>
                                    </div>
                                </div>
                                </div>
                            </div>

                            @php
                                $payBooking = !empty($bookingConfig['payment']['booking']);
                                $payDriver = !empty($bookingConfig['payment']['driver']);
                                $payChoiceVisible = $payBooking && $payDriver;
                            @endphp
                            <div class="booking-confirm-section-divider border-t border-slate-200/90 dark:border-slate-600/40" aria-hidden="true"></div>
                            <div class="booking-confirm-surface mx-2.5 sm:mx-3 my-2 rounded-xl bg-neutral-primary px-2.5 py-2 shadow-sm text-center" data-booking-payment-block>
                                <div class="booking-confirm-label text-slate-500 dark:text-slate-400 mb-1">Betaalwijze</div>
                                @if($payChoiceVisible)
                                <div class="space-y-1 text-sm text-left" data-booking-payment-choice>
                                    <label class="flex items-start gap-2 cursor-pointer">
                                        <input type="radio" name="booking_payment_method" value="booking" class="mt-0.5" data-booking-payment-radio checked>
                                        <span><strong>Direct online betalen</strong><br><span class="text-slate-500 dark:text-slate-400">Na bevestiging ga je naar Mollie (iDEAL, kaart, …).</span></span>
                                    </label>
                                    <label class="flex items-start gap-2 cursor-pointer">
                                        <input type="radio" name="booking_payment_method" value="driver" class="mt-0.5" data-booking-payment-radio>
                                        <span><strong>Betalen in de taxi</strong><br><span class="text-slate-500 dark:text-slate-400">De chauffeur ontvangt een QR-code na de rit, of je betaalt contant.</span></span>
                                    </label>
                                </div>
                                @elseif($payBooking)
                                <p class="text-sm text-body">Je betaalt direct online na het bevestigen van je boeking.</p>
                                <input type="hidden" data-booking-payment-fixed value="booking">
                                @elseif($payDriver)
                                <p class="text-sm text-body">Je betaalt in de taxi via de chauffeur-app (QR-code) of contant.</p>
                                <input type="hidden" data-booking-payment-fixed value="driver">
                                @else
                                <p class="text-sm text-body">Je betaalt contant in de taxi. De chauffeur kan daarna een factuur mailen.</p>
                                <input type="hidden" data-booking-payment-fixed value="driver">
                                @endif
                            </div>

                            <div class="booking-confirm-total-strip flex flex-row items-center justify-between gap-3 border-t border-slate-200/90 dark:border-slate-600/40 px-3 py-2.5 sm:px-4 sm:py-3 bg-white/80 dark:bg-slate-900/50">
                                <div class="min-w-0">
                                    <span class="text-sm font-bold uppercase tracking-wide text-heading">Totaalbedrag</span>
                                    <div class="booking-confirm-total-legs hidden mt-0.5 text-xs leading-snug text-slate-500 dark:text-slate-400" data-summary-total-legs>
                                        <span>Heenrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300" data-summary-leg-outbound>—</span></span>
                                        <span class="mx-1.5" aria-hidden="true">·</span>
                                        <span>Terugrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300" data-summary-leg-return>—</span></span>
                                    </div>
                                    <p class="booking-confirm-total-legs-note hidden mt-0.5 text-xs leading-snug text-slate-500 dark:text-slate-400" data-summary-total-legs-note>Te betalen per heen- en terugrit</p>
                                </div>
                                <span class="text-lg sm:text-xl font-bold tabular-nums text-heading shrink-0" data-summary-total>—</span>
                            </div>
                        </div>
                        <p class="text-xs mt-2 text-slate-600 dark:text-slate-300 text-center">Controleer je gegevens en verstuur je boeking.</p>
                    </div>
                </div>
                </div>
                </div>
                <div class="booking-success-stamp-overlay" data-booking-success-stamp hidden aria-hidden="true">
                    <div class="booking-success-stamp" data-booking-success-stamp-inner role="status" aria-live="polite">
                        <svg class="booking-success-stamp__icon" viewBox="0 0 88 88" aria-hidden="true" focusable="false">
                            <circle cx="44" cy="44" r="42" fill="currentColor"></circle>
                            <path d="M26.5 45.5 38.8 58.2 62.5 31.8" fill="none" stroke="#fff" stroke-width="7.5" stroke-linecap="round" stroke-linejoin="round"></path>
                        </svg>
                        <p class="booking-success-stamp__label">Boeking geslaagd!</p>
                    </div>
                </div>
            </div>

            @unless($bookingSplitMapInsideContent)
            <div class="booking-module-body-footer">
            <p class="mb-2 text-sm font-medium text-red-600 dark:text-red-300 hidden" data-booking-error role="alert"></p>
            @include('frontend.website.components.partials.nexataxi-boekingsmodule-vehicle-summary', ['summaryVariant' => 'footer'])
            <div class="mt-3 flex items-center justify-between gap-3">
                <button type="button" class="booking-nav-btn booking-nav-btn--ghost inline-flex items-center justify-center gap-2 w-max shrink-0 whitespace-nowrap px-3.5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-prev><span class="inline-flex shrink-0 leading-none" aria-hidden="true">&larr;</span><span>terug</span></button>
                <div class="flex items-center gap-2.5 shrink-0">
                    @if($bookingPortalMode)
                    <button type="button" class="inline-flex justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1 booking-portal-cancel-default" style="background-color: transparent; border-color: color-mix(in srgb, {{ e($bookingPortalCancelAccent) }} 45%, transparent); color: {{ e($bookingPortalCancelAccent) }};" data-booking-portal-cancel>Annuleren</button>
                    @endif
                    <button type="button" class="booking-nav-btn booking-nav-btn--primary booking-next-default inline-flex justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-next>Verder</button>
                    <button type="button" class="booking-nav-btn booking-nav-btn--primary booking-new-default justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-new hidden aria-hidden="true">Nieuwe boeking</button>
                </div>
            </div>
            <p class="mt-2 text-sm font-medium text-green-700 dark:text-green-300 hidden" data-booking-success></p>
            </div>
            @endunless
        @if($bookingSplitMapInsideContent)
        </div>
        @include('frontend.website.components.partials.nexataxi-boekingsmodule-live-map')
        </div>
        </div>
        <div class="p-4 sm:p-5 bg-neutral-secondary-soft border-t booking-module-v2-card-footer" style="border-color: rgba(148, 163, 184, 0.35);">
            <p class="mb-2 text-sm font-medium text-red-600 dark:text-red-300 hidden" data-booking-error role="alert"></p>
            @include('frontend.website.components.partials.nexataxi-boekingsmodule-vehicle-summary', ['summaryVariant' => 'footer'])
            <div class="mt-0 flex items-center justify-between gap-3">
                <button type="button" class="booking-nav-btn booking-nav-btn--ghost inline-flex items-center justify-center gap-2 w-max shrink-0 whitespace-nowrap px-3.5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-prev><span class="inline-flex shrink-0 leading-none" aria-hidden="true">&larr;</span><span>terug</span></button>
                <div class="flex items-center gap-2.5 shrink-0">
                    @if($bookingPortalMode)
                    <button type="button" class="inline-flex justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1 booking-portal-cancel-default" style="background-color: transparent; border-color: color-mix(in srgb, {{ e($bookingPortalCancelAccent) }} 45%, transparent); color: {{ e($bookingPortalCancelAccent) }};" data-booking-portal-cancel>Annuleren</button>
                    @endif
                    <button type="button" class="booking-nav-btn booking-nav-btn--primary booking-next-default inline-flex justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-next>Verder</button>
                    <button type="button" class="booking-nav-btn booking-nav-btn--primary booking-new-default justify-center items-center px-5 py-2.5 text-sm font-bold border-2 rounded-lg transition-all duration-200 hover:shadow-xl hover:-translate-y-1" data-booking-new hidden aria-hidden="true">Nieuwe boeking</button>
                </div>
            </div>
            <p class="mt-2 text-sm font-medium text-green-700 dark:text-green-300 hidden" data-booking-success></p>
        </div>
        @endif
        @if(!$bookingSplitMapInsideContent)
        </div>
        @endif
    </div>
    </div>
    </div>
    @if($bookingSplitMapBesideCard)
    </div>
    @include('frontend.website.components.partials.nexataxi-boekingsmodule-live-map')
    </div>
    </div>
    @else
    </div>
    @endif

    <div class="hidden fixed inset-0 z-[100300] flex items-center justify-center p-4 sm:p-6" data-booking-confirm-modal>
        <div class="absolute inset-0 bg-black/45 dark:bg-black/88" data-booking-confirm-backdrop style="backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);"></div>
        <div class="relative z-10 w-full max-w-md">
            <div class="absolute inset-0 rounded-2xl bg-white confirm-modal-bg" aria-hidden="true"></div>
            <div class="relative rounded-2xl border border-slate-200 confirm-modal-content text-slate-900 dark:text-slate-100 shadow-2xl p-6 md:p-7 text-center">
            <div class="flex justify-end items-start -mt-1 -mr-1 mb-1">
                <button type="button" class="p-1 text-slate-500 hover:text-slate-700 dark:text-slate-300 dark:hover:text-white transition-colors" aria-label="Sluiten" data-booking-confirm-close>
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
            <h4 class="text-2xl font-bold mb-2" data-confirm-modal-title>Boeking versturen</h4>
            <p class="text-base text-slate-600 dark:text-slate-200" data-confirm-modal-text>Weet u zeker dat u de boeking wilt versturen?</p>
            <div class="hidden mt-5 flex flex-col items-center justify-center gap-3" data-booking-confirm-loading aria-live="polite" aria-busy="false">
                <span class="booking-confirm-spinner" aria-hidden="true"></span>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-200" data-booking-confirm-loading-text>Boeking wordt verwerkt…</p>
            </div>
            <div class="mt-6 flex items-center justify-center gap-2.5 flex-wrap" data-booking-confirm-actions>
                <button type="button" class="inline-flex justify-center items-center px-4 py-2.5 text-sm font-semibold border rounded-lg transition-colors border-slate-400 text-slate-700 hover:bg-slate-200 dark:border-slate-600 dark:text-slate-100 dark:hover:bg-slate-800/80" data-booking-confirm-close>Annuleren</button>
                <button type="button" class="inline-flex justify-center items-center px-4 py-2.5 text-sm font-semibold rounded-lg transition-colors text-white booking-modal-cta" data-booking-confirm-submit>Bevestigen</button>
                <a class="booking-login-btn inline-flex justify-center items-center px-4 py-2.5 text-sm font-semibold rounded-lg transition-colors text-white booking-modal-cta" data-booking-login-btn href="#">Inloggen</a>
            </div>
            </div>
        </div>
    </div>

    <div class="hidden fixed inset-0 z-[100300] flex items-center justify-center p-4 sm:p-6" data-booking-success-modal @unless(auth()->check()) data-portal-login-url="{{ $bookingPortalLoginUrl }}" @endunless>
        <div class="absolute inset-0 bg-black/45 dark:bg-black/88" data-booking-success-backdrop style="backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);"></div>
        <div class="relative z-10 w-full max-w-md">
            <div class="absolute inset-0 rounded-2xl bg-white success-modal-bg" aria-hidden="true"></div>
            <div class="relative rounded-2xl border border-slate-200 success-modal-content text-slate-900 dark:text-slate-100 shadow-2xl p-6 md:p-7 text-center pointer-events-auto">
            <div class="flex justify-end items-start -mt-1 -mr-1 mb-1">
                <button type="button" class="p-1 text-slate-500 hover:text-slate-700 dark:text-slate-300 dark:hover:text-white transition-colors" aria-label="Sluiten" data-booking-success-close>
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
            <div class="inline-flex h-12 w-12 items-center justify-center rounded-full mb-4 mx-auto success-modal-icon">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M14 10V5.8a2.8 2.8 0 0 0-2.8-2.8h-.2L8 10.2v10.8h9.2c1.2 0 2.2-.8 2.5-2l1.1-5a2.5 2.5 0 0 0-2.4-3h-4.4ZM8 10.2H5.8C4.8 10.2 4 11 4 12v7.2c0 1 .8 1.8 1.8 1.8H8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <h4 class="text-2xl font-bold mb-2">Boeking ontvangen</h4>
            <p class="text-base text-slate-600 dark:text-slate-200" data-booking-success-modal-message>Bedankt! Je boeking is ontvangen.</p>
            <p class="hidden text-sm text-slate-500 dark:text-slate-400 mt-3" data-booking-success-portal-hint>Heb je al een account? Log in om al je ritten op één plek te bekijken.</p>
            <div class="mt-6 flex flex-col items-center justify-center gap-2.5">
                <button type="button" class="hidden booking-success-portal-login-btn justify-center items-center px-4 py-2.5 text-sm font-semibold rounded-lg transition-colors text-white booking-modal-cta" data-booking-success-portal-login @unless(auth()->check()) data-login-url="{{ $bookingPortalLoginUrl }}" @endunless>Inloggen op Mijn Taxi</button>
                <button type="button" class="inline-flex justify-center items-center px-4 py-2.5 text-sm font-semibold border rounded-lg transition-colors border-slate-400 text-slate-700 hover:bg-slate-200 dark:border-slate-600 dark:text-slate-100 dark:hover:bg-slate-800/80" data-booking-success-close>Sluiten</button>
            </div>
            </div>
        </div>
    </div>
</section>

<style>
/* Mijn Taxi portaal: boekingsmodule over volle contentbreedte */
[data-nexataxi-booking-module].booking-module--portal .booking-module-layout--portal,
[data-nexataxi-booking-module].booking-module--portal .booking-module-outer,
[data-nexataxi-booking-module].booking-module--portal .booking-module-card {
    width: 100%;
    max-width: none;
}
[data-nexataxi-booking-module].booking-module--portal .booking-module-layout--portal {
    padding-left: 0;
    padding-right: 0;
}
@media (min-width: 768px) {
    [data-nexataxi-booking-module].booking-module--portal .booking-module-outer {
        max-width: none;
    }
}

/* Mobiel: volle breedte; desktop: optionele max-breedte uit admin (hele module: form + kaart) */
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-split {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1rem;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    min-height: 0;
    align-items: stretch;
    overflow-x: hidden;
    margin-left: auto;
    margin-right: auto;
    box-sizing: border-box;
}
@media (min-width: 768px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-split,
    [data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-split {
        width: 100%;
        max-width: var(--booking-module-max-width, 100%);
        margin-left: auto;
        margin-right: auto;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-split--align-left {
        margin-left: 0;
        margin-right: auto;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-split--align-right {
        margin-left: auto;
        margin-right: 0;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-split--align-center {
        margin-left: auto;
        margin-right: auto;
    }
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-split {
        grid-template-columns: minmax(0, 1.12fr) minmax(0, 0.88fr);
        gap: 1.25rem;
    }
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-form-col,
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-form-col > .flex,
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-form-col .booking-module-outer {
    max-width: 100%;
    min-height: 0;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-map-col {
    position: relative;
    min-height: 280px;
    background: #0f172a;
    overflow: hidden;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-col {
    box-sizing: border-box;
    border: 1px solid var(--booking-skin-line);
    border-radius: var(--booking-card-radius, 12px);
    background: var(--booking-skin-card, #0f172a);
    align-self: stretch;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-map-inner {
    position: absolute;
    inset: 0;
    overflow: hidden;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-inner {
    border-radius: inherit;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-map-canvas {
    width: 100%;
    height: 280px;
    min-height: 280px;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-col {
    padding-left: 0;
    padding-right: 0;
}
@media (max-width: 767px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-col {
        padding-left: 0.5rem;
        padding-right: 0.5rem;
        background: transparent;
        border: 0;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-inner {
        left: 0.5rem;
        right: 0.5rem;
        border: 1px solid var(--booking-skin-line);
        border-radius: var(--booking-card-radius, 12px);
        background: var(--booking-skin-card, #0f172a);
    }
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-canvas {
    height: 100%;
    min-height: 280px;
    border-radius: inherit;
    overflow: hidden;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-canvas .gm-style {
    border-radius: inherit;
    overflow: hidden !important;
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-col {
        min-height: 0;
        height: auto;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-inner {
        height: auto;
        min-height: 0;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-v2-map-canvas {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        min-height: 0;
    }
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-card-body-split {
    display: grid;
    grid-template-columns: 1fr;
    width: 100%;
    min-height: 0;
    align-items: start;
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-card-body-split {
        grid-template-columns: minmax(0, 1.12fr) minmax(0, 0.88fr);
        align-items: stretch;
    }
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-card-content-col {
    min-width: 0;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-col {
    position: relative;
    min-height: 0;
    background: transparent;
    border: 0;
    padding: var(--booking-v2-inside-map-offset, 2.875rem) 0 0 1rem;
    display: flex;
    flex-direction: column;
    align-self: stretch;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-inner {
    position: relative;
    inset: auto;
    flex: 1 1 auto;
    min-height: 280px;
    border-radius: 0.75rem;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.14);
    border: 1px solid rgba(148, 163, 184, 0.28);
    display: flex;
    flex-direction: column;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-canvas {
    width: 100%;
    flex: 1 1 auto;
    height: 280px;
    min-height: 280px;
    border-radius: 0.75rem;
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-col {
        padding: var(--booking-v2-inside-map-offset, 2.875rem) 0 0 1.25rem;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-inner {
        min-height: 400px;
    }
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-canvas {
        height: 100%;
        min-height: 400px;
    }
}
@media (max-width: 1023px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="inside_content"] .booking-module-v2-map-col {
        padding: 1.25rem 0 0;
        margin-top: 0.5rem;
        border-top: 1px solid rgba(148, 163, 184, 0.35);
    }
}
[data-nexataxi-booking-module][data-booking-split-map-v2] .booking-module-v2-map-empty-msg {
    display: block;
    max-width: 11rem;
    padding: 0.625rem 0.875rem;
    border-radius: 0.75rem;
    background: rgba(15, 23, 42, 0.88);
    border: 1px solid rgba(148, 163, 184, 0.22);
    text-align: center;
    font-size: 0.8125rem;
    line-height: 1.45;
    color: #94a3b8;
}
[data-nexataxi-booking-module][data-booking-marketplace-fleet] .booking-module-v2-map-legend-bar {
    position: absolute;
    top: 0.75rem;
    left: 0.75rem;
    z-index: 12;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
    max-width: calc(100% - 3.5rem);
    pointer-events: none;
}
[data-nexataxi-booking-module][data-booking-marketplace-fleet] .booking-live-map-mode-btn {
    pointer-events: auto;
    cursor: pointer;
    white-space: nowrap;
    font-family: inherit;
    padding: 0.3rem 0.55rem;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.82);
    border: 1px solid rgba(234, 88, 12, 0.45);
    color: #fed7aa;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.01em;
    line-height: 1.2;
}
[data-nexataxi-booking-module][data-booking-marketplace-fleet] .booking-live-map-mode-btn.is-active {
    color: #fff7ed;
    border-color: rgba(251, 146, 60, 0.85);
    box-shadow: 0 0 0 1px rgba(251, 146, 60, 0.35);
}
[data-nexataxi-booking-module][data-booking-marketplace-fleet] .booking-live-map-mode-btn:hover,
[data-nexataxi-booking-module][data-booking-marketplace-fleet] .booking-live-map-mode-btn:focus-visible {
    background: rgba(15, 23, 42, 0.95);
    color: #fff7ed;
    outline: none;
}
.booking-live-taxi-marker {
    position: absolute;
    width: 28px;
    height: 52px;
    margin-left: -14px;
    margin-top: -26px;
    transform-origin: center center;
    pointer-events: none;
}
.booking-live-taxi-marker__car {
    width: 100%;
    height: 100%;
    transform-origin: center center;
}
.booking-live-taxi-marker img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.45));
}
.booking-live-taxi-marker__status {
    position: absolute;
    left: 50%;
    top: -1.15rem;
    transform: translateX(-50%);
    white-space: nowrap;
    padding: 0.08rem 0.38rem;
    border-radius: 999px;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    line-height: 1.2;
    background: #16a34a;
    color: #fff;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.28);
}
.booking-live-taxi-marker.is-occupied .booking-live-taxi-marker__status {
    background: #dc2626;
}
.booking-live-map-mode-btn .booking-live-legend-free {
    color: #16a34a;
    font-weight: 700;
}
.booking-live-map-mode-btn .booking-live-legend-busy {
    color: #dc2626;
    font-weight: 700;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] [data-trip-route-map-wrap] {
    display: none !important;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] .booking-confirm-map-surface {
    display: none !important;
}
[data-nexataxi-booking-module][data-booking-split-map-v2] [data-route-details-banner] {
    display: none !important;
}
[data-nexataxi-booking-module][data-booking-split-map-v2][data-booking-map-position="beside_card"] .booking-module-card {
    border-radius: var(--booking-card-radius, 12px);
}
[data-nexataxi-booking-module] .booking-module-header {
    border-top-left-radius: max(0px, calc(var(--booking-card-radius, 12px) - 1px));
    border-top-right-radius: max(0px, calc(var(--booking-card-radius, 12px) - 1px));
}
[data-nexataxi-booking-module] .booking-module-v2-card-footer {
    border-bottom-left-radius: max(0px, calc(var(--booking-card-radius, 12px) - 1px));
    border-bottom-right-radius: max(0px, calc(var(--booking-card-radius, 12px) - 1px));
}

.booking-module-layout {
    width: 100%;
    max-width: 100%;
}
.booking-module-outer {
    width: 100%;
    max-width: 100%;
}
@media (min-width: 768px) {
    .booking-module-outer {
        max-width: var(--booking-module-max-width, 100%);
    }
}
@media (max-width: 767px) {
    .booking-module-scroll-reveal .booking-module-card {
        border-radius: 0 !important;
        border-left-width: 0;
        border-right-width: 0;
    }
    .booking-module-scroll-reveal .booking-module-header {
        border-top-left-radius: 0;
        border-top-right-radius: 0;
    }
}
.booking-module-title {
    font-size: var(--booking-title-size-max, 1.5rem);
}
.booking-module-step-heading {
    font-size: var(--booking-step-heading-size-max, 1.25rem);
}
.booking-module-field-heading {
    font-size: var(--booking-field-heading-size, 1rem);
}

/* Scroll-reveal: alleen animeren als JS expliciet wil; default altijd zichtbaar */
.booking-module-scroll-reveal.booking-module-will-reveal:not(.is-in-view) .booking-module-reveal-item {
    opacity: 0;
    transform: translateY(28px);
}
.booking-module-scroll-reveal .booking-module-reveal-item {
    opacity: 1;
    transform: translateY(0);
    transition: opacity 0.55s ease-out, transform 0.55s ease-out;
}
.booking-module-scroll-reveal.is-in-view .booking-module-reveal-item {
    opacity: 1;
    transform: translateY(0);
}
@media (prefers-reduced-motion: reduce) {
    .booking-module-scroll-reveal .booking-module-reveal-item {
        opacity: 1 !important;
        transform: none !important;
        transition: none !important;
    }
}

[data-nexataxi-booking-module] .booking-module-card {
    overflow: hidden;
    position: relative;
}

[data-nexataxi-booking-module] .booking-no-vehicles-modal {
    position: absolute;
    inset: 0;
    z-index: 80;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.25rem;
    border-radius: inherit;
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__backdrop {
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-no-vehicles-modal__backdrop {
    background: rgba(15, 23, 42, 0.42);
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__panel {
    position: relative;
    z-index: 1;
    width: min(100%, 22rem);
    padding: 1.35rem 1.25rem 1.4rem;
    border-radius: 1rem;
    text-align: center;
    background: var(--booking-skin-card, #121a2b);
    color: var(--booking-skin-text, #f3f6fb);
    border: 1px solid var(--booking-skin-line, rgba(148, 163, 184, 0.28));
    box-shadow: 0 18px 40px rgba(2, 6, 23, 0.35);
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-no-vehicles-modal__panel {
    background: #ffffff;
    color: #0f172a;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    margin: 0 auto 0.85rem;
    border-radius: 999px;
    color: var(--booking-cta, #f97316);
    background: color-mix(in srgb, var(--booking-cta, #f97316) 16%, transparent);
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__icon svg {
    width: 1.45rem;
    height: 1.45rem;
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__title {
    margin: 0 0 0.45rem;
    font-size: 1.15rem;
    font-weight: 700;
    line-height: 1.25;
}
[data-nexataxi-booking-module] .booking-no-vehicles-modal__text {
    margin: 0;
    font-size: 0.925rem;
    line-height: 1.45;
    color: var(--booking-skin-muted, #9aa8bd);
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-no-vehicles-modal__text {
    color: #64748b;
}
[data-nexataxi-booking-module][data-booking-no-vehicles="1"] .booking-module-body,
[data-nexataxi-booking-module][data-booking-no-vehicles="1"] .booking-module-tabs,
[data-nexataxi-booking-module][data-booking-no-vehicles="1"] .booking-module-v2-card-footer,
[data-nexataxi-booking-module][data-booking-no-vehicles="1"] .booking-module-header {
    pointer-events: none;
    user-select: none;
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-module-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-module-body-main {
    min-width: 0;
    overflow: visible;
}

[data-nexataxi-booking-module] .booking-module-body-main {
    position: relative;
    isolation: isolate;
}

[data-nexataxi-booking-module].is-booking-success .booking-module-body-main {
    overflow: hidden;
}

[data-nexataxi-booking-module] .booking-success-stamp-overlay {
    position: absolute;
    inset: 0;
    z-index: 8;
    display: none;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    background: rgba(8, 12, 20, 0.32);
    perspective: 720px;
    border-radius: 0.75rem;
}

[data-nexataxi-booking-module].is-booking-success .booking-success-stamp-overlay {
    display: flex !important;
}

[data-nexataxi-booking-module] .booking-success-stamp {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    color: #22c55e;
    transform-style: preserve-3d;
    opacity: 0;
    transform: scale(0.14) translateZ(-160px);
    filter: drop-shadow(0 18px 28px rgba(34, 197, 94, 0.28));
}

[data-nexataxi-booking-module].is-booking-success:not(.is-booking-success-animating) .booking-success-stamp {
    opacity: 1;
    transform: none;
}

[data-nexataxi-booking-module].is-booking-success.is-booking-success-animating .booking-success-stamp {
    animation: booking-success-stamp-pop 0.95s cubic-bezier(0.2, 0.7, 0.25, 1) both;
}

[data-nexataxi-booking-module] .booking-success-stamp__icon {
    width: 5.75rem;
    height: 5.75rem;
    display: block;
}

[data-nexataxi-booking-module] .booking-success-stamp__label {
    margin: 0;
    font-size: 1.2rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    line-height: 1.2;
    text-align: center;
    color: #22c55e;
    text-shadow: 0 2px 12px rgba(8, 12, 20, 0.45);
}

@keyframes booking-success-stamp-pop {
    0% {
        opacity: 0;
        transform: scale(0.12) translateZ(-180px);
    }
    28% {
        opacity: 1;
        transform: scale(0.42) translateZ(-70px);
    }
    68% {
        opacity: 1;
        transform: scale(1.18) translateZ(42px);
    }
    100% {
        opacity: 1;
        transform: scale(1) translateZ(0);
    }
}

@media (prefers-reduced-motion: reduce) {
    [data-nexataxi-booking-module].is-booking-success.is-booking-success-animating .booking-success-stamp {
        animation: none;
        opacity: 1;
        transform: none;
    }
}

[data-nexataxi-booking-module][data-booking-skin="light"] .booking-success-stamp-overlay {
    background: rgba(255, 255, 255, 0.38);
}

[data-nexataxi-booking-module][data-booking-skin="light"] .booking-success-stamp__label {
    text-shadow: 0 1px 8px rgba(255, 255, 255, 0.8);
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-module-step-heading {
    margin-bottom: 0.5rem !important;
    font-size: var(--booking-step-heading-size-max, 1.35rem);
}

[data-nexataxi-booking-module] .booking-module-field-heading {
    font-size: var(--booking-field-heading-size, 1rem);
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-trip-left.space-y-5 {
    gap: 0.75rem;
}
[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-trip-left.space-y-5 > :not([hidden]) ~ :not([hidden]) {
    margin-top: 0.75rem;
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-route-input-short,
[data-nexataxi-booking-module]:not(.booking-module--portal) input.booking-route-input-short {
    padding-top: 0.625rem !important;
    padding-bottom: 0.625rem !important;
}

[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-baggage-card,
[data-nexataxi-booking-module]:not(.booking-module--portal) .booking-baggage-special {
    padding: 0.75rem !important;
}

[data-nexataxi-booking-module]:not(.booking-module--portal) [data-booking-steps-nav] .booking-step-tab {
    padding-top: 0.7rem;
    padding-bottom: 0.7rem;
}

[data-nexataxi-booking-module] .booking-step-panels-shell {
    position: relative;
    width: 100%;
}

[data-nexataxi-booking-module] [data-booking-next].booking-next-default:hover,
[data-nexataxi-booking-module] [data-booking-new].booking-new-default:hover {
    background-color: rgba(255, 255, 255, 0.15);
}
[data-nexataxi-booking-module] [data-booking-new] {
    display: none !important;
}
[data-nexataxi-booking-module] [data-booking-new].booking-new-visible {
    display: inline-flex !important;
}
[data-nexataxi-booking-module] [data-booking-portal-cancel].booking-portal-cancel-default:hover {
    background-color: color-mix(in srgb, #64748b 14%, transparent);
}
.dark [data-nexataxi-booking-module] [data-booking-portal-cancel].booking-portal-cancel-default:hover,
html.dark [data-nexataxi-booking-module] [data-booking-portal-cancel].booking-portal-cancel-default:hover {
    background-color: color-mix(in srgb, #94a3b8 18%, transparent);
}
[data-nexataxi-booking-module] [data-booking-next].booking-next--final,
.dark [data-nexataxi-booking-module] [data-booking-next].booking-next--final,
html.dark [data-nexataxi-booking-module] [data-booking-next].booking-next--final,
[data-nexataxi-booking-module] [data-booking-next].booking-nav-btn--primary.booking-next--final {
    background: var(--booking-cta, #f97316) !important;
    border-color: var(--booking-cta, #f97316) !important;
    color: #ffffff !important;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    font-weight: 700;
    border-radius: 0.55rem;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] [data-booking-next].booking-next--final:hover,
.dark [data-nexataxi-booking-module] [data-booking-next].booking-next--final:hover,
html.dark [data-nexataxi-booking-module] [data-booking-next].booking-next--final:hover {
    background: var(--booking-cta-hover, #ea580c) !important;
    border-color: var(--booking-cta-hover, #ea580c) !important;
    color: #ffffff !important;
    transform: none !important;
    box-shadow: none !important;
}

[data-nexataxi-booking-module] [data-booking-prev].booking-nav--submitted,
[data-nexataxi-booking-module] [data-booking-portal-cancel].booking-nav--submitted {
    background: #334155 !important;
    border-color: #475569 !important;
    color: #e2e8f0 !important;
    opacity: 1;
    cursor: not-allowed;
    pointer-events: none;
    transform: none !important;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] [data-booking-next].booking-nav--submitted,
[data-nexataxi-booking-module] [data-booking-next].booking-nav-btn--primary.booking-nav--submitted,
[data-nexataxi-booking-module] [data-booking-next].booking-next--final.booking-nav--submitted {
    background: #22c55e !important;
    border-color: #16a34a !important;
    color: #ffffff !important;
    opacity: 1;
    cursor: default;
    pointer-events: none;
    transform: none !important;
    box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.35);
}
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-prev].booking-nav--submitted,
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-portal-cancel].booking-nav--submitted {
    background: #e2e8f0 !important;
    border-color: #cbd5e1 !important;
    color: #475569 !important;
}
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-next].booking-nav--submitted,
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-next].booking-nav-btn--primary.booking-nav--submitted {
    background: #22c55e !important;
    border-color: #16a34a !important;
    color: #ffffff !important;
}
[data-nexataxi-booking-module] [data-booking-prev].booking-nav--submitted:hover {
    background: #334155 !important;
    border-color: #475569 !important;
    color: #e2e8f0 !important;
}
[data-nexataxi-booking-module] [data-booking-next].booking-nav--submitted:hover,
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-next].booking-nav--submitted:hover {
    background: #22c55e !important;
    border-color: #16a34a !important;
    color: #ffffff !important;
}

[data-nexataxi-booking-module] .booking-confirm-label {
    font-size: 0.875rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    line-height: 1.375;
    color: rgb(100 116 139);
}
.dark [data-nexataxi-booking-module] .booking-confirm-label,
html.dark [data-nexataxi-booking-module] .booking-confirm-label,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-confirm-label {
    color: rgb(148 163 184);
}
[data-nexataxi-booking-module] .booking-confirm-route-stack {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
    width: 100%;
}
[data-nexataxi-booking-module] .booking-confirm-route-stack--compact {
    gap: 0.15rem;
}
[data-nexataxi-booking-module] .booking-confirm-route-stack--compact .booking-confirm-route-line {
    font-size: 0.875rem;
    line-height: 1.35;
}
[data-nexataxi-booking-module] .booking-confirm-layout {
    min-width: 0;
}
[data-nexataxi-booking-module] .booking-confirm-route-band {
    min-width: 0;
}
[data-nexataxi-booking-module] .booking-confirm-details-grid {
    min-width: 0;
}
/* Zelfde viewport voor rit-stap en bevestiging → identieke static-map crop/zoom (object-cover) */
[data-nexataxi-booking-module] .booking-route-map-viewport,
[data-nexataxi-booking-module] .booking-confirm-map-host {
    position: relative;
    width: 100%;
    min-height: 280px;
    height: clamp(280px, 38vh, 420px);
    max-height: min(48vh, 28rem);
    overflow: hidden;
}
[data-nexataxi-booking-module] .booking-confirm-map-host .booking-summary-route-map {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
}
/* Geen grijze naad onderaan: slate-placeholder onder geschaalde kaart leek een losse lijn; host erft bg van kaart-surface */
[data-nexataxi-booking-module] .booking-confirm-map-surface .booking-confirm-summary-route-map {
    background-color: transparent !important;
}
[data-nexataxi-booking-module] .booking-confirm-map-surface .booking-confirm-map-host {
    background-color: inherit;
}
/* Linkerkolom: geen extra rand/schaduw onderaan de kolom */
[data-nexataxi-booking-module] .booking-confirm-col-left {
    border-bottom: none !important;
    box-shadow: none !important;
    outline: none !important;
}
[data-nexataxi-booking-module] [data-booking-login-btn].booking-login-btn {
    display: none !important;
}
[data-nexataxi-booking-module] [data-booking-login-btn].booking-login-btn.booking-login-btn--visible {
    display: inline-flex !important;
}

/* Bevestiging: lichte borders — expliciet !important i.v.m. theme die .border / kaart-randen overschrijft */
[data-nexataxi-booking-module] .booking-confirm-wireframe {
    border-width: 1px !important;
    border-style: solid !important;
    border-color: rgb(241 245 249) !important; /* slate-100 */
}
[data-nexataxi-booking-module] .booking-confirm-surface {
    border-width: 1px !important;
    border-style: solid !important;
    border-color: rgb(241 245 249) !important;
}
[data-nexataxi-booking-module] [data-summary-vehicle-image-wrap] img[data-summary-vehicle-image] {
    max-height: 9.5rem;
    width: auto;
    max-width: 100%;
    margin-inline: auto;
}
[data-nexataxi-booking-module] [data-summary-vehicle-image-frame].is-placeholder {
    border: 1.5px dashed rgb(148 163 184);
    border-radius: 0.5rem;
    background: rgb(241 245 249 / 0.85);
    margin-inline: 0.5rem;
}
.dark [data-nexataxi-booking-module] [data-summary-vehicle-image-frame].is-placeholder,
[data-nexataxi-booking-module][data-booking-skin="dark"] [data-summary-vehicle-image-frame].is-placeholder {
    border-color: rgb(71 85 105);
    background: rgb(15 23 42 / 0.55);
}
[data-nexataxi-booking-module] [data-summary-vehicle-image-frame].is-placeholder img[data-summary-vehicle-image] {
    opacity: 0.85;
    filter: none;
}
.booking-vehicle-placeholder-badge {
    position: static;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 0.15rem;
    padding: 0;
    border-radius: 0;
    background: transparent;
    color: rgb(100 116 139); /* slate-500 */
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    line-height: 1.2;
    white-space: nowrap;
    pointer-events: none;
}
.dark .booking-vehicle-placeholder-badge,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-vehicle-placeholder-badge {
    color: rgb(148 163 184); /* slate-400 */
}
.booking-vehicle-placeholder-badge[hidden],
.booking-vehicle-placeholder-badge.hidden {
    display: none !important;
}
.booking-vehicle-summary__media-stack {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.2rem;
    flex-shrink: 0;
    align-self: center;
    width: clamp(5.5rem, 28%, 7.5rem);
}
.booking-vehicle-summary__media-stack[hidden],
.booking-vehicle-summary__media-stack.hidden {
    display: none !important;
}
@media (max-width: 1023px) {
    .booking-vehicle-summary__media-stack {
        width: clamp(4.75rem, 26%, 6.5rem);
    }
}
.booking-vehicle-summary__media-stack .booking-vehicle-summary__media {
    width: 100%;
}
.booking-vehicle-summary__media-stack.is-placeholder .booking-vehicle-summary__media {
    border: 1.5px dashed rgb(148 163 184);
    background: rgb(241 245 249 / 0.9);
}
.dark .booking-vehicle-summary__media-stack.is-placeholder .booking-vehicle-summary__media,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-vehicle-summary__media-stack.is-placeholder .booking-vehicle-summary__media {
    border-color: rgb(71 85 105);
    background: rgb(15 23 42 / 0.55);
}
.booking-vehicle-summary__media-stack.is-placeholder .booking-vehicle-summary__media img {
    object-fit: contain !important;
    opacity: 0.85;
    filter: none;
    padding: 0.2rem;
}
[data-nexataxi-booking-module] [data-booking-payment-block].booking-confirm-surface {
    padding-top: 0.75rem;
    padding-bottom: 0.75rem;
    border-width: 0 !important;
    border-style: none !important;
}
[data-nexataxi-booking-module] .booking-confirm-total-strip,
[data-nexataxi-booking-module] .booking-confirm-section-divider {
    border-top-width: 1px !important;
    border-top-style: solid !important;
    border-top-color: rgb(241 245 249) !important; /* slate-100, gelijk aan overige bevestigingsranden */
}
[data-nexataxi-booking-module] .booking-confirm-total-legs {
    letter-spacing: 0.01em;
}
[data-nexataxi-booking-module] .booking-confirm-route-distance {
    letter-spacing: 0.01em;
}
/* Rit & prijs card — replaces plain km summary; shared by marketplace + tenant modules */
[data-nexataxi-booking-module] .booking-trip-price-card {
    border: 1px solid rgba(148, 163, 184, 0.35);
    border-radius: 1rem;
    background: rgba(248, 250, 252, 0.95);
    padding: 0.95rem 0.9rem 1rem;
    text-align: center;
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card {
    border-color: rgba(100, 116, 139, 0.45);
    background: rgba(15, 23, 42, 0.72);
}
[data-nexataxi-booking-module] .booking-trip-price-card__title {
    font-size: 0.95rem;
    font-weight: 600;
    letter-spacing: 0.01em;
    color: rgb(100, 116, 139);
    margin-bottom: 0.7rem;
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__title,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__title,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__title {
    color: rgb(148, 163, 184);
}
[data-nexataxi-booking-module] .booking-trip-price-card__stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    align-items: stretch;
    gap: 0;
    border-radius: 0.85rem;
    border: 1px solid rgba(148, 163, 184, 0.28);
    background: rgba(255, 255, 255, 0.72);
    overflow: hidden;
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__stats,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__stats,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__stats {
    border-color: rgba(71, 85, 105, 0.55);
    background: rgba(2, 6, 23, 0.45);
}
[data-nexataxi-booking-module] .booking-trip-price-card__stat {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.15rem;
    padding: 0.7rem 0.35rem 0.75rem;
    min-width: 0;
}
[data-nexataxi-booking-module] .booking-trip-price-card__stat + .booking-trip-price-card__stat {
    border-left: 1px solid rgba(148, 163, 184, 0.28);
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__stat + .booking-trip-price-card__stat,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__stat + .booking-trip-price-card__stat,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__stat + .booking-trip-price-card__stat {
    border-left-color: rgba(71, 85, 105, 0.55);
}
[data-nexataxi-booking-module] .booking-trip-price-card__icon {
    display: inline-flex;
    color: rgb(100, 116, 139);
    margin-bottom: 0.1rem;
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__icon,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__icon,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__icon {
    color: rgb(148, 163, 184);
}
[data-nexataxi-booking-module] .booking-trip-price-card__icon svg {
    width: 1.05rem;
    height: 1.05rem;
}
[data-nexataxi-booking-module] .booking-trip-price-card__value {
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.15;
    color: rgb(15, 23, 42);
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__value,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__value,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__value {
    color: rgb(248, 250, 252);
}
[data-nexataxi-booking-module] .booking-trip-price-card__label {
    font-size: 0.72rem;
    font-weight: 500;
    line-height: 1.2;
    color: rgb(100, 116, 139);
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__label,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__label,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__label {
    color: rgb(148, 163, 184);
}
[data-nexataxi-booking-module] .booking-trip-price-card__price-row {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-top: 0.85rem;
}
[data-nexataxi-booking-module] .booking-trip-price-card__price {
    margin-top: 0;
    font-size: clamp(1.65rem, 4.5vw, 2.05rem);
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.02em;
    color: rgb(15, 23, 42);
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__price,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__price,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__price {
    color: rgb(248, 250, 252);
}
[data-nexataxi-booking-module] .booking-trip-price-card__status {
    margin: 0.55rem 0 0;
    font-size: 0.875rem;
    font-weight: 600;
    line-height: 1.35;
    color: rgb(100, 116, 139);
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__status,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__status,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status {
    color: rgb(148, 163, 184);
}
[data-nexataxi-booking-module] .booking-trip-price-card__status.text-emerald-700 {
    color: #047857 !important; /* emerald-700 */
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.text-emerald-700,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.text-emerald-700,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status.text-emerald-700,
.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.dark\:text-emerald-300,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.dark\:text-emerald-300,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status.dark\:text-emerald-300 {
    color: #6ee7b7 !important; /* emerald-300 */
}
[data-nexataxi-booking-module] .booking-trip-price-card__status--warn,
[data-nexataxi-booking-module] .booking-trip-price-card__status.text-orange-600 {
    color: #ea580c !important; /* orange-600 */
}
.dark [data-nexataxi-booking-module] .booking-trip-price-card__status--warn,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__status--warn,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status--warn,
.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.dark\:text-orange-400,
html.dark [data-nexataxi-booking-module] .booking-trip-price-card__status.dark\:text-orange-400,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status.dark\:text-orange-400,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-price-card__status.text-orange-600 {
    color: #fb923c !important; /* orange-400 — leesbaar op donker */
}
/* Avoid duplicate marketplace status above the card once Rit & prijs is visible */
[data-nexataxi-booking-module]:has([data-trip-distance-wrap]:not(.hidden)) [data-step-panel="trip"] > [data-marketplace-availability]:not([data-trip-price-status]) {
    display: none !important;
}
.dark [data-nexataxi-booking-module] .booking-confirm-total-strip,
html.dark [data-nexataxi-booking-module] .booking-confirm-total-strip,
.dark [data-nexataxi-booking-module] .booking-confirm-section-divider,
html.dark [data-nexataxi-booking-module] .booking-confirm-section-divider,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-confirm-total-strip,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-confirm-section-divider {
    border-top-color: rgba(71, 85, 105, 0.42) !important;
}
.dark [data-nexataxi-booking-module] .booking-confirm-wireframe,
html.dark [data-nexataxi-booking-module] .booking-confirm-wireframe,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-confirm-wireframe {
    border-color: rgba(71, 85, 105, 0.42) !important;
}
.dark [data-nexataxi-booking-module] .booking-confirm-surface,
html.dark [data-nexataxi-booking-module] .booking-confirm-surface,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-confirm-surface {
    border-color: rgba(71, 85, 105, 0.42) !important;
}
/* Linkerkolom / kaart: geen onderborder of shadow die als witte streep leest */
[data-nexataxi-booking-module] .booking-confirm-map-surface {
    border-bottom-width: 0 !important;
    box-shadow: none !important;
}
/* Grid-scheiding: lg+ verticale lijn tussen kolommen; onder sm/md geen horizontale lijn (was storend onder route-blok) */
@media (max-width: 1023px) {
    [data-nexataxi-booking-module] .booking-confirm-grid > :not([hidden]) ~ :not([hidden]) {
        border-top-width: 0 !important;
    }
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module] .booking-confirm-grid > :not([hidden]) ~ :not([hidden]) {
        border-left-color: rgb(241 245 249) !important;
    }
    .dark [data-nexataxi-booking-module] .booking-confirm-grid > :not([hidden]) ~ :not([hidden]),
    html.dark [data-nexataxi-booking-module] .booking-confirm-grid > :not([hidden]) ~ :not([hidden]) {
        border-left-color: rgba(71, 85, 105, 0.38) !important;
    }
}

/* Geselecteerde aanbiedingskaart: oranje border (ook bij hover) */
[data-nexataxi-booking-module] [data-offer-id][aria-pressed="true"],
[data-nexataxi-booking-module] [data-offer-id][aria-pressed="true"]:hover,
[data-nexataxi-booking-module] .booking-offer-card[aria-pressed="true"],
[data-nexataxi-booking-module] .booking-offer-card[aria-pressed="true"]:hover {
    border-color: var(--booking-cta, #f97316) !important;
    border-width: 2px;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--booking-cta, #f97316) 40%, transparent) !important;
}

/* Trip: route-kaart (zelfde sfeer als bevestiging) — lichte primaire tint (admin) */
[data-nexataxi-booking-module] .booking-trip-route-card {
    background-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 11%, white) !important;
    border-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 28%, rgba(148, 163, 184, 0.55)) !important;
    color: #0f172a;
}
.dark [data-nexataxi-booking-module] .booking-trip-route-card,
html.dark [data-nexataxi-booking-module] .booking-trip-route-card,
[data-nexataxi-booking-module][data-booking-skin="dark"] .booking-trip-route-card {
    background-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 14%, rgb(30 41 59)) !important;
    border-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 38%, rgb(71 85 105)) !important;
    color: #f8fafc;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-trip-route-card {
    background-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 11%, white) !important;
    border-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 28%, rgba(148, 163, 184, 0.55)) !important;
    color: #0f172a;
}
/* Metronic .hidden overschrijft Tailwind sm:flex/md:flex — eigen responsive regels */
[data-nexataxi-booking-module] [data-booking-steps-nav].booking-steps-nav,
[data-nexataxi-booking-module] [data-booking-step-select-mobile].booking-steps-select-mobile {
    display: none;
}
@media (max-width: 767px) {
    [data-nexataxi-booking-module] [data-booking-step-select-mobile].booking-steps-select-mobile {
        display: block;
    }
}
@media (min-width: 768px) {
    [data-nexataxi-booking-module] [data-booking-steps-nav].booking-steps-nav {
        display: flex;
    }
}
[data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab,
[data-nexataxi-booking-module] #booking-steps-select {
    font-size: var(--booking-tab-font-size, 14px) !important;
}
[data-nexataxi-booking-module] #booking-steps-select option,
[data-nexataxi-booking-module] #booking-steps-select optgroup {
    font-size: inherit !important;
}
[data-nexataxi-booking-module] [data-booking-step-select-btn],
[data-nexataxi-booking-module] [data-booking-step-select-menu] .booking-step-select-menu-item {
    font-size: var(--booking-tab-font-size, 14px) !important;
}
[data-nexataxi-booking-module] [data-booking-step-select-menu] {
    background-color: rgb(15 23 42) !important;
}
.dark [data-nexataxi-booking-module] [data-booking-step-select-menu],
html.dark [data-nexataxi-booking-module] [data-booking-step-select-menu] {
    background-color: rgb(15 23 42) !important;
}
[data-nexataxi-booking-module] [data-booking-step-select-menu] .booking-step-select-menu-item[aria-selected="true"] {
    background: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 24%, transparent) !important;
}
[data-nexataxi-booking-module] [data-booking-steps-nav] .booking-step-tab.active {
    font-size: calc(var(--booking-tab-font-size, 14px) * 1.12) !important;
}
[data-nexataxi-booking-module] [data-summary-route-map-static],
[data-nexataxi-booking-module] [data-trip-route-map-static],
[data-nexataxi-booking-module] [data-summary-route-map-iframe],
[data-nexataxi-booking-module] [data-trip-route-map-iframe] {
    transform: scale(var(--booking-route-map-img-scale, 1));
    transform-origin: center center;
}
[data-nexataxi-booking-module] .booking-route-details-loading-text {
    color: #334155;
}
.dark [data-nexataxi-booking-module] .booking-route-details-loading-text {
    color: #e2e8f0;
}
@keyframes booking-route-details-spin {
    to { transform: rotate(360deg); }
}
[data-nexataxi-booking-module] .booking-route-details-spinner {
    display: inline-block;
    width: 1rem;
    height: 1rem;
    border: 2px solid color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 35%, #cbd5e1);
    border-top-color: var(--booking-primary, {{ e($bookingDefaultAccent) }});
    border-radius: 9999px;
    animation: booking-route-details-spin 0.65s linear infinite;
    flex-shrink: 0;
}
.dark [data-nexataxi-booking-module] .booking-route-details-spinner {
    border: 2px solid color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 40%, #64748b);
    border-top-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 85%, white);
}

/* Kaart-placeholder: spinner 2× groter dan route-details-spinner (1rem → 2rem) */
[data-nexataxi-booking-module] .booking-route-map-spinner {
    display: inline-block;
    width: 2rem;
    height: 2rem;
    border: 4px solid color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 35%, #cbd5e1);
    border-top-color: var(--booking-primary, {{ e($bookingDefaultAccent) }});
    border-radius: 9999px;
    animation: booking-route-details-spin 0.65s linear infinite;
    flex-shrink: 0;
}
.dark [data-nexataxi-booking-module] .booking-route-map-spinner {
    border: 4px solid color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 40%, #64748b);
    border-top-color: color-mix(in srgb, var(--booking-primary, {{ e($bookingDefaultAccent) }}) 85%, white);
}

/* Aanbiedingen: hover niet-geselecteerd = alleen border (light: donkergrijs, dark: wit) */
[data-nexataxi-booking-module] .booking-offer-card[aria-pressed="false"]:hover {
    border-color: #334155 !important;
    box-shadow: none;
}
.dark [data-nexataxi-booking-module] .booking-offer-card[aria-pressed="false"]:hover,
html.dark [data-nexataxi-booking-module] .booking-offer-card[aria-pressed="false"]:hover {
    border-color: #ffffff !important;
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.4);
}

/* Sticky website-header (h-16/h-20) dekt anders de titel bij #boek-rit. */
#boek-rit,
[data-nexataxi-booking-module] .booking-module-card {
    scroll-margin-top: 6.5rem;
}
[data-nexataxi-booking-module] .booking-step-panels-shell {
    overflow-anchor: none;
}
[data-nexataxi-booking-module] .booking-trip-layout {
    display: grid;
    grid-template-columns: 1fr;
    gap: 24px;
}

[data-nexataxi-booking-module] .booking-return-datetime-wrap.booking-return-readonly {
    opacity: 0.62;
    pointer-events: none;
}
[data-nexataxi-booking-module] .booking-return-datetime-wrap.booking-return-readonly .booking-datetime-input {
    cursor: default;
}
[data-nexataxi-booking-module] .booking-return-datetime-wrap.booking-return-readonly .booking-datetime-control {
    cursor: default;
}

[data-nexataxi-booking-module] [data-booking-success-modal] {
    animation: bookingFadeIn 180ms ease-out;
}
[data-nexataxi-booking-module] .booking-success-portal-login-btn:not(.hidden) {
    display: inline-flex;
}
/* Bevestig-modal: geen fade, blur en modal direct zichtbaar */
[data-nexataxi-booking-module] [data-booking-confirm-modal] {
    animation: none;
}

/* Bevestig-/success-modal: light mode = witte achtergrond */
[data-booking-confirm-modal] .confirm-modal-bg,
[data-booking-success-modal] .success-modal-bg {
    background-color: #ffffff;
}
[data-booking-confirm-modal] .confirm-modal-content,
[data-booking-success-modal] .success-modal-content {
    border-color: #e2e8f0;
}

/* Bevestig-/success-modal: dark mode = rgb(15 23 42) */
html.dark [data-booking-confirm-modal] .confirm-modal-bg,
.dark [data-booking-confirm-modal] .confirm-modal-bg,
html.dark [data-booking-success-modal] .success-modal-bg,
.dark [data-booking-success-modal] .success-modal-bg {
    background-color: rgb(15, 23, 42);
}
html.dark [data-booking-confirm-modal] .confirm-modal-content,
.dark [data-booking-confirm-modal] .confirm-modal-content,
html.dark [data-booking-success-modal] .success-modal-content,
.dark [data-booking-success-modal] .success-modal-content {
    border-color: rgba(148, 163, 184, 0.5);
}

[data-booking-success-modal] .success-modal-icon {
    background: color-mix(in srgb, var(--booking-cta, #f97316) 15%, transparent);
    color: var(--booking-cta, #f97316);
}

[data-nexataxi-booking-module] .booking-modal-cta {
    background: var(--booking-cta, #f97316) !important;
    border: none;
}
[data-nexataxi-booking-module] .booking-modal-cta:hover {
    background: var(--booking-cta-hover, #ea580c) !important;
}

.booking-confirm-spinner {
    display: inline-block;
    width: 2.25rem;
    height: 2.25rem;
    border: 3px solid color-mix(in srgb, var(--booking-cta, #f97316) 20%, transparent);
    border-top-color: var(--booking-cta, #f97316);
    border-radius: 50%;
    animation: booking-confirm-spin 0.7s linear infinite;
}
@keyframes booking-confirm-spin {
    to { transform: rotate(360deg); }
}
html.dark .booking-confirm-spinner,
.dark .booking-confirm-spinner {
    border-color: color-mix(in srgb, var(--booking-cta, #f97316) 25%, transparent);
    border-top-color: var(--booking-cta, #f97316);
}

html.booking-modal-open,
body.booking-modal-open {
    overflow: hidden !important;
}

@keyframes bookingFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

[data-nexataxi-booking-module] .booking-baggage-layout {
    display: grid;
    grid-template-columns: 1fr;
    gap: 24px;
}

[data-nexataxi-booking-module] .booking-baggage-card {
    min-height: 0;
    gap: 0.35rem;
    justify-content: flex-start;
}
[data-nexataxi-booking-module] .booking-baggage-card__copy {
    flex: 0 0 auto;
    padding-bottom: 0;
    margin-bottom: 0;
}
[data-nexataxi-booking-module] .booking-baggage-qty {
    margin-top: 0.35rem;
}

[data-nexataxi-booking-module] .booking-trip-left,
[data-nexataxi-booking-module] .booking-trip-right {
    min-width: 0;
}

[data-nexataxi-booking-module] .booking-trip-right {
    padding-left: 0;
    border-left: 0;
}

[data-nexataxi-booking-module] .booking-route-wrap {
    overflow: visible;
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    column-gap: 12px;
    align-items: stretch;
}

[data-nexataxi-booking-module] .booking-route-icons {
    width: 24px;
    position: relative;
}

[data-nexataxi-booking-module] .booking-route-icons-list {
    position: relative;
    width: 24px;
    min-height: 100%;
}

[data-nexataxi-booking-module] .booking-route-icon-row {
    width: 24px;
    height: 24px;
    position: absolute;
    left: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

[data-nexataxi-booking-module] .booking-route-icon-row--field > svg {
    width: 24px;
    height: 24px;
    max-width: 24px;
    max-height: 24px;
    flex-shrink: 0;
}

[data-nexataxi-booking-module] .booking-stopover-toggle {
    width: 20px;
    height: 20px;
    min-width: 20px;
    min-height: 20px;
    padding: 0;
}

[data-nexataxi-booking-module] .booking-stopover-toggle svg {
    width: 12px;
    height: 12px;
    max-width: 12px;
    max-height: 12px;
    flex-shrink: 0;
}

[data-nexataxi-booking-module] .booking-route-icon-row--field {
    height: 24px;
}

[data-nexataxi-booking-module] .booking-route-icon-row--middle {
    height: 24px;
}

[data-nexataxi-booking-module] .booking-route-icon-connector {
    position: absolute;
    left: 11px;
    width: 2px;
    height: 20px;
    border-radius: 999px;
    background: currentColor;
    opacity: 0.4;
    margin: 0;
}

[data-nexataxi-booking-module] .booking-route-fields {
    display: flex;
    flex-direction: column;
    gap: 20px;
    overflow: visible;
}

[data-nexataxi-booking-module] .booking-route-field-row {
    position: relative;
    min-height: 24px;
    display: flex;
    align-items: center;
    overflow: visible;
}

[data-nexataxi-booking-module] [data-route-icon-align-target]:focus-within,
[data-nexataxi-booking-module] .booking-route-field-row:focus-within {
    z-index: 30;
}

/* Foutregel onder het veld, niet naast (pickup/dropoff hebben input-wrapper + p) */
[data-nexataxi-booking-module] .booking-route-field-row[data-route-row="pickup"],
[data-nexataxi-booking-module] .booking-route-field-row[data-route-row="dropoff"] {
    flex-direction: column;
    align-items: stretch;
}

[data-nexataxi-booking-module] .booking-stopover-row {
    position: relative;
}

[data-nexataxi-booking-module] [data-stopovers-list] {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-height: 0;
}

[data-nexataxi-booking-module] [data-stopovers-list]:empty {
    display: none;
}

[data-nexataxi-booking-module] .booking-stopover-row.is-dragging {
    opacity: 0.62;
    z-index: 40;
}

[data-nexataxi-booking-module] .booking-stopover-drag {
    position: absolute;
    right: 2.15rem;
    top: 50%;
    transform: translateY(-50%);
    display: none;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    border: 0;
    border-radius: 0.375rem;
    color: inherit;
    background: transparent;
    cursor: grab;
    touch-action: none;
    z-index: 2;
    -webkit-user-drag: element;
    user-select: none;
}

[data-nexataxi-booking-module] .booking-stopover-row[data-stopover-sortable="1"] .booking-stopover-drag {
    display: inline-flex;
}

[data-nexataxi-booking-module] .booking-stopover-row.is-dragging .booking-stopover-drag {
    cursor: grabbing;
}

[data-nexataxi-booking-module] .booking-stopover-drag:hover,
[data-nexataxi-booking-module] .booking-stopover-drag:focus-visible {
    background: color-mix(in srgb, currentColor 12%, transparent);
}

[data-nexataxi-booking-module] .booking-route-fields input {
    width: 100%;
}

[data-nexataxi-booking-module] .booking-baggage-choice input[type="radio"] {
    width: 1em;
    height: 1em;
}

[data-nexataxi-booking-module] .booking-address-suggestions-panel,
.booking-address-suggestions-panel--fixed {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 6px);
    z-index: 10001;
}
.booking-address-suggestions-panel--fixed {
    right: auto;
}
.booking-address-suggestions-panel.hidden,
.booking-address-suggestions-panel--fixed.hidden {
    pointer-events: none !important;
    visibility: hidden;
}
.booking-address-suggestions-panel--fixed,
[data-nexataxi-booking-module] .booking-address-suggestions-panel {
    width: 100%;
    border: 1px solid rgba(148, 163, 184, 0.55);
    border-radius: 10px;
    background: #d1d5db;
    box-shadow: 0 14px 34px rgba(2, 6, 23, 0.25);
    max-height: 320px;
    overflow: auto;
}
.dark .booking-address-suggestions-panel--fixed {
    background: #1e293b;
    border-color: rgba(148, 163, 184, 0.35);
}
.dark .booking-address-suggestions-panel--fixed .booking-address-suggestion-item {
    color: #f1f5f9;
    border-bottom-color: rgba(148, 163, 184, 0.25);
}
.dark .booking-address-suggestions-panel--fixed .booking-address-suggestion-item:hover {
    background: rgba(148, 163, 184, 0.2);
    color: #fff;
}
.dark .booking-address-suggestions-panel--fixed .booking-address-suggestion-loading {
    color: #94a3b8;
}
.booking-address-suggestions-panel--fixed .booking-address-suggestion-item {
    width: 100%;
    display: block;
    text-align: left;
    border: 0;
    background: transparent;
    padding: 16px;
    font-size: 13px;
    line-height: 1.45;
    color: #0f172a;
    border-bottom: 1px solid rgba(148, 163, 184, 0.35);
}
.booking-address-suggestions-panel--fixed .booking-address-suggestion-item:hover {
    background: rgba(91, 33, 182, 0.08);
}
.booking-address-suggestions-panel--fixed .booking-address-suggestion-loading {
    pointer-events: none;
    color: #64748b;
}

[data-nexataxi-booking-module] .dark .booking-address-suggestions-panel,
.dark [data-nexataxi-booking-module] .booking-address-suggestions-panel {
    background: #1e293b;
    border-color: rgba(148, 163, 184, 0.35);
    box-shadow: 0 16px 36px rgba(2, 6, 23, 0.6);
}

[data-nexataxi-booking-module] .booking-address-suggestion-item {
    width: 100%;
    display: block;
    text-align: left;
    border: 0;
    background: transparent;
    padding: 16px 16px;
    font-size: 13px;
    line-height: 1.45;
    color: #0f172a;
    border-bottom: 1px solid rgba(148, 163, 184, 0.35);
}

[data-nexataxi-booking-module] .booking-address-suggestion-loading {
    pointer-events: none;
    color: var(--body, #64748b);
}

[data-nexataxi-booking-module] .booking-address-suggestion-item:hover {
    background: rgba(91, 33, 182, 0.08);
}

[data-nexataxi-booking-module] .dark .booking-address-suggestion-item,
.dark [data-nexataxi-booking-module] .booking-address-suggestion-item {
    color: #e2e8f0;
    border-bottom-color: rgba(148, 163, 184, 0.22);
}

[data-nexataxi-booking-module] .dark .booking-address-suggestion-item:hover,
.dark [data-nexataxi-booking-module] .booking-address-suggestion-item:hover {
    background: rgba(148, 163, 184, 0.16);
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short {
    width: 100% !important;
    color: #0f172a;
    border-color: rgba(148, 163, 184, 0.45) !important;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short--with-clear {
    padding-right: 3rem !important;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short--with-locate {
    padding-right: 5.25rem !important;
}

[data-nexataxi-booking-module] [data-route-icon-align-target] {
    position: relative;
    isolation: isolate;
}

[data-nexataxi-booking-module] .booking-route-clear-btn {
    position: absolute;
    right: 0.5rem;
    top: 50%;
    transform: translateY(-50%);
    z-index: 5;
    display: none;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
    margin: 0;
    padding: 0;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: #64748b;
    cursor: pointer;
    pointer-events: auto;
    -webkit-tap-highlight-color: transparent;
}

[data-nexataxi-booking-module] .booking-route-clear-btn svg {
    width: 1.15rem;
    height: 1.15rem;
    display: block;
}

[data-nexataxi-booking-module] .booking-route-clear-btn:hover,
[data-nexataxi-booking-module] .booking-route-clear-btn:focus-visible {
    color: #0f172a;
    background: rgba(148, 163, 184, 0.18);
    outline: none;
}

[data-nexataxi-booking-module] [data-route-icon-align-target].has-address-value .booking-route-clear-btn {
    display: inline-flex;
}

[data-nexataxi-booking-module] [data-route-icon-align-target]:has([data-pickup-locate-btn]) .booking-route-clear-btn {
    right: 2.75rem;
}

[data-nexataxi-booking-module] .dark .booking-route-clear-btn,
.dark [data-nexataxi-booking-module] .booking-route-clear-btn {
    color: #94a3b8;
}

[data-nexataxi-booking-module] .dark .booking-route-clear-btn:hover,
[data-nexataxi-booking-module] .dark .booking-route-clear-btn:focus-visible,
.dark [data-nexataxi-booking-module] .booking-route-clear-btn:hover,
.dark [data-nexataxi-booking-module] .booking-route-clear-btn:focus-visible {
    color: #e2e8f0;
    background: rgba(148, 163, 184, 0.16);
}

[data-nexataxi-booking-module] .booking-route-locate-btn {
    position: absolute;
    right: 0.5rem;
    top: 50%;
    transform: translateY(-50%);
    z-index: 5;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: var(--theme-primary, #2563eb);
    cursor: pointer;
    pointer-events: auto;
}

[data-nexataxi-booking-module] .booking-route-locate-btn:hover:not(:disabled) {
    background: rgb(37 99 235 / 0.08);
}

[data-nexataxi-booking-module] .booking-route-locate-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

[data-nexataxi-booking-module] .dark .booking-route-locate-btn,
.dark [data-nexataxi-booking-module] .booking-route-locate-btn {
    color: #93c5fd;
}

[data-nexataxi-booking-module] .dark .booking-route-locate-btn:hover:not(:disabled),
.dark [data-nexataxi-booking-module] .booking-route-locate-btn:hover:not(:disabled) {
    background: rgb(147 197 253 / 0.12);
}

[data-nexataxi-booking-module] input.border-default-medium,
[data-nexataxi-booking-module] textarea.border-default-medium,
[data-nexataxi-booking-module] select.border-default-medium {
    border-color: rgba(148, 163, 184, 0.45) !important;
}

[data-nexataxi-booking-module] .border-default-medium {
    border-color: rgba(148, 163, 184, 0.45) !important;
}

[data-nexataxi-booking-module] input.border-default-medium:focus,
[data-nexataxi-booking-module] textarea.border-default-medium:focus,
[data-nexataxi-booking-module] select.border-default-medium:focus {
    border-color: rgba(148, 163, 184, 0.45) !important;
}

[data-nexataxi-booking-module] input:focus,
[data-nexataxi-booking-module] textarea:focus,
[data-nexataxi-booking-module] select:focus,
[data-nexataxi-booking-module] input:focus-visible,
[data-nexataxi-booking-module] textarea:focus-visible,
[data-nexataxi-booking-module] select:focus-visible {
    border-color: rgba(148, 163, 184, 0.45) !important;
    box-shadow: none !important;
    outline: none !important;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected {
    border-color: rgba(148, 163, 184, 0.45) !important;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short::placeholder {
    color: #64748b;
}

[data-nexataxi-booking-module] .dark .booking-route-fields input.booking-route-input-short,
.dark [data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short {
    color: #e2e8f0;
}

[data-nexataxi-booking-module] .dark .booking-route-fields input.booking-route-input-short::placeholder,
.dark [data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short::placeholder {
    color: #94a3b8;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short:focus,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected:focus,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short:focus-visible,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected:focus-visible {
    border-color: rgba(148, 163, 184, 0.45) !important;
    box-shadow: none !important;
    outline: none !important;
}

[data-nexataxi-booking-module] .dark .booking-route-fields input.booking-route-input-short.is-selected,
.dark [data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected {
    color: #ffffff !important;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short:-webkit-autofill,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short:-webkit-autofill:hover,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short:-webkit-autofill:focus {
    -webkit-text-fill-color: inherit;
    -webkit-box-shadow: 0 0 0px 1000px rgba(148, 163, 184, 0.16) inset !important;
    box-shadow: 0 0 0px 1000px rgba(148, 163, 184, 0.16) inset !important;
    transition: background-color 9999s ease-in-out 0s;
}

[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected:-webkit-autofill,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected:-webkit-autofill:hover,
[data-nexataxi-booking-module] .booking-route-fields input.booking-route-input-short.is-selected:-webkit-autofill:focus {
    -webkit-text-fill-color: #ffffff !important;
}

@media (min-width: 1024px) {
    [data-nexataxi-booking-module] .booking-trip-layout {
        grid-template-columns: minmax(0, 1.2fr) minmax(0, 0.8fr);
        gap: 28px;
    }
    [data-nexataxi-booking-module] .booking-trip-right {
        border-left: 1px solid rgba(148, 163, 184, 0.35);
        padding-left: 24px;
    }
    [data-nexataxi-booking-module] .booking-route-wrap {
        grid-template-columns: auto minmax(0, 1fr);
        column-gap: 12px;
    }
}

[data-nexataxi-booking-module] [data-step-panel] .rounded-xl,
[data-nexataxi-booking-module] [data-step-panel] .rounded-lg {
    color: #0f172a;
}
.dark [data-nexataxi-booking-module] [data-step-panel] .rounded-xl,
.dark [data-nexataxi-booking-module] [data-step-panel] .rounded-lg,
html.dark [data-nexataxi-booking-module] [data-step-panel] .rounded-xl,
html.dark [data-nexataxi-booking-module] [data-step-panel] .rounded-lg,
[data-nexataxi-booking-module][data-booking-skin="dark"] [data-step-panel] .rounded-xl,
[data-nexataxi-booking-module][data-booking-skin="dark"] [data-step-panel] .rounded-lg {
    color: #f8fafc;
}
[data-nexataxi-booking-module][data-booking-skin="light"] [data-step-panel] .rounded-xl,
[data-nexataxi-booking-module][data-booking-skin="light"] [data-step-panel] .rounded-lg {
    color: #0f172a;
}

[data-nexataxi-booking-module] .booking-datetime-wrap {
    position: relative;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    container-type: inline-size;
    container-name: booking-dt;
}
/* Boven hero/carousel (slides vaak z-20): boekingsmodule + datetime-popover erbovenop. */
section#boek-rit[data-nexataxi-booking-module],
[data-nexataxi-booking-module] {
    position: relative;
    z-index: 40;
}
[data-nexataxi-booking-module].is-dt-picker-open {
    z-index: 80;
}
[data-nexataxi-booking-module].is-dt-picker-open .booking-module-card,
[data-nexataxi-booking-module].is-dt-picker-open .booking-module-body,
[data-nexataxi-booking-module].is-dt-picker-open .booking-module-body-main,
[data-nexataxi-booking-module].is-dt-picker-open .booking-step-panels-shell,
[data-nexataxi-booking-module].is-dt-picker-open .booking-trip-layout,
[data-nexataxi-booking-module].is-dt-picker-open .booking-datetime-wrap {
    overflow: visible !important;
}
[data-nexataxi-booking-module] .booking-datetime-control {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    width: 100%;
    min-width: 0;
    min-height: 3rem;
    padding: 0.45rem 0.7rem 0.45rem 0.45rem;
    border: 1px solid var(--booking-skin-line, rgba(148, 163, 184, 0.35));
    border-radius: 0.85rem;
    box-sizing: border-box;
    overflow: hidden;
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.035), transparent 68%),
        var(--booking-skin-input, #1e293b);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);
    transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
    pointer-events: none;
}
[data-nexataxi-booking-module] .booking-datetime-icon-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.15rem;
    height: 2.15rem;
    flex-shrink: 0;
    border-radius: 0.65rem;
    color: var(--booking-cta, #f97316);
    background: color-mix(in srgb, var(--booking-cta, #f97316) 16%, transparent);
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--booking-cta, #f97316) 22%, transparent);
}
[data-nexataxi-booking-module] .booking-datetime-icon {
    width: 1.1rem;
    height: 1.1rem;
}
[data-nexataxi-booking-module] .booking-datetime-copy {
    min-width: 0;
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    justify-content: center;
    overflow: hidden;
}
[data-nexataxi-booking-module] .booking-datetime-placeholder {
    color: var(--booking-skin-muted, #94a3b8);
    font-size: 0.875rem;
    line-height: 1.25;
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
[data-nexataxi-booking-module] .booking-datetime-filled {
    display: none;
    align-items: baseline;
    gap: 0.45rem;
    min-width: 0;
    max-width: 100%;
    color: var(--booking-skin-text, #f8fafc);
}
[data-nexataxi-booking-module] .booking-datetime-wrap.is-filled .booking-datetime-placeholder {
    display: none;
}
[data-nexataxi-booking-module] .booking-datetime-wrap.is-filled .booking-datetime-filled {
    display: flex;
    flex-wrap: nowrap;
}
[data-nexataxi-booking-module] .booking-datetime-date {
    font-size: 0.92rem;
    font-weight: 650;
    letter-spacing: -0.01em;
    white-space: nowrap;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}
[data-nexataxi-booking-module] .booking-datetime-sep {
    width: 0.28rem;
    height: 0.28rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--booking-cta, #f97316) 72%, transparent);
    flex-shrink: 0;
    align-self: center;
}
[data-nexataxi-booking-module] .booking-datetime-time {
    font-size: 0.92rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.01em;
    color: color-mix(in srgb, var(--booking-cta, #f97316) 88%, #fff);
    white-space: nowrap;
    flex-shrink: 0;
}
@container booking-dt (max-width: 17.5rem) {
    [data-nexataxi-booking-module] .booking-datetime-control {
        gap: 0.5rem;
        padding-right: 0.55rem;
    }
    [data-nexataxi-booking-module] .booking-datetime-icon-wrap {
        width: 1.9rem;
        height: 1.9rem;
    }
    [data-nexataxi-booking-module] .booking-datetime-meta {
        display: none;
    }
    [data-nexataxi-booking-module] .booking-datetime-filled {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.08rem;
    }
    [data-nexataxi-booking-module] .booking-datetime-sep {
        display: none;
    }
    [data-nexataxi-booking-module] .booking-datetime-date {
        font-size: 0.8rem;
        line-height: 1.15;
        overflow: visible;
        text-overflow: unset;
    }
    [data-nexataxi-booking-module] .booking-datetime-time {
        font-size: 0.88rem;
        line-height: 1.15;
    }
}
[data-nexataxi-booking-module] .booking-datetime-meta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    color: var(--booking-skin-muted, #94a3b8);
    background: color-mix(in srgb, var(--booking-skin-muted, #94a3b8) 12%, transparent);
}
[data-nexataxi-booking-module] .booking-datetime-chevron {
    width: 0.95rem;
    height: 0.95rem;
    transition: transform 0.18s ease;
}
[data-nexataxi-booking-module] .booking-datetime-wrap:hover .booking-datetime-control {
    border-color: color-mix(in srgb, var(--booking-cta, #f97316) 42%, var(--booking-skin-line, rgba(148, 163, 184, 0.45)));
}
[data-nexataxi-booking-module] .booking-datetime-wrap:focus-within .booking-datetime-control {
    border-color: color-mix(in srgb, var(--booking-cta, #f97316) 75%, transparent);
    box-shadow:
        0 0 0 3px color-mix(in srgb, var(--booking-cta, #f97316) 22%, transparent),
        inset 0 1px 0 rgba(255, 255, 255, 0.05);
}
[data-nexataxi-booking-module] .booking-datetime-wrap:focus-within .booking-datetime-chevron {
    transform: translateY(1px);
}
[data-nexataxi-booking-module] .booking-datetime-input {
    position: absolute;
    inset: 0;
    z-index: 2;
    width: 100%;
    height: 100%;
    margin: 0;
    padding: 0;
    border: 0 !important;
    border-radius: 0.85rem;
    opacity: 0.011;
    background: transparent !important;
    color: transparent !important;
    -webkit-text-fill-color: transparent !important;
    caret-color: transparent;
    box-shadow: none !important;
    cursor: pointer;
    color-scheme: dark;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-datetime-input {
    color-scheme: light;
}
[data-nexataxi-booking-module] .booking-datetime-input:disabled {
    cursor: not-allowed;
}
[data-nexataxi-booking-module] .booking-datetime-input:focus {
    outline: none !important;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-calendar-picker-indicator {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    cursor: pointer;
}
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-clear-button,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-inner-spin-button {
    display: none;
}
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-fields-wrapper,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-text,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-month-field,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-day-field,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-year-field,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-hour-field,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-minute-field,
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit-ampm-field {
    color: transparent !important;
    -webkit-text-fill-color: transparent !important;
}
[data-nexataxi-booking-module] .booking-datetime-input::-webkit-datetime-edit {
    display: none;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-datetime-control {
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.95), rgba(248, 250, 252, 0.98)),
        #f8fafc;
    border-color: rgba(148, 163, 184, 0.42);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.85);
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-datetime-placeholder {
    color: #94a3b8;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-datetime-filled {
    color: #0f172a;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-datetime-meta {
    color: #64748b;
    background: rgba(100, 116, 139, 0.1);
}
[data-nexataxi-booking-module] .booking-datetime-wrap.is-picker-open .booking-datetime-chevron {
    transform: rotate(180deg);
}
[data-nexataxi-booking-module] .booking-datetime-wrap.is-picker-open .booking-datetime-control {
    border-color: color-mix(in srgb, var(--booking-cta, #f97316) 75%, transparent);
    box-shadow:
        0 0 0 3px color-mix(in srgb, var(--booking-cta, #f97316) 22%, transparent),
        inset 0 1px 0 rgba(255, 255, 255, 0.05);
}
/* Portaled + Popover API (top layer): boven carousel/hero, UA-margin/positie resetten.
   Geen `inset: auto !important` — dat blokkeert inline top/left/bottom. */
[data-nexataxi-booking-module] .booking-dt-popover,
.booking-dt-popover[data-booking-dt-portaled],
.booking-dt-popover[popover] {
    position: fixed !important;
    z-index: 2147483000 !important;
    margin: 0 !important;
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
    width: max(100%, 23rem);
    min-width: 23rem;
    max-width: min(28rem, calc(100vw - 1.5rem));
    padding: 0.85rem;
    border-style: solid;
    border-width: 1px;
    border-radius: 1.05rem;
    border-color: color-mix(in srgb, var(--booking-skin-line, rgba(148, 163, 184, 0.35)) 90%, transparent);
    background-color: var(--booking-skin-card, #0f172a);
    background-image: linear-gradient(165deg, color-mix(in srgb, var(--booking-cta, #f97316) 10%, transparent), transparent 42%);
    color: var(--booking-skin-text, #f8fafc);
    box-shadow:
        0 18px 40px rgba(2, 6, 23, 0.38),
        0 2px 8px rgba(2, 6, 23, 0.18),
        inset 0 1px 0 rgba(255, 255, 255, 0.06);
    /* Geen backdrop-filter: compositor-stacking boven hero/carousel. */
    animation: booking-dt-pop-in 0.16s ease-out;
}
.booking-dt-popover[popover]:popover-open {
    display: block !important;
}
[data-nexataxi-booking-module] .booking-dt-popover[hidden],
.booking-dt-popover[data-booking-dt-portaled][hidden],
.booking-dt-popover[popover]:not(:popover-open) {
    display: none !important;
}
[data-nexataxi-booking-module] .booking-dt-popover.is-above,
.booking-dt-popover[data-booking-dt-portaled].is-above {
    animation-name: booking-dt-pop-in-above;
}
@keyframes booking-dt-pop-in {
    from { opacity: 0; transform: translateY(-6px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
@keyframes booking-dt-pop-in-above {
    from { opacity: 0; transform: translateY(6px) scale(0.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-dt-popover,
.booking-dt-popover[data-booking-dt-portaled][data-booking-skin="light"],
.booking-dt-popover[popover][data-booking-skin="light"] {
    background-color: #ffffff;
    background-image: linear-gradient(165deg, color-mix(in srgb, var(--booking-cta, #f97316) 8%, #fff), #fff 46%);
    color: #0f172a;
    border-color: rgba(148, 163, 184, 0.35);
    box-shadow:
        0 18px 40px rgba(15, 23, 42, 0.14),
        0 2px 8px rgba(15, 23, 42, 0.06);
}
[data-nexataxi-booking-module] .booking-dt-popover__header, .booking-dt-popover .booking-dt-popover__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.7rem;
}
[data-nexataxi-booking-module] .booking-dt-popover__month, .booking-dt-popover .booking-dt-popover__month {
    flex: 1 1 auto;
    min-width: 0;
    text-align: center;
    font-size: 0.95rem;
    font-weight: 700;
    letter-spacing: -0.01em;
    text-transform: capitalize;
}
[data-nexataxi-booking-module] .booking-dt-nav, .booking-dt-popover .booking-dt-nav {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 0.7rem;
    border: 1px solid color-mix(in srgb, var(--booking-skin-line, rgba(148, 163, 184, 0.35)) 85%, transparent);
    background: color-mix(in srgb, var(--booking-skin-input, #1e293b) 88%, transparent);
    color: inherit;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-dt-nav, .booking-dt-popover[data-booking-skin="light"] .booking-dt-nav {
    background: #f8fafc;
    border-color: rgba(148, 163, 184, 0.4);
    color: #334155;
}
[data-nexataxi-booking-module] .booking-dt-nav:hover,
.booking-dt-popover .booking-dt-nav:hover {
    border-color: color-mix(in srgb, var(--booking-cta, #f97316) 55%, transparent);
    color: var(--booking-cta, #f97316);
}
[data-nexataxi-booking-module] .booking-dt-nav:disabled,
.booking-dt-popover .booking-dt-nav:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
[data-nexataxi-booking-module] .booking-dt-popover__body, .booking-dt-popover .booking-dt-popover__body {
    display: grid;
    grid-template-columns: minmax(15.75rem, 1fr) minmax(6.25rem, auto);
    gap: 0.85rem;
    align-items: stretch;
}
[data-nexataxi-booking-module] .booking-dt-cal, .booking-dt-popover .booking-dt-cal {
    min-width: 15.75rem;
}
[data-nexataxi-booking-module] .booking-dt-weekdays, .booking-dt-popover .booking-dt-weekdays,
[data-nexataxi-booking-module] .booking-dt-days, .booking-dt-popover .booking-dt-days {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.2rem;
}
[data-nexataxi-booking-module] .booking-dt-weekdays, .booking-dt-popover .booking-dt-weekdays {
    margin-bottom: 0.35rem;
}
[data-nexataxi-booking-module] .booking-dt-weekday, .booking-dt-popover .booking-dt-weekday {
    text-align: center;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--booking-skin-muted, #94a3b8);
    padding: 0.15rem 0;
}
[data-nexataxi-booking-module] .booking-dt-day, .booking-dt-popover .booking-dt-day {
    appearance: none;
    border: 0;
    background: transparent;
    color: inherit;
    aspect-ratio: 1;
    border-radius: 0.72rem;
    font-size: 0.95rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    cursor: pointer;
    transition: background-color 0.14s ease, color 0.14s ease, box-shadow 0.14s ease;
}
[data-nexataxi-booking-module] .booking-dt-day:hover:not(:disabled):not(.is-selected),
.booking-dt-popover .booking-dt-day:hover:not(:disabled):not(.is-selected) {
    background: color-mix(in srgb, var(--booking-cta, #f97316) 14%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-day.is-outside,
.booking-dt-popover .booking-dt-day.is-outside {
    color: var(--booking-skin-muted, #64748b);
    opacity: 0.45;
}
[data-nexataxi-booking-module] .booking-dt-day.is-today:not(.is-selected),
.booking-dt-popover .booking-dt-day.is-today:not(.is-selected) {
    box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--booking-cta, #f97316) 55%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-day.is-selected,
.booking-dt-popover .booking-dt-day.is-selected {
    background: var(--booking-cta, #f97316);
    color: #fff;
    box-shadow: 0 6px 14px color-mix(in srgb, var(--booking-cta, #f97316) 35%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-day:disabled,
.booking-dt-popover .booking-dt-day:disabled {
    opacity: 0.28;
    cursor: not-allowed;
}
[data-nexataxi-booking-module] .booking-dt-time, .booking-dt-popover .booking-dt-time {
    display: grid;
    grid-template-columns: minmax(2.75rem, 1fr) minmax(2.75rem, 1fr);
    gap: 0.4rem;
    min-width: 6.25rem;
    min-height: 11.5rem;
    padding: 0.15rem 0 0.15rem 0.15rem;
    border: 0;
    background: transparent;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-dt-time, .booking-dt-popover[data-booking-skin="light"] .booking-dt-time {
    background: transparent;
}
[data-nexataxi-booking-module] .booking-dt-time-col, .booking-dt-popover .booking-dt-time-col {
    display: flex;
    flex-direction: column;
    min-width: 2.75rem;
    min-height: 0;
    max-height: 12.5rem;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: transparent;
    gap: 0.2rem;
    padding: 0 0.1rem 0.15rem;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--booking-skin-muted, #94a3b8) 55%, transparent) transparent;
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-dt-time-col, .booking-dt-popover[data-booking-skin="light"] .booking-dt-time-col {
    scrollbar-color: rgba(100, 116, 139, 0.45) transparent;
}
[data-nexataxi-booking-module] .booking-dt-time-col::-webkit-scrollbar,
.booking-dt-popover .booking-dt-time-col::-webkit-scrollbar {
    width: 0.35rem;
}
[data-nexataxi-booking-module] .booking-dt-time-col::-webkit-scrollbar-track,
.booking-dt-popover .booking-dt-time-col::-webkit-scrollbar-track {
    background: transparent;
}
[data-nexataxi-booking-module] .booking-dt-time-col::-webkit-scrollbar-thumb,
.booking-dt-popover .booking-dt-time-col::-webkit-scrollbar-thumb {
    border-radius: 999px;
    background: color-mix(in srgb, var(--booking-skin-muted, #94a3b8) 55%, transparent);
}
[data-nexataxi-booking-module][data-booking-skin="light"] .booking-dt-time-col::-webkit-scrollbar-thumb,
.booking-dt-popover[data-booking-skin="light"] .booking-dt-time-col::-webkit-scrollbar-thumb {
    background: rgba(100, 116, 139, 0.45);
}
[data-nexataxi-booking-module] .booking-dt-time-label, .booking-dt-popover .booking-dt-time-label {
    position: sticky;
    top: 0;
    z-index: 2;
    flex: 0 0 auto;
    text-align: center;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--booking-skin-muted, #94a3b8);
    padding: 0.15rem 0 0.4rem;
    margin: 0;
    /* Zelfde tint als popover: cijfers scrollen er niet doorheen. */
    background: var(--booking-skin-card, #0f172a);
    box-shadow: 0 6px 8px -4px var(--booking-skin-card, #0f172a);
}
.booking-dt-popover[data-booking-skin="light"] .booking-dt-time-label {
    background: #ffffff;
    box-shadow: 0 6px 8px -4px #ffffff;
}
[data-nexataxi-booking-module] .booking-dt-time-btn, .booking-dt-popover .booking-dt-time-btn {
    appearance: none;
    border: 0;
    background: transparent;
    color: inherit;
    border-radius: 0.55rem;
    min-height: 1.85rem;
    width: 100%;
    padding: 0 0.15rem;
    font-size: 0.84rem;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
    line-height: 1;
    cursor: pointer;
    transition: background-color 0.12s ease, color 0.12s ease;
}
[data-nexataxi-booking-module] .booking-dt-time-btn:hover:not(:disabled):not(.is-selected),
.booking-dt-popover .booking-dt-time-btn:hover:not(:disabled):not(.is-selected) {
    background: color-mix(in srgb, var(--booking-cta, #f97316) 14%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-time-btn.is-selected,
.booking-dt-popover .booking-dt-time-btn.is-selected {
    background: var(--booking-cta, #f97316);
    color: #fff;
}
[data-nexataxi-booking-module] .booking-dt-time-btn:disabled,
.booking-dt-popover .booking-dt-time-btn:disabled {
    opacity: 0.3;
    cursor: not-allowed;
}
[data-nexataxi-booking-module] .booking-dt-popover__footer, .booking-dt-popover .booking-dt-popover__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-top: 0.75rem;
    padding-top: 0.65rem;
    border-top: 1px solid color-mix(in srgb, var(--booking-skin-line, rgba(148, 163, 184, 0.35)) 75%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-footer-btn, .booking-dt-popover .booking-dt-footer-btn {
    appearance: none;
    border: 0;
    background: transparent;
    color: var(--booking-cta, #f97316);
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    padding: 0.35rem 0.55rem;
    border-radius: 0.55rem;
    transition: background-color 0.14s ease;
}
[data-nexataxi-booking-module] .booking-dt-footer-btn:hover,
.booking-dt-popover .booking-dt-footer-btn:hover {
    background: color-mix(in srgb, var(--booking-cta, #f97316) 12%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-footer-btn--done,
.booking-dt-popover .booking-dt-footer-btn--done {
    background: var(--booking-cta, #f97316);
    color: #fff;
    padding: 0.45rem 0.85rem;
    box-shadow: 0 6px 14px color-mix(in srgb, var(--booking-cta, #f97316) 28%, transparent);
}
[data-nexataxi-booking-module] .booking-dt-footer-btn--done:hover,
.booking-dt-popover .booking-dt-footer-btn--done:hover {
    background: var(--booking-cta-hover, #ea580c);
}
[data-nexataxi-booking-module] .booking-dt-footer-actions, .booking-dt-popover .booking-dt-footer-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.15rem;
}
@media (max-width: 639px) {
    .booking-dt-popover[data-booking-dt-portaled],
    .booking-dt-popover[popover] {
        padding: 0.55rem;
        border-radius: 0.9rem;
        min-width: 0;
        max-width: calc(100vw - 1rem);
    }
    .booking-dt-popover .booking-dt-popover__header {
        margin-bottom: 0.4rem;
        gap: 0.35rem;
    }
    .booking-dt-popover .booking-dt-popover__month {
        font-size: 0.84rem;
    }
    .booking-dt-popover .booking-dt-nav {
        width: 1.7rem;
        height: 1.7rem;
        border-radius: 0.55rem;
    }
    .booking-dt-popover .booking-dt-nav svg {
        width: 14px;
        height: 14px;
    }
    .booking-dt-popover .booking-dt-popover__body {
        grid-template-columns: minmax(0, 1fr) minmax(6.5rem, 7rem);
        gap: 0.55rem;
        align-items: start;
    }
    .booking-dt-popover .booking-dt-cal {
        min-width: 0;
    }
    .booking-dt-popover .booking-dt-weekdays,
    .booking-dt-popover .booking-dt-days {
        gap: 0.1rem;
    }
    .booking-dt-popover .booking-dt-weekdays {
        margin-bottom: 0.15rem;
    }
    .booking-dt-popover .booking-dt-weekday {
        font-size: 0.62rem;
        padding: 0.05rem 0;
        letter-spacing: 0.02em;
    }
    .booking-dt-popover .booking-dt-day {
        font-size: 0.8rem;
        border-radius: 0.5rem;
    }
    .booking-dt-popover .booking-dt-day.is-selected {
        box-shadow: 0 3px 8px color-mix(in srgb, var(--booking-cta, #f97316) 30%, transparent);
    }
    .booking-dt-popover .booking-dt-time {
        min-height: 0;
        min-width: 6.5rem;
        width: 100%;
        padding: 0 0 0 0.2rem;
        gap: 0.35rem;
        grid-template-columns: minmax(3rem, 1fr) minmax(3rem, 1fr);
        border-left: 1px solid color-mix(in srgb, var(--booking-skin-line, rgba(148, 163, 184, 0.35)) 70%, transparent);
    }
    .booking-dt-popover .booking-dt-time-col {
        min-width: 3rem;
        max-height: 9.5rem;
        gap: 0.15rem;
        padding: 0 0.15rem 0.2rem;
    }
    .booking-dt-popover .booking-dt-time-label {
        font-size: 0.58rem;
        letter-spacing: 0.05em;
        padding: 0.1rem 0 0.45rem;
    }
    .booking-dt-popover .booking-dt-time-btn {
        min-height: 1.7rem;
        font-size: 0.8rem;
        border-radius: 0.45rem;
        padding: 0 0.2rem;
    }
    .booking-dt-popover .booking-dt-popover__footer {
        margin-top: 0.45rem;
        padding-top: 0.4rem;
        gap: 0.35rem;
    }
    .booking-dt-popover .booking-dt-footer-btn {
        font-size: 0.75rem;
        padding: 0.25rem 0.4rem;
    }
    .booking-dt-popover .booking-dt-footer-btn--done {
        padding: 0.35rem 0.7rem;
        box-shadow: 0 3px 8px color-mix(in srgb, var(--booking-cta, #f97316) 24%, transparent);
    }
}
@media (max-width: 360px) {
    .booking-dt-popover .booking-dt-popover__body {
        grid-template-columns: 1fr;
    }
    .booking-dt-popover .booking-dt-time-col {
        max-height: 6.5rem;
    }
}
[data-nexataxi-booking-module] .booking-datetime-wrap:has(.booking-datetime-input--past-invalid) .booking-datetime-control {
    border-color: rgb(239 68 68) !important;
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.22);
}
.dark [data-nexataxi-booking-module] .booking-datetime-wrap:has(.booking-datetime-input--past-invalid) .booking-datetime-control {
    border-color: rgb(248 113 113) !important;
    box-shadow: 0 0 0 3px rgba(248, 113, 113, 0.28);
}
[data-nexataxi-booking-module] .booking-datetime-input.booking-datetime-input--past-invalid,
[data-nexataxi-booking-module] .booking-datetime-input.booking-datetime-input--past-invalid:focus {
    border-color: transparent !important;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] input.booking-field-input--error:not(.booking-datetime-input--past-invalid) {
    border-color: rgb(239 68 68) !important;
    border-width: 1px !important;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] .booking-datetime-wrap:has(input.booking-field-input--error:not(.booking-datetime-input--past-invalid)) .booking-datetime-control {
    border-color: rgb(239 68 68) !important;
    box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.18);
}
[data-nexataxi-booking-module] input.booking-field-input--error:not(.booking-datetime-input--past-invalid):focus {
    border-color: rgb(239 68 68) !important;
    box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.22) !important;
}
.dark [data-nexataxi-booking-module] input.booking-field-input--error:not(.booking-datetime-input--past-invalid) {
    border-color: rgb(248 113 113) !important;
    border-width: 1px !important;
    box-shadow: none !important;
}
.dark [data-nexataxi-booking-module] .booking-datetime-wrap:has(input.booking-field-input--error:not(.booking-datetime-input--past-invalid)) .booking-datetime-control {
    border-color: rgb(248 113 113) !important;
}
.dark [data-nexataxi-booking-module] input.booking-field-input--error:not(.booking-datetime-input--past-invalid):focus {
    border-color: rgb(248 113 113) !important;
    box-shadow: 0 0 0 2px rgba(248, 113, 113, 0.25) !important;
}

/* Geen standaard checkbox-styling op admin-achtige schakelaars (.kt-switch) */
[data-nexataxi-booking-module] input[type="checkbox"]:not(.kt-switch) {
    accent-color: #6366f1;
    border-color: rgba(148, 163, 184, 0.55) !important;
    background-color: rgba(148, 163, 184, 0.14);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.14);
    transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease, transform 120ms ease;
}

[data-nexataxi-booking-module] input[type="checkbox"]:not(.kt-switch):hover {
    border-color: rgba(99, 102, 241, 0.58) !important;
}

[data-nexataxi-booking-module] input[type="checkbox"]:not(.kt-switch):focus-visible {
    outline: none;
    border-color: rgba(99, 102, 241, 0.65) !important;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
}

[data-nexataxi-booking-module] input[type="checkbox"]:not(.kt-switch):checked {
    border-color: rgba(99, 102, 241, 0.72) !important;
    background-color: rgba(99, 102, 241, 0.22);
}

/* ——— Nexa booking skin (dark default + light) + orange CTAs + vehicle summary ——— */
[data-nexataxi-booking-module] {
    --booking-cta: #f97316;
    --booking-cta-hover: #ea580c;
    --booking-skin-bg: #0b1220;
    --booking-skin-card: #121a2b;
    --booking-skin-soft: #162033;
    --booking-skin-input: #1e293b;
    --booking-skin-text: #f3f6fb;
    --booking-skin-muted: #9aa8bd;
    --booking-skin-line: rgba(148, 163, 184, 0.22);
    --booking-summary-bg: rgba(15, 23, 42, 0.92);
}
[data-nexataxi-booking-module][data-booking-skin="light"] {
    --booking-skin-bg: #f8fafc;
    --booking-skin-card: #ffffff;
    --booking-skin-soft: #f1f5f9;
    --booking-skin-input: #ffffff;
    --booking-skin-text: #0f172a;
    --booking-skin-muted: #64748b;
    --booking-skin-line: rgba(100, 116, 139, 0.28);
    --booking-summary-bg: rgba(255, 255, 255, 0.96);
}
[data-nexataxi-booking-module] .booking-module-card {
    background: var(--booking-skin-card) !important;
    color: var(--booking-skin-text) !important;
    border-color: var(--booking-skin-line) !important;
}
[data-nexataxi-booking-module] .booking-module-header,
[data-nexataxi-booking-module] .booking-module-card > .border-b.bg-neutral-primary,
[data-nexataxi-booking-module] .booking-module-tabs,
[data-nexataxi-booking-module] .p-6.bg-neutral-secondary-soft,
[data-nexataxi-booking-module] .booking-module-body,
[data-nexataxi-booking-module] .booking-module-v2-card-footer {
    background: var(--booking-skin-soft) !important;
    color: var(--booking-skin-text);
    border-color: var(--booking-skin-line) !important;
}
[data-nexataxi-booking-module] .booking-module-title {
    color: var(--booking-title-color, var(--booking-cta, #f97316)) !important;
}
[data-nexataxi-booking-module] .text-body,
[data-nexataxi-booking-module] .text-heading {
    color: inherit;
}
[data-nexataxi-booking-module][data-booking-skin="dark"] .text-body {
    color: var(--booking-skin-muted) !important;
}
[data-nexataxi-booking-module][data-booking-skin="dark"] .text-heading {
    color: var(--booking-skin-text) !important;
}
[data-nexataxi-booking-module] .booking-route-input-short,
[data-nexataxi-booking-module] input[data-field]:not(.kt-switch):not(.booking-datetime-input),
[data-nexataxi-booking-module] textarea[data-field],
[data-nexataxi-booking-module] select,
[data-nexataxi-booking-module] .booking-step-select-btn,
[data-nexataxi-booking-module] .bg-neutral-secondary-medium:not(.kt-switch) {
    background: var(--booking-skin-input) !important;
    color: var(--booking-skin-text) !important;
    border-color: var(--booking-skin-line) !important;
}
[data-nexataxi-booking-module] .kt-switch,
[data-nexataxi-booking-module] input.kt-switch[data-field] {
    background-color: rgba(148, 163, 184, 0.45) !important;
    border: none !important;
    color: transparent !important;
}
[data-nexataxi-booking-module] .kt-switch:checked,
[data-nexataxi-booking-module] .kt-switch[aria-checked="true"],
[data-nexataxi-booking-module] input.kt-switch[data-field]:checked,
[data-nexataxi-booking-module] input.kt-switch[data-field][aria-checked="true"] {
    background-color: #22c55e !important;
}
[data-nexataxi-booking-module] .kt-switch::before {
    background-color: #ffffff !important;
}
[data-nexataxi-booking-module] .booking-nav-btn--primary,
[data-nexataxi-booking-module] [data-booking-next].booking-next-default,
[data-nexataxi-booking-module] [data-booking-new].booking-new-default {
    background: var(--booking-cta) !important;
    border-color: var(--booking-cta) !important;
    color: #fff !important;
    cursor: pointer;
}
[data-nexataxi-booking-module] [data-booking-new].booking-new-default,
[data-nexataxi-booking-module] [data-booking-new].booking-new-visible {
    cursor: pointer;
}
[data-nexataxi-booking-module] .booking-nav-btn--primary:hover,
[data-nexataxi-booking-module] [data-booking-next].booking-next-default:hover,
[data-nexataxi-booking-module] [data-booking-new].booking-new-default:hover {
    background: var(--booking-cta-hover) !important;
    border-color: var(--booking-cta-hover) !important;
    color: #fff !important;
}
[data-nexataxi-booking-module] .booking-nav-btn--ghost,
[data-nexataxi-booking-module] [data-booking-prev] {
    background: transparent !important;
    border-color: color-mix(in srgb, var(--booking-cta) 45%, transparent) !important;
    color: var(--booking-cta) !important;
}
[data-nexataxi-booking-module] [data-booking-next].booking-next--final,
[data-nexataxi-booking-module] [data-booking-next].booking-nav-btn--primary.booking-next--final {
    background: var(--booking-cta) !important;
    border-color: var(--booking-cta) !important;
    color: #ffffff !important;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    font-weight: 700;
    border-radius: 0.55rem;
    box-shadow: none !important;
}
[data-nexataxi-booking-module] [data-booking-next].booking-next--final:hover {
    background: var(--booking-cta-hover) !important;
    border-color: var(--booking-cta-hover) !important;
    color: #ffffff !important;
    transform: none !important;
    box-shadow: none !important;
}
/* Na versturen: groene bevestigingsknop */
[data-nexataxi-booking-module] [data-booking-next].booking-nav--submitted,
[data-nexataxi-booking-module] [data-booking-next].booking-nav-btn--primary.booking-nav--submitted,
[data-nexataxi-booking-module] [data-booking-next].booking-next--final.booking-nav--submitted {
    background: #22c55e !important;
    border-color: #16a34a !important;
    color: #ffffff !important;
}
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-next].booking-nav--submitted,
[data-nexataxi-booking-module][data-booking-skin="light"] [data-booking-next].booking-nav-btn--primary.booking-nav--submitted {
    background: #22c55e !important;
    border-color: #16a34a !important;
    color: #ffffff !important;
}
[data-nexataxi-booking-module] .booking-offer-card[aria-pressed="true"],
[data-nexataxi-booking-module] .booking-offer-card[aria-pressed="true"]:hover {
    border-color: var(--booking-cta, #f97316) !important;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--booking-cta, #f97316) 40%, transparent) !important;
}

.booking-vehicle-summary {
    display: flex;
    align-items: flex-start;
    gap: 0.9rem;
    padding: 1rem 1.1rem;
    border-radius: 1rem;
    background: var(--booking-summary-bg);
    border: 1px solid var(--booking-skin-line);
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.32);
    color: var(--booking-skin-text);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}
.booking-vehicle-summary[hidden],
.booking-vehicle-summary.hidden {
    display: none !important;
}
.booking-vehicle-summary__media {
    position: relative;
    width: clamp(5.5rem, 28%, 7.5rem);
    aspect-ratio: 16 / 10;
    height: auto;
    min-height: 3.75rem;
    border-radius: 0.65rem;
    overflow: hidden;
    flex-shrink: 0;
    background: var(--booking-skin-input);
    align-self: center;
}
.booking-vehicle-summary__media[hidden],
.booking-vehicle-summary__media.hidden {
    display: none !important;
}
.booking-vehicle-summary__media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
@media (max-width: 1023px) {
    .booking-vehicle-summary__media {
        width: clamp(4.75rem, 26%, 6.5rem);
        min-height: 3.25rem;
    }
}
.booking-vehicle-summary__body {
    min-width: 0;
    flex: 1;
}
.booking-vehicle-summary__title-wrap {
    margin-bottom: 0.4rem;
}
.booking-vehicle-summary__title {
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.25;
}
.booking-vehicle-summary__note {
    margin-top: 0.2rem;
    font-size: 0.72rem;
    line-height: 1.35;
    color: var(--booking-skin-muted);
    font-weight: 500;
}
.booking-vehicle-summary__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin-bottom: 0.45rem;
}
.booking-vehicle-summary__meta:empty,
.booking-vehicle-summary__meta:not(:has(:not([hidden]))) {
    margin-bottom: 0;
}
.booking-vehicle-summary__chip {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    font-size: 0.88rem;
    color: var(--booking-skin-muted);
    font-weight: 600;
}
.booking-vehicle-summary__chip[hidden],
.booking-vehicle-summary__chip.hidden {
    display: none !important;
}
.booking-vehicle-summary__chip svg {
    width: 1rem;
    height: 1rem;
}
.booking-vehicle-summary__price-label {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--booking-skin-muted);
}
.booking-vehicle-summary__price {
    font-size: 1.2rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--booking-skin-text);
}

/* Desktop: summary rechtsonder; ruimte laten voor route */
.booking-vehicle-summary--map {
    position: absolute;
    right: 0.75rem;
    bottom: 0.75rem;
    z-index: 20;
    width: min(20rem, calc(100% - 1.5rem));
    max-width: min(20rem, calc(100% - 1.5rem));
    pointer-events: auto;
}
.booking-vehicle-summary--footer {
    margin: 0 0 1rem;
    width: 100%;
}
@media (min-width: 1024px) {
    [data-nexataxi-booking-module][data-booking-split-map-v2] .booking-vehicle-summary--footer {
        display: none !important;
    }
}
/* Mobiel: summary boven CTA */
@media (max-width: 1023px) {
    .booking-vehicle-summary--map {
        display: none !important;
    }
    .booking-vehicle-summary--footer:not([hidden]):not(.hidden) {
        display: flex !important;
    }
}
</style>

@push('scripts')
<script>
(function() {
    var root = null;
    function getBookingModuleRoot() {
        if (!root) {
            root = document.querySelector('[data-nexataxi-booking-module]');
        }
        return root;
    }
    function publishBookingRootApi() {
        var el = getBookingModuleRoot();
        if (!el) return;
        el._calculateLiveMapRoute = calculateLiveMapRoute;
        el._ensureLiveMapRouteReady = ensureLiveMapRouteReady;
        el._syncLiveMapForRouteInputs = syncLiveMapForRouteInputs;
        el._applyLiveRouteMapAppearance = applyLiveRouteMapAppearance;
    }

    var config = @json($bookingConfig);
    var quoteUrl = @json(route('nexataxi.booking.quote'));
    var submitUrl = @json(route('nexataxi.booking.submit'));
    var pendingUrl = @json(route('nexataxi.booking.pending'));
    var pageId = @json($bookingPageId);
    var bookingVehiclePlaceholderUrl = @json(\App\Modules\NexaTaxi\Models\Vehicle::placeholderUrl(\App\Modules\NexaTaxi\Models\Vehicle::TYPE_CAR));
    var bookingVehiclePlaceholderVanUrl = @json(\App\Modules\NexaTaxi\Models\Vehicle::placeholderUrl(\App\Modules\NexaTaxi\Models\Vehicle::TYPE_VAN));
    var bookingVehiclePlaceholderBusUrl = @json(\App\Modules\NexaTaxi\Models\Vehicle::placeholderUrl(\App\Modules\NexaTaxi\Models\Vehicle::TYPE_BUS));
    var bookingVehicleDummyBg = @json(\App\Modules\NexaTaxi\Models\Vehicle::placeholderBackgroundColor());
    var sectionKey = @json($sectionKey ?? 'component:taxi.boekingsmodule');
    var bookingModuleName = @json(isset($page) && !empty($page->module_name) ? $page->module_name : null);
    var bookingReturnUrl = @json($bookingReturnUrl !== '' ? $bookingReturnUrl : null);
    var bookingPortalMode = @json($bookingPortalMode);
    var bookingUserIsLoggedIn = @json(auth()->check());
    var bookingCustomerPrefill = @json($bookingCustomerPrefill);
    var mapsApiKey = @json($mapsApiKey);
    var bookingSplitMapV2 = @json($bookingSplitMapV2);
    var bookingMarketplaceFleet = @json($bookingMarketplaceFleet);
    var bookingMarketplaceDispatch = @json(!empty($bookingMarketplacePersonRange));
    var bookingLiveFleetShowsStatus = @json(!empty($bookingLiveFleetShowsStatus));
    var bookingNoVehicles = @json(!empty($bookingNoVehicles));
    var nearbyTaxisUrl = @json($nearbyTaxisUrl);
    var bookingTaxiCarUrls = @json($bookingTaxiCarUrls);
    var bookingMapInsideContent = @json($bookingSplitMapInsideContent);
    var activeTabColor = @json($sectionStyle['active_tab_color'] ?? $bookingDefaultAccent);
    var bookingPrimaryHex = @json($sectionStyle['primary_color'] ?? $bookingDefaultAccent);
    var whatsappClickToChatEnabled = @json($whatsappClientClickToChat);
    var whatsappClickToChatNumber = @json($whatsappClickToChatNumber);
    var whatsappServerAutoSend = @json($whatsappServerAutoSend);
    var bookingSubmitInFlight = false;
    var bookingSubmitted = false;
    var bookingReadyForNextRide = false;
    var bookingSubmittedStorageKey = 'nexataxi_submitted_bookings_v1';
    var bookingPortalLoginUrl = @json($bookingPortalLoginUrl !== '' ? $bookingPortalLoginUrl : null);
    var serverAfterPaymentMessage = @json(session('nexataxi_booking_message'));
    var serverAfterPaymentPortalLogin = @json(session('nexataxi_booking_portal_login_url'));
    var bookingPortalIntendedUrl = @json(route('taxi.portal.dashboard'));
    var bookingPortalLoginBaseUrl = @json(url('/login'));
    var maxStopovers = parseInt(config.logic && config.logic.max_stopovers != null ? config.logic.max_stopovers : 3, 10);
    if (isNaN(maxStopovers)) maxStopovers = 3;
    maxStopovers = Math.max(0, Math.min(6, maxStopovers));
    var stepOrder = Array.isArray(config.step_order) && config.step_order.length
        ? config.step_order.slice(0, 5)
        : ['trip', 'baggage', 'offers', 'contact', 'confirm'];
    ['trip', 'baggage', 'offers', 'contact', 'confirm'].forEach(function(stepKey) {
        if (stepOrder.indexOf(stepKey) === -1) stepOrder.push(stepKey);
    });
    stepOrder = stepOrder.slice(0, 5);

    var skipBaggageStep = !!(config.logic && config.logic.skip_baggage_step);
    var skipOffersStep = !!(config.logic && config.logic.offer_display_mode === 'person_range');
    var state = {
        step: 1,
        maxStep: 1,
        has_baggage: !skipBaggageStep,
        passengers: parseInt(config.logic && config.logic.default_passengers ? config.logic.default_passengers : 1, 10),
        minPassengers: parseInt(config.logic && config.logic.min_passengers ? config.logic.min_passengers : 1, 10),
        maxPassengers: parseInt(config.logic && config.logic.max_passengers ? config.logic.max_passengers : 8, 10),
        maxStopovers: maxStopovers,
        pickup_address: '',
        stopovers: [],
        dropoff_address: '',
        pickup_at: '',
        return_trip: !!(config.logic && config.logic.return_enabled_by_default),
        return_at: '',
        remarks: '',
        first_name: '',
        last_name: '',
        phone: '',
        email: '',
        create_account: false,
        pickup_lat: null,
        pickup_lng: null,
        pickup_place_id: null,
        pickup_place_name: null,
        pickup_gps_locked: false,
        stopovers_geo: [],
        dropoff_lat: null,
        dropoff_lng: null,
        dropoff_place_id: null,
        dropoff_place_name: null,
        distance_meters: 0,
        duration_seconds: 0,
        summary_route_polyline: '',
        baggage: {},
        special_baggage: {},
        offers: [],
        selected_offer_id: null,
        offer_display_mode: (config.logic && config.logic.offer_display_mode === 'person_range') ? 'person_range' : 'vehicle',
        person_range: '1-4',
        baggage_van_upgrade: false
    };
    var baggageVanUpgradeMessage = (config.texts && config.texts.baggage_van_upgrade_message)
        ? String(config.texts.baggage_van_upgrade_message)
        : 'Vanwege de hoeveelheid bagage tonen we bus- of van-aanbiedingen.';

    var chatPrefillOpenConfirm = false;

    function normalizeBookingPickupAt(value) {
        return String(value || '').trim().replace(' ', 'T').slice(0, 16);
    }

    function buildBookingSubmissionFingerprint() {
        return [
            String(state.pickup_address || '').trim().toLowerCase(),
            String(state.dropoff_address || '').trim().toLowerCase(),
            normalizeBookingPickupAt(state.pickup_at),
            String(state.passengers || ''),
            String(state.first_name || '').trim().toLowerCase(),
            String(state.last_name || '').trim().toLowerCase(),
            String(state.phone || '').trim(),
            String(state.email || '').trim().toLowerCase(),
            String(state.selected_offer_id || '').trim(),
        ].join('\u001f');
    }

    function readSubmittedBookingEntries() {
        try {
            var raw = sessionStorage.getItem(bookingSubmittedStorageKey);
            if (!raw) return [];
            var parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function markBookingAsSubmitted(rideRequestId) {
        try {
            var fingerprint = buildBookingSubmissionFingerprint();
            if (!fingerprint || !String(state.pickup_address || '').trim() || !String(state.pickup_at || '').trim()) {
                return;
            }
            var entries = readSubmittedBookingEntries();
            entries.push({
                fingerprint: fingerprint,
                ride_request_id: rideRequestId || null,
                submitted_at: Date.now(),
            });
            if (entries.length > 25) {
                entries = entries.slice(-25);
            }
            sessionStorage.setItem(bookingSubmittedStorageKey, JSON.stringify(entries));
        } catch (e) {}
    }

    function isCurrentBookingAlreadySubmitted() {
        var fingerprint = buildBookingSubmissionFingerprint();
        if (!fingerprint || !String(state.pickup_address || '').trim() || !String(state.pickup_at || '').trim()) {
            return false;
        }
        return readSubmittedBookingEntries().some(function(entry) {
            return entry && entry.fingerprint === fingerprint;
        });
    }

    function restoreSubmittedBookingState() {
        if (!isCurrentBookingAlreadySubmitted()) {
            return false;
        }
        bookingSubmitted = true;
        applyBookingSubmittedNavState();
        showBookingSuccessStamp({ animate: false });
        return true;
    }

    function clearChatBookingParamsFromUrl(options) {
        options = options || {};
        try {
            var url = new URL(window.location.href);
            var keysToRemove = [];
            url.searchParams.forEach(function(_value, key) {
                if (key.indexOf('book_') === 0) {
                    keysToRemove.push(key);
                }
            });
            if (options.clearResumeBooking) {
                url.searchParams.delete('resume_booking');
            }
            var hash = url.hash;
            if (options.clearBookingHash && hash === '#boek-rit') {
                hash = '';
            }
            if (keysToRemove.length === 0 && !options.clearResumeBooking && hash === url.hash) {
                return;
            }
            keysToRemove.forEach(function(key) {
                url.searchParams.delete(key);
            });
            var next = url.pathname + url.search + hash;
            window.history.replaceState({}, '', next);
        } catch (e) {}
    }

    function applyCustomerPrefill() {
        if (!bookingCustomerPrefill || typeof bookingCustomerPrefill !== 'object') return;
        ['first_name', 'last_name', 'phone', 'email'].forEach(function(key) {
            var value = bookingCustomerPrefill[key];
            if (value != null && String(value).trim() !== '') {
                state[key] = String(value).trim();
            }
        });
    }

    function applyChatBookingPrefillFromUrl() {
        try {
            var params = new URLSearchParams(window.location.search || '');
            if (!params.has('book_pickup') && !params.has('book_dropoff')) return;

            if (params.get('book_pickup')) state.pickup_address = String(params.get('book_pickup'));
            if (params.get('book_dropoff')) state.dropoff_address = String(params.get('book_dropoff'));
            if (params.get('book_passengers')) {
                var passengers = parseInt(params.get('book_passengers'), 10);
                if (!isNaN(passengers)) state.passengers = Math.max(state.minPassengers, Math.min(state.maxPassengers, passengers));
            }
            if (params.get('book_pickup_at')) {
                var rawPickupAt = String(params.get('book_pickup_at'));
                state.pickup_at = rawPickupAt.replace(' ', 'T').slice(0, 16);
            }
            if (params.get('book_distance_meters')) {
                var distanceMeters = parseInt(params.get('book_distance_meters'), 10);
                if (!isNaN(distanceMeters) && distanceMeters > 0) {
                    state.distance_meters = distanceMeters;
                }
            }
            if (params.get('book_duration_seconds')) {
                var durationSeconds = parseInt(params.get('book_duration_seconds'), 10);
                if (!isNaN(durationSeconds) && durationSeconds > 0) {
                    state.duration_seconds = durationSeconds;
                }
            }
            if (params.get('book_baggage')) {
                try {
                    var parsedBaggage = JSON.parse(String(params.get('book_baggage')));
                    if (parsedBaggage && typeof parsedBaggage === 'object' && !Array.isArray(parsedBaggage)) {
                        state.baggage = parsedBaggage;
                    }
                } catch (parseError) {
                    var baggageCount = parseInt(params.get('book_baggage'), 10);
                    if (!isNaN(baggageCount) && baggageCount > 0) {
                        state.baggage.small = baggageCount;
                    }
                }
            }
            if (params.get('book_special_baggage')) {
                try {
                    var parsedSpecialBaggage = JSON.parse(String(params.get('book_special_baggage')));
                    if (parsedSpecialBaggage && typeof parsedSpecialBaggage === 'object' && !Array.isArray(parsedSpecialBaggage)) {
                        state.special_baggage = parsedSpecialBaggage;
                    }
                } catch (specialParseError) {}
            }
            state.has_baggage = Object.keys(state.baggage || {}).some(function(key) {
                return parseInt(state.baggage[key] || 0, 10) > 0;
            }) || Object.keys(state.special_baggage || {}).some(function(key) {
                return parseInt(state.special_baggage[key] || 0, 10) > 0;
            });
            if (params.get('book_remarks')) state.remarks = String(params.get('book_remarks'));
            if (params.get('book_first_name')) state.first_name = String(params.get('book_first_name'));
            if (params.get('book_last_name')) state.last_name = String(params.get('book_last_name'));
            if (params.get('book_phone')) state.phone = String(params.get('book_phone'));
            if (params.get('book_email')) state.email = String(params.get('book_email'));
            if (params.get('book_pickup_lat') && params.get('book_pickup_lng')) {
                state.pickup_lat = parseFloat(params.get('book_pickup_lat'));
                state.pickup_lng = parseFloat(params.get('book_pickup_lng'));
            }
            if (params.get('book_dropoff_lat') && params.get('book_dropoff_lng')) {
                state.dropoff_lat = parseFloat(params.get('book_dropoff_lat'));
                state.dropoff_lng = parseFloat(params.get('book_dropoff_lng'));
            }
            if (params.get('book_route_polyline')) {
                state.summary_route_polyline = String(params.get('book_route_polyline'));
            }
            if (params.get('book_offer')) state.selected_offer_id = String(params.get('book_offer'));

            if (params.get('book_step') === 'confirm') {
                chatPrefillOpenConfirm = true;
                state.maxStep = Math.max(state.maxStep, getStepIndexForKey('confirm'));
            }
            if (chatPrefillOpenConfirm && state.distance_meters > 0) {
                var prefilledKm = (state.distance_meters / 1000).toFixed(1).replace('.', ',');
                var prefilledMin = state.duration_seconds > 0 ? Math.round(state.duration_seconds / 60) : 0;
                if (prefilledMin > 0) {
                    renderRouteDetailsStats(prefilledKm, prefilledMin);
                }
            }

            if (window.location.hash === '#boek-rit' && !chatPrefillOpenConfirm) {
                scrollToBookingModuleAnchor();
            }
        } catch (e) {}
    }

    function openChatPrefillConfirmStepIfReady() {
        if (!chatPrefillOpenConfirm) {
            return;
        }
        if (!state.pickup_address || !state.dropoff_address) {
            return;
        }
        if (!state.distance_meters || parseInt(state.distance_meters, 10) <= 0) {
            return;
        }
        if (!Array.isArray(state.offers) || !state.offers.length) {
            return;
        }

        chatPrefillOpenConfirm = false;
        state.maxStep = Math.max(state.maxStep, getStepIndexForKey('confirm'));
        applyStateToFields();
        restoreSubmittedBookingState();
        setStepByKey('confirm', { skipScroll: true });
        window.requestAnimationFrame(function() {
            updateSummary();
            window.requestAnimationFrame(function() {
                updateSummaryRouteMap();
                if (window.location.hash === '#boek-rit') {
                    scrollToBookingModuleAnchor();
                }
            });
        });
    }

    function formatEuro(value) {
        var num = (typeof value === 'number' ? value : parseFloat(value || 0));
        return '€\u00a0' + num.toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function returnTripPriceMultiplier() {
        var raw = config.logic && config.logic.return_price_multiplier != null
            ? parseFloat(config.logic.return_price_multiplier)
            : 2;
        if (!isFinite(raw) || raw < 1) return 2;
        return Math.min(3, raw);
    }

    function splitReturnTripLegAmounts(totalPrice) {
        var total = typeof totalPrice === 'number' ? totalPrice : parseFloat(totalPrice || 0);
        if (!isFinite(total) || total < 0.01) {
            return { outbound: null, return: null };
        }
        var multiplier = returnTripPriceMultiplier();
        var outbound = Math.round((total / multiplier) * 100) / 100;
        var returnLeg = Math.round((total - outbound) * 100) / 100;
        return { outbound: outbound, return: returnLeg };
    }

    function formatRouteKm(meters) {
        var m = typeof meters === 'number' ? meters : parseInt(meters || 0, 10);
        if (!isFinite(m) || m <= 0) {
            return null;
        }
        return (m / 1000).toFixed(1).replace('.', ',');
    }

    function buildRouteDistanceDisplay() {
        var meters = parseInt(state.distance_meters || 0, 10);
        if (!meters || meters <= 0) {
            return { hasDistance: false };
        }
        var oneWayStr = formatRouteKm(meters);
        if (!oneWayStr) {
            return { hasDistance: false };
        }
        if (!state.return_trip) {
            return {
                hasDistance: true,
                isReturn: false,
                totalText: oneWayStr + ' km',
            };
        }
        var totalStr = formatRouteKm(meters * 2);
        return {
            hasDistance: true,
            isReturn: true,
            totalText: totalStr + ' km',
            legsText: 'Heenrit ' + oneWayStr + ' km · Terugrit ' + oneWayStr + ' km',
            outboundText: oneWayStr + ' km',
            returnText: oneWayStr + ' km',
        };
    }

    function resolveTripEstimateOffer() {
        var selected = state.offers.find(function(offer) { return offer.id === state.selected_offer_id; }) || null;
        if (selected) return selected;
        if (!Array.isArray(state.offers) || !state.offers.length) return null;
        var visible = typeof offersForDisplayMode === 'function' ? offersForDisplayMode() : state.offers;
        return (visible && visible.length) ? visible[0] : state.offers[0];
    }

    function renderTripDistanceSummary() {
        var wrap = root.querySelector('[data-trip-distance-wrap]');
        var totalEl = root.querySelector('[data-trip-distance-total]');
        var legsEl = root.querySelector('[data-trip-distance-legs]');
        var durationEl = root.querySelector('[data-trip-duration]');
        var passengersEl = root.querySelector('[data-trip-passengers]');
        var passengersLabelEl = root.querySelector('[data-trip-passengers-label]');
        var priceEl = root.querySelector('[data-trip-price]');
        if (!wrap || !totalEl) {
            return;
        }
        var info = buildRouteDistanceDisplay();
        if (!info.hasDistance) {
            wrap.classList.add('hidden');
            totalEl.textContent = '—';
            if (durationEl) durationEl.textContent = '—';
            if (passengersEl) passengersEl.textContent = '—';
            if (priceEl) priceEl.textContent = '—';
            if (legsEl) {
                legsEl.classList.add('hidden');
                legsEl.textContent = '';
            }
            return;
        }
        wrap.classList.remove('hidden');
        totalEl.textContent = info.totalText;

        var durationSeconds = parseInt(state.duration_seconds || 0, 10);
        if (durationEl) {
            if (durationSeconds > 0) {
                var mins = Math.max(1, Math.round(durationSeconds / 60));
                if (state.return_trip) mins = mins * 2;
                var hours = Math.floor(mins / 60);
                var rest = mins % 60;
                if (hours <= 0) {
                    durationEl.textContent = rest + ' min';
                } else if (rest <= 0) {
                    durationEl.textContent = hours + ' u';
                } else {
                    durationEl.textContent = hours + ' u ' + rest + ' min';
                }
            } else {
                durationEl.textContent = '—';
            }
        }

        var passengers = Math.max(1, parseInt(state.passengers || 1, 10) || 1);
        if (passengersEl) passengersEl.textContent = String(passengers);
        if (passengersLabelEl) {
            passengersLabelEl.textContent = passengers === 1 ? 'persoon' : 'personen';
        }

        var hasPickup = String(state.pickup_address || '').trim() !== '';
        var hasDropoff = String(state.dropoff_address || '').trim() !== '';
        var estimateOffer = resolveTripEstimateOffer();
        if (priceEl) {
            if (hasPickup && hasDropoff && estimateOffer && estimateOffer.price != null) {
                priceEl.textContent = formatEuro(estimateOffer.price);
            } else {
                priceEl.textContent = '—';
            }
        }

        if (legsEl) {
            if (info.isReturn) {
                legsEl.innerHTML =
                    'Heenrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300">' + info.outboundText + '</span>'
                    + '<span class="mx-1.5" aria-hidden="true">·</span>'
                    + 'Terugrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300">' + info.returnText + '</span>';
                legsEl.classList.remove('hidden');
            } else {
                legsEl.classList.add('hidden');
                legsEl.textContent = '';
            }
        }
    }

    function renderConfirmRouteDistanceSummary(hasCompleteRoute) {
        var wrap = root.querySelector('[data-summary-route-distance-wrap]');
        var totalEl = root.querySelector('[data-summary-route-distance-total]');
        var legsEl = root.querySelector('[data-summary-route-distance-legs]');
        if (!wrap || !totalEl) {
            return;
        }
        var info = buildRouteDistanceDisplay();
        if (!info.hasDistance || !hasCompleteRoute) {
            wrap.classList.add('hidden');
            totalEl.textContent = '—';
            if (legsEl) {
                legsEl.classList.add('hidden');
                legsEl.textContent = '';
            }
            return;
        }
        wrap.classList.remove('hidden');
        totalEl.textContent = info.totalText;
        if (legsEl) {
            if (info.isReturn) {
                legsEl.innerHTML =
                    'Heenrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300">' + info.outboundText + '</span>'
                    + '<span class="mx-1.5" aria-hidden="true">·</span>'
                    + 'Terugrit <span class="tabular-nums font-medium text-slate-600 dark:text-slate-300">' + info.returnText + '</span>';
                legsEl.classList.remove('hidden');
            } else {
                legsEl.classList.add('hidden');
                legsEl.textContent = '';
            }
        }
    }

    function compactAddress(raw) {
        var text = String(raw || '').trim();
        if (!text) return '';
        var parts = text.split(',').map(function(p) { return p.trim(); }).filter(Boolean);
        if (!parts.length) return text;

        var first = parts[0] || '';
        var second = parts[1] || '';
        if (/^\d+[a-zA-Z\-]*$/.test(first) && second && !/^\d/.test(second)) {
            first = second + ' ' + first;
        } else if (second && /^\d+[a-zA-Z\-]*$/.test(second) && first && !/\d/.test(first)) {
            first = first + ' ' + second;
        }

        var postcode = '';
        var postcodeIndex = -1;
        var cityFromPostcodeToken = '';
        for (var i = 0; i < parts.length; i += 1) {
            var m = parts[i].match(/\b\d{4}\s?[A-Za-z]{2}\b/);
            if (m) {
                postcode = m[0].toUpperCase().replace(/\s+/, '');
                postcodeIndex = i;
                var rest = parts[i].replace(m[0], '').replace(/^[,\s-]+|[,\s-]+$/g, '').trim();
                if (rest && !/\d/.test(rest)) {
                    cityFromPostcodeToken = rest;
                }
                break;
            }
        }

        function normalized(v) {
            return String(v || '')
                .toLowerCase()
                .replace(/[0-9]/g, '')
                .replace(/\s+/g, '')
                .trim();
        }

        function isCountryOrProvince(token) {
            var t = String(token || '').toLowerCase().trim();
            if (!t) return true;
            var blocked = [
                'nederland', 'netherlands', 'the netherlands',
                'drenthe', 'flevoland', 'friesland', 'gelderland', 'groningen',
                'limburg', 'noord-brabant', 'noord holland', 'noord-holland',
                'overijssel', 'utrecht', 'zeeland', 'zuid holland', 'zuid-holland'
            ];
            return blocked.indexOf(t) !== -1;
        }

        var streetNorm = normalized(first);
        var city = '';
        if (cityFromPostcodeToken && isCityCandidate(cityFromPostcodeToken)) {
            city = cityFromPostcodeToken;
        }
        function isCityCandidate(token) {
            var t = String(token || '').trim();
            if (!t) return false;
            if (/\d/.test(t)) return false;
            if (isCountryOrProvince(t)) return false;
            if (normalized(t) === streetNorm) return false;
            return true;
        }

        if (!city && postcodeIndex >= 0) {
            for (var fwd = postcodeIndex + 1; fwd < parts.length; fwd += 1) {
                if (isCityCandidate(parts[fwd])) {
                    city = parts[fwd];
                    break;
                }
            }
            if (!city) {
                for (var back = postcodeIndex - 1; back >= 0; back -= 1) {
                    if (isCityCandidate(parts[back])) {
                        city = parts[back];
                        break;
                    }
                }
            }
        } else if (!city) {
            for (var j = 1; j < parts.length; j += 1) {
                if (isCityCandidate(parts[j])) {
                    city = parts[j];
                    break;
                }
            }
        }

        var out = first;
        if (city) out += ', ' + city;
        return out || text;
    }

    function formatDateTimeNl(raw) {
        var text = String(raw || '').trim();
        if (!text) return '—';
        var parsed = new Date(text);
        if (!isNaN(parsed.getTime())) {
            var dd = String(parsed.getDate()).padStart(2, '0');
            var mm = String(parsed.getMonth() + 1).padStart(2, '0');
            var yyyy = String(parsed.getFullYear());
            var hh = String(parsed.getHours()).padStart(2, '0');
            var mi = String(parsed.getMinutes()).padStart(2, '0');
            return dd + '-' + mm + '-' + yyyy + ' ' + hh + ':' + mi;
        }
        return text;
    }

    function normalizeWhatsappPhone(raw) {
        var d = String(raw || '').replace(/[^0-9]/g, '');
        if (d.length === 0) {
            return '';
        }
        if (d.indexOf('06') === 0 && d.length === 10) {
            return '31' + d.substring(1);
        }
        if (d.charAt(0) === '0' && d.length === 10) {
            return '31' + d.substring(1);
        }
        if (/^31[1-9]\d{8}$/.test(d)) {
            return d;
        }
        if (d.indexOf('00') === 0 && d.length >= 12) {
            d = d.substring(2);
            if (/^31[1-9]\d{8}$/.test(d)) {
                return d;
            }
        }
        return d;
    }

    function getSelectedOffer() {
        return state.offers.find(function(offer) { return offer.id === state.selected_offer_id; }) || null;
    }

    function buildSelectedBaggageSummary() {
        var itemMap = {};
        (config.baggage_items || []).forEach(function(item) {
            if (!item || !item.key) return;
            itemMap[String(item.key)] = item.title || item.key;
        });
        (config.special_items || []).forEach(function(item) {
            if (!item || !item.key) return;
            itemMap[String(item.key)] = item.title || item.key;
        });

        var rows = [];
        Object.keys(state.baggage || {}).forEach(function(key) {
            var qty = parseInt(state.baggage[key] || 0, 10);
            if (qty > 0) rows.push((itemMap[key] || key) + ' x ' + qty);
        });
        Object.keys(state.special_baggage || {}).forEach(function(key) {
            var qty = parseInt(state.special_baggage[key] || 0, 10);
            if (qty > 0) rows.push((itemMap[key] || key) + ' x ' + qty);
        });

        return rows.length ? rows.join(', ') : 'Geen';
    }

    function buildWhatsappSummaryMessage(rideRequestId) {
        var selected = getSelectedOffer();
        var fullName = [state.first_name || '', state.last_name || ''].join(' ').trim();
        var stopovers = (state.stopovers || []).map(function(stop) { return compactAddress(stop) || stop; }).filter(Boolean);
        var lines = [
            'Nieuwe taxiboeking',
            'Naam: ' + (fullName || '—'),
            'Telefoon: ' + (state.phone || '—'),
            'E-mail: ' + (state.email || '—'),
            'Ophalen: ' + (compactAddress(state.pickup_address || '') || '—'),
            'Afzetten: ' + (compactAddress(state.dropoff_address || '') || '—'),
            'Datum/tijd: ' + formatDateTimeNl(state.pickup_at || ''),
            'Passagiers: ' + String(state.passengers || 1),
            'Bagage: ' + buildSelectedBaggageSummary()
        ];

        if (stopovers.length) {
            lines.splice(6, 0, 'Tussenstops: ' + stopovers.join(' -> '));
        }
        if (state.return_trip) {
            lines.push('Retour: ' + (state.return_at ? ('Ja (' + formatDateTimeNl(state.return_at) + ')') : 'Ja'));
        }
        if (selected) {
            lines.push('Aanbieding: ' + (selected.title || '—'));
            lines.push('Prijsindicatie: ' + formatEuro(selected.price || 0));
        }
        if (rideRequestId) {
            lines.push('Referentie: rit #' + String(rideRequestId));
        }
        if (state.remarks) {
            lines.push('Opmerking: ' + state.remarks);
        }
        return lines.join('\n');
    }

    function openWhatsappWithSummary(rideRequestId) {
        // Nooit browser-redirect naar WhatsApp (wa.me / api.whatsapp.com).
        // Boekingsberichten gaan alleen via WhatsApp Business Cloud API op de server.
        return false;
    }

    function clearAllFieldErrors() {
        root.querySelectorAll('[data-booking-field-error]').forEach(function(errEl) {
            errEl.textContent = '';
            errEl.classList.add('hidden');
        });
        root.querySelectorAll('[data-booking-field-hint]').forEach(function(hintEl) {
            hintEl.textContent = '';
            hintEl.classList.add('hidden');
        });
        root.querySelectorAll('.booking-field-input--error').forEach(function(el) {
            el.classList.remove('booking-field-input--error');
        });
    }

    function clearFieldErrorFor(fieldKey) {
        if (!fieldKey) return;
        var input = root.querySelector('[data-field="' + fieldKey + '"]');
        var errEl = root.querySelector('[data-booking-field-error="' + fieldKey + '"]');
        if (input) input.classList.remove('booking-field-input--error');
        if (errEl) {
            errEl.textContent = '';
            errEl.classList.add('hidden');
        }
    }

    function clearFieldHintFor(fieldKey) {
        if (!fieldKey) return;
        var hintEl = root.querySelector('[data-booking-field-hint="' + fieldKey + '"]');
        if (hintEl) {
            hintEl.textContent = '';
            hintEl.classList.add('hidden');
        }
    }

    function setFieldHint(fieldKey, message) {
        var hintEl = root.querySelector('[data-booking-field-hint="' + fieldKey + '"]');
        if (hintEl) {
            hintEl.textContent = message || '';
            hintEl.classList.toggle('hidden', !message);
        }
    }

    function setFieldError(fieldKey, message) {
        clearFieldHintFor(fieldKey);
        var input = root.querySelector('[data-field="' + fieldKey + '"]');
        var errEl = root.querySelector('[data-booking-field-error="' + fieldKey + '"]');
        if (input) input.classList.add('booking-field-input--error');
        if (errEl) {
            errEl.textContent = message || '';
            errEl.classList.toggle('hidden', !message);
        }
    }

    function showError(message) {
        clearAllFieldErrors();
        var el = root.querySelector('[data-booking-error]');
        if (!el) return;
        el.textContent = message || 'Er ging iets mis.';
        el.classList.remove('hidden');
    }

    function clearError() {
        clearAllFieldErrors();
        var el = root.querySelector('[data-booking-error]');
        if (!el) return;
        el.classList.add('hidden');
        el.textContent = '';
    }

    var bookingSuccessStampPlayed = false;

    function playBookingSuccessStampAnimation() {
        var inner = root.querySelector('[data-booking-success-stamp-inner]');
        root.classList.remove('is-booking-success-animating');
        void root.offsetWidth;
        root.classList.add('is-booking-success-animating');
        if (!inner) {
            return;
        }
        inner.addEventListener('animationend', function settle() {
            root.classList.remove('is-booking-success-animating');
        }, { once: true });
    }

    function showBookingSuccessStamp(options) {
        options = options || {};
        var stamp = root.querySelector('[data-booking-success-stamp]');
        root.classList.add('is-booking-success');
        if (stamp) {
            stamp.hidden = false;
            stamp.setAttribute('aria-hidden', 'false');
        }
        if (options.animate && !bookingSuccessStampPlayed) {
            bookingSuccessStampPlayed = true;
            playBookingSuccessStampAnimation();
        } else if (!options.animate) {
            root.classList.remove('is-booking-success-animating');
        }
    }

    function hideBookingSuccessStamp() {
        bookingSuccessStampPlayed = false;
        root.classList.remove('is-booking-success', 'is-booking-success-animating');
        var stamp = root.querySelector('[data-booking-success-stamp]');
        if (stamp) {
            stamp.hidden = true;
            stamp.setAttribute('aria-hidden', 'true');
        }
    }

    function showSuccess(message, options) {
        options = options || {};
        var el = root.querySelector('[data-booking-success]');
        var modal = root.querySelector('[data-booking-success-modal]');
        var modalMessage = root.querySelector('[data-booking-success-modal-message]');
        var portalHint = root.querySelector('[data-booking-success-portal-hint]');
        var portalLogin = root.querySelector('[data-booking-success-portal-login]');
        var text = message || 'Gelukt.';
        var loginUrl = resolvePortalLoginUrlFromSources(options);
        var showPortalLogin = !bookingUserIsLoggedIn && !!loginUrl;
        if (el) {
            el.textContent = text;
            el.classList.add('hidden');
        }
        if (portalHint) portalHint.classList.toggle('hidden', !showPortalLogin);
        if (portalLogin) {
            portalLogin.classList.toggle('hidden', !showPortalLogin);
            if (showPortalLogin && loginUrl) {
                bookingPortalLoginUrl = loginUrl;
                portalLogin.setAttribute('data-login-url', loginUrl);
                if (modal) modal.setAttribute('data-portal-login-url', loginUrl);
            }
        }
        var modalVisible = false;
        if (modal) {
            if (modalMessage) modalMessage.textContent = text;
            modal.classList.remove('hidden');
            document.documentElement.classList.add('booking-modal-open');
            document.body.classList.add('booking-modal-open');
            modalVisible = true;
        }
        bookingSubmitted = true;
        applyBookingSubmittedNavState();
        showBookingSuccessStamp({ animate: !modalVisible });
    }

    function resolvePortalLoginUrlFromSources(options) {
        options = options || {};
        var modal = root.querySelector('[data-booking-success-modal]');
        var fromOptions = String(options.portalLoginUrl || options.portal_login_url || '').trim();
        if (fromOptions) return fromOptions;
        if (bookingPortalLoginUrl) return String(bookingPortalLoginUrl);
        var fromModal = modal ? String(modal.getAttribute('data-portal-login-url') || '').trim() : '';
        if (fromModal && fromModal !== '#') return fromModal;
        var fromRoot = String(root.getAttribute('data-portal-login-url') || '').trim();
        if (fromRoot && fromRoot !== '#') return fromRoot;
        return buildDefaultPortalLoginUrl();
    }

    function buildDefaultPortalLoginUrl() {
        if (bookingUserIsLoggedIn) return '';
        var intended = String(bookingPortalIntendedUrl || (window.location.origin + '/mijn-taxi'));
        var base = String(bookingPortalLoginBaseUrl || (window.location.origin + '/login'));
        return base + (base.indexOf('?') >= 0 ? '&' : '?') + 'intended=' + encodeURIComponent(intended);
    }

    function resolvePortalLoginUrl(linkEl) {
        var fromLink = linkEl
            ? String(linkEl.getAttribute('data-login-url') || linkEl.getAttribute('href') || '').trim()
            : '';
        if (fromLink && fromLink !== '#') return fromLink;
        return resolvePortalLoginUrlFromSources({});
    }

    function navigateToPortalLogin(linkEl) {
        var loginUrl = resolvePortalLoginUrl(linkEl);
        if (!loginUrl) return false;
        closeSuccessModal();
        window.location.href = loginUrl;
        return true;
    }

    function clearBookedDropoffFromUrl() {
        try {
            var url = new URL(window.location.href);
            var changed = false;
            ['book_dropoff', 'book_dropoff_lat', 'book_dropoff_lng'].forEach(function(key) {
                if (!url.searchParams.has(key)) return;
                url.searchParams.delete(key);
                changed = true;
            });
            if (!changed) return;
            window.history.replaceState({}, '', url.pathname + url.search + url.hash);
        } catch (e) {}
    }

    function clearBookedDropoff() {
        state.dropoff_address = '';
        state.dropoff_lat = null;
        state.dropoff_lng = null;
        state.dropoff_place_id = null;
        state.dropoff_place_name = null;
        var input = root.querySelector('[data-field="dropoff_address"]');
        if (input) {
            input.value = '';
            input.classList.remove('is-selected');
            var wrap = input.closest('[data-route-icon-align-target]');
            if (wrap) wrap.classList.remove('has-address-value');
        }
        clearFieldErrorFor('dropoff_address');
        syncRouteFieldLabels();
    }

    function clearBookedRouteQuote() {
        state.distance_meters = 0;
        state.duration_seconds = 0;
        state.summary_route_polyline = '';
        state.offers = [];
        state.selected_offer_id = null;
        if (bookingSplitMapV2) {
            snapshotRouteAddressInputs();
            resetLiveRouteMap();
        }
        renderRouteDetailsText('');
        renderOffers();
        updateSummary();
    }

    function markReadyForNextRide() {
        var modal = root.querySelector('[data-booking-success-modal]');
        bookingReadyForNextRide = !!(modal && !modal.classList.contains('hidden'));
        state.maxStep = 1;
        clearBookedDropoff();
        clearBookedDropoffFromUrl();
        clearBookedRouteQuote();
        setStep(1, { skipScroll: true });
    }

    function prepareNextRideAfterSuccess() {
        bookingSubmitted = false;
        bookingSubmitInFlight = false;
        bookingReadyForNextRide = false;
        state.maxStep = 1;
        clearBookingSubmittedNavState();
        hideBookingSuccessStamp();
        clearBookedDropoff();
        clearBookedRouteQuote();
        setStep(1, { skipScroll: true });
    }

    function closeSuccessModal() {
        var modal = root.querySelector('[data-booking-success-modal]');
        if (!modal || modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        document.documentElement.classList.remove('booking-modal-open');
        document.body.classList.remove('booking-modal-open');
        if (bookingReadyForNextRide) {
            prepareNextRideAfterSuccess();
            return;
        }
        if (bookingSubmitted) {
            applyBookingSubmittedNavState();
            showBookingSuccessStamp({ animate: true });
        }
    }

    function createFreshBookingState() {
        return {
            step: 1,
            maxStep: 1,
            has_baggage: !skipBaggageStep,
            passengers: parseInt(config.logic && config.logic.default_passengers ? config.logic.default_passengers : 1, 10),
            minPassengers: parseInt(config.logic && config.logic.min_passengers ? config.logic.min_passengers : 1, 10),
            maxPassengers: parseInt(config.logic && config.logic.max_passengers ? config.logic.max_passengers : 8, 10),
            maxStopovers: maxStopovers,
            pickup_address: '',
            stopovers: [],
            dropoff_address: '',
            pickup_at: '',
            return_trip: !!(config.logic && config.logic.return_enabled_by_default),
            return_at: '',
            remarks: '',
            first_name: '',
            last_name: '',
            phone: '',
            email: '',
            create_account: false,
            pickup_lat: null,
            pickup_lng: null,
            pickup_place_id: null,
            pickup_place_name: null,
            pickup_gps_locked: false,
            stopovers_geo: [],
            dropoff_lat: null,
            dropoff_lng: null,
            dropoff_place_id: null,
            dropoff_place_name: null,
            distance_meters: 0,
            duration_seconds: 0,
            summary_route_polyline: '',
            baggage: {},
            special_baggage: {},
            offers: [],
            selected_offer_id: null,
            offer_display_mode: (config.logic && config.logic.offer_display_mode === 'person_range') ? 'person_range' : 'vehicle',
            person_range: '1-4',
            baggage_van_upgrade: false
        };
    }

    function updateNewBookingButtonVisibility() {
        var newBtn = root.querySelector('[data-booking-new]');
        if (!newBtn) return;
        if (bookingSubmitted) {
            newBtn.classList.add('booking-new-visible');
            newBtn.removeAttribute('hidden');
            newBtn.setAttribute('aria-hidden', 'false');
        } else {
            newBtn.classList.remove('booking-new-visible');
            newBtn.setAttribute('hidden', '');
            newBtn.setAttribute('aria-hidden', 'true');
        }
    }

    function clearBookingSubmittedNavState() {
        var prevBtn = root.querySelector('[data-booking-prev]');
        var nextBtn = root.querySelector('[data-booking-next]');
        var portalCancelBtn = root.querySelector('[data-booking-portal-cancel]');
        var confirmSubmitBtn = root.querySelector('[data-booking-confirm-submit]');
        [prevBtn, nextBtn, portalCancelBtn, confirmSubmitBtn].forEach(function(btn) {
            if (!btn) return;
            btn.disabled = false;
            btn.removeAttribute('aria-disabled');
            btn.classList.remove('booking-nav--submitted');
        });
        updateNewBookingButtonVisibility();
        if (nextBtn) {
            nextBtn.textContent = 'Verder';
            nextBtn.classList.remove('booking-next--final');
            nextBtn.classList.add('booking-next-default');
            nextBtn.style.borderColor = '';
            nextBtn.style.color = '';
            nextBtn.style.backgroundColor = '';
        }
        if (prevBtn) {
            prevBtn.style.visibility = 'hidden';
            prevBtn.style.borderColor = '';
            prevBtn.style.color = '';
            prevBtn.style.backgroundColor = '';
        }
    }

    function resetBookingForNew() {
        bookingSubmitted = false;
        bookingSubmitInFlight = false;
        state = createFreshBookingState();
        applyCustomerPrefill();
        clearError();
        var successEl = root.querySelector('[data-booking-success]');
        if (successEl) {
            successEl.textContent = '';
            successEl.classList.add('hidden');
        }
        var successModal = root.querySelector('[data-booking-success-modal]');
        if (successModal && !successModal.classList.contains('hidden')) {
            successModal.classList.add('hidden');
            document.documentElement.classList.remove('booking-modal-open');
            document.body.classList.remove('booking-modal-open');
        }
        clearBookingSubmittedNavState();
        hideBookingSuccessStamp();
        clearChatBookingParamsFromUrl({ clearResumeBooking: true, clearBookingHash: true });
        updateBaggageStepAvailability();
        applyStateToFields();
        syncStateFromFields();
        refreshPickupDatetimeMin();
        if (bookingSplitMapV2) {
            snapshotRouteAddressInputs();
            resetLiveRouteMap();
        }
        renderRouteDetailsText('');
        renderOffers();
        updateSummary();
        setStep(1);
        scrollConfiguratorIntoView();
        document.dispatchEvent(new CustomEvent('taxi-portal-booking-reset'));
    }

    function applyBookingSubmittedNavState() {
        var prevBtn = root.querySelector('[data-booking-prev]');
        var nextBtn = root.querySelector('[data-booking-next]');
        var portalCancelBtn = root.querySelector('[data-booking-portal-cancel]');
        var confirmSubmitBtn = root.querySelector('[data-booking-confirm-submit]');
        [prevBtn, nextBtn, portalCancelBtn, confirmSubmitBtn].forEach(function(btn) {
            if (!btn) return;
            btn.disabled = true;
            btn.setAttribute('aria-disabled', 'true');
            btn.classList.add('booking-nav--submitted');
        });
        if (nextBtn) {
            nextBtn.textContent = 'Boeking verstuurd';
            nextBtn.classList.remove('booking-next--final', 'booking-next-default');
            nextBtn.style.borderColor = '';
            nextBtn.style.color = '';
            nextBtn.style.backgroundColor = '';
        }
        if (prevBtn) {
            prevBtn.style.borderColor = '';
            prevBtn.style.color = '';
        }
        updateNewBookingButtonVisibility();
    }

    function getCurrentStepKey() {
        return stepOrder[Math.max(0, state.step - 1)] || 'trip';
    }

    function getStepIndexForKey(stepKey) {
        var idx = stepOrder.indexOf(stepKey);
        return idx < 0 ? 0 : idx + 1;
    }

    function isStepReachable(stepKey) {
        var stepIndex = getStepIndexForKey(stepKey);
        if (stepIndex < 1) {
            return false;
        }
        if (stepKey === 'baggage' && !state.has_baggage) {
            return false;
        }

        return stepIndex <= state.maxStep;
    }

    function updateBookingStepSelectOptions() {
        var stepSelect = root.querySelector('[data-booking-step-select]');
        if (!stepSelect) {
            return;
        }
        var currentStepKey = getCurrentStepKey();
        Array.prototype.forEach.call(stepSelect.options, function(opt) {
            var key = opt.value || '';
            if (key === 'baggage' && !state.has_baggage) {
                opt.hidden = true;
                opt.disabled = true;

                return;
            }
            if (key === 'offers' && skipOffersStep) {
                opt.hidden = true;
                opt.disabled = true;

                return;
            }
            opt.hidden = false;
            opt.disabled = !isStepReachable(key);
        });
        stepSelect.value = currentStepKey;

        // Custom mobile step menu (Safari/macOS doesn't reliably style native <option> font-size)
        var btn = root.querySelector('[data-booking-step-select-btn]');
        var btnLabel = root.querySelector('[data-booking-step-select-btn-label]');
        var menu = root.querySelector('[data-booking-step-select-menu]');
        if (btn && btnLabel && menu) {
            var currentOpt = stepSelect.querySelector('option[value="' + currentStepKey + '"]');
            btnLabel.textContent = (currentOpt && currentOpt.textContent) ? currentOpt.textContent.trim() : currentStepKey;
            Array.prototype.forEach.call(menu.querySelectorAll('[data-booking-step-key]'), function(item) {
                var key = item.getAttribute('data-booking-step-key') || '';
                var opt = stepSelect.querySelector('option[value="' + key + '"]');
                var disabled = !!(opt && opt.disabled);
                var hidden = !!(opt && opt.hidden);
                var reachable = isStepReachable(key);
                item.disabled = disabled;
                item.hidden = hidden;
                item.setAttribute('aria-selected', key === currentStepKey ? 'true' : 'false');
                item.classList.toggle('booking-step-select-menu-item--filled', reachable);
                item.style.color = reachable
                    ? 'var(--booking-skin-text, #f3f6fb)'
                    : 'var(--booking-skin-muted, #9aa8bd)';
            });
        }
    }

    function getBookingScrollOffset() {
        var offset = 24;
        var headers = document.querySelectorAll('header.sticky, header.fixed, .preview-bar.sticky');
        headers.forEach(function(header) {
            if (!header || typeof header.getBoundingClientRect !== 'function') return;
            var h = header.getBoundingClientRect().height;
            if (h > 0) offset += Math.ceil(h);
        });
        return offset;
    }

    function scrollConfiguratorIntoView() {
        if (!getBookingModuleRoot() || typeof root.getBoundingClientRect !== 'function') return;
        var anchor = root.querySelector('.booking-module-card') || root;
        if (!anchor || typeof anchor.getBoundingClientRect !== 'function') return;
        var top = window.scrollY + anchor.getBoundingClientRect().top - getBookingScrollOffset();
        if (top < 0) top = 0;
        window.scrollTo({ top: top, behavior: 'smooth' });
    }

    function scrollToBookingModuleAnchor() {
        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(function() {
                scrollConfiguratorIntoView();
            });
            return;
        }
        scrollConfiguratorIntoView();
    }

    function setStepByKey(stepKey, options) {
        var idx = stepOrder.indexOf(stepKey);
        if (idx === -1) return;
        setStep(idx + 1, options);
    }

    function getNextStepKey(currentStepKey) {
        var idx = stepOrder.indexOf(currentStepKey);
        if (idx === -1) return null;
        for (var i = idx + 1; i < stepOrder.length; i += 1) {
            var candidate = stepOrder[i];
            if (candidate === 'baggage' && !state.has_baggage) continue;
            if (candidate === 'offers' && skipOffersStep) continue;
            return candidate;
        }
        return null;
    }

    function getPrevStepKey(currentStepKey) {
        var idx = stepOrder.indexOf(currentStepKey);
        if (idx === -1) return null;
        for (var i = idx - 1; i >= 0; i -= 1) {
            var candidate = stepOrder[i];
            if (candidate === 'baggage' && !state.has_baggage) continue;
            if (candidate === 'offers' && skipOffersStep) continue;
            return candidate;
        }
        return null;
    }

    function updateBaggageStepAvailability() {
        var baggageTab = root.querySelector('.booking-step-tab[data-step-key="baggage"]');
        if (baggageTab) {
            baggageTab.classList.toggle('hidden', !state.has_baggage);
        }
        updateBookingStepSelectOptions();
        if (!state.has_baggage && getCurrentStepKey() === 'baggage') {
            setStepByKey(getNextStepKey('baggage') || 'contact');
        }
        if (skipOffersStep) {
            var offersTab = root.querySelector('.booking-step-tab[data-step-key="offers"]');
            if (offersTab && offersTab.closest('li')) {
                offersTab.closest('li').classList.add('hidden');
            }
            if (getCurrentStepKey() === 'offers') {
                setStepByKey(getNextStepKey('offers') || 'contact');
            }
        }
    }

    function syncBaggageChoiceFromUi() {
        if (skipBaggageStep) {
            state.has_baggage = false;
            updateBaggageStepAvailability();
            return;
        }
        var selected = root.querySelector('input[name="booking_has_baggage_ui"]:checked');
        state.has_baggage = selected ? selected.value === 'yes' : true;
        updateBaggageStepAvailability();
    }

    function showRouteDetailsLoading() {
        if (bookingSplitMapV2) return;
        var banner = root.querySelector('[data-route-details-banner]');
        var loading = root.querySelector('[data-route-details-loading]');
        var stats = root.querySelector('[data-route-details-stats]');
        if (!banner || !loading) return;
        banner.classList.remove('hidden');
        banner.setAttribute('aria-busy', 'true');
        loading.classList.remove('hidden');
        loading.classList.add('flex');
        if (stats) stats.classList.add('hidden');
    }

    function renderRouteDetailsStats(kmStr, minStr) {
        var banner = root.querySelector('[data-route-details-banner]');
        var loading = root.querySelector('[data-route-details-loading]');
        var stats = root.querySelector('[data-route-details-stats]');
        var kmEl = root.querySelector('[data-route-details-km]');
        var minEl = root.querySelector('[data-route-details-min]');
        renderTripDistanceSummary();
        if (!bookingSplitMapV2) {
        if (loading) {
            loading.classList.add('hidden');
            loading.classList.remove('flex');
        }
        if (kmEl) kmEl.textContent = String(kmStr) + ' km';
        if (minEl) {
            var minsNum = Math.max(0, parseInt(String(minStr), 10) || 0);
            var hrs = Math.floor(minsNum / 60);
            var restM = minsNum % 60;
            var durLabel;
            if (hrs <= 0) durLabel = restM + ' min';
            else if (restM <= 0) durLabel = hrs + ' u';
            else durLabel = hrs + ' u ' + restM + ' min';
            minEl.textContent = '± ' + durLabel;
        }
        if (stats) stats.classList.remove('hidden');
        if (banner) {
            banner.classList.remove('hidden');
            banner.setAttribute('aria-busy', 'false');
        }
        }
    }

    function renderRouteDetailsText(text) {
        var banner = root.querySelector('[data-route-details-banner]');
        renderTripDistanceSummary();
        if (bookingSplitMapV2) {
            if (banner) banner.classList.add('hidden');
            return;
        }
        var loading = root.querySelector('[data-route-details-loading]');
        var stats = root.querySelector('[data-route-details-stats]');
        var kmEl = root.querySelector('[data-route-details-km]');
        var minEl = root.querySelector('[data-route-details-min]');
        if (!banner) return;
        var normalized = String(text || '').trim();
        if (loading) {
            loading.classList.add('hidden');
            loading.classList.remove('flex');
        }
        if (stats) stats.classList.add('hidden');
        if (kmEl) kmEl.textContent = '—';
        if (minEl) minEl.textContent = '—';
        banner.classList.toggle('hidden', normalized === '');
        banner.setAttribute('aria-busy', 'false');
    }

    function moveBookingStepIndicator() {
        var nav = root.querySelector('[data-booking-steps-nav]');
        var indicator = root.querySelector('.booking-step-tab-indicator');
        if (!nav || !indicator) return;
        var activeTab = nav.querySelector('.booking-step-tab[data-step-index="' + state.step + '"]');
        if (!activeTab || activeTab.offsetParent === null) {
            indicator.classList.remove('is-ready');
            return;
        }
        var navRect = nav.getBoundingClientRect();
        var tabRect = activeTab.getBoundingClientRect();
        var x = tabRect.left - navRect.left;
        var y = tabRect.bottom - navRect.top - 3;
        indicator.style.width = tabRect.width + 'px';
        indicator.style.transform = 'translate(' + x + 'px, ' + y + 'px)';
        indicator.classList.add('is-ready');
    }
    var bookingStepIndicatorResizeQueued = false;
    window.addEventListener('resize', function() {
        if (bookingStepIndicatorResizeQueued) return;
        bookingStepIndicatorResizeQueued = true;
        window.requestAnimationFrame(function() {
            bookingStepIndicatorResizeQueued = false;
            moveBookingStepIndicator();
        });
    });

    function setStep(nextStep, options) {
        options = options || {};
        if (bookingNoVehicles) {
            nextStep = 1;
        }
        var intendedIndex = Math.max(1, Math.min(stepOrder.length, nextStep)) - 1;
        var intendedKey = stepOrder[intendedIndex] || '';
        if (skipOffersStep && intendedKey === 'offers') {
            var skipTo = (nextStep >= state.step)
                ? getNextStepKey('offers')
                : getPrevStepKey('offers');
            if (skipTo) {
                setStepByKey(skipTo, options);
                return;
            }
        }
        var previousStep = state.step;
        state.step = Math.max(1, Math.min(stepOrder.length, nextStep));
        if (bookingNoVehicles) {
            state.maxStep = 1;
        }
        var stepDirection = state.step >= previousStep ? 'forward' : 'backward';
        if (typeof root._hideAllBookingSuggestionPanels === 'function') {
            root._hideAllBookingSuggestionPanels();
        }
        var currentStepKey = getCurrentStepKey();
        var panelsShell = root.querySelector('[data-booking-step-panels-shell]');
        if (panelsShell) {
            panelsShell.setAttribute('data-step-direction', stepDirection);
        }
        root.querySelectorAll('[data-step-panel]').forEach(function(panel) {
            panel.classList.toggle('hidden', panel.getAttribute('data-step-panel') !== currentStepKey);
        });
        root.querySelectorAll('.booking-step-tab').forEach(function(tab) {
            var tabStepIndex = parseInt(tab.getAttribute('data-step-index'), 10);
            var active = tabStepIndex === state.step;
            var reachable = tabStepIndex <= state.maxStep;
            tab.classList.toggle('font-semibold', active || reachable);
            tab.classList.toggle('text-heading', reachable);
            tab.classList.toggle('text-fg-brand', false);
            tab.classList.toggle('active', active);
            tab.classList.toggle('font-medium', !active && !reachable);
            tab.classList.toggle('text-body', !reachable);
            tab.classList.toggle('booking-step-tab--reachable', reachable);
            tab.classList.toggle('booking-step-tab--filled', reachable);
            tab.classList.toggle('hover:text-fg-brand', false);
            tab.classList.toggle('transition-colors', reachable);
            tab.style.backgroundColor = 'transparent';
            tab.style.cursor = reachable ? 'pointer' : 'default';
            tab.setAttribute('tabindex', reachable ? '0' : '-1');
            if (active) {
                tab.style.borderBottomColor = activeTabColor;
                tab.style.borderColor = activeTabColor;
            } else {
                tab.style.borderBottomColor = 'transparent';
                tab.style.borderColor = 'transparent';
            }
            // Ingevuld = wit (skin-tekst); niet bereikt = grijs. Navigatie tussen ingevulde tabs blijft mogelijk.
            tab.style.color = reachable
                ? 'var(--booking-skin-text, #f3f6fb)'
                : 'var(--booking-skin-muted, #9aa8bd)';
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.setAttribute('aria-disabled', reachable ? 'false' : 'true');
        });
        updateBookingStepSelectOptions();
        syncBookingPanelsMinHeight();
        var nextBtn = root.querySelector('[data-booking-next]');
        if (nextBtn && !bookingSubmitted) {
            if (currentStepKey === 'confirm') {
                nextBtn.textContent = (config.texts && config.texts.submit_button_text ? config.texts.submit_button_text : 'Boeking versturen');
                nextBtn.classList.add('booking-next--final');
                nextBtn.classList.remove('booking-next-default');
            } else {
                nextBtn.textContent = 'Verder';
                nextBtn.classList.remove('booking-next--final');
                nextBtn.classList.add('booking-next-default');
            }
            nextBtn.style.borderColor = '';
            nextBtn.style.color = '';
            nextBtn.style.backgroundColor = '';
        } else if (nextBtn && bookingSubmitted) {
            applyBookingSubmittedNavState();
        }
        var prevBtn = root.querySelector('[data-booking-prev]');
        if (prevBtn && !bookingSubmitted) prevBtn.style.visibility = state.step === 1 ? 'hidden' : 'visible';
        if (currentStepKey === 'trip') {
            scheduleRouteIconAlignment();
            window.requestAnimationFrame(function() {
                refreshPickupDatetimeMin();
                syncPickupDatetimeFutureValidation();
            });
        }
        if (currentStepKey === 'confirm') {
            window.requestAnimationFrame(function() {
                updateSummaryRouteMap();
                if (bookingSplitMapV2) {
                    refreshLiveRouteMap();
                }
                window.requestAnimationFrame(function() {
                    if (!bookingSplitMapV2) {
                        updateSummaryRouteMap();
                    }
                    scheduleConfirmWireframeMapHeightSync();
                });
            });
        } else if (bookingSplitMapV2) {
            resetConfirmWireframeMapHeights();
            triggerLiveRouteMapResize();
        }
        if (!options.skipScroll) {
            window.requestAnimationFrame(function() {
                scrollConfiguratorIntoView();
            });
        }
        if (bookingSplitMapV2 && currentStepKey !== 'confirm') {
            window.requestAnimationFrame(function() {
                triggerLiveRouteMapResize();
            });
        }
        moveBookingStepIndicator();
        window.requestAnimationFrame(function() {
            moveBookingStepIndicator();
            syncBookingPanelsMinHeight();
        });
    }

    /**
     * Desktop: elk stap-paneel minstens zo hoog als de hoogste formulierstap,
     * zodat de kaart naast de module stabiel blijft. Bevestiging telt niet mee.
     * Mobiel: geen min-hoogte — korte stappen mogen inklappen (geen lege ruimte).
     */
    function syncBookingPanelsMinHeight() {
        var shell = root.querySelector('[data-booking-step-panels-shell]');
        if (!shell) {
            return;
        }

        var isMobile = window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches;
        if (isMobile) {
            shell.style.removeProperty('--booking-panels-min-height');
            shell.style.minHeight = '';
            return;
        }

        var panels = root.querySelectorAll('[data-step-panel]');
        if (!panels.length) {
            return;
        }

        var maxHeight = 0;
        var measured = [];

        panels.forEach(function(panel) {
            var key = panel.getAttribute('data-step-panel') || '';
            // Bevestiging heeft o.a. kaart/samenvatting en mag de basis-minhoogte niet opblazen.
            if (key === 'confirm') {
                return;
            }
            var wasHidden = panel.classList.contains('hidden');
            var restore = null;
            if (wasHidden) {
                restore = {
                    visibility: panel.style.visibility,
                    position: panel.style.position,
                    left: panel.style.left,
                    right: panel.style.right,
                    pointerEvents: panel.style.pointerEvents,
                    zIndex: panel.style.zIndex,
                };
                panel.classList.remove('hidden');
                panel.style.visibility = 'hidden';
                panel.style.position = 'absolute';
                panel.style.left = '0';
                panel.style.right = '0';
                panel.style.pointerEvents = 'none';
                panel.style.zIndex = '-1';
            }
            measured.push({ panel: panel, wasHidden: wasHidden, restore: restore });
            maxHeight = Math.max(maxHeight, Math.ceil(panel.getBoundingClientRect().height));
        });

        measured.forEach(function(entry) {
            if (!entry.wasHidden || !entry.restore) {
                return;
            }
            entry.panel.classList.add('hidden');
            entry.panel.style.visibility = entry.restore.visibility;
            entry.panel.style.position = entry.restore.position;
            entry.panel.style.left = entry.restore.left;
            entry.panel.style.right = entry.restore.right;
            entry.panel.style.pointerEvents = entry.restore.pointerEvents;
            entry.panel.style.zIndex = entry.restore.zIndex;
        });

        if (maxHeight > 0) {
            shell.style.setProperty('--booking-panels-min-height', maxHeight + 'px');
            shell.style.minHeight = maxHeight + 'px';
        }
    }

    var bookingPanelsMinHeightResizeQueued = false;
    window.addEventListener('resize', function() {
        if (bookingPanelsMinHeightResizeQueued) return;
        bookingPanelsMinHeightResizeQueued = true;
        window.requestAnimationFrame(function() {
            bookingPanelsMinHeightResizeQueued = false;
            syncBookingPanelsMinHeight();
        });
    });

    function updateQty(target, delta, max) {
        var chunks = (target || '').split('.');
        if (chunks.length !== 2) return;
        var bag = chunks[0];
        var key = chunks[1];
        if (!state[bag]) state[bag] = {};
        var current = parseInt(state[bag][key] || 0, 10);
        var next = current + delta;
        if (next < 0) next = 0;
        if (typeof max === 'number' && max >= 0) next = Math.min(max, next);
        state[bag][key] = next;
        var display = root.querySelector('[data-qty-display="' + target + '"]');
        if (display) display.textContent = String(next);
    }

    function syncStateFromFields() {
        root.querySelectorAll('[data-field]').forEach(function(field) {
            var key = field.getAttribute('data-field');
            if (!key) return;
            if (field.type === 'checkbox') {
                state[key] = !!field.checked;
            } else {
                state[key] = field.value || '';
            }
        });
        state.stopovers = Array.from(root.querySelectorAll('[data-stopover-input]'))
            .map(function(input) { return (input.value || '').trim(); })
            .filter(function(v) { return v !== ''; });
        var passengerDisplay = root.querySelector('[data-passengers-display]');
        if (passengerDisplay) passengerDisplay.textContent = String(state.passengers);
        var summaryPassengers = root.querySelector('[data-summary-passengers]');
        if (summaryPassengers) summaryPassengers.textContent = String(state.passengers);
        var summaryConfirmPassengers = root.querySelector('[data-summary-confirm-passengers]');
        if (summaryConfirmPassengers) {
            var pcc = parseInt(state.passengers || 1, 10);
            summaryConfirmPassengers.textContent = pcc + ' ' + (pcc === 1 ? 'passagier' : 'passagiers');
        }
        syncStopoverHint();
        syncRouteFieldLabels();
        syncReturnTripUi();
        syncDateTimePlaceholder();
        syncBaggageChoiceFromUi();
        syncPickupDatetimeFutureValidation();
    }

    function formatDateTimeLocalValueFromDate(d) {
        var pad = function(n) { return n < 10 ? '0' + n : '' + n; };
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function parseLocalDateTimeMs(str) {
        if (!str || typeof str !== 'string') return NaN;
        var m = str.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/);
        if (!m) return NaN;
        return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4]), Number(m[5]), 0, 0).getTime();
    }

    function refreshPickupDatetimeMin() {
        var input = root.querySelector('[data-field="pickup_at"]');
        if (!input || input.disabled) return;
        input.setAttribute('min', formatDateTimeLocalValueFromDate(new Date()));
    }

    function syncPickupDatetimeFutureValidation() {
        var input = root.querySelector('[data-field="pickup_at"]');
        var errEl = root.querySelector('[data-pickup-datetime-future-error]');
        var missingPickErr = root.querySelector('[data-booking-field-error="pickup_at"]');
        if (!input || !errEl) return;
        var v = String(input.value || '').trim();
        if (!v) {
            errEl.classList.add('hidden');
            input.classList.remove('booking-datetime-input--past-invalid');
            return;
        }
        var t = parseLocalDateTimeMs(v);
        if (isNaN(t)) {
            errEl.classList.add('hidden');
            input.classList.remove('booking-datetime-input--past-invalid');
            return;
        }
        if (t < Date.now()) {
            errEl.classList.remove('hidden');
            input.classList.add('booking-datetime-input--past-invalid');
            if (missingPickErr) {
                missingPickErr.textContent = '';
                missingPickErr.classList.add('hidden');
            }
            input.classList.remove('booking-field-input--error');
        } else {
            errEl.classList.add('hidden');
            input.classList.remove('booking-datetime-input--past-invalid');
        }
    }

    function syncStopoverHint() {
        var list = root.querySelector('[data-stopovers-list]');
        var hint = root.querySelector('[data-stopover-text]');
        if (!list) return;
        var hasStops = list.children.length > 0;
        if (hint) {
            hint.classList.toggle('hidden', hasStops);
        }
        indexStopoverRows();
        syncStopoverDragHandles();
        renderRouteIcons(list.children.length);
        syncRouteFieldLabels();
    }

    function getStopoverCount() {
        var list = root.querySelector('[data-stopovers-list]');
        return list ? list.children.length : 0;
    }

    function canAddStopover() {
        return getStopoverCount() < state.maxStopovers;
    }

    function isBookingModuleVisible() {
        if (!root || !root.isConnected) return false;
        return root.getClientRects().length > 0;
    }

    function scheduleRouteIconAlignment() {
        window.requestAnimationFrame(function() {
            window.requestAnimationFrame(syncRouteIconAlignment);
        });
    }

    function syncRouteIconAlignment() {
        if (!isBookingModuleVisible()) return;

        var wrap = root.querySelector('.booking-route-wrap');
        var iconsRoot = wrap ? wrap.querySelector('[data-route-icons-list]') : null;
        var fieldsRoot = wrap ? wrap.querySelector('.booking-route-fields') : null;
        if (!wrap || !iconsRoot || !fieldsRoot) return;

        var orderedFieldRows = [];
        var pickupField = fieldsRoot.querySelector('[data-route-row="pickup"]');
        var middleField = fieldsRoot.querySelector('[data-route-row="middle"]');
        var stopFields = Array.from(fieldsRoot.querySelectorAll('[data-route-row="stopover"]'));
        var dropoffField = fieldsRoot.querySelector('[data-route-row="dropoff"]');

        if (pickupField) orderedFieldRows.push(pickupField);
        if (middleField) orderedFieldRows.push(middleField);
        orderedFieldRows = orderedFieldRows.concat(stopFields);
        if (dropoffField) orderedFieldRows.push(dropoffField);

        var iconRows = Array.from(iconsRoot.querySelectorAll('.booking-route-icon-row'));
        var connectors = Array.from(iconsRoot.querySelectorAll('.booking-route-icon-connector'));
        if (!iconRows.length || !orderedFieldRows.length) return;

        var baseRect = iconsRoot.getBoundingClientRect();
        var centers = [];

        orderedFieldRows.forEach(function(fieldRow, index) {
            var iconRow = iconRows[index];
            if (!iconRow) return;
            var alignEl = fieldRow.querySelector('[data-route-icon-align-target]') || fieldRow;
            var fieldRect = alignEl.getBoundingClientRect();
            var center = (fieldRect.top - baseRect.top) + (fieldRect.height / 2);
            centers.push(center);
            iconRow.style.top = Math.max(0, center - 12).toFixed(2) + 'px';
        });

        for (var i = 0; i < connectors.length; i += 1) {
            var fromCenter = centers[i];
            var toCenter = centers[i + 1];
            var connector = connectors[i];
            if (typeof fromCenter !== 'number' || typeof toCenter !== 'number') continue;
            var top = fromCenter + 12 + 6;
            var bottom = toCenter - 12 - 6;
            var height = Math.max(8, bottom - top);
            connector.style.top = top.toFixed(2) + 'px';
            connector.style.height = height.toFixed(2) + 'px';
        }

        iconsRoot.style.height = Math.max(fieldsRoot.offsetHeight, 24) + 'px';
    }

    function renderRouteIcons(stopCount) {
        var iconsRoot = root.querySelector('[data-route-icons-list]');
        if (!iconsRoot) return;
        var allowAddStopover = canAddStopover();
        var rows = ['pickup', 'add'];
        for (var i = 0; i < stopCount; i += 1) rows.push('stop');
        rows.push('dropoff');

        var html = '';
        var stopIndex = 0;
        rows.forEach(function(type, idx) {
            var rowClass = type === 'add' ? 'booking-route-icon-row booking-route-icon-row--middle' : 'booking-route-icon-row booking-route-icon-row--field';
            if (type === 'pickup') {
                html += '<div class="' + rowClass + '" data-route-icon-row="pickup">';
            } else if (type === 'dropoff') {
                html += '<div class="' + rowClass + '" data-route-icon-row="dropoff">';
            } else if (type === 'stop') {
                html += '<div class="' + rowClass + '" data-route-icon-row="stopover" data-route-icon-index="' + stopIndex + '">';
                stopIndex += 1;
            } else if (type === 'add') {
                html += '<div class="' + rowClass + '" data-route-icon-row="middle">';
            } else {
                html += '<div class="' + rowClass + '">';
            }
            if (type === 'pickup') {
                html += '<svg class="w-6 h-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="7" stroke="currentColor" stroke-width="2.5"/></svg>';
            } else if (type === 'add') {
                var addBtnStateClass = allowAddStopover ? '' : ' opacity-40 cursor-not-allowed';
                var addBtnDisabledAttr = allowAddStopover ? '' : ' disabled aria-disabled="true"';
                html += '<button type="button" class="booking-stopover-toggle inline-flex items-center justify-center rounded-full border border-current bg-transparent' + addBtnStateClass + '" aria-label="Tussenstop toevoegen"' + addBtnDisabledAttr + '><svg class="booking-stopover-toggle-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v14m-7-7h14"/></svg></button>';
            } else if (type === 'stop') {
                html += '<svg class="w-6 h-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a7 7 0 0 0-7 7c0 5.4 7 13 7 13s7-7.6 7-13a7 7 0 0 0-7-7Zm0 10a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z"/></svg>';
            } else {
                html += '<svg class="w-6 h-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a7 7 0 0 0-7 7c0 5.4 7 13 7 13s7-7.6 7-13a7 7 0 0 0-7-7Zm0 10a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z"/></svg>';
            }
            html += '</div>';
            if (idx < rows.length - 1) {
                html += '<span class="booking-route-icon-connector"></span>';
            }
        });
        iconsRoot.innerHTML = html;
        syncRouteIconAlignment();
    }

    function createStopoverRow(value) {
        var row = document.createElement('div');
        row.className = 'relative booking-route-field-row booking-stopover-row';
        row.setAttribute('data-route-row', 'stopover');
        row.innerHTML =
            '<span class="absolute left-5 top-1/2 -translate-y-1/2 text-fg-brand text-base font-semibold leading-none pointer-events-none" data-route-field-label>stop</span>' +
            '<input type="text" style="padding-left: 70px; padding-right: 4.5rem;" class="booking-route-input-short bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-lg focus:ring-brand focus:border-brand block w-full py-3.5 shadow-xs placeholder:text-body" data-stopover-input placeholder="tussenstop adres">' +
            '<span class="booking-stopover-drag text-fg-brand" data-stopover-drag draggable="true" role="button" tabindex="0" aria-label="Sleep om volgorde te wijzigen" title="Sleep om volgorde te wijzigen">' +
                '<svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" draggable="false"><path d="M7 4a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 7 4Zm0 6a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 7 10Zm0 6a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 7 16Zm8.5-12a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 15.5 4Zm0 6a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 15.5 10Zm0 6a1.25 1.25 0 1 1-2.5 0A1.25 1.25 0 0 1 15.5 16Z"/></svg>' +
            '</span>' +
            '<button type="button" class="booking-stopover-remove absolute right-2 top-1/2 -translate-y-1/2 inline-flex items-center justify-center w-7 h-7 rounded-md text-fg-brand hover:bg-neutral-secondary-soft" aria-label="Verwijder tussenstop">×</button>';
        var input = row.querySelector('[data-stopover-input]');
        if (input) input.value = value || '';
        return row;
    }

    function getStopoverRows() {
        var list = root.querySelector('[data-stopovers-list]');
        return list ? Array.from(list.querySelectorAll('[data-route-row="stopover"]')) : [];
    }

    function indexStopoverRows() {
        getStopoverRows().forEach(function(row, index) {
            row.setAttribute('data-stopover-index', String(index));
        });
    }

    function syncStopoverDragHandles() {
        var stopRows = getStopoverRows();
        var sortable = stopRows.length > 1;
        stopRows.forEach(function(row) {
            row.setAttribute('data-stopover-sortable', sortable ? '1' : '0');
        });
    }

    function permuteStopoversGeoToDom() {
        var stopRows = getStopoverRows();
        var oldGeo = Array.isArray(state.stopovers_geo) ? state.stopovers_geo.slice() : [];
        state.stopovers_geo = stopRows.map(function(row) {
            var oldIndex = parseInt(row.getAttribute('data-stopover-index'), 10);
            if (Number.isNaN(oldIndex)) return null;
            return oldGeo[oldIndex] || null;
        });
        indexStopoverRows();
    }

    function afterStopoverOrderChanged() {
        permuteStopoversGeoToDom();
        syncStateFromFields();
        state.summary_route_polyline = '';
        liveRouteCalcLastSignature = '';
        liveRouteMapRenderSignature = '';
        snapshotRouteAddressInputs();
        scheduleRouteIconAlignment();
        if (bookingSplitMapV2) {
            ensureLiveMapRouteReady();
        } else if (window.__nexataxiBookingRouteCalc) {
            window.__nexataxiBookingRouteCalc();
        } else {
            requestQuotes();
        }
    }

    function bindStopoverSortable() {
        var list = root.querySelector('[data-stopovers-list]');
        if (!list || list.getAttribute('data-stopover-sort-bound') === '1') return;
        list.setAttribute('data-stopover-sort-bound', '1');
        var drag = null;

        function placeRowAtPointer(row, clientY) {
            var others = getStopoverRows().filter(function(item) { return item !== row; });
            var inserted = false;
            for (var i = 0; i < others.length; i += 1) {
                var rect = others[i].getBoundingClientRect();
                if (clientY < rect.top + (rect.height / 2)) {
                    list.insertBefore(row, others[i]);
                    inserted = true;
                    break;
                }
            }
            if (!inserted) list.appendChild(row);
            syncRouteFieldLabels();
            scheduleRouteIconAlignment();
        }

        function restoreStartOrder(startOrder) {
            if (!startOrder || !startOrder.length) return;
            startOrder.forEach(function(row) {
                list.appendChild(row);
            });
        }

        function orderChanged(startOrder) {
            var now = getStopoverRows();
            return now.length !== startOrder.length || now.some(function(row, i) { return row !== startOrder[i]; });
        }

        function startDrag(row, pointerId) {
            indexStopoverRows();
            drag = {
                row: row,
                pointerId: pointerId,
                startOrder: getStopoverRows().slice(),
                bodySelect: document.body.style.userSelect,
                bodyCursor: document.body.style.cursor
            };
            row.classList.add('is-dragging');
            document.body.style.userSelect = 'none';
            document.body.style.cursor = 'grabbing';
        }

        function onHtml5DragOver(e) {
            if (!drag) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            placeRowAtPointer(drag.row, e.clientY);
        }

        function onPointerMove(e) {
            if (!drag || e.pointerId !== drag.pointerId) return;
            e.preventDefault();
            placeRowAtPointer(drag.row, e.clientY);
        }

        function finishDrag(commit) {
            if (!drag) return;
            var session = drag;
            drag = null;
            document.removeEventListener('pointermove', onPointerMove);
            document.removeEventListener('pointerup', onPointerUp);
            document.removeEventListener('pointercancel', onPointerCancel);
            document.removeEventListener('dragover', onHtml5DragOver);
            session.row.classList.remove('is-dragging');
            document.body.style.userSelect = session.bodySelect || '';
            document.body.style.cursor = session.bodyCursor || '';
            if (commit && orderChanged(session.startOrder)) {
                afterStopoverOrderChanged();
            } else {
                if (!commit) restoreStartOrder(session.startOrder);
                scheduleRouteIconAlignment();
            }
        }

        function onPointerUp(e) {
            if (!drag || e.pointerId !== drag.pointerId) return;
            finishDrag(true);
        }

        function onPointerCancel(e) {
            if (!drag || e.pointerId !== drag.pointerId) return;
            finishDrag(false);
        }

        list.addEventListener('pointerdown', function(e) {
            var handle = e.target.closest('[data-stopover-drag]');
            if (!handle || !list.contains(handle)) return;
            if (e.pointerType !== 'touch' && e.pointerType !== 'pen') return;
            if (e.button != null && e.button !== 0) return;
            var row = handle.closest('[data-route-row="stopover"]');
            if (!row || row.getAttribute('data-stopover-sortable') !== '1') return;
            e.preventDefault();
            e.stopPropagation();
            startDrag(row, e.pointerId);
            try {
                handle.setPointerCapture(e.pointerId);
            } catch (err) {}
            document.addEventListener('pointermove', onPointerMove, { passive: false });
            document.addEventListener('pointerup', onPointerUp);
            document.addEventListener('pointercancel', onPointerCancel);
        });

        list.addEventListener('dragstart', function(e) {
            var handle = e.target.closest('[data-stopover-drag]');
            if (!handle || !list.contains(handle)) return;
            var row = handle.closest('[data-route-row="stopover"]');
            if (!row || row.getAttribute('data-stopover-sortable') !== '1') {
                e.preventDefault();
                return;
            }
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', 'stopover');
                try {
                    e.dataTransfer.setDragImage(row, 24, 24);
                } catch (err) {}
            }
            startDrag(row, null);
            document.addEventListener('dragover', onHtml5DragOver);
        });

        list.addEventListener('dragover', onHtml5DragOver);

        list.addEventListener('drop', function(e) {
            if (!drag) return;
            e.preventDefault();
            placeRowAtPointer(drag.row, e.clientY);
            finishDrag(true);
        });

        list.addEventListener('dragend', function() {
            if (drag) finishDrag(true);
        });
    }

    function addStopover(initialValue) {
        var list = root.querySelector('[data-stopovers-list]');
        if (!list || !canAddStopover()) return false;
        list.appendChild(createStopoverRow(initialValue || ''));
        syncStateFromFields();
        setupStopoverAutocompletes();
        window.requestAnimationFrame(syncBookingPanelsMinHeight);
        return true;
    }

    function applyStateToFields() {
        root.querySelectorAll('[data-field]').forEach(function(field) {
            var key = field.getAttribute('data-field');
            if (!key || state[key] === undefined) return;
            if (field.type === 'checkbox') {
                field.checked = !!state[key];
            } else {
                field.value = state[key] != null ? String(state[key]) : '';
            }
        });
        var stopList = root.querySelector('[data-stopovers-list]');
        if (stopList) {
            stopList.innerHTML = '';
            (state.stopovers || []).forEach(function(s) {
                stopList.appendChild(createStopoverRow(s));
            });
        }
        var passengerDisplay = root.querySelector('[data-passengers-display]');
        if (passengerDisplay) passengerDisplay.textContent = String(state.passengers);
        var summaryPassengers = root.querySelector('[data-summary-passengers]');
        if (summaryPassengers) summaryPassengers.textContent = String(state.passengers);
        root.querySelectorAll('[data-qty-display]').forEach(function(el) {
            var target = el.getAttribute('data-qty-display');
            if (!target) return;
            var chunks = target.split('.');
            if (chunks.length !== 2) return;
            var bag = chunks[0];
            var key = chunks[1];
            var qty = 0;
            if (bag === 'baggage' && state.baggage) {
                qty = parseInt(state.baggage[key] || 0, 10);
            } else if (bag === 'special_baggage' && state.special_baggage) {
                qty = parseInt(state.special_baggage[key] || 0, 10);
            }
            el.textContent = String(qty);
        });
        if (!skipBaggageStep) {
            var yn = state.has_baggage ? 'yes' : 'no';
            root.querySelectorAll('input[name="booking_has_baggage_ui"]').forEach(function(r) {
                r.checked = r.value === yn;
            });
        }
        syncStopoverHint();
        syncRouteFieldLabels();
        syncReturnTripUi();
        syncDateTimePlaceholder();
        syncBaggageChoiceFromUi();
        syncPickupDatetimeFutureValidation();
        root.querySelectorAll('[data-field="pickup_address"], [data-field="dropoff_address"]').forEach(function(routeInput) {
            var hasValue = String(routeInput.value || '').trim() !== '';
            routeInput.classList.toggle('is-selected', hasValue);
            var wrap = routeInput.closest('[data-route-icon-align-target]');
            if (wrap) wrap.classList.toggle('has-address-value', hasValue);
        });
        if (root._bindAllRouteAddressInputs) root._bindAllRouteAddressInputs();
        setupStopoverAutocompletes();
    }

    function setupStopoverAutocompletes() {
        /* Stopover-velden gebruiken dezelfde snelle typeahead als pickup/dropoff (setupAddressTypeaheadFallback).
           Bij nieuwe tussenstop de typeahead opnieuw binden via root._bindAllRouteAddressInputs(). */
        if (root._bindAllRouteAddressInputs) {
            root._bindAllRouteAddressInputs();
        }
    }

    function syncReturnTripUi() {
        var returnTripEnabled = !!state.return_trip;
        var returnInput = root.querySelector('[data-field="return_at"]');
        var returnPlaceholder = root.querySelector('[data-datetime-placeholder-for="return_at"]');
        var returnWrap = root.querySelector('.booking-return-datetime-wrap');
        if (!returnInput) return;
        returnInput.disabled = !returnTripEnabled;
        if (returnWrap) {
            returnWrap.classList.toggle('booking-return-readonly', !returnTripEnabled);
        }
        if (!returnTripEnabled) {
            returnInput.value = '';
            state.return_at = '';
            clearFieldErrorFor('return_at');
            if (returnPlaceholder) {
                returnPlaceholder.textContent = returnInput.getAttribute('placeholder') || 'Selecteer datum en tijd';
            }
        }
        syncDateTimePlaceholder();
        renderTripDistanceSummary();
    }

    function syncDateTimePlaceholder() {
        root.querySelectorAll('[data-datetime-input]').forEach(function(input) {
            var targetKey = input.getAttribute('data-placeholder-target');
            if (!targetKey) return;
            var wrap = input.closest('[data-datetime-wrap]') || input.closest('.booking-datetime-wrap');
            var placeholder = root.querySelector('[data-datetime-placeholder-for="' + targetKey + '"]');
            var filled = root.querySelector('[data-datetime-filled-for="' + targetKey + '"]');
            var dateEl = root.querySelector('[data-datetime-date-for="' + targetKey + '"]');
            var timeEl = root.querySelector('[data-datetime-time-for="' + targetKey + '"]');
            var inputValue = String(input.value || '').trim();
            var hasValue = !!inputValue;
            var ms = hasValue ? parseLocalDateTimeMs(inputValue) : NaN;
            var valid = !isNaN(ms);
            var parsed = valid ? new Date(ms) : null;

            if (wrap) {
                wrap.classList.toggle('is-filled', valid);
            }
            if (placeholder) {
                placeholder.textContent = input.getAttribute('placeholder') || 'Selecteer datum en tijd';
                placeholder.classList.toggle('hidden', valid);
            }
            if (filled) {
                filled.classList.toggle('hidden', !valid);
            }
            if (valid && parsed) {
                var dd = String(parsed.getDate()).padStart(2, '0');
                var mm = String(parsed.getMonth() + 1).padStart(2, '0');
                var yyyy = String(parsed.getFullYear());
                var hh = String(parsed.getHours()).padStart(2, '0');
                var mi = String(parsed.getMinutes()).padStart(2, '0');
                if (dateEl) dateEl.textContent = dd + '-' + mm + '-' + yyyy;
                if (timeEl) timeEl.textContent = hh + ':' + mi;
            } else {
                if (dateEl) dateEl.textContent = '';
                if (timeEl) timeEl.textContent = '';
            }
        });
    }

    function setupBookingDateTimePickers() {
        if (root._bookingDtPickerReady) return;
        root._bookingDtPickerReady = true;

        var MONTH_NAMES = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
        var WEEKDAYS = ['Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za', 'Zo'];
        var MINUTE_STEP = 5;
        var activeInput = null;
        var viewYear = 0;
        var viewMonth = 0;
        var draftDate = null;
        var draftHour = 12;
        var draftMinute = 0;

        function pad2(n) {
            return n < 10 ? '0' + n : '' + n;
        }

        function startOfDay(d) {
            return new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0, 0);
        }

        function roundUpToStep(date) {
            var stepMs = MINUTE_STEP * 60 * 1000;
            var rounded = Math.ceil((date.getTime() + 1) / stepMs) * stepMs;
            return new Date(rounded);
        }

        function minAllowedDate(input) {
            var now = roundUpToStep(new Date());
            if (input && input.getAttribute('data-field') === 'return_at') {
                var pickup = root.querySelector('[data-field="pickup_at"]');
                var pickupMs = pickup ? parseLocalDateTimeMs(String(pickup.value || '').trim()) : NaN;
                if (!isNaN(pickupMs)) {
                    var afterPickup = new Date(pickupMs + 15 * 60 * 1000);
                    if (afterPickup.getTime() > now.getTime()) {
                        return afterPickup;
                    }
                }
            }
            return now;
        }

        var bookingDtThemeVars = [
            '--booking-cta',
            '--booking-cta-hover',
            '--booking-skin-line',
            '--booking-skin-input',
            '--booking-skin-card',
            '--booking-skin-text',
            '--booking-skin-muted'
        ];

        function getPopoverForWrap(wrap) {
            if (!wrap) return null;
            var popId = wrap.getAttribute('data-booking-dt-popover-id');
            if (popId) {
                var byId = document.getElementById(popId);
                if (byId) return byId;
            }
            return wrap.querySelector('[data-booking-dt-popover]');
        }

        function syncPopoverTheme(pop) {
            if (!pop || !root) return;
            var skin = root.getAttribute('data-booking-skin') || 'dark';
            pop.setAttribute('data-booking-skin', skin);
            pop.setAttribute('data-booking-dt-portaled', '1');
            var sourceStyles = window.getComputedStyle(root);
            bookingDtThemeVars.forEach(function(name) {
                var val = sourceStyles.getPropertyValue(name);
                if (val) {
                    pop.style.setProperty(name, val.trim());
                }
            });
        }

        function supportsPopoverApi(el) {
            return !!(el && typeof el.showPopover === 'function');
        }

        function isBookingPopoverOpen(pop) {
            if (!pop) return false;
            if (supportsPopoverApi(pop) && pop.hasAttribute('popover')) {
                try { return pop.matches(':popover-open'); } catch (e) { /* fall through */ }
            }
            return !pop.hidden;
        }

        function showBookingPopover(pop) {
            if (!pop) return;
            if (supportsPopoverApi(pop) && pop.hasAttribute('popover')) {
                try {
                    if (!pop.matches(':popover-open')) pop.showPopover();
                    return;
                } catch (e) { /* fall through */ }
            }
            pop.hidden = false;
        }

        function hideBookingPopover(pop) {
            if (!pop) return;
            if (supportsPopoverApi(pop) && pop.hasAttribute('popover')) {
                try {
                    if (pop.matches(':popover-open')) pop.hidePopover();
                    return;
                } catch (e) { /* fall through */ }
            }
            pop.hidden = true;
        }

        function ensurePopover(wrap) {
            var pop = getPopoverForWrap(wrap);
            if (pop) {
                if (pop.parentElement !== document.body) {
                    document.body.appendChild(pop);
                }
                if (supportsPopoverApi(pop) && !pop.hasAttribute('popover')) {
                    pop.removeAttribute('hidden');
                    pop.setAttribute('popover', 'manual');
                }
                syncPopoverTheme(pop);
                return pop;
            }
            pop = document.createElement('div');
            pop.className = 'booking-dt-popover';
            pop.setAttribute('data-booking-dt-popover', '');
            pop.setAttribute('data-booking-dt-portaled', '1');
            pop.setAttribute('role', 'dialog');
            pop.setAttribute('aria-modal', 'false');
            if (supportsPopoverApi(pop)) {
                pop.setAttribute('popover', 'manual');
            } else {
                pop.hidden = true;
            }
            var popId = 'booking-dt-popover-' + String(Math.random()).slice(2);
            pop.id = popId;
            wrap.setAttribute('data-booking-dt-popover-id', popId);
            pop.innerHTML =
                '<div class="booking-dt-popover__header">' +
                    '<button type="button" class="booking-dt-nav" data-dt-prev aria-label="Vorige maand">' +
                        '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12.5 4.5 7 10l5.5 5.5"/></svg>' +
                    '</button>' +
                    '<div class="booking-dt-popover__month" data-dt-month></div>' +
                    '<button type="button" class="booking-dt-nav" data-dt-next aria-label="Volgende maand">' +
                        '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="m7.5 4.5 5.5 5.5-5.5 5.5"/></svg>' +
                    '</button>' +
                '</div>' +
                '<div class="booking-dt-popover__body">' +
                    '<div class="booking-dt-cal">' +
                        '<div class="booking-dt-weekdays">' + WEEKDAYS.map(function(d) {
                            return '<div class="booking-dt-weekday">' + d + '</div>';
                        }).join('') + '</div>' +
                        '<div class="booking-dt-days" data-dt-days></div>' +
                    '</div>' +
                    '<div class="booking-dt-time">' +
                        '<div class="booking-dt-time-col" data-dt-hours>' +
                            '<div class="booking-dt-time-label">Uur</div>' +
                        '</div>' +
                        '<div class="booking-dt-time-col" data-dt-minutes>' +
                            '<div class="booking-dt-time-label">Min</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="booking-dt-popover__footer">' +
                    '<div class="booking-dt-footer-actions">' +
                        '<button type="button" class="booking-dt-footer-btn" data-dt-clear>Wissen</button>' +
                        '<button type="button" class="booking-dt-footer-btn" data-dt-now>Nu</button>' +
                    '</div>' +
                    '<button type="button" class="booking-dt-footer-btn booking-dt-footer-btn--done" data-dt-done>Klaar</button>' +
                '</div>';
            document.body.appendChild(pop);
            syncPopoverTheme(pop);
            return pop;
        }

        function closePicker() {
            if (!activeInput) return;
            var wrap = activeInput.closest('.booking-datetime-wrap');
            var pop = getPopoverForWrap(wrap);
            if (pop) hideBookingPopover(pop);
            if (wrap) wrap.classList.remove('is-picker-open');
            root.classList.remove('is-dt-picker-open');
            activeInput.setAttribute('aria-expanded', 'false');
            activeInput = null;
        }

        function commitDraft(input) {
            if (!input || !draftDate) return;
            var value = draftDate.getFullYear() + '-' + pad2(draftDate.getMonth() + 1) + '-' + pad2(draftDate.getDate()) +
                'T' + pad2(draftHour) + ':' + pad2(draftMinute);
            if (input.value === value) {
                syncDateTimePlaceholder();
                syncPickupDatetimeFutureValidation();
                return;
            }
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function positionPopover(wrap, pop) {
            if (!wrap || !pop) return;
            syncPopoverTheme(pop);
            pop.classList.remove('is-above');
            // Reset UA popover inset (inset:0) zonder !important die inline top/left blokkeert.
            pop.style.inset = 'auto';
            pop.style.margin = '0';
            var rect = wrap.getBoundingClientRect();
            var gap = 7;
            var vw = window.innerWidth || document.documentElement.clientWidth || 0;
            var isMobile = vw <= 639;
            if (isMobile) {
                pop.style.width = Math.max(0, rect.width) + 'px';
                pop.style.minWidth = '0';
                pop.style.maxWidth = 'none';
                pop.style.left = Math.max(0, rect.left) + 'px';
                pop.style.right = 'auto';
            } else {
                var popWidth = Math.min(Math.max(vw - 24, 0), Math.max(rect.width, 368));
                pop.style.width = popWidth + 'px';
                pop.style.minWidth = '23rem';
                pop.style.maxWidth = 'min(28rem, calc(100vw - 1.5rem))';
                var left = rect.right - popWidth;
                left = Math.max(12, Math.min(left, Math.max(12, vw - popWidth - 12)));
                pop.style.left = left + 'px';
                pop.style.right = 'auto';
            }
            var approxHeight = Math.min(420, Math.max(isMobile ? 280 : 320, pop.offsetHeight || (isMobile ? 300 : 360)));
            var spaceBelow = window.innerHeight - rect.bottom;
            if (spaceBelow < approxHeight && rect.top > spaceBelow) {
                pop.classList.add('is-above');
                pop.style.top = 'auto';
                pop.style.bottom = (window.innerHeight - rect.top + gap) + 'px';
            } else {
                pop.style.bottom = 'auto';
                pop.style.top = (rect.bottom + gap) + 'px';
            }
        }

        function renderCalendar(pop, input) {
            var daysEl = pop.querySelector('[data-dt-days]');
            var monthEl = pop.querySelector('[data-dt-month]');
            if (!daysEl || !monthEl) return;
            monthEl.textContent = MONTH_NAMES[viewMonth] + ' ' + viewYear;
            var first = new Date(viewYear, viewMonth, 1);
            var startOffset = (first.getDay() + 6) % 7; // Monday-first
            var gridStart = new Date(viewYear, viewMonth, 1 - startOffset);
            var today = startOfDay(new Date());
            var minDay = startOfDay(minAllowedDate(input));
            var selectedKey = draftDate
                ? draftDate.getFullYear() + '-' + pad2(draftDate.getMonth() + 1) + '-' + pad2(draftDate.getDate())
                : '';
            var html = '';
            for (var i = 0; i < 42; i++) {
                var cell = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
                var y = cell.getFullYear();
                var m = cell.getMonth();
                var d = cell.getDate();
                var key = y + '-' + pad2(m + 1) + '-' + pad2(d);
                var outside = m !== viewMonth;
                var isToday = startOfDay(cell).getTime() === today.getTime();
                var disabled = startOfDay(cell).getTime() < minDay.getTime();
                var selected = key === selectedKey;
                html += '<button type="button" class="booking-dt-day'
                    + (outside ? ' is-outside' : '')
                    + (isToday ? ' is-today' : '')
                    + (selected ? ' is-selected' : '')
                    + '" data-dt-day="' + key + '"'
                    + (disabled ? ' disabled' : '')
                    + ' aria-label="' + d + ' ' + MONTH_NAMES[m] + ' ' + y + '">'
                    + d
                    + '</button>';
            }
            daysEl.innerHTML = html;

            var prevBtn = pop.querySelector('[data-dt-prev]');
            if (prevBtn) {
                var prevMonthEnd = new Date(viewYear, viewMonth, 0);
                prevBtn.disabled = startOfDay(prevMonthEnd).getTime() < minDay.getTime();
            }
        }

        function isTimeDisabled(input, hour, minute) {
            if (!draftDate) return true;
            var candidate = new Date(draftDate.getFullYear(), draftDate.getMonth(), draftDate.getDate(), hour, minute, 0, 0);
            return candidate.getTime() < minAllowedDate(input).getTime();
        }

        function renderTime(pop, input) {
            var hoursEl = pop.querySelector('[data-dt-hours]');
            var minutesEl = pop.querySelector('[data-dt-minutes]');
            if (!hoursEl || !minutesEl) return;

            var hourHtml = '<div class="booking-dt-time-label">Uur</div>';
            for (var h = 0; h < 24; h++) {
                var hourDisabled = true;
                for (var probe = 0; probe < 60; probe += MINUTE_STEP) {
                    if (!isTimeDisabled(input, h, probe)) {
                        hourDisabled = false;
                        break;
                    }
                }
                hourHtml += '<button type="button" class="booking-dt-time-btn'
                    + (h === draftHour ? ' is-selected' : '')
                    + '" data-dt-hour="' + h + '"'
                    + (hourDisabled ? ' disabled' : '')
                    + '>' + pad2(h) + '</button>';
            }
            hoursEl.innerHTML = hourHtml;

            var minuteValues = [];
            for (var m = 0; m < 60; m += MINUTE_STEP) minuteValues.push(m);
            if (minuteValues.indexOf(draftMinute) === -1) {
                minuteValues.push(draftMinute);
                minuteValues.sort(function(a, b) { return a - b; });
            }
            var minuteHtml = '<div class="booking-dt-time-label">Min</div>';
            minuteValues.forEach(function(m) {
                minuteHtml += '<button type="button" class="booking-dt-time-btn'
                    + (m === draftMinute ? ' is-selected' : '')
                    + '" data-dt-minute="' + m + '"'
                    + (isTimeDisabled(input, draftHour, m) ? ' disabled' : '')
                    + '>' + pad2(m) + '</button>';
            });
            minutesEl.innerHTML = minuteHtml;

            window.requestAnimationFrame(function() {
                var selH = hoursEl.querySelector('.booking-dt-time-btn.is-selected');
                var selM = minutesEl.querySelector('.booking-dt-time-btn.is-selected');
                if (selH && typeof selH.scrollIntoView === 'function') {
                    selH.scrollIntoView({ block: 'nearest' });
                }
                if (selM && typeof selM.scrollIntoView === 'function') {
                    selM.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function renderAll(pop, input) {
            renderCalendar(pop, input);
            renderTime(pop, input);
            positionPopover(input.closest('.booking-datetime-wrap'), pop);
        }

        function openPicker(input) {
            if (!input || input.disabled) return;
            var wrap = input.closest('.booking-datetime-wrap');
            if (!wrap || wrap.classList.contains('booking-return-readonly')) return;
            if (activeInput === input) {
                closePicker();
                return;
            }
            closePicker();
            refreshPickupDatetimeMin();
            var pop = ensurePopover(wrap);
            activeInput = input;
            input.setAttribute('aria-expanded', 'true');
            wrap.classList.add('is-picker-open');
            root.classList.add('is-dt-picker-open');

            var ms = parseLocalDateTimeMs(String(input.value || '').trim());
            var base = !isNaN(ms) ? new Date(ms) : minAllowedDate(input);
            if (base.getTime() < minAllowedDate(input).getTime()) {
                base = minAllowedDate(input);
            }
            draftDate = startOfDay(base);
            draftHour = base.getHours();
            draftMinute = base.getMinutes();
            viewYear = draftDate.getFullYear();
            viewMonth = draftDate.getMonth();
            showBookingPopover(pop);
            renderAll(pop, input);
            if (!String(input.value || '').trim()) {
                commitDraft(input);
            }
        }

        root._openBookingDateTimePicker = openPicker;
        root._closeBookingDateTimePicker = closePicker;

        document.addEventListener('click', function(e) {
            if (!root.isConnected) return;
            var popBtn = e.target.closest('[data-booking-dt-popover] button');
            if (popBtn && activeInput) {
                e.preventDefault();
                e.stopPropagation();
                var pop = getPopoverForWrap(activeInput.closest('.booking-datetime-wrap'));
                if (!pop || !pop.contains(popBtn)) return;

                if (popBtn.hasAttribute('data-dt-prev')) {
                    viewMonth -= 1;
                    if (viewMonth < 0) { viewMonth = 11; viewYear -= 1; }
                    renderAll(pop, activeInput);
                    return;
                }
                if (popBtn.hasAttribute('data-dt-next')) {
                    viewMonth += 1;
                    if (viewMonth > 11) { viewMonth = 0; viewYear += 1; }
                    renderAll(pop, activeInput);
                    return;
                }
                if (popBtn.hasAttribute('data-dt-day')) {
                    var parts = String(popBtn.getAttribute('data-dt-day') || '').split('-');
                    if (parts.length === 3) {
                        draftDate = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]), 0, 0, 0, 0);
                        if (isTimeDisabled(activeInput, draftHour, draftMinute)) {
                            var bumped = minAllowedDate(activeInput);
                            if (startOfDay(bumped).getTime() === draftDate.getTime()) {
                                draftHour = bumped.getHours();
                                draftMinute = bumped.getMinutes();
                            } else {
                                draftHour = 0;
                                draftMinute = 0;
                                while (isTimeDisabled(activeInput, draftHour, draftMinute) && draftHour < 24) {
                                    draftMinute += MINUTE_STEP;
                                    if (draftMinute >= 60) { draftMinute = 0; draftHour += 1; }
                                }
                            }
                        }
                        commitDraft(activeInput);
                        renderAll(pop, activeInput);
                    }
                    return;
                }
                if (popBtn.hasAttribute('data-dt-hour')) {
                    draftHour = parseInt(popBtn.getAttribute('data-dt-hour'), 10) || 0;
                    if (isTimeDisabled(activeInput, draftHour, draftMinute)) {
                        draftMinute = 0;
                        while (isTimeDisabled(activeInput, draftHour, draftMinute) && draftMinute < 60) {
                            draftMinute += MINUTE_STEP;
                        }
                    }
                    commitDraft(activeInput);
                    renderAll(pop, activeInput);
                    return;
                }
                if (popBtn.hasAttribute('data-dt-minute')) {
                    draftMinute = parseInt(popBtn.getAttribute('data-dt-minute'), 10) || 0;
                    commitDraft(activeInput);
                    renderAll(pop, activeInput);
                    return;
                }
                if (popBtn.hasAttribute('data-dt-clear')) {
                    activeInput.value = '';
                    activeInput.dispatchEvent(new Event('input', { bubbles: true }));
                    activeInput.dispatchEvent(new Event('change', { bubbles: true }));
                    closePicker();
                    return;
                }
                if (popBtn.hasAttribute('data-dt-now')) {
                    var now = minAllowedDate(activeInput);
                    draftDate = startOfDay(now);
                    draftHour = now.getHours();
                    draftMinute = now.getMinutes();
                    viewYear = draftDate.getFullYear();
                    viewMonth = draftDate.getMonth();
                    commitDraft(activeInput);
                    renderAll(pop, activeInput);
                    return;
                }
                if (popBtn.hasAttribute('data-dt-done')) {
                    commitDraft(activeInput);
                    closePicker();
                }
                return;
            }

            if (e.target.closest('[data-booking-dt-popover]')) {
                return;
            }
            if (!e.target.closest('.booking-datetime-wrap') && activeInput) {
                closePicker();
            }
        }, true);

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && activeInput) {
                closePicker();
            }
        });

        function repositionOpenPicker() {
            if (!activeInput) return;
            var wrap = activeInput.closest('.booking-datetime-wrap');
            var pop = getPopoverForWrap(wrap);
            if (wrap && pop && isBookingPopoverOpen(pop)) positionPopover(wrap, pop);
        }

        window.addEventListener('resize', repositionOpenPicker);
        window.addEventListener('scroll', repositionOpenPicker, true);
    }

    function offersForDisplayMode() {
        var mode = state.offer_display_mode === 'person_range' ? 'person_range' : 'vehicle';
        return (state.offers || []).filter(function(offer) {
            var id = String(offer && offer.id ? offer.id : '');
            var isPersonRangeCard = id.indexOf('person_range_') === 0;
            return mode === 'person_range' ? isPersonRangeCard : !isPersonRangeCard;
        });
    }

    function renderOffers() {
        var list = root.querySelector('[data-offers-list]');
        var empty = root.querySelector('[data-offers-empty]');
        root.querySelectorAll('[data-baggage-van-upgrade-notice]').forEach(function(upgradeNotice) {
            if (state.baggage_van_upgrade) {
                upgradeNotice.textContent = baggageVanUpgradeMessage;
                upgradeNotice.classList.remove('hidden');
            } else {
                upgradeNotice.textContent = '';
                upgradeNotice.classList.add('hidden');
            }
        });
        if (!list) return;
        list.innerHTML = '';
        var visibleOffers = offersForDisplayMode();
        if (!visibleOffers.length) {
            if (empty) empty.classList.remove('hidden');
            return;
        }
        if (empty) empty.classList.add('hidden');
        visibleOffers.forEach(function(offer) {
            var active = state.selected_offer_id === offer.id;
            var card = document.createElement('div');
            card.className = 'booking-offer-card rounded-xl border-2 border-solid p-5 md:p-6 flex flex-col md:flex-row gap-4 items-center justify-between transition-all duration-200 bg-neutral-primary cursor-pointer ' + (active ? 'border-[color:var(--booking-cta,#f97316)] shadow-lg ring-2 ring-orange-500/40' : 'border-slate-300/60 dark:border-slate-600 shadow-xs');
            card.setAttribute('role', 'button');
            card.setAttribute('tabindex', '0');
            card.setAttribute('aria-pressed', active ? 'true' : 'false');
            card.setAttribute('data-offer-id', offer.id || '');
            var badge = state.offer_display_mode === 'person_range' ? '' : (offer.badge || '');
            card.innerHTML =
                '<div class="flex items-center gap-4 w-full md:w-auto">' +
                    (offer.image_url ? '<img src="' + offer.image_url + '" alt="' + (offer.title || '') + '" class="h-24 w-40 object-cover rounded-lg">' : '') +
                    '<div>' +
                        (badge ? '<div class="inline-flex mb-1 items-center rounded-full border border-slate-300/80 dark:border-slate-500/60 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:text-slate-200">' + badge + '</div>' : '') +
                        '<div class="text-2xl font-bold text-slate-900 dark:text-slate-100">' + (offer.title || '') + '</div>' +
                        '<ul class="text-sm text-slate-600 dark:text-slate-300">' + ((offer.features || []).map(function(f) { return '<li>✓ ' + f + '</li>'; }).join('')) + '</ul>' +
                    '</div>' +
                '</div>' +
                '<div class="text-right w-full md:w-auto">' +
                    (offer.old_price ? '<div class="text-sm font-medium text-slate-500 dark:text-slate-400">van <span style="text-decoration: line-through; text-decoration-thickness: 2px; text-decoration-color: rgb(244 63 94 / 0.8);">' + formatEuro(offer.old_price) + '</span></div>' : '') +
                    '<div class="booking-offer-price text-2xl font-bold tabular-nums text-heading whitespace-nowrap">' + formatEuro(offer.price) + '</div>' +
                '</div>';
            list.appendChild(card);
        });
    }

    function routeLabelForIndex(index) {
        var n = Math.max(0, parseInt(index, 10) || 0);
        var label = '';
        do {
            label = String.fromCharCode(65 + (n % 26)) + label;
            n = Math.floor(n / 26) - 1;
        } while (n >= 0);
        return label;
    }

    function buildRouteWaypoints() {
        var waypoints = [];
        var pickup = String(state.pickup_address || '').trim();
        if (pickup) {
            waypoints.push({
                type: 'pickup',
                address: pickup,
                lat: state.pickup_lat,
                lng: state.pickup_lng,
            });
        }
        if (getBookingModuleRoot()) {
            root.querySelectorAll('[data-stopover-input]').forEach(function(input, stopIndex) {
                var addr = String(input.value || '').trim();
                if (!addr) return;
                var geo = (state.stopovers_geo && state.stopovers_geo[stopIndex]) ? state.stopovers_geo[stopIndex] : null;
                waypoints.push({
                    type: 'stopover',
                    stopIndex: stopIndex,
                    address: addr,
                    lat: geo && geo.lat != null ? geo.lat : null,
                    lng: geo && geo.lng != null ? geo.lng : null,
                });
            });
        } else {
            var stops = (state.stopovers || []).filter(function(s) { return String(s || '').trim() !== ''; });
            stops.forEach(function(stop, stopIndex) {
                var geo = (state.stopovers_geo && state.stopovers_geo[stopIndex]) ? state.stopovers_geo[stopIndex] : null;
                waypoints.push({
                    type: 'stopover',
                    stopIndex: stopIndex,
                    address: String(stop).trim(),
                    lat: geo && geo.lat != null ? geo.lat : null,
                    lng: geo && geo.lng != null ? geo.lng : null,
                });
            });
        }
        var dropoff = String(state.dropoff_address || '').trim();
        if (dropoff) {
            waypoints.push({
                type: 'dropoff',
                address: dropoff,
                lat: state.dropoff_lat,
                lng: state.dropoff_lng,
            });
        }
        waypoints.forEach(function(wp, index) {
            wp.label = routeLabelForIndex(index);
        });
        return waypoints;
    }

    function resolvedRouteWaypoints() {
        return buildRouteWaypoints().filter(function(wp) {
            return isValidMapCoord(wp.lat, wp.lng);
        });
    }

    function routeCoordsSignature() {
        return buildRouteWaypoints().map(function(wp) {
            return [
                String(wp.type || ''),
                String(wp.address || '').trim(),
                wp.lat,
                wp.lng,
            ].join(':');
        }).join('|');
    }

    function applyRouteWaypointCoords(waypoint, coords) {
        if (!waypoint || !coords) return;
        if (waypoint.type === 'pickup') {
            state.pickup_lat = coords.lat;
            state.pickup_lng = coords.lng;
            syncMarketplaceAvailabilityPolling();
            return;
        }
        if (waypoint.type === 'dropoff') {
            state.dropoff_lat = coords.lat;
            state.dropoff_lng = coords.lng;
            return;
        }
        if (waypoint.type === 'stopover' && typeof waypoint.stopIndex === 'number') {
            if (!state.stopovers_geo) state.stopovers_geo = [];
            state.stopovers_geo[waypoint.stopIndex] = { lat: coords.lat, lng: coords.lng };
        }
    }

    function ensureRouteWaypointCoords(waypoint) {
        if (!waypoint || !String(waypoint.address || '').trim()) {
            return Promise.resolve();
        }
        if (isValidMapCoord(waypoint.lat, waypoint.lng)) {
            return Promise.resolve();
        }
        return ensureGoogleMapsForGeocode().then(function() {
            return fetchCoordinatesForAddress(waypoint.address);
        }).then(function(coords) {
            if (!coords) return;
            applyRouteWaypointCoords(waypoint, coords);
        });
    }

    function ensureAllRouteWaypointCoords() {
        syncStateFromFields();
        var waypoints = buildRouteWaypoints();
        if (!waypoints.length) return Promise.resolve();
        return Promise.all(waypoints.map(ensureRouteWaypointCoords));
    }

    function buildSummaryStaticMapUrl(encodedPolyline, waypoints) {
        if (!mapsApiKey) return '';
        var base = 'https://maps.googleapis.com/maps/api/staticmap?size=640x400&scale=2&maptype=roadmap&format=png';
        var polyline = String(encodedPolyline || '').trim();
        if (polyline) {
            var pathParam = 'weight:8|color:0x1D4ED8|enc:' + polyline;
            base += '&path=' + encodeURIComponent(pathParam);
        }

        var markerCount = 0;
        function appendMarker(label, addr, lat, lng) {
            var markerLabel = String(label || 'A').trim().charAt(0).toUpperCase() || 'A';
            var style = 'size:mid|color:red|label:' + markerLabel;
            var loc = '';
            if (lat != null && lng != null && isFinite(Number(lat)) && isFinite(Number(lng))) {
                loc = Number(lat) + ',' + Number(lng);
            } else if (addr && String(addr).trim() !== '') {
                loc = String(addr).trim();
            }
            if (!loc) return;
            markerCount += 1;
            base += '&markers=' + encodeURIComponent(style + '|' + loc);
        }
        (waypoints || []).forEach(function(wp) {
            appendMarker(wp.label, wp.address, wp.lat, wp.lng);
        });

        if (!polyline) return '';

        /* Geen zoom: Static Maps past viewport automatisch aan path + markers (vaste zoom knipt lange routes af). */
        base += '&key=' + encodeURIComponent(mapsApiKey);
        return base;
    }

    function syncRouteFieldLabels() {
        var stopRows = root.querySelectorAll('[data-route-row="stopover"]');
        var stopCount = stopRows.length;
        var useLetters = stopCount > 0;
        var pickupSpan = root.querySelector('[data-route-row="pickup"] [data-route-field-label]');
        if (pickupSpan) pickupSpan.textContent = useLetters ? routeLabelForIndex(0) : 'van';
        stopRows.forEach(function(row, index) {
            var span = row.querySelector('[data-route-field-label]');
            if (span) span.textContent = useLetters ? routeLabelForIndex(1 + index) : 'stop';
        });
        var dropSpan = root.querySelector('[data-route-row="dropoff"] [data-route-field-label]');
        if (dropSpan) dropSpan.textContent = useLetters ? routeLabelForIndex(1 + stopCount) : 'naar';
    }

    function updateSummaryRouteMap() {
        var pickup = String(state.pickup_address || '').trim();
        var dropoff = String(state.dropoff_address || '').trim();
        var stops = (state.stopovers || []).filter(function(s) { return String(s || '').trim() !== ''; });

        var mapSlices = [
            {
                staticEl: root.querySelector('[data-summary-route-map-static]'),
                iframe: root.querySelector('[data-summary-route-map-iframe]'),
                blockerEl: root.querySelector('[data-summary-route-map-blocker]'),
                emptyEl: root.querySelector('[data-summary-route-map-empty]'),
                fallbackEl: root.querySelector('[data-summary-route-map-fallback]'),
                linkEl: root.querySelector('[data-summary-route-map-link]'),
                loadingEl: root.querySelector('[data-summary-route-map-loading]')
            },
            {
                staticEl: root.querySelector('[data-trip-route-map-static]'),
                iframe: root.querySelector('[data-trip-route-map-iframe]'),
                blockerEl: root.querySelector('[data-trip-route-map-blocker]'),
                emptyEl: root.querySelector('[data-trip-route-map-empty]'),
                fallbackEl: root.querySelector('[data-trip-route-map-fallback]'),
                linkEl: root.querySelector('[data-trip-route-map-link]'),
                loadingEl: root.querySelector('[data-trip-route-map-loading]')
            }
        ];

        function hideMapLoadingSlice(s) {
            if (!s || !s.loadingEl) return;
            s.loadingEl.classList.add('hidden');
            s.loadingEl.classList.remove('flex');
            s.loadingEl.setAttribute('aria-hidden', 'true');
        }

        function showMapLoadingSlice(s) {
            if (!s || !s.loadingEl) return;
            if (s.staticEl) {
                s.staticEl.removeAttribute('src');
                s.staticEl.classList.add('hidden');
            }
            if (s.iframe) {
                s.iframe.removeAttribute('src');
                s.iframe.classList.add('hidden');
            }
            if (s.emptyEl) s.emptyEl.classList.add('hidden');
            if (s.fallbackEl) {
                s.fallbackEl.classList.add('hidden');
                s.fallbackEl.classList.remove('flex');
            }
            if (s.blockerEl) s.blockerEl.classList.add('hidden');
            s.loadingEl.classList.remove('hidden');
            s.loadingEl.classList.add('flex');
            s.loadingEl.setAttribute('aria-hidden', 'false');
        }

        function showEmptySlice(s) {
            if (!s || !s.emptyEl) return;
            if (s._staticMapLoadTimer) {
                clearTimeout(s._staticMapLoadTimer);
                s._staticMapLoadTimer = null;
            }
            hideMapLoadingSlice(s);
            if (s.staticEl) {
                s.staticEl.removeAttribute('src');
                s.staticEl.classList.add('hidden');
            }
            if (s.blockerEl) s.blockerEl.classList.add('hidden');
            if (s.iframe) {
                s.iframe.removeAttribute('src');
                s.iframe.classList.add('hidden');
            }
            s.emptyEl.classList.remove('hidden');
            if (s.fallbackEl) {
                s.fallbackEl.classList.add('hidden');
                s.fallbackEl.classList.remove('flex');
            }
        }

        function showFallbackSlice(s, dirUrl) {
            if (!s) return;
            if (s._staticMapLoadTimer) {
                clearTimeout(s._staticMapLoadTimer);
                s._staticMapLoadTimer = null;
            }
            hideMapLoadingSlice(s);
            if (s.staticEl) {
                s.staticEl.removeAttribute('src');
                s.staticEl.classList.add('hidden');
            }
            if (s.blockerEl) s.blockerEl.classList.add('hidden');
            if (s.iframe) {
                s.iframe.removeAttribute('src');
                s.iframe.classList.add('hidden');
            }
            if (s.emptyEl) s.emptyEl.classList.add('hidden');
            if (s.fallbackEl) {
                s.fallbackEl.classList.remove('hidden');
                s.fallbackEl.classList.add('flex');
            }
            if (s.linkEl && dirUrl) s.linkEl.href = dirUrl;
        }

        function showEmbedSlice(s, dirUrl, embedUrl) {
            if (!s) return;
            if (s._staticMapLoadTimer) {
                clearTimeout(s._staticMapLoadTimer);
                s._staticMapLoadTimer = null;
            }
            if (s._embedLoadTimer) {
                clearTimeout(s._embedLoadTimer);
                s._embedLoadTimer = null;
            }
            if (s.staticEl) {
                s.staticEl.removeAttribute('src');
                s.staticEl.classList.add('hidden');
            }
            if (s.emptyEl) s.emptyEl.classList.add('hidden');
            if (s.fallbackEl) {
                s.fallbackEl.classList.add('hidden');
                s.fallbackEl.classList.remove('flex');
            }
            if (s.linkEl && dirUrl) s.linkEl.href = dirUrl;
            if (!s.iframe || !embedUrl) {
                hideMapLoadingSlice(s);
                showFallbackSlice(s, dirUrl);
                return;
            }
            showMapLoadingSlice(s);
            s._embedLoadTimer = setTimeout(function() {
                s._embedLoadTimer = null;
                hideMapLoadingSlice(s);
            }, 5000);
            s.iframe.onload = function() {
                if (s._embedLoadTimer) {
                    clearTimeout(s._embedLoadTimer);
                    s._embedLoadTimer = null;
                }
                hideMapLoadingSlice(s);
                s.iframe.onload = null;
            };
            s.iframe.src = embedUrl;
            s.iframe.classList.remove('hidden');
            if (s.blockerEl) s.blockerEl.classList.remove('hidden');
        }

        function showStaticMapSlice(s, dirUrl, imageUrl, embedFallbackUrl) {
            if (!s) return;
            if (s.iframe) {
                s.iframe.removeAttribute('src');
                s.iframe.classList.add('hidden');
            }
            if (s.blockerEl) s.blockerEl.classList.add('hidden');
            if (s.emptyEl) s.emptyEl.classList.add('hidden');
            if (s.fallbackEl) {
                s.fallbackEl.classList.add('hidden');
                s.fallbackEl.classList.remove('flex');
            }
            if (s.linkEl && dirUrl) s.linkEl.href = dirUrl;
            if (!s.staticEl || !imageUrl) {
                if (embedFallbackUrl) {
                    showEmbedSlice(s, dirUrl, embedFallbackUrl);
                } else {
                    hideMapLoadingSlice(s);
                    showFallbackSlice(s, dirUrl);
                }
                return;
            }
            if (s.staticEl && imageUrl) {
                var embedFb = embedFallbackUrl || '';
                if (s._staticMapLoadTimer) {
                    clearTimeout(s._staticMapLoadTimer);
                    s._staticMapLoadTimer = null;
                }
                showMapLoadingSlice(s);
                s.staticEl.classList.add('hidden');
                var routeWaypoints = buildRouteWaypoints();
                s.staticEl.alt = routeWaypoints.length
                    ? ('Route ' + routeWaypoints.map(function(wp) { return wp.label + ': ' + wp.address; }).join(' → '))
                    : ('Route van ' + pickup + ' naar ' + dropoff);
                function finishStaticOk() {
                    if (s._staticMapLoadTimer) {
                        clearTimeout(s._staticMapLoadTimer);
                        s._staticMapLoadTimer = null;
                    }
                    hideMapLoadingSlice(s);
                    s.staticEl.classList.remove('hidden');
                    s.staticEl.onload = null;
                    s.staticEl.onerror = null;
                }
                s.staticEl.onload = finishStaticOk;
                s.staticEl.onerror = function() {
                    if (s._staticMapLoadTimer) {
                        clearTimeout(s._staticMapLoadTimer);
                        s._staticMapLoadTimer = null;
                    }
                    s.staticEl.onerror = null;
                    s.staticEl.onload = null;
                    if (embedFb && s.iframe) {
                        showEmbedSlice(s, dirUrl, embedFb);
                    } else {
                        hideMapLoadingSlice(s);
                        showFallbackSlice(s, dirUrl);
                    }
                };
                s.staticEl.src = imageUrl;
                /* lazy + verborgen img laadt soms niet; eager + fallback na timeout */
                s._staticMapLoadTimer = setTimeout(function() {
                    s._staticMapLoadTimer = null;
                    s.staticEl.onload = null;
                    s.staticEl.onerror = null;
                    if (s.staticEl.naturalWidth > 0) {
                        hideMapLoadingSlice(s);
                        s.staticEl.classList.remove('hidden');
                    } else if (embedFb && s.iframe) {
                        showEmbedSlice(s, dirUrl, embedFb);
                    } else {
                        hideMapLoadingSlice(s);
                        showFallbackSlice(s, dirUrl);
                    }
                }, 8000);
                requestAnimationFrame(function() {
                    requestAnimationFrame(function() {
                        if (s.staticEl.complete && s.staticEl.naturalWidth > 0) {
                            finishStaticOk();
                            if (s._staticMapLoadTimer) {
                                clearTimeout(s._staticMapLoadTimer);
                                s._staticMapLoadTimer = null;
                            }
                        }
                    });
                });
            }
        }

        var visibleMapSlices = activeMapSlicesForCurrentStep(mapSlices);

        if (!pickup || !dropoff) {
            state.summary_route_polyline = '';
            visibleMapSlices.forEach(showEmptySlice);
            return;
        }

        var dirParams = 'origin=' + encodeURIComponent(pickup) + '&destination=' + encodeURIComponent(dropoff) + '&travelmode=driving';
        if (stops.length) {
            dirParams += '&waypoints=' + encodeURIComponent(stops.join('|'));
        }
        var dirUrl = 'https://www.google.com/maps/dir/?api=1&' + dirParams;

        if (mapsApiKey) {
            var polyline = String(state.summary_route_polyline || '').trim();
            var polylineFetchKey = summaryRoutePolylineFetchKey();
            var mayFetchPolyline = !polyline
                && hasRouteCoordinatePair()
                && !state._summaryPolylineFetchActive
                && state._summaryPolylineFetchAttemptedKey !== polylineFetchKey;

            if (mayFetchPolyline) {
                state._summaryPolylineFetchActive = true;
                state._summaryPolylineFetchAttemptedKey = polylineFetchKey;
                visibleMapSlices.forEach(showMapLoadingSlice);
                fetchSummaryRoutePolylineIfNeeded().finally(function() {
                    state._summaryPolylineFetchActive = false;
                    updateSummaryRouteMap();
                });
                return;
            }

            var mapLang = (config.maps && config.maps.language) ? config.maps.language : 'nl';
            /* region biast de geocoder; alleen meesturen als er een land is ingesteld, anders wereldwijd. */
            var mapRegion = (config.maps && config.maps.country ? String(config.maps.country).split(',')[0].trim() : '');
            if (mapRegion.toLowerCase() === 'nl') mapRegion = '';
            /* Embed directions: geen zoom-parameter — Google past het zicht aan de volledige route aan. */
            var embed = 'https://www.google.com/maps/embed/v1/directions?key=' + encodeURIComponent(mapsApiKey)
                + '&origin=' + encodeURIComponent(pickup)
                + '&destination=' + encodeURIComponent(dropoff)
                + '&mode=driving'
                + '&units=metric'
                + (mapRegion ? '&region=' + encodeURIComponent(mapRegion) : '')
                + '&language=' + encodeURIComponent(mapLang);
            if (stops.length) {
                embed += '&waypoints=' + encodeURIComponent(stops.join('|'));
            }
            var routeWaypoints = buildRouteWaypoints();
            var staticUrl = buildSummaryStaticMapUrl(polyline, routeWaypoints);
            visibleMapSlices.forEach(function(s) {
                if (staticUrl && staticUrl.length < 7800) {
                    showStaticMapSlice(s, dirUrl, staticUrl, embed);
                } else {
                    showEmbedSlice(s, dirUrl, embed);
                }
            });
        } else {
            visibleMapSlices.forEach(function(s) {
                showFallbackSlice(s, dirUrl);
            });
        }
        if (bookingSplitMapV2) {
            refreshLiveRouteMap();
        }
    }

    function placeholderUrlForPersonRange(range) {
        var r = String(range || '').trim();
        if (r === '5-8') {
            return String(bookingVehiclePlaceholderVanUrl || bookingVehiclePlaceholderUrl || '').trim();
        }
        if (r === '9+') {
            return String(bookingVehiclePlaceholderBusUrl || bookingVehiclePlaceholderVanUrl || bookingVehiclePlaceholderUrl || '').trim();
        }
        return String(bookingVehiclePlaceholderUrl || '').trim();
    }

    function isBookingVehiclePlaceholderUrl(url) {
        var src = String(url || '').trim();
        if (!src) return false;
        var placeholders = [
            String(bookingVehiclePlaceholderUrl || '').trim(),
            String(bookingVehiclePlaceholderVanUrl || '').trim(),
            String(bookingVehiclePlaceholderBusUrl || '').trim(),
        ].filter(Boolean);
        if (placeholders.some(function(p) { return src === p || src.indexOf(p) === 0; })) {
            return true;
        }
        return /\/modules\/nexa-taxi\/vehicle-dummy-[a-z0-9-]+\.png(?:\?|$)/i.test(src)
            || /\/modules\/nexa-taxi\/vehicle-placeholder(?:-van)?\.png(?:\?|$)/i.test(src)
            || /\/(?:storage|file)\/settings\/vehicle-dummies\//i.test(src);
    }

    function setBookingVehiclePlaceholderBadge(wrapEl, badgeEl, imageUrl, isPlaceholder) {
        if (wrapEl) {
            wrapEl.classList.toggle('is-placeholder', !!isPlaceholder);
            if (isPlaceholder && bookingVehicleDummyBg) {
                wrapEl.style.backgroundColor = bookingVehicleDummyBg;
            } else if (isPlaceholder) {
                wrapEl.style.backgroundColor = 'transparent';
            } else {
                wrapEl.style.backgroundColor = '';
            }
        }
        if (!badgeEl) return;
        if (isPlaceholder && imageUrl) {
            badgeEl.classList.remove('hidden');
            badgeEl.removeAttribute('hidden');
        } else {
            badgeEl.classList.add('hidden');
            badgeEl.setAttribute('hidden', '');
        }
    }

    function resolveSelectedOfferImageUrl(selected) {
        var url = '';
        if (selected && selected.image_url) {
            url = String(selected.image_url).trim();
        }
        if (!url && selected && selected.vehicle_id) {
            var selectedVehicleId = String(selected.vehicle_id);
            var matchByVehicle = (state.offers || []).find(function(offer) {
                return String(offer && offer.vehicle_id ? offer.vehicle_id : '') === selectedVehicleId
                    && offer.image_url
                    && String(offer.image_url).trim() !== '';
            });
            if (matchByVehicle && matchByVehicle.image_url) {
                url = String(matchByVehicle.image_url).trim();
            }
        }
        if (!url && selected) {
            var name = String(selected.title || selected.vehicle_name || '').trim().toLowerCase();
            if (name) {
                var matchByName = (state.offers || []).find(function(offer) {
                    return offer
                        && offer.image_url
                        && String(offer.image_url).trim() !== ''
                        && (String(offer.title || '').trim().toLowerCase() === name
                            || String(offer.vehicle_name || '').trim().toLowerCase() === name);
                });
                if (matchByName && matchByName.image_url) {
                    url = String(matchByName.image_url).trim();
                }
            }
        }
        if (!url) {
            var firstOfferWithImage = (state.offers || []).find(function(offer) {
                return offer && offer.image_url && String(offer.image_url).trim() !== '';
            });
            if (firstOfferWithImage && firstOfferWithImage.image_url) {
                url = String(firstOfferWithImage.image_url).trim();
            }
        }
        if (!url && selected && String(selected.id || '').indexOf('person_range_') === 0) {
            var vehicleBackedOffer = (state.offers || []).find(function(offer) {
                return offer
                    && String(offer.id || '').indexOf('person_range_') !== 0
                    && offer.image_url
                    && String(offer.image_url).trim() !== '';
            });
            if (vehicleBackedOffer && vehicleBackedOffer.image_url) {
                url = String(vehicleBackedOffer.image_url).trim();
            }
        }
        if (!url && selected && bookingVehiclePlaceholderUrl) {
            url = placeholderUrlForPersonRange(selected.person_range || state.person_range);
        }
        return url;
    }

    function updateSummary() {
        var selected = state.offers.find(function(offer) { return offer.id === state.selected_offer_id; }) || null;
        var hasPickup = String(state.pickup_address || '').trim() !== '';
        var hasDropoff = String(state.dropoff_address || '').trim() !== '';
        var hasCompleteRoute = hasPickup && hasDropoff;
        var route = compactAddress(state.pickup_address || '') || '—';
        (state.stopovers || []).forEach(function(stop) { route += ' → ' + (compactAddress(stop) || stop); });
        route += ' → ' + (compactAddress(state.dropoff_address || '') || '—');
        var total = (selected && hasCompleteRoute) ? formatEuro(selected.price) : '—';
        var offerName = (selected && hasCompleteRoute) ? selected.title : '—';
        if (selected && hasCompleteRoute && skipOffersStep && total !== '—') {
            offerName = offerName + ' — ' + total;
        }
        var pickupAt = formatDateTimeNl(state.pickup_at || '');

        var routeStackEl = root.querySelector('[data-summary-route-stacked]');
        if (routeStackEl) {
            var segs = [];
            var puSeg = compactAddress(state.pickup_address || '');
            if (puSeg) segs.push(puSeg);
            (state.stopovers || []).forEach(function(st) {
                var cs = compactAddress(st);
                if (cs) segs.push(cs);
            });
            var drSeg = compactAddress(state.dropoff_address || '');
            if (drSeg) segs.push(drSeg);
            routeStackEl.innerHTML = '';
            var routeCompact = routeStackEl.classList.contains('booking-confirm-route-stack--compact');
            if (!segs.length) {
                var emptyP = document.createElement('p');
                emptyP.className = routeCompact
                    ? 'text-sm text-body'
                    : 'text-sm text-body w-full max-w-md mx-auto text-center';
                emptyP.textContent = '—';
                routeStackEl.appendChild(emptyP);
            } else if (routeCompact) {
                var col = document.createElement('div');
                col.className = 'flex flex-col items-center w-full gap-0.5';
                segs.forEach(function(seg, i) {
                    var line = document.createElement('div');
                    line.className = 'booking-confirm-route-line text-sm font-semibold text-heading leading-snug w-full text-center';
                    line.textContent = seg;
                    col.appendChild(line);
                    if (i < segs.length - 1) {
                        var arr = document.createElement('div');
                        arr.className = 'flex justify-center w-full py-0.5 text-fg-brand';
                        arr.setAttribute('aria-hidden', 'true');
                        arr.innerHTML = '<svg class="w-3.5 h-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.25" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>';
                        col.appendChild(arr);
                    }
                });
                routeStackEl.appendChild(col);
            } else {
                var col = document.createElement('div');
                col.className = 'flex flex-col items-center w-full max-w-md mx-auto gap-1';
                segs.forEach(function(seg, i) {
                    var line = document.createElement('div');
                    line.className = 'text-sm sm:text-base font-semibold text-heading leading-relaxed w-full text-center';
                    line.textContent = seg;
                    col.appendChild(line);
                    if (i < segs.length - 1) {
                        var arr = document.createElement('div');
                        arr.className = 'flex justify-center w-full py-1 text-fg-brand';
                        arr.setAttribute('aria-hidden', 'true');
                        arr.innerHTML = '<svg class="w-6 h-6 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>';
                        col.appendChild(arr);
                    }
                });
                routeStackEl.appendChild(col);
            }
        }
        renderConfirmRouteDistanceSummary(hasCompleteRoute);

        var vehicleImageWrapEl = root.querySelector('[data-summary-vehicle-image-wrap]');
        var vehicleImageEl = root.querySelector('[data-summary-vehicle-image]');
        var vehicleImageFrameEl = root.querySelector('[data-summary-vehicle-image-frame]');
        var vehiclePlaceholderBadgeEl = root.querySelector('[data-summary-vehicle-placeholder-badge]');
        var selectedImageUrl = skipOffersStep
            ? placeholderUrlForPersonRange(state.person_range)
            : resolveSelectedOfferImageUrl(selected);
        if (vehicleImageWrapEl && vehicleImageEl) {
            if (selected && hasCompleteRoute && selectedImageUrl) {
                var summaryIsPlaceholder = skipOffersStep || isBookingVehiclePlaceholderUrl(selectedImageUrl);
                vehicleImageEl.src = selectedImageUrl;
                vehicleImageEl.alt = summaryIsPlaceholder
                    ? @json(__('Geen foto'))
                    : (skipOffersStep
                        ? 'Taxi'
                        : (selected.title ? ('Voertuig: ' + selected.title) : 'Gekozen voertuig'));
                vehicleImageWrapEl.classList.remove('hidden');
                vehicleImageWrapEl.removeAttribute('hidden');
                setBookingVehiclePlaceholderBadge(vehicleImageFrameEl, vehiclePlaceholderBadgeEl, selectedImageUrl, summaryIsPlaceholder);
            } else {
                vehicleImageEl.src = '';
                vehicleImageEl.alt = '';
                vehicleImageWrapEl.classList.add('hidden');
                vehicleImageWrapEl.setAttribute('hidden', '');
                setBookingVehiclePlaceholderBadge(vehicleImageFrameEl, vehiclePlaceholderBadgeEl, '', false);
            }
        }

        var baggageListEl = root.querySelector('[data-summary-baggage-list]');
        if (baggageListEl) {
            var itemMap = {};
            (config.baggage_items || []).forEach(function(item) {
                if (!item || !item.key) return;
                itemMap[String(item.key)] = item.title || item.key;
            });
            (config.special_items || []).forEach(function(item) {
                if (!item || !item.key) return;
                itemMap[String(item.key)] = item.title || item.key;
            });

            var selectedBaggage = [];
            Object.keys(state.baggage || {}).forEach(function(key) {
                var qty = parseInt(state.baggage[key] || 0, 10);
                if (qty > 0) selectedBaggage.push({ key: key, qty: qty });
            });
            Object.keys(state.special_baggage || {}).forEach(function(key) {
                var qty = parseInt(state.special_baggage[key] || 0, 10);
                if (qty > 0) selectedBaggage.push({ key: key, qty: qty });
            });

            if (!selectedBaggage.length) {
                baggageListEl.innerHTML = '<span class="text-sm text-body">—</span>';
            } else {
                baggageListEl.innerHTML = selectedBaggage.map(function(row) {
                    var label = itemMap[row.key] || row.key;
                    return '<span class="inline-flex items-center rounded-full bg-neutral-primary px-2.5 py-1 text-sm font-medium text-heading">' + label + ' × ' + row.qty + '</span>';
                }).join('');
            }
        }

        var totalEl = root.querySelector('[data-summary-total]');
        if (totalEl) totalEl.textContent = total;
        var totalLegsEl = root.querySelector('[data-summary-total-legs]');
        var totalLegsNoteEl = root.querySelector('[data-summary-total-legs-note]');
        var legOutboundEl = root.querySelector('[data-summary-leg-outbound]');
        var legReturnEl = root.querySelector('[data-summary-leg-return]');
        var showReturnLegBreakdown = !!(state.return_trip && selected && hasCompleteRoute && selected.price != null);
        if (totalLegsEl) {
            totalLegsEl.classList.toggle('hidden', !showReturnLegBreakdown);
        }
        if (totalLegsNoteEl) {
            totalLegsNoteEl.classList.toggle('hidden', !showReturnLegBreakdown);
        }
        if (showReturnLegBreakdown && legOutboundEl && legReturnEl) {
            var legAmounts = splitReturnTripLegAmounts(selected.price);
            legOutboundEl.textContent = legAmounts.outbound != null ? formatEuro(legAmounts.outbound) : '—';
            legReturnEl.textContent = legAmounts.return != null ? formatEuro(legAmounts.return) : '—';
        } else {
            if (legOutboundEl) legOutboundEl.textContent = '—';
            if (legReturnEl) legReturnEl.textContent = '—';
        }
        var offerEl = root.querySelector('[data-summary-offer]');
        if (offerEl) offerEl.textContent = offerName;
        var pickupEl = root.querySelector('[data-summary-pickup-at]');
        if (pickupEl) pickupEl.textContent = pickupAt;

        var remarksEl = root.querySelector('[data-summary-remarks]');
        if (remarksEl) {
            var rm = String(state.remarks || '').trim();
            remarksEl.textContent = rm || '—';
        }

        var confirmPassEl = root.querySelector('[data-summary-confirm-passengers]');
        if (confirmPassEl) {
            var pp = parseInt(state.passengers || 1, 10);
            confirmPassEl.textContent = pp + ' ' + (pp === 1 ? 'passagier' : 'passagiers');
        }

        updateSummaryRouteMap();
        if (bookingSplitMapV2 && getCurrentStepKey() === 'confirm') {
            scheduleConfirmWireframeMapHeightSync();
        }
        updateFloatingVehicleSummary();
        renderTripDistanceSummary();
    }

    function totalSelectedBaggageQty() {
        var total = 0;
        Object.keys(state.baggage || {}).forEach(function(key) {
            total += Math.max(0, parseInt(state.baggage[key] || 0, 10) || 0);
        });
        Object.keys(state.special_baggage || {}).forEach(function(key) {
            total += Math.max(0, parseInt(state.special_baggage[key] || 0, 10) || 0);
        });
        return total;
    }

    function updateFloatingVehicleSummary() {
        if (!root) return;
        var cards = root.querySelectorAll('[data-booking-vehicle-summary]');
        if (!cards.length) return;

        var stepKey = typeof getCurrentStepKey === 'function' ? getCurrentStepKey() : 'trip';
        var hasPickup = String(state.pickup_address || '').trim() !== '';
        var hasDropoff = String(state.dropoff_address || '').trim() !== '';
        var hasCompleteRoute = hasPickup && hasDropoff;
        var personMode = state.offer_display_mode === 'person_range';
        var selected = state.offers.find(function(offer) { return offer.id === state.selected_offer_id; }) || null;
        var estimateOffer = selected;
        if (!estimateOffer && Array.isArray(state.offers) && state.offers.length) {
            var visible = typeof offersForDisplayMode === 'function' ? offersForDisplayMode() : state.offers;
            estimateOffer = (visible && visible.length) ? visible[0] : state.offers[0];
        }

        var showPrice = !!(hasCompleteRoute && estimateOffer && estimateOffer.price != null);
        var showPassengers = hasCompleteRoute;
        var showLuggage = hasCompleteRoute && ['baggage', 'offers', 'contact', 'confirm'].indexOf(stepKey) !== -1;
        if (showLuggage && skipBaggageStep && stepKey === 'baggage') {
            showLuggage = false;
        }
        var showVehicle = hasCompleteRoute && ['offers', 'contact', 'confirm'].indexOf(stepKey) !== -1 && !!selected;
        var show = showPrice || showPassengers || showLuggage || showVehicle;
        if (!hasCompleteRoute) show = false;

        var passengers = Math.max(1, parseInt(state.passengers || 1, 10) || 1);
        var luggageQty = totalSelectedBaggageQty();
        var priceText = showPrice ? formatEuro(estimateOffer.price) : '—';

        var title = '';
        var note = '';
        var imageUrl = '';
        if (showVehicle && selected) {
            title = selected.title || selected.vehicle_name || 'Voertuig';
            if (personMode || String(selected.id || '').indexOf('person_range_') === 0) {
                note = state.baggage_van_upgrade ? baggageVanUpgradeMessage : '';
                imageUrl = placeholderUrlForPersonRange(selected.person_range || state.person_range);
            } else {
                imageUrl = resolveSelectedOfferImageUrl(selected);
            }
        } else if (personMode && hasCompleteRoute) {
            title = (estimateOffer && estimateOffer.title)
                ? String(estimateOffer.title)
                : ((state.person_range || (passengers <= 4 ? '1-4' : '5-8')) + ' personen');
            note = state.baggage_van_upgrade ? baggageVanUpgradeMessage : '';
            imageUrl = placeholderUrlForPersonRange(estimateOffer && estimateOffer.person_range ? estimateOffer.person_range : state.person_range);
        }

        cards.forEach(function(card) {
            if (show) {
                card.classList.remove('hidden');
                card.removeAttribute('hidden');
            } else {
                card.classList.add('hidden');
                card.setAttribute('hidden', '');
            }

            var titleWrap = card.querySelector('[data-floating-summary-title-wrap]');
            var titleEl = card.querySelector('[data-floating-summary-title]');
            var noteEl = card.querySelector('[data-floating-summary-note]');
            if (titleWrap && titleEl) {
                if (title) {
                    titleEl.textContent = title;
                    titleWrap.classList.remove('hidden');
                    titleWrap.removeAttribute('hidden');
                } else {
                    titleEl.textContent = '';
                    titleWrap.classList.add('hidden');
                    titleWrap.setAttribute('hidden', '');
                }
            }
            if (noteEl) {
                if (note) {
                    noteEl.textContent = note;
                    noteEl.classList.remove('hidden');
                    noteEl.removeAttribute('hidden');
                } else {
                    noteEl.textContent = '';
                    noteEl.classList.add('hidden');
                    noteEl.setAttribute('hidden', '');
                }
            }

            var passWrap = card.querySelector('[data-floating-summary-passengers-wrap]');
            var passEl = card.querySelector('[data-floating-summary-passengers]');
            if (passWrap && passEl) {
                if (showPassengers) {
                    passEl.textContent = String(passengers);
                    passWrap.classList.remove('hidden');
                    passWrap.removeAttribute('hidden');
                } else {
                    passWrap.classList.add('hidden');
                    passWrap.setAttribute('hidden', '');
                }
            }

            var lugWrap = card.querySelector('[data-floating-summary-luggage-wrap]');
            var lugEl = card.querySelector('[data-floating-summary-luggage]');
            if (lugWrap && lugEl) {
                if (showLuggage) {
                    lugEl.textContent = String(luggageQty);
                    lugWrap.classList.remove('hidden');
                    lugWrap.removeAttribute('hidden');
                } else {
                    lugWrap.classList.add('hidden');
                    lugWrap.setAttribute('hidden', '');
                }
            }

            var priceWrap = card.querySelector('[data-floating-summary-price-wrap]');
            var priceEl = card.querySelector('[data-floating-summary-price]');
            if (priceWrap && priceEl) {
                if (showPrice) {
                    priceEl.textContent = priceText;
                    priceWrap.classList.remove('hidden');
                    priceWrap.removeAttribute('hidden');
                } else {
                    priceWrap.classList.add('hidden');
                    priceWrap.setAttribute('hidden', '');
                }
            }

            var imgWrap = card.querySelector('[data-floating-summary-image-wrap]');
            var img = card.querySelector('[data-floating-summary-image]');
            var imgBadge = card.querySelector('[data-floating-summary-placeholder-badge]');
            if (imgWrap && img) {
                if (imageUrl && (showVehicle || (personMode && hasCompleteRoute))) {
                    var floatingIsPlaceholder = isBookingVehiclePlaceholderUrl(imageUrl);
                    img.src = imageUrl;
                    img.alt = floatingIsPlaceholder ? @json(__('Geen foto')) : (title || 'Voertuig');
                    imgWrap.classList.remove('hidden');
                    imgWrap.removeAttribute('hidden');
                    setBookingVehiclePlaceholderBadge(imgWrap, imgBadge, imageUrl, floatingIsPlaceholder);
                } else {
                    img.src = '';
                    img.alt = '';
                    imgWrap.classList.add('hidden');
                    imgWrap.setAttribute('hidden', '');
                    setBookingVehiclePlaceholderBadge(imgWrap, imgBadge, '', false);
                }
            }
        });
    }

    function websiteThemeIsDark() {
        return document.documentElement.classList.contains('dark')
            || (document.body && document.body.classList.contains('dark'));
    }

    function applyBookingSkinFromWebsiteTheme() {
        if (!root) return;
        var next = websiteThemeIsDark() ? 'dark' : 'light';
        if (root.getAttribute('data-booking-skin') === next) return;
        root.setAttribute('data-booking-skin', next);
        if (bookingSplitMapV2 && typeof applyLiveRouteMapAppearance === 'function') {
            applyLiveRouteMapAppearance();
        }
    }

    function initBookingSkinFromWebsiteTheme() {
        if (!root) return;
        applyBookingSkinFromWebsiteTheme();
        if (root.getAttribute('data-booking-skin-bound') === '1') return;
        root.setAttribute('data-booking-skin-bound', '1');
        document.addEventListener('nexataxi-website-theme-changed', applyBookingSkinFromWebsiteTheme);
        // Portal / andere layouts: theme-toggle zet html.dark zonder het custom event.
        try {
            var mo = new MutationObserver(applyBookingSkinFromWebsiteTheme);
            mo.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        } catch (e) {}
    }

    function requestQuotes() {
        if (bookingNoVehicles) {
            return Promise.resolve();
        }
        // Marktplaats-quote koppelt tarieven via dichtstbijzijnde tenant → vereist pickup-coördinaten.
        // Zonder lat/lng (paginaload, alleen tekstadres) zou de API 422 geven ("Kies een ophaallocatie…")
        // en lijkt het bedrag "niet berekend". Wacht tot geocode/route coördinaten heeft.
        if (bookingMarketplaceDispatch && !isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            return Promise.resolve();
        }
        clearError();
        return fetch(quoteUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : ''
            },
            body: JSON.stringify({
                page_id: pageId,
                section_key: sectionKey,
                module: bookingModuleName || undefined,
                distance_meters: parseInt(state.distance_meters || 0, 10),
                duration_seconds: parseInt(state.duration_seconds || 0, 10),
                passengers: parseInt(state.passengers || 1, 10),
                return_trip: !!state.return_trip,
                pickup_at: state.pickup_at || null,
                waiting_minutes: 0,
                baggage: state.baggage || {},
                special_baggage: state.special_baggage || {},
                stopovers: state.stopovers || [],
                pickup_lat: state.pickup_lat,
                pickup_lng: state.pickup_lng
            })
        })
        .then(function(response) {
            if (!response.ok) return response.json().then(function(data) { throw new Error(data.message || 'Prijsberekening mislukt'); });
            return response.json();
        })
        .then(function(payload) {
            var data = payload && payload.data ? payload.data : {};
            state.offers = Array.isArray(data.offers) ? data.offers : [];
            state.baggage_car_max_units = data.baggage_car_max_units != null ? data.baggage_car_max_units : null;
            var configOfferMode = (config.logic && config.logic.offer_display_mode === 'person_range') ? 'person_range' : 'vehicle';
            state.offer_display_mode = (data.offer_display_mode === 'person_range' || data.offer_display_mode === 'vehicle')
                ? data.offer_display_mode
                : configOfferMode;
            if (configOfferMode === 'person_range' && state.offer_display_mode !== 'person_range') {
                state.offer_display_mode = 'person_range';
            }
            skipOffersStep = state.offer_display_mode === 'person_range';
            state.person_range = data.person_range || (state.passengers <= 4 ? '1-4' : '5-8');
            state.baggage_van_upgrade = !!data.baggage_van_upgrade;
            var marketplaceNotes = root.querySelectorAll('[data-marketplace-note]');
            marketplaceNotes.forEach(function(marketplaceNote) {
                if (payload && payload.marketplace && payload.marketplace.label) {
                    var candidateCount = Array.isArray(payload.marketplace.candidate_company_ids)
                        ? payload.marketplace.candidate_company_ids.length
                        : 0;
                    marketplaceNote.textContent = candidateCount > 1
                        ? 'Algemene boeking via ' + payload.marketplace.label + ': we sturen deze rit naar de dichtstbijzijnde aangesloten taxi\'s. Wie accepteert, krijgt de klant.'
                        : 'Algemene boeking via ' + payload.marketplace.label + ': we sturen deze rit naar de dichtstbijzijnde aangesloten taxi\'s.';
                    marketplaceNote.classList.remove('hidden');
                } else {
                    marketplaceNote.textContent = '';
                    marketplaceNote.classList.add('hidden');
                }
            });
            var visible = offersForDisplayMode();
            if (!visible.some(function(offer) { return offer.id === state.selected_offer_id; })) {
                state.selected_offer_id = visible[0] ? visible[0].id : null;
            }
            renderOffers();
            updateSummary();
            openChatPrefillConfirmStepIfReady();
        })
        .catch(function(error) {
            showError(error.message || 'Prijsberekening mislukt');
        });
    }

    var routeCalcSeq = 0;
    var summaryRoutePolylineFetchSeq = 0;
    var geocodeCache = new Map();
    var GEOCODE_CACHE_MAX = 80;
    var GEOCODE_TIMEOUT_MS = 5000;
    var OSRM_TIMEOUT_MS = 6000;
    var ROUTE_TOTAL_TIMEOUT_MS = 12000;

    function normalizeAddressSearchQuery(query) {
        var s = String(query || '').trim();
        if (!s) return s;
        s = s.replace(/\btreinstations?\b/gi, 'station');
        s = s.replace(/\btrein\s+station\b/gi, 'station');
        s = s.replace(/\bns\s+station\b/gi, 'station');
        s = s.replace(/\bcentraal\s+station\b/gi, 'station');
        return s.replace(/\s+/g, ' ').trim();
    }

    function bookingMapsCountryCode() {
        var country = (config.maps && config.maps.country ? String(config.maps.country) : '').toLowerCase();
        return country === 'nl' ? '' : country;
    }

    function fetchWithTimeout(url, ms) {
        var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = setTimeout(function() {
            if (ctrl) ctrl.abort();
        }, ms);
        var opts = ctrl ? { signal: ctrl.signal } : {};
        return fetch(url, opts).then(function(res) {
            clearTimeout(timeoutId);
            return res;
        }).catch(function(err) {
            clearTimeout(timeoutId);
            throw err;
        });
    }

    function fetchGoogleCoordinates(address) {
        var key = String(address || '').trim().toLowerCase();
        if (!key || !mapsApiKey) return Promise.resolve(null);
        if (geocodeCache.has('g:' + key)) return Promise.resolve(geocodeCache.get('g:' + key));
        return new Promise(function(resolve) {
            if (!window.google || !google.maps || !google.maps.Geocoder) {
                resolve(null);
                return;
            }
            var geocoder = new google.maps.Geocoder();
            var request = { address: String(address || '').trim() };
            var geoCountry = bookingMapsCountryCode();
            if (geoCountry) {
                request.componentRestrictions = { country: geoCountry };
            }
            geocoder.geocode(request, function(results, status) {
                if (status !== 'OK' || !Array.isArray(results) || !results[0] || !results[0].geometry) {
                    resolve(null);
                    return;
                }
                var loc = results[0].geometry.location;
                var coord = {
                    lat: typeof loc.lat === 'function' ? loc.lat() : parseFloat(loc.lat),
                    lng: typeof loc.lng === 'function' ? loc.lng() : parseFloat(loc.lng)
                };
                if (!isFinite(coord.lat) || !isFinite(coord.lng)) {
                    resolve(null);
                    return;
                }
                if (geocodeCache.size >= GEOCODE_CACHE_MAX) {
                    var firstKey = geocodeCache.keys().next().value;
                    if (firstKey !== undefined) geocodeCache.delete(firstKey);
                }
                geocodeCache.set('g:' + key, coord);
                resolve(coord);
            });
        });
    }

    function fetchNominatimCoordinates(address) {
        var key = String(address || '').trim().toLowerCase();
        if (!key) return Promise.resolve(null);
        if (geocodeCache.has(key)) return Promise.resolve(geocodeCache.get(key));
        // Leeg = wereldwijd geocoden (geen landbeperking), zodat routes van/naar het buitenland berekend kunnen worden.
        // 'nl' (oude geforceerde standaard) ook als wereldwijd behandelen.
        var country = (config.maps && config.maps.country ? String(config.maps.country) : '').toLowerCase();
        if (country === 'nl') country = '';
        var params = { format: 'jsonv2', limit: 1, q: address };
        if (country) { params.countrycodes = country; }
        var base = (config.address_search_url || '').trim();
        var url = base
            ? base + (base.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams(params).toString()
            : 'https://nominatim.openstreetmap.org/search?' + new URLSearchParams(params).toString();
        return fetchWithTimeout(url, GEOCODE_TIMEOUT_MS)
            .then(function(res) { return res.ok ? res.json() : []; })
            .then(function(rows) {
                var row = Array.isArray(rows) && rows[0] ? rows[0] : null;
                if (!row) return null;
                var coord = {
                    lat: parseFloat(row.lat || '0'),
                    lng: parseFloat(row.lon || '0')
                };
                if (!isFinite(coord.lat) || !isFinite(coord.lng)) return null;
                if (geocodeCache.size >= GEOCODE_CACHE_MAX) {
                    var firstKey = geocodeCache.keys().next().value;
                    if (firstKey !== undefined) geocodeCache.delete(firstKey);
                }
                geocodeCache.set(key, coord);
                return coord;
            })
            .catch(function() { return null; });
    }

    function hasRouteCoordinatePair() {
        return isValidMapCoord(state.pickup_lat, state.pickup_lng)
            && isValidMapCoord(state.dropoff_lat, state.dropoff_lng);
    }

    function summaryRoutePolylineFetchKey() {
        return [
            String(state.pickup_address || '').trim(),
            String(state.dropoff_address || '').trim(),
            state.pickup_lat,
            state.pickup_lng,
            state.dropoff_lat,
            state.dropoff_lng,
        ].join('|');
    }

    function activeMapSlicesForCurrentStep(mapSlices) {
        var step = getCurrentStepKey();
        if (bookingSplitMapV2 && (step === 'trip' || step === 'confirm')) {
            return [];
        }
        if (step === 'confirm') {
            return [mapSlices[0]];
        }
        if (step === 'trip') {
            return [mapSlices[1]];
        }

        return [];
    }

    function ensureGoogleMapsForGeocode() {
        return new Promise(function(resolve) {
            if (window.google && google.maps && google.maps.Geocoder) {
                resolve();
                return;
            }
            // Zonder Maps-key: meteen door naar Nominatim/OSRM (geen 12s-wacht op google.maps).
            if (!mapsApiKey) {
                resolve();
                return;
            }
            initGoogleMaps();
            var tries = 0;
            var maxTries = 60;
            var timer = setInterval(function() {
                tries += 1;
                if (window.google && google.maps && google.maps.Geocoder) {
                    clearInterval(timer);
                    resolve();
                    return;
                }
                if (tries >= maxTries) {
                    clearInterval(timer);
                    resolve();
                }
            }, 200);
        });
    }

    var liveRouteMap = null;
    var liveRouteMarkers = [];
    var liveRoutePolyline = null;
    var liveRouteMapBootTimer = null;
    var liveRouteMapRefreshPending = false;
    var liveRoutePolylineFetchActive = false;
    var liveRouteThemeObserver = null;
    var liveRouteCalcLastSignature = '';
    var liveRouteMapRenderSignature = '';
    var liveMapAddressSnapshotByKey = {};
    var liveRouteMapPendingRefreshOptions = null;
    var confirmWireframeResizeObserver = null;
    var liveTaxiOverlays = {};
    var liveTaxiPrevPositions = {};
    var liveTaxiPollTimer = null;
    var marketplaceAvailabilityPollTimer = null;
    var marketplaceDispatchReady = null;
    var marketplaceAvailabilityCheckInFlight = false;
    var marketplaceAvailabilityLastPickupKey = '';
    var MARKETPLACE_UNAVAILABLE_MESSAGE = 'Er zijn momenteel geen taxi\'s beschikbaar in de buurt van deze ophaallocatie.';
    var liveTaxiDidFit = false;
    var liveTaxiFittedWithPickup = false;
    var liveTaxiFitRetryTimer = null;
    var liveTaxiZoomOutAt = 0;
    var liveTaxiFitFromCode = false;
    var liveTaxiFitGeneration = 0;
    var liveTaxiLastZoom = null;
    var liveTaxiExpectZoomIn = false;
    var liveTaxiViewportWatchBound = false;
    var liveTaxiUserZoomed = false;
    var liveTaxiViewportPinned = false;
    var liveTaxiMapMode = 'live';
    var liveTaxiShowAllBound = false;
    var liveTaxiShowAllAt = 0;
    var liveTaxiCount = 0;
    var liveFleetCarColorApplied = '';
    var BookingTaxiOverlay = null;

    function resolveFleetCarColor(taxi) {
        return '#f5c400';
    }

    function withFleetCarColor(taxi) {
        if (!taxi || typeof taxi !== 'object') return taxi;
        var next = Object.assign({}, taxi);
        next.color = resolveFleetCarColor(taxi);
        return next;
    }

    function applyFleetCarColorToAllLiveTaxis(color) {
        var hex = resolveFleetCarColor(null);
        if (!hex) return;
        if (config.logic) {
            config.logic.live_fleet_car_color = hex;
        }
        liveFleetCarColorApplied = hex;
        Object.keys(liveTaxiOverlays).forEach(function (id) {
            var overlay = liveTaxiOverlays[id];
            if (!overlay) return;
            if (overlay.taxi) {
                overlay.taxi.color = hex;
            }
            if (overlay.carEl) {
                var img = overlay.carEl.querySelector('img');
                applyBookingTaxiTint(img, overlay.taxi && overlay.taxi.car_style, hex);
            }
        });
    }

    function syncFleetCarColorFromPayload(payload, vehicles) {
        var hex = resolveFleetCarColor(null);
        if (!hex) return;
        if (hex !== liveFleetCarColorApplied) {
            applyFleetCarColorToAllLiveTaxis(hex);
        } else if (config.logic) {
            config.logic.live_fleet_car_color = hex;
        }
    }

    function bookingTaxiHeading(from, to) {
        if (!from || !to) return 0;
        var dLng = (to.lng - from.lng) * Math.PI / 180;
        var lat1 = from.lat * Math.PI / 180;
        var lat2 = to.lat * Math.PI / 180;
        var y = Math.sin(dLng) * Math.cos(lat2);
        var x = Math.cos(lat1) * Math.sin(lat2) - Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLng);
        return (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
    }

    function ensureBookingTaxiOverlayClass() {
        if (BookingTaxiOverlay || !window.google || !google.maps || !google.maps.OverlayView) return BookingTaxiOverlay;
        BookingTaxiOverlay = function (map, taxi, heading, iconUrl) {
            this.taxiId = taxi.id;
            this.taxi = taxi;
            this.position = new google.maps.LatLng(taxi.lat, taxi.lng);
            this.heading = heading || 0;
            this.iconUrl = iconUrl;
            this.setMap(map);
        };
        BookingTaxiOverlay.prototype = new google.maps.OverlayView();
        BookingTaxiOverlay.prototype.onAdd = function () {
            this.div = document.createElement('div');
            this.div.className = 'booking-live-taxi-marker';
            var badge = document.createElement('span');
            badge.className = 'booking-live-taxi-marker__status';
            this.statusEl = badge;
            var wrap = document.createElement('div');
            wrap.className = 'booking-live-taxi-marker__car';
            var img = document.createElement('img');
            img.src = this.iconUrl;
            img.alt = '';
            wrap.appendChild(img);
            this.carEl = wrap;
            this.div.appendChild(badge);
            this.div.appendChild(wrap);
            this.applyTaxiStatus(this.taxi);
            applyBookingTaxiTint(img, this.taxi && this.taxi.car_style, resolveFleetCarColor(this.taxi));
            var panes = this.getPanes();
            if (panes && panes.overlayMouseTarget) {
                panes.overlayMouseTarget.appendChild(this.div);
            }
        };
        BookingTaxiOverlay.prototype.draw = function () {
            if (!this.div) return;
            var proj = this.getProjection();
            if (!proj) return;
            var point = proj.fromLatLngToDivPixel(this.position);
            if (!point) return;
            this.div.style.left = point.x + 'px';
            this.div.style.top = point.y + 'px';
            if (this.carEl) {
                this.carEl.style.transform = 'rotate(' + this.heading + 'deg)';
            }
        };
        BookingTaxiOverlay.prototype.onRemove = function () {
            if (this.div && this.div.parentNode) {
                this.div.parentNode.removeChild(this.div);
            }
            this.div = null;
            this.carEl = null;
            this.statusEl = null;
        };
        BookingTaxiOverlay.prototype.applyTaxiStatus = function (taxi) {
            if (!this.div) return;
            var status = taxi && taxi.status ? String(taxi.status) : '';
            this.div.classList.toggle('is-occupied', status === 'occupied');
            this.div.classList.toggle('is-free', status === 'free');
            if (this.statusEl) {
                this.statusEl.textContent = taxi && taxi.status_label ? String(taxi.status_label) : (status === 'occupied' ? 'Bezet' : (status === 'free' ? 'Vrij' : ''));
                this.statusEl.style.display = status ? '' : 'none';
            }
        };
        BookingTaxiOverlay.prototype.updateTaxi = function (taxi, heading) {
            this.taxi = taxi;
            this.position = new google.maps.LatLng(taxi.lat, taxi.lng);
            this.heading = heading || this.heading || 0;
            this.applyTaxiStatus(taxi);
            if (this.carEl) {
                var img = this.carEl.querySelector('img');
                applyBookingTaxiTint(img, taxi && taxi.car_style, resolveFleetCarColor(taxi));
            }
            this.draw();
        };
        return BookingTaxiOverlay;
    }

    function taxiIconUrl(style) {
        var key = String(style || 'sedan');
        return bookingTaxiCarUrls[key] || bookingTaxiCarUrls.sedan || '';
    }

    var bookingTaxiTintCache = {};
    var bookingTaxiAssetCache = {};

    function bookingTaxiHexToRgb(hex) {
        var h = String(hex || '').replace('#', '');
        if (h.length === 3) {
            h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        }
        if (h.length !== 6) return { r: 245, g: 196, b: 0 };
        return {
            r: parseInt(h.slice(0, 2), 16),
            g: parseInt(h.slice(2, 4), 16),
            b: parseInt(h.slice(4, 6), 16)
        };
    }

    function bookingTaxiIsMagentaPixel(r, g, b, a) {
        if (a < 16) return false;
        var magenta = (r + b) / 2 - g;
        return magenta > 28 && g < 170 && r > 40 && b > 40;
    }

    function bookingTaxiTintSource(source, hex) {
        var canvas = document.createElement('canvas');
        canvas.width = source.naturalWidth || source.width;
        canvas.height = source.naturalHeight || source.height;
        var ctx = canvas.getContext('2d');
        if (!ctx || !canvas.width) return '';
        ctx.drawImage(source, 0, 0);
        var image = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var px = image.data;
        var rgb = bookingTaxiHexToRgb(hex);
        for (var i = 0; i < px.length; i += 4) {
            if (px[i + 3] < 16) {
                px[i] = 0;
                px[i + 1] = 0;
                px[i + 2] = 0;
                px[i + 3] = 0;
                continue;
            }
            if (!bookingTaxiIsMagentaPixel(px[i], px[i + 1], px[i + 2], px[i + 3])) continue;
            var shade = Math.max(px[i], px[i + 2]) / 255;
            shade = Math.max(0.18, Math.min(1, shade));
            px[i] = Math.round(rgb.r * shade);
            px[i + 1] = Math.round(rgb.g * shade);
            px[i + 2] = Math.round(rgb.b * shade);
        }
        ctx.putImageData(image, 0, 0);
        return canvas.toDataURL('image/png');
    }

    function applyBookingTaxiTint(imgEl, style, color) {
        if (!imgEl || !color) return;
        var key = String(style || 'sedan') + '|' + String(color).toLowerCase();
        if (bookingTaxiTintCache[key]) {
            imgEl.src = bookingTaxiTintCache[key];
            return;
        }
        var src = taxiIconUrl(style);
        if (!src) return;
        var source = bookingTaxiAssetCache[src];
        var run = function (asset) {
            if (!asset) return;
            try {
                var url = bookingTaxiTintSource(asset, color);
                if (url) {
                    bookingTaxiTintCache[key] = url;
                    imgEl.src = url;
                }
            } catch (e) {}
        };
        if (source && source.complete) {
            run(source);
            return;
        }
        var loader = new Image();
        loader.onload = function () {
            bookingTaxiAssetCache[src] = loader;
            run(loader);
        };
        loader.src = src;
    }

    function liveFleetRefreshMs() {
        var seconds = parseInt(config.logic && config.logic.live_fleet_refresh_seconds != null
            ? config.logic.live_fleet_refresh_seconds
            : 1, 10);
        if (isNaN(seconds)) seconds = 1;
        return Math.max(1, Math.min(30, seconds)) * 1000;
    }

    function marketplaceAvailabilityCheckMs() {
        var seconds = parseInt(config.logic && config.logic.marketplace_availability_check_seconds != null
            ? config.logic.marketplace_availability_check_seconds
            : 3, 10);
        if (isNaN(seconds)) seconds = 3;
        return Math.max(1, Math.min(30, seconds)) * 1000;
    }

    function marketplaceRadiusKm() {
        var km = parseFloat(config.logic && config.logic.marketplace_radius_km != null
            ? config.logic.marketplace_radius_km
            : 10);
        if (isNaN(km) || km <= 0) km = 10;
        return Math.max(1, Math.min(100, km));
    }

    function setMarketplaceAvailabilityStatus(message, tone) {
        if (!getBookingModuleRoot()) return;
        var els = root.querySelectorAll('[data-marketplace-availability]');
        els.forEach(function(el) {
            el.textContent = message || '';
            el.classList.toggle('hidden', !message);
            el.classList.remove(
                'text-red-600', 'dark:text-red-300',
                'text-amber-700', 'dark:text-amber-300',
                'text-orange-600', 'dark:text-orange-400',
                'text-slate-600', 'dark:text-slate-300',
                'text-emerald-700', 'dark:text-emerald-300',
                'booking-trip-price-card__status--warn'
            );
            if (!message) return;
            if (tone === 'error') {
                // Geen vrije taxi: oranje waarschuwing (duidelijker dan rood/muted)
                el.classList.add('text-orange-600', 'dark:text-orange-400');
                if (el.hasAttribute('data-trip-price-status')) {
                    el.classList.add('booking-trip-price-card__status--warn');
                }
            } else if (tone === 'ok') {
                el.classList.add('text-emerald-700', 'dark:text-emerald-300');
            } else if (tone === 'wait') {
                el.classList.add('text-amber-700', 'dark:text-amber-300');
            } else {
                el.classList.add('text-slate-600', 'dark:text-slate-300');
            }
        });
    }

    function applyMarketplaceDispatchReady(ready, options) {
        options = options || {};
        if (!bookingMarketplaceDispatch) return;
        // Zonder ophaallocatie geen statusmelding (kaartpoll mag dit niet forceren).
        if (!isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            marketplaceDispatchReady = null;
            setMarketplaceAvailabilityStatus('', '');
            return;
        }
        var prev = marketplaceDispatchReady;
        marketplaceDispatchReady = !!ready;
        if (marketplaceDispatchReady) {
            setMarketplaceAvailabilityStatus('Er zijn taxi\'s in de buurt beschikbaar. Je kunt de boeking voortzetten.', 'ok');
            var errEl = root.querySelector('[data-booking-error]');
            if (errEl && String(errEl.textContent || '') === MARKETPLACE_UNAVAILABLE_MESSAGE) {
                clearError();
            }
            if (prev === false && options.requestQuotes !== false) {
                requestQuotes();
            }
            return;
        }
        setMarketplaceAvailabilityStatus(MARKETPLACE_UNAVAILABLE_MESSAGE + ' We blijven dit automatisch controleren.', 'error');
        // Prijsindicatie blijft relevant zonder online taxi (HQ-/platformtarief).
        if (options.requestQuotes !== false && (prev === true || prev === null)) {
            requestQuotes();
        }
    }

    function ensureMarketplaceDispatchReady() {
        if (!bookingMarketplaceDispatch) return true;
        if (!isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            setMarketplaceAvailabilityStatus('', '');
            showError('Kies een ophaallocatie, zodat we de dichtstbijzijnde taxi\'s kunnen koppelen.');
            return false;
        }
        if (marketplaceDispatchReady === true) return true;
        showError(MARKETPLACE_UNAVAILABLE_MESSAGE);
        setMarketplaceAvailabilityStatus(MARKETPLACE_UNAVAILABLE_MESSAGE + ' We blijven dit automatisch controleren.', 'error');
        checkMarketplaceAvailability(true);
        return false;
    }

    function syncLiveMapEmptyState() {
        if (!getBookingModuleRoot()) return;
        var emptyEl = root.querySelector('[data-booking-live-map-empty]');
        if (!emptyEl) return;
        var hasRoute = liveRouteMarkers.length > 0 || !!liveRoutePolyline;
        emptyEl.classList.toggle('hidden', hasRoute || liveTaxiCount > 0);
    }

    function upsertLiveTaxis(vehicles) {
        if (!bookingMarketplaceFleet || !liveRouteMap) return;
        var Overlay = ensureBookingTaxiOverlayClass();
        if (!Overlay) return;
        var nextIds = {};
        var points = [];
        (Array.isArray(vehicles) ? vehicles : []).forEach(function (rawTaxi) {
            var taxi = withFleetCarColor(rawTaxi);
            if (!taxi || !taxi.id || !isValidMapCoord(taxi.lat, taxi.lng)) return;
            nextIds[taxi.id] = true;
            var pos = { lat: Number(taxi.lat), lng: Number(taxi.lng) };
            points.push(pos);
            var prev = liveTaxiPrevPositions[taxi.id];
            var serverHeading = Number(taxi.heading);
            var heading = isFinite(serverHeading)
                ? serverHeading
                : (prev ? bookingTaxiHeading(prev, pos) : 0);
            liveTaxiPrevPositions[taxi.id] = pos;
            if (liveTaxiOverlays[taxi.id]) {
                liveTaxiOverlays[taxi.id].updateTaxi(taxi, heading);
            } else {
                liveTaxiOverlays[taxi.id] = new Overlay(liveRouteMap, taxi, heading, taxiIconUrl(taxi.car_style));
            }
        });
        Object.keys(liveTaxiOverlays).forEach(function (id) {
            if (!nextIds[id]) {
                liveTaxiOverlays[id].setMap(null);
                delete liveTaxiOverlays[id];
                delete liveTaxiPrevPositions[id];
            }
        });
        liveTaxiCount = Object.keys(liveTaxiOverlays).length;
        syncLiveMapEmptyState();
        maybeFitLiveTaxiViewport(points);
    }

    function collectLiveTaxiPoints() {
        var points = [];
        Object.keys(liveTaxiPrevPositions).forEach(function (id) {
            var pos = liveTaxiPrevPositions[id];
            if (pos && isValidMapCoord(pos.lat, pos.lng)) {
                points.push({ lat: Number(pos.lat), lng: Number(pos.lng) });
            }
        });
        return points;
    }

    function liveTaxisHaveRouteViewport() {
        return resolvedRouteWaypoints().length >= 2;
    }

    function liveTaxiPointsInsideMap(points) {
        if (!liveRouteMap || !points || !points.length || !window.google || !google.maps) return true;
        var bounds = liveRouteMap.getBounds();
        if (!bounds || typeof bounds.contains !== 'function') {
            return !liveTaxiDidFit;
        }
        for (var i = 0; i < points.length; i++) {
            if (!bounds.contains(new google.maps.LatLng(points[i].lat, points[i].lng))) {
                return false;
            }
        }
        return true;
    }

    function collectLiveTaxiFitPoints(points) {
        var fitPoints = (points || []).slice();
        if (isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            fitPoints.push({ lat: Number(state.pickup_lat), lng: Number(state.pickup_lng) });
        }
        resolvedRouteWaypoints().forEach(function (wp) {
            if (isValidMapCoord(wp.lat, wp.lng)) {
                fitPoints.push({ lat: Number(wp.lat), lng: Number(wp.lng) });
            }
        });
        return fitPoints;
    }

    function syncLiveTaxiShowAllButton() {
        if (!getBookingModuleRoot()) return;
        var liveActive = !liveTaxiUserZoomed && liveTaxiMapMode === 'live';
        var allActive = !liveTaxiUserZoomed && liveTaxiMapMode === 'all';
        var liveBtn = root.querySelector('[data-booking-live-available]');
        var allBtn = root.querySelector('[data-booking-live-show-all]');
        if (liveBtn) {
            liveBtn.setAttribute('aria-pressed', liveActive ? 'true' : 'false');
            liveBtn.classList.toggle('is-active', liveActive);
        }
        if (allBtn) {
            allBtn.setAttribute('aria-pressed', allActive ? 'true' : 'false');
            allBtn.classList.toggle('is-active', allActive);
        }
    }

    function setLiveTaxiUserZoomed(value) {
        liveTaxiUserZoomed = !!value;
        if (liveTaxiUserZoomed) {
            liveTaxiViewportPinned = false;
        }
        syncLiveTaxiShowAllButton();
    }

    function isLiveAvailableTaxi(taxi) {
        if (!taxi) return false;
        if (taxi.busy === true) return false;
        if (String(taxi.status || '') === 'occupied') return false;
        return true;
    }

    function collectLiveAvailableTaxiPoints() {
        var points = [];
        Object.keys(liveTaxiOverlays).forEach(function (id) {
            var overlay = liveTaxiOverlays[id];
            var taxi = overlay && overlay.taxi;
            var pos = liveTaxiPrevPositions[id];
            if (!pos || !isValidMapCoord(pos.lat, pos.lng)) return;
            if (!isLiveAvailableTaxi(taxi)) return;
            points.push({ lat: Number(pos.lat), lng: Number(pos.lng) });
        });
        return points;
    }

    function fitLiveTaxiModePoints(points) {
        if (!liveRouteMap || !points || !points.length) return false;
        if (liveTaxiFitRetryTimer) {
            clearTimeout(liveTaxiFitRetryTimer);
            liveTaxiFitRetryTimer = null;
        }
        liveTaxiShowAllAt = Date.now();
        liveTaxiExpectZoomIn = true;
        liveTaxiDidFit = true;
        liveTaxiFittedWithPickup = isValidMapCoord(state.pickup_lat, state.pickup_lng);
        liveTaxiViewportPinned = true;
        setLiveTaxiUserZoomed(false);
        fitLiveRouteViewport(points, {
            padding: { top: 48, right: 36, bottom: 48, left: 36 },
            maxZoom: 14,
        });
        return true;
    }

    function showLiveAvailableTaxis() {
        if (!liveRouteMap) return;
        liveTaxiMapMode = 'live';
        var points = collectLiveAvailableTaxiPoints();
        if (!points.length) {
            points = collectLiveTaxiPoints();
        }
        if (!fitLiveTaxiModePoints(points)) {
            syncLiveTaxiShowAllButton();
        }
    }

    function beginLiveTaxiFitFromCode() {
        liveTaxiFitFromCode = true;
        var generation = ++liveTaxiFitGeneration;
        if (!liveRouteMap || !window.google || !google.maps || !google.maps.event) {
            liveTaxiFitFromCode = false;
            return;
        }
        google.maps.event.addListenerOnce(liveRouteMap, 'idle', function () {
            setTimeout(function () {
                if (generation !== liveTaxiFitGeneration) return;
                liveTaxiFitFromCode = false;
                liveTaxiExpectZoomIn = false;
            }, 120);
        });
    }

    function showAllLiveTaxis() {
        if (!liveRouteMap) return;
        liveTaxiMapMode = 'all';
        var points = collectLiveTaxiPoints();
        if (!fitLiveTaxiModePoints(points)) {
            syncLiveTaxiShowAllButton();
        }
    }

    function maybeFitLiveTaxiViewport(points, options) {
        options = options || {};
        var force = !!options.force;
        if (!liveRouteMap || !points || !points.length) return;
        // Na “Alle auto’s” of handmatige zoom: niet blijven najagen / oscillereren.
        if (!force && (liveTaxiUserZoomed || liveTaxiViewportPinned || (Date.now() - liveTaxiShowAllAt < 2500))) return;
        var hasPickup = isValidMapCoord(state.pickup_lat, state.pickup_lng);
        var needsInitialFit = !liveTaxiDidFit || (hasPickup && !liveTaxiFittedWithPickup && !liveTaxisHaveRouteViewport());
        var needsZoomOut = liveTaxiDidFit && !liveTaxiPointsInsideMap(points);
        if (!force && !needsInitialFit && !needsZoomOut) return;
        if (needsInitialFit && liveTaxisHaveRouteViewport() && !needsZoomOut && !force) {
            liveTaxiDidFit = true;
            liveTaxiFittedWithPickup = true;
            return;
        }
        if (needsZoomOut && !force) {
            var now = Date.now();
            if (now - liveTaxiZoomOutAt < 1500) return;
            liveTaxiZoomOutAt = now;
        }

        liveTaxiExpectZoomIn = !!(force || needsInitialFit);
        liveTaxiDidFit = true;
        liveTaxiFittedWithPickup = !!hasPickup;
        var fitPoints = force ? (points || []).slice() : collectLiveTaxiFitPoints(points);
        var currentZoom = liveRouteMap.getZoom();
        var fitOptions = {
            padding: { top: 48, right: 36, bottom: 48, left: 36 },
            maxZoom: (!force && needsZoomOut && typeof currentZoom === 'number')
                ? currentZoom
                : (force ? 14 : 15),
        };
        if (liveTaxiFitRetryTimer) {
            clearTimeout(liveTaxiFitRetryTimer);
            liveTaxiFitRetryTimer = null;
        }
        fitLiveRouteViewport(fitPoints, fitOptions);
    }

    function bindLiveTaxiShowAllButton() {
        if (liveTaxiShowAllBound) return;
        liveTaxiShowAllBound = true;
        syncLiveTaxiShowAllButton();
    }

    function isLiveTaxiZoomControl(target) {
        var btn = target && target.closest ? target.closest('button') : null;
        if (!btn) return false;
        var label = String(btn.getAttribute('aria-label') || btn.getAttribute('title') || '').toLowerCase();
        return label.indexOf('zoom') !== -1 || label.indexOf('inzoomen') !== -1 || label.indexOf('uitzoomen') !== -1;
    }

    function bindLiveTaxiViewportWatch() {
        if (liveTaxiViewportWatchBound || !liveRouteMap || !window.google || !google.maps || !google.maps.event) return;
        liveTaxiViewportWatchBound = true;
        bindLiveTaxiShowAllButton();
        var mapEl = root.querySelector('[data-booking-live-map]');
        if (mapEl) {
            mapEl.addEventListener('pointerdown', function (event) {
                if (isLiveTaxiZoomControl(event.target)) setLiveTaxiUserZoomed(true);
            }, true);
            mapEl.addEventListener('wheel', function () {
                setLiveTaxiUserZoomed(true);
            }, { passive: true });
            mapEl.addEventListener('touchstart', function (event) {
                if (event.touches && event.touches.length >= 2) setLiveTaxiUserZoomed(true);
            }, { passive: true });
        }
        google.maps.event.addListener(liveRouteMap, 'zoom_changed', function () {
            var zoom = liveRouteMap.getZoom();
            var previous = liveTaxiLastZoom;
            if (typeof zoom === 'number') liveTaxiLastZoom = zoom;
            if (!liveTaxiDidFit) return;
            if (typeof previous !== 'number' || typeof zoom !== 'number' || zoom <= previous + 0.05) return;
            if (liveTaxiFitFromCode || liveTaxiExpectZoomIn || (Date.now() - liveTaxiShowAllAt < 2500)) return;
            setLiveTaxiUserZoomed(true);
        });
        // Geen auto-fit op idle: dat veroorzaakte zoom-oscillatie met fitBounds/poll.
    }

    function fetchNearbyTaxis(options) {
        options = options || {};
        if (!nearbyTaxisUrl) return Promise.resolve();
        if (!bookingMarketplaceFleet && !bookingMarketplaceDispatch) return Promise.resolve();
        var params = new URLSearchParams({ section_key: String(sectionKey || '') });
        if (pageId) params.set('page_id', String(pageId));
        if (bookingModuleName) params.set('module', String(bookingModuleName));
        if (bookingMarketplaceDispatch || bookingMarketplaceFleet) {
            params.set('radius_km', String(marketplaceRadiusKm()));
        }
        if (isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            params.set('lat', String(state.pickup_lat));
            params.set('lng', String(state.pickup_lng));
        }
        return fetch(nearbyTaxisUrl + '?' + params.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then(function (res) { return res.ok ? res.json() : Promise.reject(res); })
            .then(function (payload) {
                if (payload && Array.isArray(payload.vehicles) && bookingMarketplaceFleet) {
                    syncFleetCarColorFromPayload(payload, payload.vehicles);
                    upsertLiveTaxis(payload.vehicles);
                } else if (payload) {
                    syncFleetCarColorFromPayload(payload, payload.vehicles || []);
                }
                if (
                    bookingMarketplaceDispatch
                    && payload
                    && payload.marketplace
                    && isValidMapCoord(state.pickup_lat, state.pickup_lng)
                ) {
                    applyMarketplaceDispatchReady(!!payload.marketplace.dispatch_ready, {
                        requestQuotes: options.requestQuotes !== false,
                    });
                }
                return payload;
            })
            .catch(function () { /* laat laatste posities staan bij een mislukte poll */ });
    }

    function checkMarketplaceAvailability(force) {
        if (!bookingMarketplaceDispatch || !nearbyTaxisUrl) return Promise.resolve();
        if (!isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            marketplaceDispatchReady = null;
            marketplaceAvailabilityLastPickupKey = '';
            setMarketplaceAvailabilityStatus('', '');
            return Promise.resolve();
        }
        var pickupKey = String(state.pickup_lat) + ',' + String(state.pickup_lng);
        if (!force && marketplaceAvailabilityCheckInFlight && marketplaceAvailabilityLastPickupKey === pickupKey) {
            return Promise.resolve();
        }
        marketplaceAvailabilityLastPickupKey = pickupKey;
        marketplaceAvailabilityCheckInFlight = true;
        // Silent background refresh: keep orange/green status; only show wait on first unknown check.
        if (marketplaceDispatchReady === null) {
            setMarketplaceAvailabilityStatus('We zoeken naar beschikbare taxi\'s in de buurt…', 'wait');
        }
        return fetchNearbyTaxis({ requestQuotes: true }).finally(function () {
            marketplaceAvailabilityCheckInFlight = false;
        });
    }

    function startMarketplaceAvailabilityPolling() {
        if (!bookingMarketplaceDispatch) return;
        if (!isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            stopMarketplaceAvailabilityPolling();
            setMarketplaceAvailabilityStatus('', '');
            return;
        }
        checkMarketplaceAvailability(true);
        if (marketplaceAvailabilityPollTimer) {
            clearInterval(marketplaceAvailabilityPollTimer);
            marketplaceAvailabilityPollTimer = null;
        }
        marketplaceAvailabilityPollTimer = setInterval(function () {
            checkMarketplaceAvailability(false);
        }, marketplaceAvailabilityCheckMs());
    }

    function stopMarketplaceAvailabilityPolling() {
        if (marketplaceAvailabilityPollTimer) {
            clearInterval(marketplaceAvailabilityPollTimer);
            marketplaceAvailabilityPollTimer = null;
        }
    }

    function syncMarketplaceAvailabilityPolling() {
        if (!bookingMarketplaceDispatch) return;
        if (!isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            stopMarketplaceAvailabilityPolling();
            marketplaceDispatchReady = null;
            marketplaceAvailabilityLastPickupKey = '';
            setMarketplaceAvailabilityStatus('', '');
            return;
        }
        startMarketplaceAvailabilityPolling();
    }

    function startLiveTaxiPolling() {
        if (!bookingMarketplaceFleet) return;
        fetchNearbyTaxis({ requestQuotes: false });
        if (liveTaxiPollTimer) return;
        liveTaxiPollTimer = setInterval(function () {
            fetchNearbyTaxis({ requestQuotes: false });
        }, liveFleetRefreshMs());
    }

    function bindConfirmWireframeHeightSync() {
        if (!bookingSplitMapV2 || confirmWireframeResizeObserver || typeof ResizeObserver === 'undefined') return;
        var wireframe = root.querySelector('.booking-confirm-wireframe');
        var bodySplit = root.querySelector('.booking-module-v2-card-body-split');
        var card = root.querySelector('.booking-module-card');
        if (!wireframe && !bodySplit && !card) return;
        confirmWireframeResizeObserver = new ResizeObserver(function() {
            scheduleConfirmWireframeMapHeightSync();
        });
        if (wireframe) confirmWireframeResizeObserver.observe(wireframe);
        if (bodySplit) confirmWireframeResizeObserver.observe(bodySplit);
        if (card) confirmWireframeResizeObserver.observe(card);
    }

    function routeAddressInputKey(input) {
        if (!input) return '';
        var field = input.getAttribute('data-field');
        if (field === 'pickup_address') return 'pickup';
        if (field === 'dropoff_address') return 'dropoff';
        if (input.hasAttribute('data-stopover-input') && getBookingModuleRoot()) {
            var stopInputs = root.querySelectorAll('[data-stopover-input]');
            var idx = Array.prototype.indexOf.call(stopInputs, input);
            return 'stopover-' + (idx >= 0 ? idx : 0);
        }
        return '';
    }

    function rememberLiveMapAddressSnapshot(input) {
        var key = routeAddressInputKey(input);
        if (!key) return;
        liveMapAddressSnapshotByKey[key] = String(input.value || '').trim();
    }

    function liveMapAddressChanged(input) {
        var key = routeAddressInputKey(input);
        if (!key) return false;
        var current = String(input.value || '').trim();
        if (!Object.prototype.hasOwnProperty.call(liveMapAddressSnapshotByKey, key)) {
            liveMapAddressSnapshotByKey[key] = current;
            return current !== '';
        }
        if (liveMapAddressSnapshotByKey[key] === current) return false;
        liveMapAddressSnapshotByKey[key] = current;
        return true;
    }

    function routeInputMissingCoords(input) {
        if (!input) return false;
        var address = String(input.value || '').trim();
        if (!address) return false;
        var field = input.getAttribute('data-field');
        if (field === 'pickup_address') {
            return !isValidMapCoord(state.pickup_lat, state.pickup_lng);
        }
        if (field === 'dropoff_address') {
            return !isValidMapCoord(state.dropoff_lat, state.dropoff_lng);
        }
        if (input.hasAttribute('data-stopover-input') && getBookingModuleRoot()) {
            var stopInputs = root.querySelectorAll('[data-stopover-input]');
            var stopIndex = Array.prototype.indexOf.call(stopInputs, input);
            if (stopIndex < 0) return false;
            var geo = (state.stopovers_geo && state.stopovers_geo[stopIndex]) ? state.stopovers_geo[stopIndex] : null;
            return !geo || !isValidMapCoord(geo.lat, geo.lng);
        }
        return false;
    }

    function shouldSyncLiveMapForInput(input) {
        if (!input) return false;
        return liveMapAddressChanged(input) || routeInputMissingCoords(input);
    }

    function snapshotRouteAddressInputs() {
        if (!getBookingModuleRoot()) return;
        root.querySelectorAll('[data-field="pickup_address"], [data-field="dropoff_address"], [data-stopover-input]').forEach(function(input) {
            rememberLiveMapAddressSnapshot(input);
        });
    }

    function liveRouteMapRenderKey() {
        return routeCoordsSignature() + '|' + String(state.summary_route_polyline || '').trim();
    }

    function routeLabelForAddressInput(input) {
        if (!input) return '';
        var field = input.getAttribute('data-field');
        if (field === 'pickup_address') return routeLabelForIndex(0);
        if (field === 'dropoff_address') {
            var waypoints = buildRouteWaypoints();
            if (waypoints.length) return waypoints[waypoints.length - 1].label || routeLabelForIndex(waypoints.length - 1);
            return routeLabelForIndex(1);
        }
        if (input.hasAttribute('data-stopover-input') && getBookingModuleRoot()) {
            var stopInputs = root.querySelectorAll('[data-stopover-input]');
            var stopIndex = Array.prototype.indexOf.call(stopInputs, input);
            var labelIndex = (String(state.pickup_address || '').trim() ? 1 : 0) + Math.max(0, stopIndex);
            return routeLabelForIndex(labelIndex);
        }
        return '';
    }

    function normalizeLiveRouteMapRefreshOptions(options) {
        if (typeof options === 'boolean') {
            return { force: options };
        }
        return options || {};
    }

    var liveRouteMapDarkStyles = [
        { elementType: 'geometry', stylers: [{ color: '#1d2c4d' }] },
        { elementType: 'labels.text.fill', stylers: [{ color: '#8ec3b9' }] },
        { elementType: 'labels.text.stroke', stylers: [{ color: '#1a3646' }] },
        { featureType: 'road', elementType: 'geometry', stylers: [{ color: '#304a7d' }] },
        { featureType: 'road', elementType: 'geometry.stroke', stylers: [{ color: '#212a37' }] },
        { featureType: 'road.highway', elementType: 'geometry', stylers: [{ color: '#746855' }] },
        { featureType: 'road.highway', elementType: 'geometry.stroke', stylers: [{ color: '#1f2835' }] },
        { featureType: 'water', elementType: 'geometry', stylers: [{ color: '#0e1626' }] },
        { featureType: 'poi', elementType: 'labels.text.fill', stylers: [{ color: '#8ec3b9' }] },
        { featureType: 'administrative', elementType: 'geometry.stroke', stylers: [{ color: '#1a3646' }] },
    ];

    function isBookingWebsiteDarkMode() {
        if (root && root.getAttribute('data-booking-skin') === 'light') return false;
        if (root && root.getAttribute('data-booking-skin') === 'dark') return true;
        return document.documentElement.classList.contains('dark');
    }

    function liveRouteMapAppearanceOptions() {
        if (isBookingWebsiteDarkMode()) {
            return { styles: liveRouteMapDarkStyles };
        }
        return { styles: [] };
    }

    function applyLiveRouteMapAppearance() {
        if (!liveRouteMap || !window.google || !google.maps) return;
        try {
            liveRouteMap.setOptions(liveRouteMapAppearanceOptions());
        } catch (themeErr) {
            /* ignore */
        }
    }

    function triggerLiveRouteMapResize() {
        if (!bookingSplitMapV2 || !liveRouteMap || !window.google || !google.maps || !google.maps.event) return;
        google.maps.event.trigger(liveRouteMap, 'resize');
        var polyline = String(state.summary_route_polyline || '').trim();
        var points = liveRoutePathFromEncodedPolyline(polyline);
        if (!points.length) {
            buildRouteWaypoints().forEach(function(wp) {
                if (isValidMapCoord(wp.lat, wp.lng)) {
                    points.push({ lat: Number(wp.lat), lng: Number(wp.lng) });
                }
            });
        }
        if (points.length) {
            window.requestAnimationFrame(function() {
                fitLiveRouteViewport(points);
            });
        }
    }

    function resetConfirmWireframeMapHeights() {
        if (!bookingSplitMapV2) return;
        var mapInner = root.querySelector('.booking-module-v2-map-inner');
        var mapCanvas = root.querySelector('.booking-module-v2-map-canvas');
        var mapCol = root.querySelector('.booking-module-v2-map-col');
        if (mapInner) {
            mapInner.style.height = '';
            mapInner.style.minHeight = '';
        }
        if (mapCanvas) {
            mapCanvas.style.height = '';
            mapCanvas.style.minHeight = '';
        }
        if (mapCol) {
            mapCol.style.paddingTop = '';
        }
    }

    function syncConfirmMapTopAlign() {
        if (!bookingSplitMapV2 || !bookingMapInsideContent || getCurrentStepKey() !== 'confirm') return;
        var wireframe = root.querySelector('.booking-confirm-wireframe');
        var mapCol = root.querySelector('.booking-module-v2-map-col');
        var bodySplit = root.querySelector('.booking-module-v2-card-body-split');
        if (!wireframe || !mapCol || !bodySplit) return;
        if (window.matchMedia && !window.matchMedia('(min-width: 1024px)').matches) {
            mapCol.style.paddingTop = '';
            return;
        }
        var offset = Math.max(0, Math.round(wireframe.getBoundingClientRect().top - bodySplit.getBoundingClientRect().top));
        mapCol.style.paddingTop = offset + 'px';
    }

    function syncConfirmWireframeMapHeights() {
        if (!bookingSplitMapV2) return;
        if (!bookingMapInsideContent || getCurrentStepKey() !== 'confirm') {
            resetConfirmWireframeMapHeights();
            return;
        }
        syncConfirmMapTopAlign();
        var wireframe = root.querySelector('.booking-confirm-wireframe');
        var mapInner = root.querySelector('.booking-module-v2-map-inner');
        var mapCanvas = root.querySelector('.booking-module-v2-map-canvas');
        if (!wireframe || !mapInner || !mapCanvas) return;
        var height = Math.max(wireframe.scrollHeight, wireframe.offsetHeight, 280);
        mapInner.style.height = height + 'px';
        mapInner.style.minHeight = height + 'px';
        mapCanvas.style.height = height + 'px';
        mapCanvas.style.minHeight = height + 'px';
    }

    function scheduleConfirmWireframeMapHeightSync() {
        if (!bookingSplitMapV2) return;
        window.requestAnimationFrame(function() {
            window.requestAnimationFrame(function() {
                syncConfirmWireframeMapHeights();
                triggerLiveRouteMapResize();
            });
        });
    }

    function bindLiveRouteMapThemeSync() {
        if (liveRouteThemeObserver || !bookingSplitMapV2) return;
        liveRouteThemeObserver = new MutationObserver(function() {
            applyLiveRouteMapAppearance();
        });
        liveRouteThemeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
        document.addEventListener('nexataxi-website-theme-changed', applyLiveRouteMapAppearance);
    }

    function detachLiveRouteMarker(marker) {
        if (!marker || typeof marker.setMap !== 'function') return;
        marker.setMap(null);
    }

    function syncLiveMapForRouteInputs(options) {
        options = normalizeLiveRouteMapRefreshOptions(options);
        if (!bookingSplitMapV2) return Promise.resolve();
        if (mapsApiKey) initLiveRouteMap();
        if (options.refreshOnly) {
            refreshLiveRouteMap(options);
            return Promise.resolve();
        }
        return ensureLiveMapRouteReady(options);
    }

    function createLiveRouteMarker(position, labelText, color, title, options) {
        options = options || {};
        var markerOptions = {
            position: position,
            map: liveRouteMap,
            label: {
                text: labelText,
                color: '#ffffff',
                fontWeight: '700',
                fontSize: '13px',
            },
            title: title || '',
            zIndex: 100 + liveRouteMarkers.length,
            optimized: false,
            icon: {
                path: google.maps.SymbolPath.CIRCLE,
                scale: 18,
                fillColor: color,
                fillOpacity: 1,
                strokeColor: '#ffffff',
                strokeWeight: 3,
            },
        };
        if (options.animate) {
            markerOptions.animation = google.maps.Animation.DROP;
        }
        return new google.maps.Marker(markerOptions);
    }

    function liveRoutePathFromEncodedPolyline(encoded) {
        var polyline = String(encoded || '').trim();
        if (!polyline) return [];
        if (!google.maps.geometry || !google.maps.geometry.encoding || typeof google.maps.geometry.encoding.decodePath !== 'function') {
            return [];
        }
        var decoded = google.maps.geometry.encoding.decodePath(polyline);
        if (!decoded || !decoded.length) return [];
        return decoded.map(function(point) {
            return coordFromMapPoint(point);
        }).filter(function(coord) {
            return !!coord;
        });
    }

    function drawLiveRoutePolyline(pathPoints) {
        if (!liveRouteMap || !Array.isArray(pathPoints) || pathPoints.length < 2) {
            return false;
        }
        liveRoutePolyline = new google.maps.Polyline({
            path: pathPoints,
            geodesic: true,
            strokeColor: '#22c55e',
            strokeOpacity: 0.95,
            strokeWeight: 5,
            zIndex: 10,
            map: liveRouteMap,
        });
        return !!liveRoutePolyline;
    }

    function clearLiveRouteMapOverlays() {
        liveRouteMarkers.forEach(function(marker) {
            detachLiveRouteMarker(marker);
        });
        liveRouteMarkers = [];
        if (liveRoutePolyline) {
            liveRoutePolyline.setMap(null);
            liveRoutePolyline = null;
        }
    }

    function resetLiveRouteMap() {
        if (!bookingSplitMapV2) return;
        liveRouteMapRenderSignature = '';
        liveRouteCalcLastSignature = '';
        liveMapAddressSnapshotByKey = {};
        liveRouteMapRefreshPending = false;
        liveRouteMapPendingRefreshOptions = null;
        liveMapRouteReadyActive = false;
        liveMapRouteReadyQueued = false;
        liveMapRouteReadyPendingOptions = null;
        liveTaxiDidFit = false;
        liveTaxiFittedWithPickup = false;
        liveTaxiZoomOutAt = 0;
        liveTaxiLastZoom = null;
        liveTaxiExpectZoomIn = false;
        liveTaxiViewportPinned = false;
        liveTaxiShowAllAt = 0;
        liveTaxiMapMode = 'live';
        setLiveTaxiUserZoomed(false);
        routeCalcSeq += 1;
        clearLiveRouteMapOverlays();
        var emptyEl = root.querySelector('[data-booking-live-map-empty]');
        if (emptyEl) emptyEl.classList.remove('hidden');
        if (liveRouteMap && window.google && google.maps) {
            liveRouteMap.setCenter({ lat: 52.2215, lng: 6.8937 });
            liveRouteMap.setZoom(11);
            applyLiveRouteMapAppearance();
            triggerLiveRouteMapResize();
        }
    }

    function liveRouteMarkerColor(index, total) {
        if (index === 0) return '#22c55e';
        if (index === total - 1) return '#3b82f6';
        return '#eab308';
    }

    function liveRouteMarkerLabel(index) {
        return routeLabelForIndex(index);
    }

    function isValidMapCoord(lat, lng) {
        if (lat == null || lng == null || lat === '' || lng === '') return false;
        var la = Number(lat);
        var ln = Number(lng);
        return isFinite(la) && isFinite(ln) && Math.abs(la) <= 90 && Math.abs(ln) <= 180;
    }

    function coordFromMapPoint(point) {
        if (!point) return null;
        var lat = typeof point.lat === 'function' ? point.lat() : parseFloat(point.lat);
        var lng = typeof point.lng === 'function' ? point.lng() : parseFloat(point.lng);
        if (!isValidMapCoord(lat, lng)) return null;
        return { lat: lat, lng: lng };
    }

    function fitLiveRouteViewport(points, options) {
        if (!liveRouteMap || !points || !points.length) return;
        beginLiveTaxiFitFromCode();
        options = options || {};
        var minLat = Infinity;
        var maxLat = -Infinity;
        var minLng = Infinity;
        var maxLng = -Infinity;
        var count = 0;
        points.forEach(function(p) {
            if (!p || !isValidMapCoord(p.lat, p.lng)) return;
            var la = Number(p.lat);
            var ln = Number(p.lng);
            minLat = Math.min(minLat, la);
            maxLat = Math.max(maxLat, la);
            minLng = Math.min(minLng, ln);
            maxLng = Math.max(maxLng, ln);
            count += 1;
        });
        if (count === 0) return;
        var maxZoom = typeof options.maxZoom === 'number' ? options.maxZoom : 16;
        var padding = typeof options.padding === 'number'
            ? options.padding
            : { top: 56, right: 72, bottom: 168, left: 56 };
        if (count === 1 || (minLat === maxLat && minLng === maxLng)) {
            liveRouteMap.setCenter({ lat: minLat, lng: minLng });
            liveRouteMap.setZoom(Math.min(14, maxZoom));
            return;
        }
        var boundsLiteral = {
            north: maxLat,
            south: minLat,
            east: maxLng,
            west: minLng,
        };
        try {
            liveRouteMap.fitBounds(boundsLiteral, padding);
        } catch (e1) {
            try {
                liveRouteMap.fitBounds(boundsLiteral);
            } catch (e2) {
                liveRouteMap.setCenter({ lat: (minLat + maxLat) / 2, lng: (minLng + maxLng) / 2 });
                liveRouteMap.setZoom(Math.min(13, maxZoom));
            }
        }
        if (window.google && google.maps && google.maps.event) {
            google.maps.event.addListenerOnce(liveRouteMap, 'idle', function () {
                var zoom = liveRouteMap.getZoom();
                if (typeof zoom === 'number' && zoom > maxZoom) {
                    liveRouteMap.setZoom(maxZoom);
                }
            });
        }
    }

    function calculateLiveMapRoute() {
        if (!bookingSplitMapV2) return Promise.resolve();
        return ensureAllRouteWaypointCoords().then(function() {
            var waypoints = resolvedRouteWaypoints();
            if (waypoints.length < 2 && !(state.pickup_address && state.dropoff_address)) {
                refreshLiveRouteMap();
                return;
            }
            var seq = ++routeCalcSeq;
            state.summary_route_polyline = '';
            var osrmFallback = function() {
                if (waypoints.length < 2) {
                    refreshLiveRouteMap();
                    requestQuotes();
                    return Promise.resolve();
                }
                return fetchOsrmRouteForPoints(waypoints.map(function(wp) {
                    return { lat: Number(wp.lat), lng: Number(wp.lng) };
                }), seq);
            };
            // Traffic-aware Google-route voor realistischere km/min (dichter bij taximeter).
            return fetchGoogleTrafficAwareRoute(seq).catch(function() {
                return osrmFallback();
            });
        });
    }

    function ensureAddressCoordsForField(fieldName) {
        var address = fieldName === 'pickup_address'
            ? String(state.pickup_address || '').trim()
            : String(state.dropoff_address || '').trim();
        if (!address) return Promise.resolve();
        if (fieldName === 'pickup_address' && isValidMapCoord(state.pickup_lat, state.pickup_lng)) {
            return Promise.resolve();
        }
        if (fieldName === 'dropoff_address' && isValidMapCoord(state.dropoff_lat, state.dropoff_lng)) {
            return Promise.resolve();
        }
        return ensureGoogleMapsForGeocode().then(function() {
            return fetchCoordinatesForAddress(address);
        }).then(function(coords) {
            if (!coords) return;
            if (fieldName === 'pickup_address') {
                state.pickup_lat = coords.lat;
                state.pickup_lng = coords.lng;
                if (bookingMarketplaceFleet) {
                    liveTaxiFittedWithPickup = false;
                    fetchNearbyTaxis({ requestQuotes: false });
                }
                syncMarketplaceAvailabilityPolling();
            } else if (fieldName === 'dropoff_address') {
                state.dropoff_lat = coords.lat;
                state.dropoff_lng = coords.lng;
            }
        });
    }

    var liveMapRouteReadyActive = false;
    var liveMapRouteReadyQueued = false;
    var liveMapRouteReadyPendingOptions = null;

    function ensureLiveMapRouteReady(options) {
        options = normalizeLiveRouteMapRefreshOptions(options);
        if (!bookingSplitMapV2) return Promise.resolve();
        syncStateFromFields();
        var waypoints = buildRouteWaypoints();
        if (!waypoints.length) {
            refreshLiveRouteMap(options);
            return Promise.resolve();
        }
        if (liveMapRouteReadyActive) {
            liveMapRouteReadyQueued = true;
            if (options.force) {
                liveMapRouteReadyPendingOptions = Object.assign({}, liveMapRouteReadyPendingOptions || {}, options);
            } else if (!liveMapRouteReadyPendingOptions) {
                liveMapRouteReadyPendingOptions = options;
            }
            return Promise.resolve();
        }
        liveMapRouteReadyActive = true;
        return ensureAllRouteWaypointCoords().then(function() {
            refreshLiveRouteMap(options);
            var resolved = resolvedRouteWaypoints();
            if (resolved.length >= 2 && !String(state.summary_route_polyline || '').trim()) {
                var signature = routeCoordsSignature();
                if (signature !== liveRouteCalcLastSignature) {
                    liveRouteCalcLastSignature = signature;
                    return calculateLiveMapRoute();
                }
            }
        }).finally(function() {
            liveMapRouteReadyActive = false;
            if (liveMapRouteReadyQueued) {
                liveMapRouteReadyQueued = false;
                var pendingOptions = liveMapRouteReadyPendingOptions;
                liveMapRouteReadyPendingOptions = null;
                ensureLiveMapRouteReady(pendingOptions || undefined);
            }
        });
    }

    function refreshLiveRouteMap(options) {
        options = normalizeLiveRouteMapRefreshOptions(options);
        if (!bookingSplitMapV2) return;
        if (!getBookingModuleRoot()) return;
        if (!liveRouteMap || !window.google || !google.maps) {
            liveRouteMapRefreshPending = true;
            liveRouteMapPendingRefreshOptions = options;
            if (mapsApiKey) {
                initLiveRouteMap();
            }
            return;
        }

        try {
        var emptyEl = root.querySelector('[data-booking-live-map-empty]');
        var renderKey = liveRouteMapRenderKey();
        if (!options.force && !options.animateLabel && renderKey === liveRouteMapRenderSignature && liveRouteMarkers.length > 0) {
            if (emptyEl) emptyEl.classList.toggle('hidden', true);
            if (typeof google.maps.event !== 'undefined' && typeof google.maps.event.trigger === 'function') {
                google.maps.event.trigger(liveRouteMap, 'resize');
            }
            liveRouteMapRefreshPending = false;
            return;
        }
        liveRouteMapRenderSignature = renderKey;

        var previousMarkerKeys = liveRouteMarkers.map(function(marker) {
            var pos = marker.getPosition();
            var label = marker.getLabel && marker.getLabel();
            var labelText = label && label.text ? label.text : '';
            if (!pos) return '';
            return pos.lat().toFixed(6) + ',' + pos.lng().toFixed(6) + ':' + labelText;
        });

        clearLiveRouteMapOverlays();

        var waypoints = buildRouteWaypoints();
        var viewportPoints = [];
        var markerCount = 0;

        waypoints.forEach(function(wp, index) {
            if (!isValidMapCoord(wp.lat, wp.lng)) {
                return;
            }
            markerCount += 1;
            var position = { lat: Number(wp.lat), lng: Number(wp.lng) };
            viewportPoints.push(position);
            var label = wp.label || liveRouteMarkerLabel(index);
            var markerKey = position.lat.toFixed(6) + ',' + position.lng.toFixed(6) + ':' + label;
            var marker = createLiveRouteMarker(
                position,
                label,
                liveRouteMarkerColor(index, waypoints.length),
                wp.address || '',
                {
                    animate: options.animateLabel
                        ? label === options.animateLabel
                        : previousMarkerKeys.indexOf(markerKey) === -1,
                }
            );
            liveRouteMarkers.push(marker);
        });

        collectLiveTaxiPoints().forEach(function (taxiPoint) {
            viewportPoints.push(taxiPoint);
        });

        var polyline = String(state.summary_route_polyline || '').trim();
        var drewPolyline = false;
        var routePath = liveRoutePathFromEncodedPolyline(polyline);
        if (routePath.length >= 2) {
            drewPolyline = drawLiveRoutePolyline(routePath);
            if (drewPolyline) {
                routePath.forEach(function(coord) {
                    viewportPoints.push(coord);
                });
            }
        }
        if (!drewPolyline && markerCount >= 2) {
            var firstPoint = viewportPoints[0];
            var lastPoint = viewportPoints[viewportPoints.length - 1];
            if (firstPoint && lastPoint) {
                drewPolyline = drawLiveRoutePolyline([firstPoint, lastPoint]);
            }
        }

        var hasMapContent = markerCount > 0 || drewPolyline || liveTaxiCount > 0;
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', hasMapContent);
        }

        if (!hasMapContent) {
            liveRouteMapRefreshPending = false;
            if (liveRouteMap && typeof google.maps.event !== 'undefined' && typeof google.maps.event.trigger === 'function') {
                google.maps.event.trigger(liveRouteMap, 'resize');
            }
            if (waypoints.length && !liveMapRouteReadyActive) {
                ensureLiveMapRouteReady();
            }
            return;
        }

        fitLiveRouteViewport(viewportPoints, markerCount === 0 && !drewPolyline
            ? { maxZoom: 14, padding: 48 }
            : undefined);
        if (typeof google.maps.event !== 'undefined' && typeof google.maps.event.trigger === 'function') {
            google.maps.event.trigger(liveRouteMap, 'resize');
        }
        liveRouteMapRefreshPending = false;

        var resolvedCount = resolvedRouteWaypoints().length;
        var routeSignature = routeCoordsSignature();
        if (!polyline && resolvedCount >= 2 && routeSignature !== liveRouteCalcLastSignature && !liveMapRouteReadyActive) {
            liveRouteCalcLastSignature = routeSignature;
            calculateLiveMapRoute();
        }
        } catch (mapErr) {
            liveRouteMapRefreshPending = false;
        }
    }

    function initLiveRouteMap() {
        if (!bookingSplitMapV2 || !mapsApiKey) return;
        if (!getBookingModuleRoot()) return;
        var mapEl = root.querySelector('[data-booking-live-map]');
        if (!mapEl) return;
        if (liveRouteMap) {
            if (window.google && google.maps && google.maps.event) {
                google.maps.event.trigger(liveRouteMap, 'resize');
            }
            return;
        }

        function finishMapCreate() {
            if (liveRouteMap || !window.google || !google.maps || !google.maps.Map) return;
            var mapOptions = Object.assign({
                center: { lat: 52.2215, lng: 6.8937 },
                zoom: 11,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
                zoomControl: true,
            }, liveRouteMapAppearanceOptions());
            liveRouteMap = new google.maps.Map(mapEl, mapOptions);
            bindLiveRouteMapThemeSync();
            bindLiveTaxiViewportWatch();
            startLiveTaxiPolling();
            var pendingRefreshOptions = liveRouteMapPendingRefreshOptions;
            liveRouteMapPendingRefreshOptions = null;
            refreshLiveRouteMap(pendingRefreshOptions || undefined);
            requestAnimationFrame(function() {
                if (liveRouteMap && google.maps.event) {
                    google.maps.event.trigger(liveRouteMap, 'resize');
                }
            });
        }

        function bootLiveMap() {
            if (window.google && google.maps && google.maps.Map) {
                if (google.maps.geometry && google.maps.geometry.encoding) {
                    finishMapCreate();
                } else if (typeof google.maps.importLibrary === 'function') {
                    google.maps.importLibrary('geometry').then(finishMapCreate).catch(finishMapCreate);
                } else {
                    finishMapCreate();
                }
                return;
            }
            if (liveRouteMapBootTimer) return;
            var tries = 0;
            liveRouteMapBootTimer = setInterval(function() {
                tries += 1;
                if (window.google && google.maps && google.maps.Map) {
                    clearInterval(liveRouteMapBootTimer);
                    liveRouteMapBootTimer = null;
                    bootLiveMap();
                    return;
                }
                if (tries >= 75) {
                    clearInterval(liveRouteMapBootTimer);
                    liveRouteMapBootTimer = null;
                }
            }, 200);
        }

        bootLiveMap();
    }

    function fetchSummaryRoutePolylineIfNeeded() {
        var existing = String(state.summary_route_polyline || '').trim();
        if (existing) {
            return Promise.resolve(existing);
        }
        if (!hasRouteCoordinatePair()) {
            return Promise.resolve('');
        }

        var seq = ++summaryRoutePolylineFetchSeq;
        var coordsPath = state.pickup_lng + ',' + state.pickup_lat + ';' + state.dropoff_lng + ',' + state.dropoff_lat;
        return fetchWithTimeout(
            'https://router.project-osrm.org/route/v1/driving/' + coordsPath + '?overview=full&geometries=polyline',
            OSRM_TIMEOUT_MS
        )
            .then(function(res) { return res.ok ? res.json() : null; })
            .then(function(payload) {
                if (seq !== summaryRoutePolylineFetchSeq) {
                    return String(state.summary_route_polyline || '').trim();
                }
                var route = payload && Array.isArray(payload.routes) && payload.routes[0] ? payload.routes[0] : null;
                var geometry = route && typeof route.geometry === 'string' ? route.geometry : '';
                if (geometry) {
                    state.summary_route_polyline = geometry;
                }
                return String(state.summary_route_polyline || '').trim();
            })
            .catch(function() {
                return '';
            });
    }

    function fetchCoordinatesForAddress(address) {
        var normalized = normalizeAddressSearchQuery(String(address || '').trim());
        var lookup = normalized || String(address || '').trim();
        if (!lookup) return Promise.resolve(null);
        if (mapsApiKey) {
            return fetchGoogleCoordinates(lookup).then(function(coord) {
                if (coord) return coord;
                return fetchNominatimCoordinates(lookup);
            });
        }
        return fetchNominatimCoordinates(lookup);
    }

    /**
     * Google Routes API levert duration als "714s", Duration-object of (legacy) durationMillis.
     * Neem de langste van traffic/static zodat de prijsindicatie dichter bij de taximeter ligt.
     */
    function parseRouteDurationSeconds(route) {
        if (!route || typeof route !== 'object') return null;
        var best = null;
        function consider(sec) {
            if (sec == null || !isFinite(sec)) return;
            sec = Math.max(0, Math.round(Number(sec)));
            if (best == null || sec > best) best = sec;
        }
        if (route.durationMillis != null && isFinite(Number(route.durationMillis))) {
            consider(Number(route.durationMillis) / 1000);
        }
        [route.duration, route.staticDuration].forEach(function(raw) {
            if (raw == null) return;
            if (typeof raw === 'number' && isFinite(raw)) {
                // Grote waarden zijn vrijwel altijd milliseconden.
                consider(raw > 100000 ? raw / 1000 : raw);
                return;
            }
            if (typeof raw === 'object') {
                if (raw.seconds != null) consider(raw.seconds);
                else if (raw.millis != null) consider(Number(raw.millis) / 1000);
                return;
            }
            var text = String(raw).trim();
            var match = text.match(/^(\d+(?:\.\d+)?)s$/i);
            if (match) {
                consider(parseFloat(match[1]));
                return;
            }
            if (/^\d+(\.\d+)?$/.test(text)) {
                consider(parseFloat(text));
            }
        });
        return best;
    }

    function extractRouteEncodedPolyline(route) {
        if (!route || typeof route !== 'object') return '';
        if (route.geometry && typeof route.geometry === 'string') return route.geometry;
        if (route.polyline) {
            if (typeof route.polyline.encodedPolyline === 'string') return route.polyline.encodedPolyline;
            if (typeof route.polyline === 'string') return route.polyline;
        }
        return '';
    }

    function applyResolvedRouteStats(distanceMeters, durationSeconds, polyline, seq) {
        if (seq !== routeCalcSeq) return;
        var dist = Math.max(0, Math.round(Number(distanceMeters) || 0));
        var dur = Math.max(0, Math.round(Number(durationSeconds) || 0));
        // Stadsrit-vloer (~15 km/u) alleen tot 25 km — daarboven OSRM/Google-tijd houden
        // (anders wordt Enschede→DUS ~544 min / €860).
        var distKm = dist / 1000;
        if (dist > 0 && distKm <= 25) {
            var minDur = Math.round(distKm / 15 * 3600);
            if (dur < minDur) dur = minDur;
        }
        state.distance_meters = dist;
        state.duration_seconds = dur;
        state.summary_route_polyline = typeof polyline === 'string' ? polyline : '';
        var km = (state.distance_meters / 1000).toFixed(1).replace('.', ',');
        var min = Math.round(state.duration_seconds / 60);
        renderRouteDetailsStats(km, min);
        updateSummaryRouteMap();
        if (bookingSplitMapV2) {
            refreshLiveRouteMap();
        }
        requestQuotes();
    }

    function applyOsrmRoutePayload(route, seq) {
        if (seq !== routeCalcSeq) return;
        if (!route) {
            state.summary_route_polyline = '';
            renderRouteDetailsText('');
            if (bookingSplitMapV2) {
                refreshLiveRouteMap();
            }
            requestQuotes();
            return;
        }
        applyResolvedRouteStats(
            parseFloat(route.distance || 0),
            parseFloat(route.duration || 0),
            (route.geometry && typeof route.geometry === 'string') ? route.geometry : '',
            seq
        );
    }

    function applyGoogleRoutePayload(route, seq) {
        if (seq !== routeCalcSeq) return false;
        if (!route) return false;
        var dist = route.distanceMeters;
        var durSec = parseRouteDurationSeconds(route);
        // duration 0 is ongeldig (anders quote zonder tijdtarief → te lage prijs).
        if (dist == null || !isFinite(Number(dist)) || Number(dist) <= 0 || durSec == null || durSec <= 0) {
            return false;
        }
        applyResolvedRouteStats(dist, durSec, extractRouteEncodedPolyline(route), seq);
        return true;
    }

    function fetchGoogleTrafficAwareRoute(seq) {
        if (!mapsApiKey || !state.pickup_address || !state.dropoff_address) {
            return Promise.reject(new Error('google-route-unavailable'));
        }
        if (!window.google || !google.maps || typeof google.maps.importLibrary !== 'function') {
            return Promise.reject(new Error('google-route-unavailable'));
        }
        return google.maps.importLibrary('routes').then(function(routesLib) {
            var Route = routesLib && (routesLib.Route || routesLib);
            if (!Route || typeof Route.computeRoutes !== 'function') {
                throw new Error('google-route-unavailable');
            }
            var request = {
                origin: state.pickup_address,
                destination: state.dropoff_address,
                travelMode: 'DRIVING',
                computeAlternativeRoutes: false,
                routingPreference: 'TRAFFIC_AWARE_OPTIMAL'
            };
            var routeRegion = (config.maps && config.maps.country ? String(config.maps.country).split(',')[0].trim() : '');
            if (routeRegion.toLowerCase() === 'nl') routeRegion = '';
            if (routeRegion) { request.regionCode = routeRegion; }
            var stopovers = (state.stopovers || []).filter(function(s) { return String(s || '').trim() !== ''; });
            if (stopovers.length > 0) request.intermediates = stopovers;
            return Route.computeRoutes(request).then(function(result) {
                if (seq !== routeCalcSeq) return null;
                var route = result && Array.isArray(result.routes) ? result.routes[0] : null;
                if (!applyGoogleRoutePayload(route, seq)) {
                    throw new Error('google-route-invalid');
                }
                return route;
            });
        });
    }

    function fetchOsrmRouteForPoints(points, seq) {
        if (!Array.isArray(points) || points.length < 2 || points.some(function(p) {
            return !p || !isValidMapCoord(p.lat, p.lng);
        })) {
            state.summary_route_polyline = '';
            renderRouteDetailsText('');
            if (bookingSplitMapV2) {
                refreshLiveRouteMap();
            }
            requestQuotes();
            return Promise.resolve();
        }

        var coordsPath = points.map(function(p) { return p.lng + ',' + p.lat; }).join(';');
        return fetchWithTimeout('https://router.project-osrm.org/route/v1/driving/' + coordsPath + '?overview=full&geometries=polyline', OSRM_TIMEOUT_MS)
            .then(function(res) { return res.ok ? res.json() : null; })
            .then(function(payload) {
                var route = payload && Array.isArray(payload.routes) && payload.routes[0] ? payload.routes[0] : null;
                applyOsrmRoutePayload(route, seq);
            })
            .catch(function() {
                state.summary_route_polyline = '';
                renderRouteDetailsText('');
                if (bookingSplitMapV2) {
                    refreshLiveRouteMap();
                }
                requestQuotes();
            });
    }

    function calculateRouteFallback() {
        if (!state.pickup_address || !state.dropoff_address) {
            renderRouteDetailsText('');
            requestQuotes();
            return;
        }
        if (bookingSplitMapV2) {
            calculateLiveMapRoute();
            return;
        }

        var seq = ++routeCalcSeq;
        showRouteDetailsLoading();
        var stopovers = (state.stopovers || []).filter(function(s) { return String(s || '').trim() !== ''; });
        if (stopovers.length === 0
            && isFinite(state.pickup_lat) && isFinite(state.pickup_lng)
            && isFinite(state.dropoff_lat) && isFinite(state.dropoff_lng)) {
            fetchOsrmRouteForPoints([
                { lat: state.pickup_lat, lng: state.pickup_lng },
                { lat: state.dropoff_lat, lng: state.dropoff_lng }
            ], seq);
            return;
        }

        var addressChain = [state.pickup_address].concat(stopovers).concat([state.dropoff_address]);

        var totalTimeout = new Promise(function(_, reject) {
            setTimeout(function() { reject(new Error('timeout')); }, ROUTE_TOTAL_TIMEOUT_MS);
        });

        var routePromise = Promise.all(addressChain.map(fetchCoordinatesForAddress))
            .then(function(points) {
                if (seq !== routeCalcSeq) return;
                if (!Array.isArray(points) || points.some(function(p) { return !p; })) {
                    state.summary_route_polyline = '';
                    renderRouteDetailsText('');
                    requestQuotes();
                    return;
                }
                if (state.pickup_gps_locked && isFinite(state.pickup_lat) && isFinite(state.pickup_lng)) {
                    points[0] = { lat: state.pickup_lat, lng: state.pickup_lng };
                }
                state.pickup_lat = points[0].lat;
                state.pickup_lng = points[0].lng;
                state.stopovers_geo = points.slice(1, -1).map(function(p) {
                    return { lat: p.lat, lng: p.lng };
                });
                state.dropoff_lat = points[points.length - 1].lat;
                state.dropoff_lng = points[points.length - 1].lng;
                syncMarketplaceAvailabilityPolling();
                return fetchOsrmRouteForPoints(points, seq);
            })
            .catch(function() {
                state.summary_route_polyline = '';
                renderRouteDetailsText('');
                requestQuotes();
            });

        Promise.race([routePromise, totalTimeout]).catch(function() {
            if (seq === routeCalcSeq) {
                state.summary_route_polyline = '';
                renderRouteDetailsText('');
                requestQuotes();
            }
        });
    }

    function recalculateRouteOrQuote() {
        if (bookingSplitMapV2 && state.pickup_address && state.dropoff_address) {
            ensureLiveMapRouteReady();
            return;
        }
        if (window.__nexataxiBookingRouteCalc && state.pickup_address && state.dropoff_address) {
            window.__nexataxiBookingRouteCalc();
            return;
        }
        // Geen zinloze quote op paginaload / zonder adrespaar (marktplaats faalt anders zonder coords).
        if (String(state.pickup_address || '').trim() && String(state.dropoff_address || '').trim()) {
            requestQuotes();
        }
    }

    function bookingPhoneDigitsOnly(value) {
        return String(value || '').replace(/\D/g, '');
    }

    /** Na internationale toegangscode 00: 0031… → 31… */
    function normalizePhoneDigitsForNl(digits) {
        if (digits.indexOf('00') === 0) {
            return digits.substring(2);
        }
        return digits;
    }

    /** NL: begint met 06 (mobiel), +31, 0031, of 11 cijfers beginnend met 31 */
    function isExplicitlyDutchPhone(value) {
        var t = String(value || '').trim();
        var d = bookingPhoneDigitsOnly(value);
        if (d.indexOf('06') === 0) return true;
        if (t.indexOf('+31') === 0) return true;
        if (/^0031/i.test(t)) return true;
        if (d.indexOf('0031') === 0) return true;
        if (/^31\d{9}$/.test(d)) return true;
        return false;
    }

    /** NL nationaal 10 cijfers (0…), of +31/0031 → 31 + 9 cijfers (11 totaal na normalisatie). */
    function isValidDutchPhoneDigits(digits) {
        var d = normalizePhoneDigitsForNl(digits);
        if (/^0[1-9]\d{8}$/.test(d)) return true;
        if (/^31[1-9]\d{8}$/.test(d)) return true;
        return false;
    }

    /** Toegestane tekens; NL-streng, anders 8–15 cijfers. 06 = exact 10 cijfers (06 + 8). */
    function isValidBookingPhone(value) {
        var t = String(value || '').trim();
        if (!t) return false;
        if (!/^[+.\d\s()\-]+$/.test(t)) return false;
        var digits = bookingPhoneDigitsOnly(value);
        if (digits.indexOf('06') === 0) {
            return /^06\d{8}$/.test(digits);
        }
        if (isExplicitlyDutchPhone(value)) {
            return isValidDutchPhoneDigits(digits);
        }
        return digits.length >= 8 && digits.length <= 15;
    }

    /** Korte melding; alleen bij herkend NL-nummer een specifieke tekst. */
    function getPhoneFieldErrorMessage(phone) {
        var t = String(phone || '').trim();
        if (!t) return 'Telefoonnummer is verplicht.';
        if (!/^[+.\d\s()\-]+$/.test(t)) {
            return 'Vul een geldig telefoonnummer in.';
        }
        var digits = bookingPhoneDigitsOnly(t);
        if (digits.indexOf('06') === 0 && !/^06\d{8}$/.test(digits)) {
            return '06-nummer: precies 10 cijfers.';
        }
        if (isExplicitlyDutchPhone(t) && !isValidDutchPhoneDigits(digits)) {
            return 'Nederlands nummer: 10 cijfers, of 11 cijfers met +31/0031.';
        }
        return 'Vul een geldig telefoonnummer in.';
    }

    function isValidBookingEmail(value) {
        var t = String(value || '').trim();
        if (!t) return false;
        return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/i.test(t);
    }

    function validateContactStepFields() {
        var fail = false;
        var fn = String(state.first_name || '').trim();
        var ln = String(state.last_name || '').trim();
        var phone = String(state.phone || '').trim();
        var em = String(state.email || '').trim();
        if (fn.length < 2) {
            setFieldError('first_name', fn.length === 0 ? 'Voornaam is verplicht.' : 'Voornaam moet minimaal 2 tekens bevatten.');
            fail = true;
        }
        if (ln.length < 2) {
            setFieldError('last_name', ln.length === 0 ? 'Achternaam is verplicht.' : 'Achternaam moet minimaal 2 tekens bevatten.');
            fail = true;
        }
        if (!phone) {
            setFieldError('phone', 'Telefoonnummer is verplicht.');
            fail = true;
        } else if (!isValidBookingPhone(phone)) {
            setFieldError('phone', getPhoneFieldErrorMessage(phone));
            fail = true;
        }
        if (em && !isValidBookingEmail(em)) {
            setFieldError('email', 'Vul een geldig e-mailadres in.');
            fail = true;
        } else if ((config.contact && config.contact.email_required) && !em) {
            setFieldError('email', 'E-mailadres is verplicht.');
            fail = true;
        } else if (!!state.create_account && !em) {
            setFieldError('email', 'E-mailadres is verplicht om een account aan te maken.');
            fail = true;
        }
        return !fail;
    }

    function validateCurrentStep() {
        clearError();
        var currentStepKey = getCurrentStepKey();
        if (currentStepKey === 'offers' && !state.selected_offer_id) {
            showError('Selecteer eerst een aanbieding.');
            return false;
        }
        if (currentStepKey === 'trip') {
            var pu = String(state.pickup_address || '').trim();
            var doAddr = String(state.dropoff_address || '').trim();
            var pa = String(state.pickup_at || '').trim();
            var tripErr = false;
            if (!pu) {
                setFieldError('pickup_address', 'Vul een ophaaladres in.');
                tripErr = true;
            }
            if (!doAddr) {
                setFieldError('dropoff_address', 'Vul een afzetadres in.');
                tripErr = true;
            }
            if (!pa) {
                setFieldError('pickup_at', 'Selecteer datum en tijd voor ophalen.');
                tripErr = true;
            }
            if (tripErr) return false;
            var pickupMs = parseLocalDateTimeMs(pa);
            if (!isNaN(pickupMs) && pickupMs < Date.now()) {
                syncPickupDatetimeFutureValidation();
                return false;
            }
            if (state.return_trip && !String(state.return_at || '').trim()) {
                setFieldError('return_at', 'Vul het retourmoment in.');
                return false;
            }
            if (!ensureMarketplaceDispatchReady()) return false;
        }
        if (currentStepKey === 'contact') {
            return validateContactStepFields();
        }
        return true;
    }

    function validateAllBeforeSubmit() {
        clearError();
        var tripFail = false;
        if (!String(state.pickup_address || '').trim()) {
            setFieldError('pickup_address', 'Vul het ophaaladres in.');
            tripFail = true;
        }
        if (!String(state.dropoff_address || '').trim()) {
            setFieldError('dropoff_address', 'Vul het afzetadres in.');
            tripFail = true;
        }
        if (!String(state.pickup_at || '').trim()) {
            setFieldError('pickup_at', 'Selecteer datum en tijd voor ophalen.');
            tripFail = true;
        }
        if (tripFail) {
            setStepByKey('trip');
            return false;
        }
        var submitPickupMs = parseLocalDateTimeMs(String(state.pickup_at || '').trim());
        if (!isNaN(submitPickupMs) && submitPickupMs < Date.now()) {
            syncPickupDatetimeFutureValidation();
            setStepByKey('trip');
            return false;
        }
        if (state.return_trip && !String(state.return_at || '').trim()) {
            setFieldError('return_at', 'Vul het retourmoment in.');
            setStepByKey('trip');
            return false;
        }
        if (!ensureMarketplaceDispatchReady()) {
            setStepByKey('trip');
            return false;
        }
        if (!state.selected_offer_id) {
            showError('Selecteer een aanbieding.');
            setStepByKey('offers');
            return false;
        }
        if (!validateContactStepFields()) {
            setStepByKey('contact');
            return false;
        }
        return true;
    }

    var confirmModalEscapeHandler = function(e) {
        if (e.key === 'Escape') {
            closeConfirmModal();
            document.removeEventListener('keydown', confirmModalEscapeHandler);
        }
    };

    function setBookingLoginBtnVisible(visible) {
        var loginBtn = root.querySelector('[data-booking-login-btn]');
        if (!loginBtn) return;
        loginBtn.classList.toggle('booking-login-btn--visible', !!visible);
    }

    function setConfirmModalSubmitting(isSubmitting) {
        var modal = root.querySelector('[data-booking-confirm-modal]');
        if (!modal) return;
        var loading = modal.querySelector('[data-booking-confirm-loading]');
        var actions = modal.querySelector('[data-booking-confirm-actions]');
        var title = modal.querySelector('[data-confirm-modal-title]');
        var text = modal.querySelector('[data-confirm-modal-text]');
        var closeBtns = modal.querySelectorAll('[data-booking-confirm-close]');
        var confirmBtn = modal.querySelector('[data-booking-confirm-submit]');
        var cancelBtn = modal.querySelector('[data-booking-confirm-actions] [data-booking-confirm-close]');
        if (loading) {
            loading.classList.toggle('hidden', !isSubmitting);
            loading.setAttribute('aria-busy', isSubmitting ? 'true' : 'false');
        }
        if (actions) actions.classList.toggle('hidden', !!isSubmitting);
        if (text) text.classList.toggle('hidden', !!isSubmitting);
        if (title) title.textContent = isSubmitting ? 'Boeking versturen' : 'Boeking versturen';
        closeBtns.forEach(function(btn) {
            btn.disabled = !!isSubmitting;
            btn.classList.toggle('opacity-40', !!isSubmitting);
            btn.classList.toggle('pointer-events-none', !!isSubmitting);
        });
        if (confirmBtn) {
            confirmBtn.disabled = !!isSubmitting;
        }
        if (cancelBtn) {
            cancelBtn.disabled = !!isSubmitting;
        }
        modal.setAttribute('data-submitting', isSubmitting ? '1' : '0');
    }

    function openConfirmModalShell() {
        var modal = root.querySelector('[data-booking-confirm-modal]');
        if (!modal) return;
        setConfirmModalSubmitting(false);
        modal.classList.remove('hidden');
        document.documentElement.classList.add('booking-modal-open');
        document.body.classList.add('booking-modal-open');
        document.addEventListener('keydown', confirmModalEscapeHandler);
    }

    function showConfirmModal() {
        var title = root.querySelector('[data-confirm-modal-title]');
        var text = root.querySelector('[data-confirm-modal-text]');
        var confirmBtn = root.querySelector('[data-booking-confirm-submit]');
        if (title) title.textContent = 'Boeking versturen';
        if (text) {
            text.textContent = 'Weet u zeker dat u de boeking wilt versturen?';
            text.classList.remove('hidden');
        }
        if (confirmBtn) confirmBtn.classList.remove('hidden');
        setBookingLoginBtnVisible(false);
        setConfirmModalSubmitting(false);
        openConfirmModalShell();
    }

    function closeConfirmModal() {
        var modal = root.querySelector('[data-booking-confirm-modal]');
        if (!modal) return;
        if (modal.getAttribute('data-submitting') === '1') return;
        var confirmBtn = modal.querySelector('[data-booking-confirm-submit]');
        if (confirmBtn) confirmBtn.classList.remove('hidden');
        setBookingLoginBtnVisible(false);
        setConfirmModalSubmitting(false);
        modal.classList.add('hidden');
        document.documentElement.classList.remove('booking-modal-open');
        document.body.classList.remove('booking-modal-open');
        document.removeEventListener('keydown', confirmModalEscapeHandler);
    }

    function getSelectedPaymentMethod() {
        var paymentCfg = config.payment || {};
        if (!paymentCfg.booking && !paymentCfg.driver) return 'driver';
        if (paymentCfg.booking && !paymentCfg.driver) return 'booking';
        if (paymentCfg.driver && !paymentCfg.booking) return 'driver';
        var checked = root.querySelector('[data-booking-payment-radio]:checked');
        if (checked && checked.value) return checked.value;
        var fixed = root.querySelector('[data-booking-payment-fixed]');
        if (fixed && fixed.value) return fixed.value;
        return 'booking';
    }

    function submitBooking(sendToWhatsapp) {
        if (bookingNoVehicles) return;
        if (bookingSubmitInFlight || bookingSubmitted) return;
        syncStateFromFields();
        if (!ensureMarketplaceDispatchReady()) return;
        bookingSubmitInFlight = true;
        clearError();
        setConfirmModalSubmitting(true);
        var paymentMethod = getSelectedPaymentMethod();
        var returnUrl = bookingReturnUrl || window.location.href || '';
        if (returnUrl.indexOf('#') !== -1) returnUrl = returnUrl.split('#')[0];
        var payload = {
            page_id: pageId,
            section_key: sectionKey,
            module: bookingModuleName || undefined,
            return_url: returnUrl,
            selected_offer_id: state.selected_offer_id,
            distance_meters: parseInt(state.distance_meters || 0, 10),
            duration_seconds: parseInt(state.duration_seconds || 0, 10),
            passengers: parseInt(state.passengers || 1, 10),
            return_trip: !!state.return_trip,
            pickup_address: state.pickup_address,
            pickup_place_name: state.pickup_place_name || null,
            stopovers: state.stopovers || [],
            dropoff_address: state.dropoff_address,
            dropoff_place_name: state.dropoff_place_name || null,
            pickup_at: state.pickup_at,
            return_at: state.return_at || null,
            pickup_lat: state.pickup_lat,
            pickup_lng: state.pickup_lng,
            stopovers_geo: state.stopovers_geo || [],
            dropoff_lat: state.dropoff_lat,
            dropoff_lng: state.dropoff_lng,
            remarks: state.remarks || '',
            first_name: state.first_name || '',
            last_name: state.last_name || '',
            phone: state.phone || '',
            email: state.email || '',
            create_account: !!state.create_account,
            baggage: state.baggage || {},
            special_baggage: state.special_baggage || {}
        };
        if (paymentMethod) {
            payload.payment_method = paymentMethod;
        }

        fetch(submitUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : ''
            },
            body: JSON.stringify(payload)
        })
        .then(function(response) {
            if (!response.ok) {
                return response.json().then(function(data) { throw new Error(data.message || 'Boeking versturen mislukt'); });
            }
            return response.json();
        })
        .then(function(data) {
            if (data && data.checkout_url) {
                try {
                    sessionStorage.setItem('nexataxi_booking_after_payment', JSON.stringify({
                        ride_request_id: data.ride_request_id || null,
                        message: data.after_payment_message || (config.texts && config.texts.success_message ? config.texts.success_message : 'Bedankt! Je boeking is ontvangen.'),
                        portal_login_url: data.portal_login_url || null,
                        at: Date.now()
                    }));
                } catch (e) {}
                markBookingAsSubmitted(data && data.ride_request_id ? data.ride_request_id : null);
                markReadyForNextRide();
                window.location.href = data.checkout_url;
                return;
            }
            var successMessage = data.message || (config.texts && config.texts.success_message ? config.texts.success_message : 'Bedankt! Je boeking is ontvangen.');
            if (sendToWhatsapp) {
                openWhatsappWithSummary(data && data.ride_request_id ? data.ride_request_id : null);
            }
            markBookingAsSubmitted(data && data.ride_request_id ? data.ride_request_id : null);
            var confirmModal = root.querySelector('[data-booking-confirm-modal]');
            if (confirmModal) confirmModal.setAttribute('data-submitting', '0');
            closeConfirmModal();
            showSuccess(successMessage, { portalLoginUrl: data && data.portal_login_url ? data.portal_login_url : null });
            markReadyForNextRide();
            if (bookingPortalMode) {
                document.dispatchEvent(new CustomEvent('taxi-portal-refresh-rides'));
            }
        })
        .catch(function(error) {
            if (error && error.message === '__handled__') return;
            setConfirmModalSubmitting(false);
            showError(error.message || 'Boeking versturen mislukt');
        })
        .finally(function() {
            bookingSubmitInFlight = false;
        });
    }

    function showLoginRequiredModal(message, loginUrl) {
        var modal = root.querySelector('[data-booking-confirm-modal]');
        if (!modal) return;
        var title = modal.querySelector('[data-confirm-modal-title]');
        var text = modal.querySelector('[data-confirm-modal-text]');
        var loginBtn = modal.querySelector('[data-booking-login-btn]');
        var confirmBtn = modal.querySelector('[data-booking-confirm-submit]');
        if (title) title.textContent = 'Inloggen vereist';
        if (text) text.textContent = String(message || 'Log in om verder te gaan.');
        if (confirmBtn) confirmBtn.classList.add('hidden');
        var showLoginBtn = !(bookingPortalMode && bookingUserIsLoggedIn);
        if (loginBtn && showLoginBtn) {
            loginBtn.setAttribute('href', loginUrl);
        }
        setBookingLoginBtnVisible(showLoginBtn);
        openConfirmModalShell();
    }

    function restorePaidBookingFromPaymentReturn() {
        try {
            var params = new URLSearchParams(window.location.search || '');
            var result = String(params.get('boeking') || '').trim();
            if (result !== 'betaald' && result !== 'betaling-mislukt') {
                return false;
            }
            var pending = null;
            try {
                var raw = sessionStorage.getItem('nexataxi_booking_after_payment');
                pending = raw ? JSON.parse(raw) : null;
                sessionStorage.removeItem('nexataxi_booking_after_payment');
            } catch (e) {
                pending = null;
            }
            params.delete('boeking');
            var nextSearch = params.toString();
            var next = window.location.pathname + (nextSearch ? '?' + nextSearch : '') + (window.location.hash || '#boek-rit');
            window.history.replaceState({}, '', next);

            if (result === 'betaling-mislukt') {
                showError('De betaling is niet voltooid. Controleer je gegevens en probeer opnieuw te boeken.');
                scrollToBookingModuleAnchor();
                return true;
            }

            var message = (pending && pending.message)
                ? String(pending.message)
                : (serverAfterPaymentMessage || ((config.texts && config.texts.success_message) ? config.texts.success_message : 'Bedankt! Je boeking is ontvangen.'));
            if (pending && pending.ride_request_id) {
                markBookingAsSubmitted(pending.ride_request_id);
            }
            showSuccess(message, {
                portalLoginUrl: (pending && pending.portal_login_url)
                    ? pending.portal_login_url
                    : (serverAfterPaymentPortalLogin || null)
            });
            markReadyForNextRide();
            scrollToBookingModuleAnchor();
            return true;
        } catch (e) {
            return false;
        }
    }

    function restorePendingBookingFromSession() {
        try {
            var params = new URLSearchParams(window.location.search || '');
            if (!params.has('resume_booking')) return;
            fetch(pendingUrl, { headers: { 'Accept': 'application/json' } })
                .then(function(res) { return res.ok ? res.json() : null; })
                .then(function(data) {
                    if (!data || !data.pending || !data.payload) return;
                    Object.keys(data.payload).forEach(function(k) {
                        if (k === 'page_id' || k === 'section_key' || k === 'module' || k === 'return_url') return;
                        if (state[k] !== undefined) state[k] = data.payload[k];
                    });
                    state.maxStep = 5;
                    applyStateToFields();
                    updateSummary();
                    setStepByKey('confirm', { skipScroll: true });
                    showSuccess('Je was niet ingelogd. Controleer je gegevens en bevestig je boeking.');
                })
                .catch(function() {});
        } catch (e) {}
    }

    function initGoogleMaps() {
        if (!mapsApiKey) return;
        function startAutocomplete() {
            if (!window.google || !google.maps || !google.maps.places) return;
            /* Pickup en dropoff gebruiken de typeahead (setupAddressTypeaheadFallback) met getPlacePredictions
               en custom panel. Geen native Autocomplete op deze velden om conflicten te voorkomen. */
            setupStopoverAutocompletes();
            if (bookingSplitMapV2) {
                initLiveRouteMap();
            }
            if (typeof root._onBookingPlacesReady === 'function') {
                root._onBookingPlacesReady();
            }
            var pickupInput = root.querySelector('[data-field="pickup_address"]');
            var dropoffInput = root.querySelector('[data-field="dropoff_address"]');
            if (pickupInput && dropoffInput && state.pickup_address && state.dropoff_address) {
                calculateRoute();
            }
        }

        function calculateRoute() {
            if (!state.pickup_address || !state.dropoff_address) {
                renderRouteDetailsText('');
                requestQuotes();
                return;
            }
            if (bookingSplitMapV2) {
                calculateLiveMapRoute();
                return;
            }
            showRouteDetailsLoading();
            var seq = ++routeCalcSeq;
            fetchGoogleTrafficAwareRoute(seq).catch(function() {
                if (seq !== routeCalcSeq) return;
                calculateRouteFallback();
            });
        }

        function ensurePlacesLibrary(onReady) {
            if (window.google && google.maps && google.maps.places) {
                onReady();
                return;
            }
            if (window.google && google.maps && typeof google.maps.importLibrary === 'function') {
                google.maps.importLibrary('places')
                    .then(onReady)
                    .catch(function() {});
                return;
            }
            var tries = 0;
            var maxTries = 75;
            var timer = setInterval(function() {
                tries += 1;
                if (window.google && google.maps && google.maps.places) {
                    clearInterval(timer);
                    onReady();
                    return;
                }
                if (window.google && google.maps && typeof google.maps.importLibrary === 'function') {
                    clearInterval(timer);
                    google.maps.importLibrary('places')
                        .then(onReady)
                        .catch(function() {});
                    return;
                }
                if (tries >= maxTries) {
                    clearInterval(timer);
                }
            }, 200);
        }

        window.__nexataxiBookingRouteCalc = calculateRoute;
        ensurePlacesLibrary(startAutocomplete);

        var existingMapsScript = Array.from(document.querySelectorAll('script[src*="maps.googleapis.com/maps/api/js"]'));
        if (existingMapsScript.length > 0 || (window.google && google.maps)) {
            return;
        }

        var callbackName = 'initNexaTaxiBookingMaps_' + Math.floor(Math.random() * 1000000);
        window[callbackName] = function() {
            ensurePlacesLibrary(startAutocomplete);
        };
        var script = document.createElement('script');
        script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(mapsApiKey) + '&libraries=places,geometry&language=' + encodeURIComponent((config.maps && config.maps.language) ? config.maps.language : 'nl') + '&callback=' + callbackName;
        script.async = true;
        script.onerror = function() {};
        document.head.appendChild(script);
    }

    function setupAddressTypeaheadFallback() {
        var pickupInput = root.querySelector('[data-field="pickup_address"]');
        var dropoffInput = root.querySelector('[data-field="dropoff_address"]');
        // Leeg = wereldwijd zoeken (geen landbeperking), zodat ook adressen buiten NL gevonden worden.
        var countryCode = bookingMapsCountryCode();
        if (!pickupInput || !dropoffInput) return;
        var listIdPrefix = 'booking-address-suggestions-' + Math.floor(Math.random() * 1000000);
        var useCustomSuggestionPanel = true;
        var panelByKey = {};
        var suggestionCache = new Map();
        var lastSuggestionsByKey = {};
        var requestSeqByKey = {};
        var nominatimAbortByKey = {};
        var hidePanelTimeoutByKey = {};
        var liveMapBlurSyncTimeoutByKey = {};

        function updateRouteInputVisualState(input) {
            if (!input) return;
            var hasValue = String(input.value || '').trim() !== '';
            if (hasValue) {
                input.classList.add('is-selected');
            } else {
                input.classList.remove('is-selected');
            }
            var wrap = input.closest('[data-route-icon-align-target]');
            if (wrap) {
                wrap.classList.toggle('has-address-value', hasValue);
            }
        }

        function clearRouteAddressInput(input) {
            if (!input) return;
            var key = getInputKey(input);
            var field = input.getAttribute('data-field');
            input.value = '';
            clearAddressMetaForInput(input);
            updateRouteInputVisualState(input);
            if (field) clearFieldErrorFor(field);
            if (key === 'pickup') clearFieldHintFor('pickup_address');
            hideSuggestionPanel(key);
            lastSuggestionsByKey[key] = [];
            syncStateFromFields();
            syncRouteFieldLabels();
            state.summary_route_polyline = '';
            liveRouteCalcLastSignature = '';
            liveRouteMapRenderSignature = '';
            snapshotRouteAddressInputs();
            clearBookedRouteQuote();
            input.focus();
        }

        function bindRouteAddressClearButtons() {
            root.querySelectorAll('[data-route-address-clear]').forEach(function(btn) {
                if (btn.getAttribute('data-clear-bound') === '1') return;
                btn.addEventListener('mousedown', function(event) {
                    event.preventDefault();
                });
                btn.addEventListener('click', function(event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var which = btn.getAttribute('data-route-address-clear');
                    var field = which === 'pickup' ? 'pickup_address' : 'dropoff_address';
                    clearRouteAddressInput(root.querySelector('[data-field="' + field + '"]'));
                });
                btn.setAttribute('data-clear-bound', '1');
            });
        }

        function ensureDataList(input, key) {
            if (!input) return null;
            // We intentionally avoid native datalist to prevent browser popups
            // from conflicting with the styled custom suggestion panel.
            input.removeAttribute('list');
            return null;
        }

        function suggestionPanelAnchor(input) {
            if (!input) return null;
            var fieldRow = input.closest('.booking-route-field-row[data-route-row="pickup"], .booking-route-field-row[data-route-row="dropoff"]');
            if (fieldRow) return fieldRow;
            return input.closest('[data-route-icon-align-target]')
                || input.closest('.booking-route-field-row')
                || input.closest('.relative')
                || input.parentElement;
        }

        function ensureSuggestionPanel(input, key) {
            if (!useCustomSuggestionPanel) return null;
            if (!input) return null;
            if (panelByKey[key] && panelByKey[key].isConnected) return panelByKey[key];
            var anchor = suggestionPanelAnchor(input);
            if (!anchor) return null;
            var panel = document.createElement('div');
            panel.className = 'booking-address-suggestions-panel hidden';
            panel.setAttribute('data-suggestion-panel', key);
            panel.setAttribute('role', 'listbox');
            panel.setAttribute('aria-label', 'Adressuggesties');
            panel.style.display = 'none';
            anchor.appendChild(panel);
            panelByKey[key] = panel;
            return panel;
        }

        function positionPanelUnderInput(panel, input) {
            if (!panel || !input) return;
            panel._anchorInput = input;
        }

        // Houd de suggestiepanelen vast aan hun inputveld terwijl de gebruiker scrollt/het venster
        // verandert. Anders blijft het 'fixed' paneel op de oude plek staan en lijkt het los te zweven.
        function repositionOpenPanels() {
            Object.keys(panelByKey).forEach(function(k) {
                var p = panelByKey[k];
                if (p && p.isConnected && p._anchorInput &&
                    p.style.display !== 'none' && !p.classList.contains('hidden')) {
                    positionPanelUnderInput(p, p._anchorInput);
                }
            });
        }
        if (!window.__nexataxiPanelReposition) {
            window.__nexataxiPanelReposition = [];
            var fireReposition = function() {
                var fns = window.__nexataxiPanelReposition || [];
                for (var i = 0; i < fns.length; i++) {
                    try { fns[i](); } catch (e) {}
                }
            };
            // capture=true zodat ook scrollen binnen scrollbare containers wordt opgevangen.
            window.addEventListener('scroll', fireReposition, true);
            window.addEventListener('resize', fireReposition);
        }
        window.__nexataxiPanelReposition.push(repositionOpenPanels);

        function hideSuggestionPanel(key) {
            if (hidePanelTimeoutByKey[key]) {
                clearTimeout(hidePanelTimeoutByKey[key]);
                hidePanelTimeoutByKey[key] = null;
            }
            if (!useCustomSuggestionPanel) return;
            var panel = panelByKey[key];
            if (!panel) return;
            panel.style.display = 'none';
            panel.classList.add('hidden');
            panel.innerHTML = '';
        }

        function showPanelLoading(input, key) {
            if (hidePanelTimeoutByKey[key]) {
                clearTimeout(hidePanelTimeoutByKey[key]);
                hidePanelTimeoutByKey[key] = null;
            }
            if (!useCustomSuggestionPanel) return;
            var panel = ensureSuggestionPanel(input, key);
            if (!panel) return;
            panel.style.display = '';
            panel.innerHTML = '<div class="booking-address-suggestion-item booking-address-suggestion-loading" role="option" aria-live="polite">Laden…</div>';
            positionPanelUnderInput(panel, input);
            panel.classList.remove('hidden');
        }

        function renderSuggestionPanel(input, key, suggestions) {
            if (!useCustomSuggestionPanel) return;
            if (hidePanelTimeoutByKey[key]) {
                clearTimeout(hidePanelTimeoutByKey[key]);
                hidePanelTimeoutByKey[key] = null;
            }
            var panel = ensureSuggestionPanel(input, key);
            if (!panel) return;
            if (!Array.isArray(suggestions) || suggestions.length === 0) {
                hideSuggestionPanel(key);
                return;
            }
            panel.innerHTML = '';
            suggestions.slice(0, 8).forEach(function(suggestion) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'booking-address-suggestion-item';
                btn.setAttribute('role', 'option');
                btn.textContent = suggestion && suggestion.label ? suggestion.label : '';
                btn.setAttribute('data-suggestion-value', suggestion && suggestion.value ? suggestion.value : '');
                btn.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    commitAddressSelection(input, key, suggestion);
                });
                panel.appendChild(btn);
            });
            positionPanelUnderInput(panel, input);
            panel.style.display = '';
            panel.classList.remove('hidden');
        }

        function updateDataList(input, key, suggestions) {
            ensureDataList(input, key);
        }

        var service = null;
        var serviceReady = function() {
            return !!(window.google && google.maps && google.maps.places && google.maps.places.AutocompleteService);
        };
        function getService() {
            if (!serviceReady()) return null;
            if (!service) service = new google.maps.places.AutocompleteService();
            return service;
        }

        function debounce(fn, wait) {
            var timer = null;
            return function() {
                var args = arguments;
                clearTimeout(timer);
                timer = setTimeout(function() {
                    fn.apply(null, args);
                }, wait);
            };
        }

        function formatNominatimAddress(row) {
            if (!row) return null;
            var displayName = (row.display_name && String(row.display_name).trim()) ? compactAddress(row.display_name) : '';
            // Naam van de plek (POI), bv. "Düsseldorf Airport", "Centraal Station". Nominatim levert dit in jsonv2.
            var poiName = (row.name && String(row.name).trim()) ? String(row.name).trim() : '';
            if (!row.address) {
                var fallback = poiName || displayName;
                if (!fallback) return null;
                var fallbackIsStation = String(row.category || row.class || '').toLowerCase() === 'railway'
                    || /^(station|halt)$/i.test(String(row.type || ''));
                if (fallbackIsStation && !/^station\b/i.test(fallback)) {
                    fallback = 'Station ' + fallback;
                }
                return { label: fallback, value: fallback, place_name: poiName || '', is_station: fallbackIsStation };
            }
            var a = row.address;
            var street = a.road || a.pedestrian || a.footway || a.cycleway || a.path || a.railway || '';
            var number = a.house_number || '';
            var city = a.city || a.town || a.village || a.hamlet || a.city_district || a.suburb || a.county || a.municipality || '';
            var postcode = a.postcode || '';

            // Straat/huisadres of een benoemd punt (POI: luchthaven, station, hotel, ...)?
            var addressType = String(row.addresstype || '').toLowerCase();
            var category = String(row.category || row.class || '').toLowerCase();
            var placeType = String(row.type || '').toLowerCase();
            var isStreetAddress = !!number || addressType === 'road' || addressType === 'house' ||
                addressType === 'house_number' || category === 'highway' || category === 'place';

            var streetPart = [street, number].filter(Boolean).join(' ').trim();
            var lead;
            if (category === 'railway' || placeType === 'station' || placeType === 'halt') {
                lead = poiName ? (/^station\b/i.test(poiName) ? poiName : ('Station ' + poiName)) : (streetPart || displayName);
            } else if (poiName && !isStreetAddress && poiName.toLowerCase() !== street.toLowerCase()) {
                // POI: de 'road' is hier slechts de dichtstbijzijnde straat; toon de naam van de plek.
                lead = poiName;
            } else {
                lead = streetPart;
            }

            var second = [postcode, city].filter(Boolean).join(' ').trim();
            // Niet opnieuw door compactAddress halen: die is NL-postcode-gericht en zou buitenlandse steden
            // (bv. Duitse 5-cijferige postcodes) wegfilteren. We bouwen het label hier al netjes op.
            var value = [lead, second].filter(Boolean).join(', ').trim();
            if (!value) { value = poiName || displayName || ''; }
            if (!value) return null;
            return {
                label: value,
                value: value,
                place_name: (poiName && !isStreetAddress) ? poiName : '',
                is_station: category === 'railway' || placeType === 'station' || placeType === 'halt'
            };
        }

        function buildNominatimUrl(params) {
            var base = (config.address_search_url || '').trim();
            if (!base && typeof window !== 'undefined' && window.location) {
                base = window.location.origin + '/nexa-taxi/booking/address-search';
            }
            if (base && base.startsWith('/') && typeof window !== 'undefined' && window.location) {
                base = window.location.origin + base;
            }
            if (!base) {
                base = 'https://nominatim.openstreetmap.org/search';
            }
            var searchParams = new URLSearchParams(params);
            return base + (base.indexOf('?') >= 0 ? '&' : '?') + searchParams.toString();
        }
        var TYPEAHEAD_FETCH_TIMEOUT_MS = 5000;
        var GOOGLE_PLACES_READY_MAX_TRIES = 40;
        var GOOGLE_PLACES_READY_DELAY_MS = 100;
        function fetchNominatimPredictions(q, sourceKey) {
            var key = sourceKey || 'default';
            if (nominatimAbortByKey[key]) {
                nominatimAbortByKey[key].abort();
            }
            var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            if (controller) {
                nominatimAbortByKey[key] = controller;
            }
            var searchParams = { format: 'jsonv2', addressdetails: 1, limit: 8, dedupe: 1, 'accept-language': 'nl', q: q };
            if (countryCode) { searchParams.countrycodes = countryCode; }
            var url = buildNominatimUrl(searchParams);
            var fetchPromise = fetch(url, controller ? { signal: controller.signal } : undefined)
                .then(function(res) { return res.ok ? res.json() : []; })
                .then(function(rows) {
                    return Array.isArray(rows)
                        ? rows.map(formatNominatimAddress).filter(function(item) { return item && item.value; })
                        : [];
                })
                .catch(function() {
                    return [];
                });
            var timeoutPromise = new Promise(function(resolve) {
                setTimeout(function() {
                    if (controller) controller.abort();
                    resolve([]);
                }, TYPEAHEAD_FETCH_TIMEOUT_MS);
            });
            return Promise.race([fetchPromise, timeoutPromise]);
        }

        function resolvePlaceCoordinates(placeId, addressLabel) {
            return new Promise(function(resolve) {
                var normalizedPlaceId = String(placeId || '').trim();
                var label = String(addressLabel || '').trim();
                if (!mapsApiKey || !window.google || !google.maps || !google.maps.Geocoder) {
                    resolve(null);
                    return;
                }
                if (!normalizedPlaceId && !label) {
                    resolve(null);
                    return;
                }
                var geocoder = new google.maps.Geocoder();
                var request = normalizedPlaceId ? { placeId: normalizedPlaceId } : { address: label };
                geocoder.geocode(request, function(results, status) {
                    if (status !== 'OK' || !Array.isArray(results) || !results[0] || !results[0].geometry || !results[0].geometry.location) {
                        resolve(null);
                        return;
                    }
                    var loc = results[0].geometry.location;
                    resolve({
                        lat: typeof loc.lat === 'function' ? loc.lat() : parseFloat(loc.lat),
                        lng: typeof loc.lng === 'function' ? loc.lng() : parseFloat(loc.lng)
                    });
                });
            });
        }

        function commitAddressSelection(input, key, suggestion) {
            if (!input || !suggestion) return;
            if (hidePanelTimeoutByKey[key]) {
                clearTimeout(hidePanelTimeoutByKey[key]);
                hidePanelTimeoutByKey[key] = null;
            }
            var selectedValue = suggestion && suggestion.value ? suggestion.value : '';
            var selectedPlaceId = suggestion && suggestion.place_id ? String(suggestion.place_id) : '';
            input.value = selectedValue;
            rememberLiveMapAddressSnapshot(input);
            updateRouteInputVisualState(input);
            syncStateFromFields();
            var field = input.getAttribute('data-field');
            var stopIndex = -1;
            if (input.hasAttribute('data-stopover-input')) {
                var stopInputs = root.querySelectorAll('[data-stopover-input]');
                stopIndex = Array.prototype.indexOf.call(stopInputs, input);
            }
            if (field === 'pickup_address') {
                state.pickup_place_id = selectedPlaceId || null;
                state.pickup_place_name = (suggestion && suggestion.place_name) ? String(suggestion.place_name).trim() : null;
            } else if (field === 'dropoff_address') {
                state.dropoff_place_id = selectedPlaceId || null;
                state.dropoff_place_name = (suggestion && suggestion.place_name) ? String(suggestion.place_name).trim() : null;
            }
            hideSuggestionPanel(key);
            var isRouteField = field === 'pickup_address' || field === 'dropoff_address' || stopIndex >= 0;
            if (isRouteField) {
                state.summary_route_polyline = '';
                liveRouteCalcLastSignature = '';
                liveRouteMapRenderSignature = '';
            }
            var mapRefreshOptions = {
                force: true,
                animateLabel: routeLabelForAddressInput(input),
            };
            if (bookingSplitMapV2 && isRouteField) {
                initLiveRouteMap();
            }
            ensureGoogleMapsForGeocode().then(function() {
                return resolvePlaceCoordinates(selectedPlaceId, selectedValue).then(function(coords) {
                    if (!coords && selectedValue) {
                        return fetchCoordinatesForAddress(selectedValue).then(function(fallbackCoords) {
                            return fallbackCoords || null;
                        });
                    }
                    return coords;
                });
            }).then(function(coords) {
                if (field === 'pickup_address' && coords) {
                    state.pickup_lat = coords.lat;
                    state.pickup_lng = coords.lng;
                    syncMarketplaceAvailabilityPolling();
                } else if (field === 'dropoff_address' && coords) {
                    state.dropoff_lat = coords.lat;
                    state.dropoff_lng = coords.lng;
                } else if (stopIndex >= 0 && coords) {
                    if (!state.stopovers_geo) state.stopovers_geo = [];
                    state.stopovers_geo[stopIndex] = { lat: coords.lat, lng: coords.lng };
                }
                if (bookingSplitMapV2 && isRouteField) {
                    return syncLiveMapForRouteInputs(mapRefreshOptions);
                }
                if (window.__nexataxiBookingRouteCalc) {
                    window.__nexataxiBookingRouteCalc();
                }
            });
        }

        function queryWantsStation(query) {
            var q = String(query || '').toLowerCase();
            return /\bstation\b/.test(q) || /\bcentraal\b/.test(q) || /\bcs\b/.test(q);
        }

        function isStationTypes(types) {
            return (Array.isArray(types) ? types : []).some(function(t) {
                return /^(train_station|transit_station|subway_station|light_rail_station|bus_station)$/i.test(String(t));
            });
        }

        function ensureStationLabel(name) {
            var n = String(name || '').trim();
            if (!n) return n;
            if (/^station\b/i.test(n)) return n;
            return 'Station ' + n;
        }

        function formatGooglePredictionItem(prediction) {
            var description = String((prediction && prediction.description) || '').trim();
            var main = String((prediction && prediction.structured_formatting && prediction.structured_formatting.main_text) || '').trim();
            var secondary = String((prediction && prediction.structured_formatting && prediction.structured_formatting.secondary_text) || '').trim();
            var types = Array.isArray(prediction && prediction.types) ? prediction.types : [];
            var station = isStationTypes(types);
            var label = description;
            if (station) {
                var name = ensureStationLabel(main || description.split(',')[0] || description);
                label = secondary ? (name + ', ' + secondary) : name;
            }
            return {
                label: label,
                value: label,
                place_id: (prediction && prediction.place_id) || '',
                place_name: main || '',
                is_station: station
            };
        }

        function mergeStationAwareSuggestions(googleSuggestions, nominatimSuggestions, query) {
            var wantsStation = queryWantsStation(query);
            var out = [];
            var seen = {};
            function keyOf(item) {
                return String((item && (item.place_id || item.value || item.label)) || '').toLowerCase();
            }
            function push(item) {
                if (!item || !(item.value || item.label)) return;
                var key = keyOf(item);
                if (!key || seen[key]) return;
                seen[key] = true;
                out.push(item);
            }
            var google = Array.isArray(googleSuggestions) ? googleSuggestions : [];
            var nomi = Array.isArray(nominatimSuggestions) ? nominatimSuggestions : [];
            if (wantsStation) {
                google.filter(function(i) { return i.is_station; }).forEach(push);
                nomi.filter(function(i) {
                    return i.is_station || /^station\b/i.test(String(i.label || i.value || ''));
                }).forEach(push);
                google.forEach(push);
                nomi.forEach(push);
                return out.slice(0, 8);
            }
            if (google.length > 0) return google.slice(0, 8);
            return nomi.slice(0, 8);
        }

        function fetchGooglePredictions(query, sourceKey) {
            return new Promise(function(resolve) {
                if (!mapsApiKey) {
                    resolve([]);
                    return;
                }
                function runPredictions(tryCount) {
                    if (!serviceReady()) {
                        if (
                            tryCount === 0 &&
                            window.google &&
                            google.maps &&
                            typeof google.maps.importLibrary === 'function'
                        ) {
                            google.maps.importLibrary('places')
                                .then(function() {
                                    runPredictions(tryCount + 1);
                                })
                                .catch(function() {
                                    resolve([]);
                                });
                            return;
                        }
                        if (tryCount < GOOGLE_PLACES_READY_MAX_TRIES) {
                            setTimeout(function() { runPredictions(tryCount + 1); }, GOOGLE_PLACES_READY_DELAY_MS);
                            return;
                        }
                        resolve([]);
                        return;
                    }
                    var svc = getService();
                    if (!svc) {
                        resolve([]);
                        return;
                    }
                    /* Bij stationszoekopdracht expliciet "Station …" zodat Google het
                       treinstation teruggeeft i.p.v. alleen de plaatsnaam. */
                    var input = String(query || '').trim();
                    if (queryWantsStation(input) && !/^station\b/i.test(input)) {
                        input = 'Station ' + input.replace(/\bstation\b/gi, ' ').replace(/\s+/g, ' ').trim();
                    }
                    var request = { input: input };
                    var finished = false;
                    var timer = setTimeout(function() {
                        if (finished) return;
                        finished = true;
                        resolve([]);
                    }, TYPEAHEAD_FETCH_TIMEOUT_MS);
                    svc.getPlacePredictions(request, function(results, status) {
                        if (finished) return;
                        finished = true;
                        clearTimeout(timer);
                        if (status !== google.maps.places.PlacesServiceStatus.OK || !Array.isArray(results) || !results.length) {
                            resolve([]);
                            return;
                        }
                        resolve(results.slice(0, 8).map(formatGooglePredictionItem).filter(function(item) {
                            return !!(item && item.value);
                        }));
                    });
                }
                runPredictions(0);
            });
        }

        function fetchPredictionsParallel(query, sourceKey, onPartial) {
            var q = normalizeAddressSearchQuery(String(query || '').trim());
            if (q.length < 1) {
                return Promise.resolve([]);
            }
            var googleDone = false;
            var nominatimDone = false;
            var googleSuggestions = [];
            var nominatimSuggestions = [];
            var settled = false;

            function notifyPartial(suggestions) {
                if (settled || typeof onPartial !== 'function') return;
                if (!Array.isArray(suggestions) || suggestions.length === 0) return;
                onPartial(suggestions);
            }

            function finalize() {
                return mergeStationAwareSuggestions(googleSuggestions, nominatimSuggestions, q);
            }

            return new Promise(function(resolve) {
                function maybeFinish() {
                    if (!googleDone || !nominatimDone || settled) return;
                    settled = true;
                    resolve(finalize());
                }

                fetchNominatimPredictions(q, sourceKey).then(function(suggestions) {
                    nominatimDone = true;
                    nominatimSuggestions = Array.isArray(suggestions) ? suggestions : [];
                    if (!googleDone && nominatimSuggestions.length > 0) {
                        notifyPartial(mergeStationAwareSuggestions([], nominatimSuggestions, q));
                    }
                    maybeFinish();
                });

                fetchGooglePredictions(q, sourceKey).then(function(suggestions) {
                    googleDone = true;
                    googleSuggestions = Array.isArray(suggestions) ? suggestions : [];
                    if (googleSuggestions.length > 0 || nominatimDone) {
                        var merged = mergeStationAwareSuggestions(googleSuggestions, nominatimSuggestions, q);
                        if (merged.length > 0) notifyPartial(merged);
                    }
                    maybeFinish();
                });
            });
        }

        function getInputKey(input) {
            var field = input.getAttribute('data-field');
            if (field === 'dropoff_address') return 'dropoff';
            if (field === 'pickup_address') return 'pickup';
            if (input.hasAttribute('data-stopover-input')) {
                var stopovers = root.querySelectorAll('[data-stopover-input]');
                var idx = Array.prototype.indexOf.call(stopovers, input);
                return 'stopover-' + (idx >= 0 ? idx : 0);
            }
            return 'pickup';
        }
        var MIN_QUERY_LENGTH = 2;
        function runTypeaheadNow(input) {
            if (!input) return;
            var raw = input.value || '';
            var query = normalizeAddressSearchQuery(raw.trim());
            var key = getInputKey(input);
            if (query.length < MIN_QUERY_LENGTH) {
                hideSuggestionPanel(key);
                lastSuggestionsByKey[key] = [];
                return;
            }
            var normalizedQuery = query.toLowerCase();
            var cacheKey = key + '::' + normalizedQuery;
            if (suggestionCache.has(cacheKey)) {
                var cachedSuggestions = suggestionCache.get(cacheKey) || [];
                lastSuggestionsByKey[key] = cachedSuggestions;
                renderSuggestionPanel(input, key, cachedSuggestions);
                return;
            }
            requestSeqByKey[key] = (requestSeqByKey[key] || 0) + 1;
            var requestId = requestSeqByKey[key];
            showPanelLoading(input, key);
            fetchPredictionsParallel(query, key, function(partialSuggestions) {
                if (requestId !== requestSeqByKey[key]) return;
                suggestionCache.set(cacheKey, partialSuggestions);
                lastSuggestionsByKey[key] = partialSuggestions;
                renderSuggestionPanel(input, key, partialSuggestions);
            }).then(function(suggestions) {
                if (requestId !== requestSeqByKey[key]) return;
                if (!Array.isArray(suggestions)) suggestions = [];
                if (suggestions.length > 0) {
                    suggestionCache.set(cacheKey, suggestions);
                    lastSuggestionsByKey[key] = suggestions;
                    renderSuggestionPanel(input, key, suggestions);
                    return;
                }
                var parts = query.split(/\s+/).filter(Boolean);
                if (parts.length > 1) {
                    var fallbackQuery = parts.slice(0, -1).join(' ');
                    if (fallbackQuery.length >= MIN_QUERY_LENGTH) {
                        fetchPredictionsParallel(fallbackQuery, key, function(fallbackPartial) {
                            if (requestId !== requestSeqByKey[key]) return;
                            lastSuggestionsByKey[key] = fallbackPartial;
                            renderSuggestionPanel(input, key, fallbackPartial);
                        }).then(function(fallbackSuggestions) {
                            if (requestId !== requestSeqByKey[key]) return;
                            if (Array.isArray(fallbackSuggestions) && fallbackSuggestions.length > 0) {
                                lastSuggestionsByKey[key] = fallbackSuggestions;
                                renderSuggestionPanel(input, key, fallbackSuggestions);
                                return;
                            }
                            hideSuggestionPanel(key);
                            lastSuggestionsByKey[key] = [];
                        });
                        return;
                    }
                }
                hideSuggestionPanel(key);
                lastSuggestionsByKey[key] = [];
            });
        }
        var runTypeahead = debounce(runTypeaheadNow, 220);

        function clearAddressMetaForInput(input) {
            if (!input) return;
            var field = input.getAttribute('data-field');
            if (field === 'pickup_address') {
                state.pickup_place_id = null;
                state.pickup_place_name = null;
                state.pickup_lat = null;
                state.pickup_lng = null;
                state.pickup_gps_locked = false;
                syncMarketplaceAvailabilityPolling();
            } else if (field === 'dropoff_address') {
                state.dropoff_place_id = null;
                state.dropoff_place_name = null;
                state.dropoff_lat = null;
                state.dropoff_lng = null;
            }
        }

        var pickupGeolocationLoading = false;
        var GEOLOCATION_ACCURACY_WARN_METERS = 80;

        function geolocationErrorMessage(error) {
            var code = error && error.code;
            if (code === 1) {
                return 'Locatietoegang geweigerd. Sta locatie toe in je browser of vul het adres handmatig in.';
            }
            if (code === 2) {
                return 'Je locatie kon niet worden bepaald. Probeer het opnieuw of vul het adres handmatig in.';
            }
            if (code === 3) {
                return 'Locatie ophalen duurde te lang. Probeer het opnieuw of vul het adres handmatig in.';
            }
            return 'Je huidige locatie kon niet worden gebruikt. Vul het ophaaladres handmatig in.';
        }

        function formatGeolocationAccuracyHint(accuracyMeters) {
            if (!isFinite(accuracyMeters) || accuracyMeters <= GEOLOCATION_ACCURACY_WARN_METERS) {
                return '';
            }
            return 'Locatie is bij benadering (±' + Math.round(accuracyMeters) + ' m). Controleer het ophaaladres.';
        }

        function haversineMeters(lat1, lng1, lat2, lng2) {
            var toRad = Math.PI / 180;
            var dLat = (lat2 - lat1) * toRad;
            var dLng = (lng2 - lng1) * toRad;
            var a = Math.sin(dLat / 2) * Math.sin(dLat / 2)
                + Math.cos(lat1 * toRad) * Math.cos(lat2 * toRad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
            return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        }

        function googleResultHasStreetNumber(result) {
            return (result.address_components || []).some(function(c) {
                return (c.types || []).indexOf('street_number') >= 0;
            });
        }

        function formatGoogleGeocodeAddress(result) {
            if (!result) return '';
            var components = result.address_components || [];
            var byType = {};
            components.forEach(function(c) {
                (c.types || []).forEach(function(t) {
                    if (!byType[t]) byType[t] = c.long_name;
                });
            });
            var street = byType.route || byType.pedestrian || '';
            var number = byType.street_number || '';
            var streetPart = [street, number].filter(Boolean).join(' ').trim();
            var postcode = byType.postal_code || '';
            var city = byType.locality || byType.postal_town || byType.administrative_area_level_2 || '';
            var second = [postcode, city].filter(Boolean).join(' ').trim();
            var value = [streetPart, second].filter(Boolean).join(', ').trim();
            return value || String(result.formatted_address || '').trim();
        }

        function pickBestReverseGeocodeResult(results, lat, lng) {
            if (!Array.isArray(results) || !results.length) return null;
            var typePenalty = { ROOFTOP: 0, RANGE_INTERPOLATED: 10, GEOMETRIC_CENTER: 70, APPROXIMATE: 100 };
            var best = null;
            var bestScore = Infinity;
            for (var i = 0; i < results.length; i++) {
                var result = results[i];
                if (!result.geometry || !result.geometry.location) continue;
                var loc = result.geometry.location;
                var rLat = typeof loc.lat === 'function' ? loc.lat() : parseFloat(loc.lat);
                var rLng = typeof loc.lng === 'function' ? loc.lng() : parseFloat(loc.lng);
                if (!isFinite(rLat) || !isFinite(rLng)) continue;
                var dist = haversineMeters(lat, lng, rLat, rLng);
                var penalty = typePenalty[result.geometry.location_type] || 45;
                var types = result.types || [];
                var isAddress = types.indexOf('street_address') >= 0 || types.indexOf('premise') >= 0 || types.indexOf('subpremise') >= 0;
                var score = dist + penalty;
                if (!isAddress) score += 55;
                if (!googleResultHasStreetNumber(result)) score += 75;
                if (score < bestScore) {
                    bestScore = score;
                    best = result;
                }
            }
            return best || results[0];
        }

        function parseNominatimReverseResult(row) {
            if (!row || typeof row !== 'object') return null;
            var formatted = formatNominatimAddress(row);
            var label = formatted && formatted.value ? formatted.value : String(row.display_name || '').trim();
            if (!label) return null;
            var rLat = parseFloat(row.lat);
            var rLng = parseFloat(row.lon);
            return {
                label: label,
                place_id: '',
                hasHouseNumber: !!(row.address && row.address.house_number),
                lat: isFinite(rLat) ? rLat : null,
                lng: isFinite(rLng) ? rLng : null
            };
        }

        function scoreReverseCandidate(candidate, gpsLat, gpsLng) {
            var dist = (isFinite(candidate.lat) && isFinite(candidate.lng))
                ? haversineMeters(gpsLat, gpsLng, candidate.lat, candidate.lng)
                : 0;
            var score = dist;
            if (!candidate.hasHouseNumber) score += 80;
            if (dist > 45) score += 120;
            candidate.distFromGps = dist;
            candidate.score = score;
            return score;
        }

        function pickBestReverseLabel(lat, lng, candidates) {
            var usable = (candidates || []).filter(function(c) { return c && c.label; });
            if (!usable.length) return null;
            usable.forEach(function(c) { scoreReverseCandidate(c, lat, lng); });
            usable.sort(function(a, b) { return a.score - b.score; });
            return usable[0];
        }

        function getCurrentPosition() {
            return new Promise(function(resolve, reject) {
                if (!navigator.geolocation) {
                    reject(new Error('unsupported'));
                    return;
                }
                var geoOptions = { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 };
                var best = null;
                var settled = false;
                var watchId = null;
                var deadline = setTimeout(function() {
                    if (settled) return;
                    settled = true;
                    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
                    if (best) resolve(best);
                    else reject(Object.assign(new Error('timeout'), { code: 3 }));
                }, 15000);
                function consider(position) {
                    if (!best || position.coords.accuracy < best.coords.accuracy) {
                        best = position;
                    }
                    if (position.coords.accuracy <= 35) {
                        if (settled) return;
                        settled = true;
                        clearTimeout(deadline);
                        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
                        resolve(best);
                    }
                }
                watchId = navigator.geolocation.watchPosition(
                    consider,
                    function(error) {
                        if (settled) return;
                        settled = true;
                        clearTimeout(deadline);
                        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
                        if (best) resolve(best);
                        else reject(error);
                    },
                    geoOptions
                );
            });
        }

        function fetchNominatimReverseLabel(lat, lng) {
            var base = (config.address_search_url || '').trim();
            if (!base) {
                return Promise.resolve(null);
            }
            var url = base + (base.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams({
                lat: String(lat),
                lon: String(lng)
            }).toString();
            return fetchWithTimeout(url, GEOCODE_TIMEOUT_MS)
                .then(function(res) {
                    if (!res.ok) return null;
                    return res.json();
                })
                .then(function(row) {
                    return parseNominatimReverseResult(row);
                })
                .catch(function() {
                    return null;
                });
        }

        function fetchGoogleReverseLabel(lat, lng) {
            return new Promise(function(resolve) {
                if (!mapsApiKey || !window.google || !google.maps || !google.maps.Geocoder) {
                    resolve(null);
                    return;
                }
                var geocoder = new google.maps.Geocoder();
                geocoder.geocode({ location: { lat: lat, lng: lng }, language: 'nl', region: 'NL' }, function(results, status) {
                    var best = status === 'OK' ? pickBestReverseGeocodeResult(results, lat, lng) : null;
                    if (!best || !best.geometry || !best.geometry.location) {
                        resolve(null);
                        return;
                    }
                    var loc = best.geometry.location;
                    var rLat = typeof loc.lat === 'function' ? loc.lat() : parseFloat(loc.lat);
                    var rLng = typeof loc.lng === 'function' ? loc.lng() : parseFloat(loc.lng);
                    resolve({
                        label: formatGoogleGeocodeAddress(best),
                        place_id: '',
                        hasHouseNumber: googleResultHasStreetNumber(best),
                        lat: isFinite(rLat) ? rLat : null,
                        lng: isFinite(rLng) ? rLng : null
                    });
                });
            });
        }

        function reverseGeocodeLatLng(lat, lng) {
            return Promise.all([
                fetchNominatimReverseLabel(lat, lng),
                fetchGoogleReverseLabel(lat, lng)
            ]).then(function(pair) {
                var best = pickBestReverseLabel(lat, lng, pair);
                if (!best) return null;
                return {
                    label: best.label,
                    place_id: '',
                    distFromGps: best.distFromGps || 0,
                    hasHouseNumber: !!best.hasHouseNumber
                };
            });
        }

        function applyPickupFromResolved(resolved, lat, lng) {
            if (!pickupInput || !resolved || !resolved.label) return;
            clearFieldErrorFor('pickup_address');
            pickupInput.value = resolved.label;
            rememberLiveMapAddressSnapshot(pickupInput);
            updateRouteInputVisualState(pickupInput);
            state.pickup_address = resolved.label;
            state.pickup_place_id = null;
            state.pickup_place_name = null;
            state.pickup_lat = lat;
            state.pickup_lng = lng;
            state.pickup_gps_locked = true;
            syncStateFromFields();
            syncMarketplaceAvailabilityPolling();
            hideSuggestionPanel('pickup');
            if (bookingSplitMapV2) {
                syncLiveMapForRouteInputs({ force: true, animateLabel: 'A' });
            } else if (window.__nexataxiBookingRouteCalc) {
                window.__nexataxiBookingRouteCalc();
            }
        }

        function usePickupCurrentLocation() {
            if (!pickupInput || pickupGeolocationLoading || !navigator.geolocation) {
                return;
            }
            pickupGeolocationLoading = true;
            var locateBtn = root.querySelector('[data-pickup-locate-btn]');
            if (locateBtn) locateBtn.disabled = true;
            clearFieldErrorFor('pickup_address');
            clearFieldHintFor('pickup_address');
            if (bookingSplitMapV2 && mapsApiKey) {
                initLiveRouteMap();
            }
            ensureGoogleMapsForGeocode()
                .then(function() {
                    return getCurrentPosition();
                })
                .then(function(position) {
                    var lat = position.coords.latitude;
                    var lng = position.coords.longitude;
                    return reverseGeocodeLatLng(lat, lng).then(function(resolved) {
                        if (!resolved || !resolved.label) {
                            resolved = {
                                label: 'Huidige locatie',
                                place_id: '',
                                distFromGps: 0,
                                hasHouseNumber: false
                            };
                        }
                        applyPickupFromResolved(resolved, lat, lng);
                        var accuracyHint = formatGeolocationAccuracyHint(position.coords.accuracy);
                        if (!accuracyHint && resolved.distFromGps > 45) {
                            accuracyHint = 'Het ingevulde adres kan enkele huizen verderop liggen. Controleer het ophaaladres.';
                        } else if (!accuracyHint && !resolved.hasHouseNumber) {
                            accuracyHint = 'Kon geen huisnummer bepalen. Vul het ophaaladres aan indien nodig.';
                        }
                        if (accuracyHint) {
                            setFieldHint('pickup_address', accuracyHint);
                        }
                    });
                })
                .catch(function(error) {
                    setFieldError('pickup_address', geolocationErrorMessage(error));
                })
                .finally(function() {
                    pickupGeolocationLoading = false;
                    if (locateBtn) locateBtn.disabled = false;
                    if (pickupInput) pickupInput.focus();
                });
        }

        root._usePickupCurrentLocation = usePickupCurrentLocation;

        function bindOneAddressInput(input) {
            if (!input || input.getAttribute('data-typeahead-bound') === '1') return;
            var key = getInputKey(input);
            ensureDataList(input, key);
            ensureSuggestionPanel(input, key);
            updateRouteInputVisualState(input);
            input.addEventListener('input', function() {
                if (key === 'pickup') {
                    clearFieldHintFor('pickup_address');
                }
                clearAddressMetaForInput(input);
                updateRouteInputVisualState(input);
                runTypeahead(input);
            });
            input.addEventListener('focus', function() {
                runTypeaheadNow(input);
            });
            input.addEventListener('click', function() {
                if ((input.value || '').trim().length >= 1) runTypeaheadNow(input);
            });
            input.addEventListener('change', function() {
                updateRouteInputVisualState(input);
            });
            input.addEventListener('blur', function() {
                var k = getInputKey(input);
                if (hidePanelTimeoutByKey[k]) clearTimeout(hidePanelTimeoutByKey[k]);
                hidePanelTimeoutByKey[k] = setTimeout(function() {
                    hidePanelTimeoutByKey[k] = null;
                    hideSuggestionPanel(k);
                }, 350);
                if (!bookingSplitMapV2) return;
                if (liveMapBlurSyncTimeoutByKey[k]) clearTimeout(liveMapBlurSyncTimeoutByKey[k]);
                liveMapBlurSyncTimeoutByKey[k] = setTimeout(function() {
                    liveMapBlurSyncTimeoutByKey[k] = null;
                    if (!getBookingModuleRoot()) return;
                    syncStateFromFields();
                    if (!shouldSyncLiveMapForInput(input)) return;
                    liveRouteMapRenderSignature = '';
                    initLiveRouteMap();
                    syncLiveMapForRouteInputs({
                        force: true,
                        animateLabel: routeLabelForAddressInput(input),
                    });
                }, 350);
            });
            input.addEventListener('keydown', function(e) {
                var k = getInputKey(input);
                if (e.key === 'Enter' && Array.isArray(lastSuggestionsByKey[k]) && lastSuggestionsByKey[k].length > 0) {
                    e.preventDefault();
                    commitAddressSelection(input, k, lastSuggestionsByKey[k][0]);
                }
            });
            input.setAttribute('data-typeahead-bound', '1');
        }

        function bindAllRouteAddressInputs() {
            [pickupInput, dropoffInput].forEach(bindOneAddressInput);
            root.querySelectorAll('[data-stopover-input]').forEach(bindOneAddressInput);
        }
        bindAllRouteAddressInputs();
        bindRouteAddressClearButtons();
        root._bindAllRouteAddressInputs = bindAllRouteAddressInputs;
        root._clearRouteAddressInput = clearRouteAddressInput;
        var pickupLocateBtn = root.querySelector('[data-pickup-locate-btn]');
        if (pickupLocateBtn && !navigator.geolocation) {
            pickupLocateBtn.classList.add('hidden');
        }
        root._onBookingPlacesReady = function() {
            suggestionCache.clear();
            [pickupInput, dropoffInput].forEach(function(input) {
                if (input && document.activeElement === input) {
                    runTypeaheadNow(input);
                }
            });
            root.querySelectorAll('[data-stopover-input]').forEach(function(input) {
                if (document.activeElement === input) {
                    runTypeaheadNow(input);
                }
            });
        };

        function hideAllSuggestionPanels() {
            Object.keys(panelByKey).forEach(function(k) {
                hideSuggestionPanel(k);
            });
            document.querySelectorAll('.booking-address-suggestions-panel').forEach(function(panel) {
                panel.style.display = 'none';
                panel.classList.add('hidden');
                panel.innerHTML = '';
            });
        }
        root._hideAllBookingSuggestionPanels = hideAllSuggestionPanels;
    }

    function bindBookingModuleDomEvents() {
        if (!getBookingModuleRoot()) return;
        if (root.getAttribute('data-booking-ui-bound') === '1') return;
        root.setAttribute('data-booking-ui-bound', '1');

    function closeMobileStepMenu() {
        var btn = root.querySelector('[data-booking-step-select-btn]');
        var menu = root.querySelector('[data-booking-step-select-menu]');
        if (!btn || !menu) return;
        menu.classList.add('hidden');
        btn.setAttribute('aria-expanded', 'false');
    }

    function toggleMobileStepMenu() {
        var btn = root.querySelector('[data-booking-step-select-btn]');
        var menu = root.querySelector('[data-booking-step-select-menu]');
        if (!btn || !menu) return;
        var isOpen = btn.getAttribute('aria-expanded') === 'true';
        if (isOpen) {
            closeMobileStepMenu();
        } else {
            menu.classList.remove('hidden');
            btn.setAttribute('aria-expanded', 'true');
        }
    }

    root.addEventListener('input', function(e) {
        if (e.target.matches('[data-field]')) {
            clearFieldErrorFor(e.target.getAttribute('data-field'));
            syncStateFromFields();
        }
        if (e.target.matches('[data-stopover-input]')) {
            syncStateFromFields();
        }
    });

    root.addEventListener('change', function(e) {
        if (e.target.matches('[data-booking-step-select]')) {
            var selectedStepKey = e.target.value || '';
            if (selectedStepKey === 'baggage' && !state.has_baggage) {
                selectedStepKey = 'offers';
            }
            if (!isStepReachable(selectedStepKey)) {
                e.target.value = getCurrentStepKey();
                return;
            }
            if (stepOrder.indexOf(selectedStepKey) >= 0) {
                clearError();
                setStepByKey(selectedStepKey);
                var currentStepKey = getCurrentStepKey();
                if (currentStepKey === 'offers' || currentStepKey === 'confirm') {
                    requestQuotes();
                }
                updateSummary();
                updateBookingStepSelectOptions();
            }
            return;
        }
        if (e.target.matches('[data-field]')) {
            clearFieldErrorFor(e.target.getAttribute('data-field'));
            syncStateFromFields();
            if (e.target.getAttribute('data-field') === 'pickup_address' || e.target.getAttribute('data-field') === 'dropoff_address' || e.target.getAttribute('data-field') === 'return_trip') {
                recalculateRouteOrQuote();
            }
        }
        if (e.target.matches('[data-stopover-input]')) {
            syncStateFromFields();
            recalculateRouteOrQuote();
        }
        if (e.target.matches('[data-toggle-special-baggage]')) {
            var wrap = root.querySelector('[data-special-baggage-wrap]');
            if (wrap) wrap.classList.toggle('hidden', !e.target.checked);
        }
        if (e.target.matches('input[name="booking_has_baggage_ui"]')) {
            syncBaggageChoiceFromUi();
        }
    });

    root.addEventListener('mousedown', function(e) {
        var stopoverBtn = e.target.closest('.booking-stopover-toggle');
        if (stopoverBtn) {
            e.preventDefault();
            var didAddStopover = addStopover('');
            if (!didAddStopover) return;
            var list = root.querySelector('[data-stopovers-list]');
            if (list && list.lastElementChild) {
                var lastInput = list.lastElementChild.querySelector('[data-stopover-input]');
                if (lastInput) lastInput.focus();
            }
        }
    });

    root.addEventListener('click', function(e) {
        var clickEl = e.target && e.target.nodeType === 3 ? e.target.parentElement : e.target;
        var liveAvailableBtn = clickEl && clickEl.closest ? clickEl.closest('[data-booking-live-available]') : null;
        if (liveAvailableBtn) {
            e.preventDefault();
            e.stopPropagation();
            showLiveAvailableTaxis();
            return;
        }
        var showAllTaxisBtn = clickEl && clickEl.closest ? clickEl.closest('[data-booking-live-show-all]') : null;
        if (showAllTaxisBtn) {
            e.preventDefault();
            e.stopPropagation();
            showAllLiveTaxis();
            return;
        }
        var stepSelectBtn = e.target.closest('[data-booking-step-select-btn]');
        if (stepSelectBtn) {
            e.preventDefault();
            toggleMobileStepMenu();
            return;
        }
        var stepSelectItem = e.target.closest('[data-booking-step-select-menu] [data-booking-step-key]');
        if (stepSelectItem) {
            if (stepSelectItem.disabled) return;
            var menuStepKey = stepSelectItem.getAttribute('data-booking-step-key') || '';
            var menuStepSelect = root.querySelector('[data-booking-step-select]');
            if (menuStepSelect) {
                menuStepSelect.value = menuStepKey;
                menuStepSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            closeMobileStepMenu();
            return;
        }
        if (!e.target.closest('[data-booking-step-select-wrap]')) {
            closeMobileStepMenu();
        }

        var pickupLocateClick = e.target.closest('[data-pickup-locate-btn]');
        if (pickupLocateClick) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof root._usePickupCurrentLocation === 'function') {
                root._usePickupCurrentLocation();
            }
            return;
        }
        if (e.target.matches('[data-booking-success-backdrop]')) {
            closeSuccessModal();
            return;
        }
        var successCloseBtn = e.target.closest('[data-booking-success-close]');
        if (successCloseBtn) {
            e.preventDefault();
            closeSuccessModal();
            return;
        }
        var portalLoginBtn = e.target.closest('[data-booking-success-portal-login]');
        if (portalLoginBtn) {
            e.preventDefault();
            e.stopPropagation();
            if (!navigateToPortalLogin(portalLoginBtn)) {
                var fallbackUrl = buildDefaultPortalLoginUrl();
                if (fallbackUrl) {
                    closeSuccessModal();
                    window.location.href = fallbackUrl;
                }
            }
            return;
        }
        var confirmLoginBtn = e.target.closest('[data-booking-login-btn]');
        if (confirmLoginBtn && confirmLoginBtn.classList.contains('booking-login-btn--visible')) {
            e.preventDefault();
            var confirmLoginUrl = resolvePortalLoginUrl(confirmLoginBtn);
            if (confirmLoginUrl) {
                closeConfirmModal();
                window.location.assign(confirmLoginUrl);
            }
            return;
        }
        var dtInput = e.target.closest('.booking-datetime-input');
        if (!dtInput) {
            var dtWrap = e.target.closest('.booking-datetime-wrap');
            if (dtWrap && !e.target.closest('[data-booking-dt-popover]')) {
                dtInput = dtWrap.querySelector('.booking-datetime-input');
            }
        }
        if (dtInput && !dtInput.disabled && !e.target.closest('[data-booking-dt-popover]')) {
            e.preventDefault();
            if (typeof root._openBookingDateTimePicker === 'function') {
                root._openBookingDateTimePicker(dtInput);
            }
        }
        var stopoverBtn = e.target.closest('.booking-stopover-toggle');
        if (stopoverBtn) {
            e.preventDefault();
            return;
        }
        var stopoverRemove = e.target.closest('.booking-stopover-remove');
        if (stopoverRemove) {
            e.preventDefault();
            var row = stopoverRemove.closest('.booking-stopover-row');
            if (row) row.remove();
            syncStateFromFields();
            state.summary_route_polyline = '';
            liveRouteCalcLastSignature = '';
            liveRouteMapRenderSignature = '';
            snapshotRouteAddressInputs();
            window.requestAnimationFrame(syncBookingPanelsMinHeight);
            if (bookingSplitMapV2) {
                ensureLiveMapRouteReady();
            }
            requestQuotes();
            return;
        }
        var swapBtn = e.target.closest('.booking-route-swap-btn');
        if (swapBtn) {
            e.preventDefault();
            var pickupInput = root.querySelector('[data-field="pickup_address"]');
            var dropoffInput = root.querySelector('[data-field="dropoff_address"]');
            if (pickupInput && dropoffInput) {
                var oldPickup = pickupInput.value || '';
                pickupInput.value = dropoffInput.value || '';
                dropoffInput.value = oldPickup;
                var lat = state.pickup_lat;
                var lng = state.pickup_lng;
                state.pickup_lat = state.dropoff_lat;
                state.pickup_lng = state.dropoff_lng;
                state.dropoff_lat = lat;
                state.dropoff_lng = lng;
                if (state.stopovers && state.stopovers.length) {
                    state.stopovers.reverse();
                    if (Array.isArray(state.stopovers_geo) && state.stopovers_geo.length) {
                        state.stopovers_geo.reverse();
                    }
                    var stopoverInputs = root.querySelectorAll('[data-stopover-input]');
                    stopoverInputs.forEach(function(input, index) {
                        input.value = state.stopovers[index] || '';
                    });
                    indexStopoverRows();
                }
                syncStateFromFields();
                syncMarketplaceAvailabilityPolling();
                state.summary_route_polyline = '';
                liveRouteCalcLastSignature = '';
                liveRouteMapRenderSignature = '';
                snapshotRouteAddressInputs();
                [pickupInput, dropoffInput].forEach(function(routeInput) {
                    if (!routeInput) return;
                    var hasValue = String(routeInput.value || '').trim() !== '';
                    routeInput.classList.toggle('is-selected', hasValue);
                    var wrap = routeInput.closest('[data-route-icon-align-target]');
                    if (wrap) wrap.classList.toggle('has-address-value', hasValue);
                });
                if (bookingSplitMapV2) {
                    ensureLiveMapRouteReady();
                } else if (window.__nexataxiBookingRouteCalc) {
                    window.__nexataxiBookingRouteCalc();
                } else {
                    requestQuotes();
                }
            }
            return;
        }
        var tabBtn = e.target.closest('.booking-step-tab');
        if (tabBtn) {
            e.preventDefault();
            var tabStepIndex = parseInt(tabBtn.getAttribute('data-step-index'), 10);
            var targetStepKey = tabBtn.getAttribute('data-step-key') || '';
            if (isStepReachable(targetStepKey)) {
                if (targetStepKey === 'baggage' && !state.has_baggage) {
                    targetStepKey = 'offers';
                }
                if (targetStepKey && stepOrder.indexOf(targetStepKey) >= 0) {
                    clearError();
                    setStepByKey(targetStepKey);
                    var currentStepKey = getCurrentStepKey();
                    if (currentStepKey === 'offers' || currentStepKey === 'confirm') {
                        requestQuotes();
                    }
                    updateSummary();
                }
            }
            e.stopPropagation();
            return;
        }
        var qtyBtn = e.target.closest('.booking-qty-btn');
        if (qtyBtn) {
            e.preventDefault();
            var target = qtyBtn.getAttribute('data-target') || '';
            var delta = parseInt(qtyBtn.getAttribute('data-delta') || '0', 10);
            var max = qtyBtn.hasAttribute('data-max') ? parseInt(qtyBtn.getAttribute('data-max') || '0', 10) : null;
            updateQty(target, delta, max);
            requestQuotes();
            return;
        }
        var passengerBtn = e.target.closest('.booking-passenger-btn');
        if (passengerBtn) {
            e.preventDefault();
            var deltaPass = parseInt(passengerBtn.getAttribute('data-delta') || '0', 10);
            var nextPassengers = state.passengers + deltaPass;
            if (nextPassengers < state.minPassengers) nextPassengers = state.minPassengers;
            if (nextPassengers > state.maxPassengers) nextPassengers = state.maxPassengers;
            state.passengers = nextPassengers;
            syncStateFromFields();
            requestQuotes();
            return;
        }
        var offerCard = e.target.closest('[data-offer-id]');
        if (offerCard) {
            e.preventDefault();
            state.selected_offer_id = offerCard.getAttribute('data-offer-id') || null;
            renderOffers();
            updateSummary();
            return;
        }
        var newBookingBtn = e.target.closest('[data-booking-new]');
        if (newBookingBtn) {
            e.preventDefault();
            resetBookingForNew();
            return;
        }
        var portalCancelBtn = e.target.closest('[data-booking-portal-cancel]');
        if (portalCancelBtn) {
            e.preventDefault();
            if (bookingSubmitted) return;
            if (typeof window.closeTaxiPortalBooking === 'function') {
                window.closeTaxiPortalBooking();
                return;
            }
            if (bookingReturnUrl) {
                window.location.href = bookingReturnUrl;
            }
            return;
        }
        var prevBtn = e.target.closest('[data-booking-prev]');
        if (prevBtn) {
            e.preventDefault();
            if (bookingSubmitted) return;
            clearError();
            var prevStepKey = getPrevStepKey(getCurrentStepKey());
            if (prevStepKey) {
                setStepByKey(prevStepKey);
            }
            return;
        }
        var nextBtn = e.target.closest('[data-booking-next]');
        if (nextBtn) {
            e.preventDefault();
            if (bookingSubmitted) return;
            syncStateFromFields();
            if (!validateCurrentStep()) return;
            var currentStepKey = getCurrentStepKey();
            var nextStepKey = getNextStepKey(currentStepKey);
            if (nextStepKey) {
                var nextIndex = getStepIndexForKey(nextStepKey);
                if (nextIndex > 0) {
                    state.maxStep = Math.max(state.maxStep, nextIndex);
                }
                setStepByKey(nextStepKey);
                if (nextStepKey === 'offers' || nextStepKey === 'confirm') {
                    requestQuotes();
                }
                updateSummary();
                return;
            }
            if (!validateAllBeforeSubmit()) return;
            showConfirmModal();
        }
    });

    root.querySelectorAll('[data-booking-confirm-close], [data-booking-confirm-backdrop]').forEach(function(el) {
        el.addEventListener('click', function() { closeConfirmModal(); });
    });
    var confirmSubmitBtn = root.querySelector('[data-booking-confirm-submit]');
    if (confirmSubmitBtn) {
        confirmSubmitBtn.addEventListener('click', function() {
            submitBooking(whatsappClickToChatEnabled && !whatsappServerAutoSend);
        });
    }

    root.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeMobileStepMenu();
            var confirmModal = root.querySelector('[data-booking-confirm-modal]');
            if (confirmModal && !confirmModal.classList.contains('hidden')) {
                closeConfirmModal();
                return;
            }
            closeSuccessModal();
            return;
        }
        if (e.key !== 'Enter' && e.key !== ' ') return;
        var offerCard = e.target.closest('[data-offer-id]');
        if (!offerCard) return;
        e.preventDefault();
        state.selected_offer_id = offerCard.getAttribute('data-offer-id') || null;
        renderOffers();
        updateSummary();
    });

    }

    window.addEventListener('resize', function() {
        scheduleRouteIconAlignment();
        if (bookingSplitMapV2) {
            scheduleConfirmWireframeMapHeightSync();
        }
    });

    document.addEventListener('taxi-portal-booking-visible', function() {
        scheduleRouteIconAlignment();
    });

    window.__nexataxiBookingRouteCalc = calculateRouteFallback;
    window.__nexataxiSyncRouteIcons = syncRouteIconAlignment;
    window.__nexataxiScheduleRouteIcons = scheduleRouteIconAlignment;

    function initBookingModule() {
        if (!getBookingModuleRoot()) return;
        publishBookingRootApi();
        initBookingSkinFromWebsiteTheme();
        try {
            sessionStorage.removeItem('nexataxi_booking_confirm_dev_v1');
        } catch (e) {}
        restorePaidBookingFromPaymentReturn();
        restorePendingBookingFromSession();
        applyCustomerPrefill();
        applyChatBookingPrefillFromUrl();
        restoreSubmittedBookingState();
        updateNewBookingButtonVisibility();
        setStep(1, { skipScroll: true });
        updateBaggageStepAvailability();
        applyStateToFields();
        syncStateFromFields();
        refreshPickupDatetimeMin();
        setupBookingDateTimePickers();
        var pickupAtInput = root.querySelector('[data-field="pickup_at"]');
        if (pickupAtInput) {
            pickupAtInput.addEventListener('focus', function() {
                refreshPickupDatetimeMin();
            });
        }
        setupAddressTypeaheadFallback();
        bindStopoverSortable();
        bindBookingModuleDomEvents();
        initGoogleMaps();
        if (bookingSplitMapV2 && mapsApiKey && window.google && google.maps) {
            initLiveRouteMap();
        }
        if (bookingMarketplaceFleet) {
            bindLiveTaxiShowAllButton();
            startLiveTaxiPolling();
        }
        if (bookingMarketplaceDispatch) {
            syncMarketplaceAvailabilityPolling();
        }
        if (bookingSplitMapV2) {
            bindConfirmWireframeHeightSync();
        }
        if (bookingSplitMapV2 && (String(state.pickup_address || '').trim() || String(state.dropoff_address || '').trim())) {
            ensureLiveMapRouteReady();
        }
        recalculateRouteOrQuote();
        if (window.location.hash === '#boek-rit') {
            scrollToBookingModuleAnchor();
        }
    }

    function isSamePageBookingHashLink(href) {
        if (!href) return false;
        try {
            var url = new URL(href, window.location.href);
            return url.hash === '#boek-rit'
                && url.pathname === window.location.pathname
                && (url.search === '' || url.search === window.location.search);
        } catch (e) {
            return href === '#boek-rit' || href === '/#boek-rit';
        }
    }

    document.addEventListener('click', function(e) {
        var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        if (!isSamePageBookingHashLink(link.getAttribute('href'))) {
            return;
        }
        e.preventDefault();
        if (window.location.hash !== '#boek-rit') {
            try {
                window.history.pushState(null, '', '#boek-rit');
            } catch (err) {
                window.location.hash = 'boek-rit';
            }
        }
        scrollToBookingModuleAnchor();
    });

    window.addEventListener('hashchange', function() {
        if (window.location.hash === '#boek-rit') {
            scrollToBookingModuleAnchor();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBookingModule);
    } else {
        initBookingModule();
    }
})();
</script>
<script>
(function() {
    function revealBookingModule(el) {
        if (el) el.classList.add('is-in-view');
    }
    function initBookingModuleScrollReveal() {
        var section = document.querySelector('[data-booking-module-scroll-reveal], #boek-rit.booking-module-scroll-reveal');
        if (!section) return;
        // Altijd zichtbaar maken: animatie is nice-to-have, nooit content verbergen.
        revealBookingModule(section);
        var opts = { rootMargin: '0px 0px 25% 0px', threshold: 0.02 };
        if (typeof window.nexaObserveWhenVisible === 'function') {
            window.nexaObserveWhenVisible(section, revealBookingModule, opts);
            return;
        }
        if (!('IntersectionObserver' in window)) return;
        var observer = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) revealBookingModule(entry.target);
            });
        }, opts);
        observer.observe(section);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBookingModuleScrollReveal);
    } else {
        initBookingModuleScrollReveal();
    }
})();
</script>
@endpush
@endif

