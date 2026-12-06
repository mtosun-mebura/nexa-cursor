@php
    $homeSections = $homeSections ?? \App\Models\WebsitePage::defaultHomeSections();
    $emailTemplateBySectionKey = $emailTemplateBySectionKey ?? [];
    $visibility = $homeSections['visibility'] ?? [];
    $isNexaOrSkillmatching = !isset($page) || $page->module_name === null || strtolower((string)$page->module_name) === 'skillmatching';
    $defaultSectionOrder = ['hero', 'why_nexa', 'features', 'stats', 'cta'];
    $sectionOrder = $homeSections['section_order'] ?? $defaultSectionOrder;
    if (!is_array($sectionOrder)) {
        $sectionOrder = $defaultSectionOrder;
    }
    $sectionOrder = array_values($sectionOrder);
    // Alleen opgeslagen section_order tonen; geen ontbrekende default-secties terugzetten (verwijderde secties blijven weg).
    $url = function($u) {
        if (empty($u)) return url('/');
        $u = trim($u);
        return (strpos($u, 'http') === 0 || strpos($u, '//') === 0) ? $u : url($u);
    };
    $baseType = function($key) {
        $types = ['hero', 'stats', 'why_nexa', 'features', 'cta', 'carousel', 'cards_ronde_hoeken', 'featured_services', 'email_template', 'text_block'];
        if (in_array($key, $types, true)) return $key;
        $base = preg_replace('/_\d+$/', '', $key);
        return in_array($base, $types, true) ? $base : null;
    };
@endphp
{{-- Metronic thema home: secties in volgorde van section_order (bewerkbaar via Admin > Website Pagina's > Home). Dynamische keys (hero_2, features_2) en component:module.key ondersteund. --}}
@foreach($sectionOrder as $sectionKey)
    @php
        $componentService = app(\App\Services\FrontendComponentService::class);
        $isComponent = $componentService::isComponentKey($sectionKey);
        $component = $isComponent ? $componentService->getById($componentService::componentIdFromKey($sectionKey)) : null;
    @endphp
    @if($isComponent && (($component && view()->exists($component->view ?? '')) || $sectionKey === 'component:nexa.recente_vacatures' || $sectionKey === 'component:taxi.tarieven' || $sectionKey === 'component:taxi.boekingsmodule' || $sectionKey === 'component:taxi.boekingsmodule_v2' || $sectionKey === 'component:taxi.algemene_boekingsmodule' || $sectionKey === 'component:taxi.app_booking_tip' || $sectionKey === 'component:website.google_reviews' || $sectionKey === 'component:nexa.google_reviews' || $sectionKey === 'component:website.nexa_modules_overview'))
        @if($visibility[$sectionKey] ?? true)
        @if($sectionKey === 'component:nexa.recente_vacatures' && $isNexaOrSkillmatching && view()->exists('frontend.website.components.recente-vacatures'))
            @include('frontend.website.components.recente-vacatures', ['jobs' => $jobs ?? collect()])
        @elseif($sectionKey === 'component:taxi.tarieven' && view()->exists('frontend.website.components.nexataxi-tarieven'))
            @include('frontend.website.components.nexataxi-tarieven', ['homeSections' => $homeSections ?? [], 'sectionKey' => $sectionKey, 'websitePageCompanyId' => isset($page) && $page->company_id ? (int) $page->company_id : null])
        @elseif($sectionKey === 'component:taxi.app_booking_tip' && view()->exists('frontend.website.components.nexataxi-app-booking-tip'))
            @include('frontend.website.components.nexataxi-app-booking-tip', [
                'homeSections' => $homeSections ?? [],
                'sectionKey' => $sectionKey,
            ])
        @elseif($sectionKey === 'component:taxi.boekingsmodule_v2' && view()->exists('frontend.website.components.nexataxi-boekingsmodule-v2'))
            @include('frontend.website.components.nexataxi-boekingsmodule-v2', [
                'homeSections' => $homeSections ?? [],
                'sectionKey' => $sectionKey,
                'page' => $page ?? null,
                'googleMapsApiKey' => $googleMapsApiKey ?? '',
                'websitePageCompanyId' => isset($page) && $page->company_id ? (int) $page->company_id : null,
            ])
        @elseif($sectionKey === 'component:taxi.algemene_boekingsmodule' && view()->exists('frontend.website.components.nexataxi-algemene-boekingsmodule'))
            @include('frontend.website.components.nexataxi-algemene-boekingsmodule', [
                'homeSections' => $homeSections ?? [],
                'sectionKey' => $sectionKey,
                'page' => $page ?? null,
                'googleMapsApiKey' => $googleMapsApiKey ?? '',
                'websitePageCompanyId' => isset($page) && $page->company_id ? (int) $page->company_id : null,
            ])
        @elseif($sectionKey === 'component:taxi.boekingsmodule' && view()->exists('frontend.website.components.nexataxi-boekingsmodule'))
            @include('frontend.website.components.nexataxi-boekingsmodule', [
                'homeSections' => $homeSections ?? [],
                'sectionKey' => $sectionKey,
                'page' => $page ?? null,
                'googleMapsApiKey' => $googleMapsApiKey ?? '',
                'websitePageCompanyId' => isset($page) && $page->company_id ? (int) $page->company_id : null,
            ])
        @elseif(($sectionKey === 'component:website.google_reviews' || $sectionKey === 'component:nexa.google_reviews') && view()->exists('frontend.website.components.google-reviews'))
            @include('frontend.website.components.google-reviews', ['reviews' => $googleReviews ?? [], 'googleReviews' => $googleReviews ?? []])
        @elseif($sectionKey === 'component:website.nexa_modules_overview' && view()->exists('frontend.website.components.nexa-modules-overview'))
            @include('frontend.website.components.nexa-modules-overview', ['homeSections' => $homeSections ?? [], 'sectionKey' => $sectionKey])
        @elseif($component && view()->exists($component->view ?? ''))
            @include($component->view, ['jobs' => $jobs ?? collect(), 'homeSections' => $homeSections ?? [], 'sectionKey' => $sectionKey])
        @endif
        @endif
    @else
    @php
        $base = $baseType($sectionKey);
        if ($base === null) continue;
        $sectionData = $homeSections[$sectionKey] ?? [];
        $v = function($suffix) use ($visibility, $sectionKey) { return $visibility[$sectionKey . $suffix] ?? true; };
    @endphp
    @if($base === 'hero' && $v(''))
@php
    $heroUrlHelper = app(\App\Services\WebsiteBuilderService::class);
    $heroBgUrlLight = !empty($sectionData['background_image_url']) ? $heroUrlHelper->storageUrlToDisplayUrl($sectionData['background_image_url']) : '';
    $heroBgUrlDark = !empty($sectionData['background_image_url_dark']) ? $heroUrlHelper->storageUrlToDisplayUrl($sectionData['background_image_url_dark']) : '';
    if ($heroBgUrlDark === '') {
        $heroBgUrlDark = $heroBgUrlLight;
    }
    $heroBgUrl = $heroBgUrlLight !== '' ? $heroBgUrlLight : $heroBgUrlDark;
    $heroHasSeparateDarkImage = $heroBgUrlLight !== '' && $heroBgUrlDark !== '' && $heroBgUrlDark !== $heroBgUrlLight;
    $heroBgStyle = $heroBgUrl !== '' ? 'background-image: url(' . e($heroBgUrl) . ');' : '';
    $overlayFrom = $sectionData['overlay_color_from'] ?? '#1e3a8a';
    $overlayTo = $sectionData['overlay_color_to'] ?? '#312e81';
    $overlayOpacity = max(0, min(100, (int) ($sectionData['overlay_opacity'] ?? 85)));
    $overlayAlpha = $overlayOpacity / 100;
    $hexToRgb = function($hex) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        if (strlen($hex) !== 6) return [30, 58, 138];
        return [ hexdec(substr($hex,0,2)), hexdec(substr($hex,2,2)), hexdec(substr($hex,4,2)) ];
    };
    $fromRgb = $hexToRgb($overlayFrom);
    $toRgb = $hexToRgb($overlayTo);
    $heroOverlayStyle = 'background-image: linear-gradient(to right, rgba('.$fromRgb[0].','.$fromRgb[1].','.$fromRgb[2].','.$overlayAlpha.'), rgba('.$toRgb[0].','.$toRgb[1].','.$toRgb[2].','.$overlayAlpha.'));';
    $heroTextBgRgba = function (string $hex, mixed $opacityPercent = null): string {
        $hex = trim($hex);
        $hasCustomHex = $hex !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $hex);
        $defaultAlpha = $hasCustomHex ? 0.88 : 0.78;
        if ($opacityPercent !== null && $opacityPercent !== '') {
            $alpha = max(0, min(100, (int) $opacityPercent)) / 100;
        } else {
            $alpha = $defaultAlpha;
        }
        if (! $hasCustomHex) {
            return 'rgba(0, 0, 0, '.$alpha.')';
        }
        if (strlen($hex) === 4) {
            $hex = '#'.$hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3];
        }
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));

        return 'rgba('.$r.', '.$g.', '.$b.', '.$alpha.')';
    };
    $heroTextBgColor = trim((string) ($sectionData['text_bg_color'] ?? ''));
    $heroTextBgOpacity = $sectionData['text_bg_opacity'] ?? null;
    $heroHasTextBg = ($heroTextBgColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $heroTextBgColor))
        || ($heroTextBgOpacity !== null && $heroTextBgOpacity !== '');
    $heroTextBgStyle = $heroHasTextBg ? 'background-color: '.$heroTextBgRgba($heroTextBgColor, $heroTextBgOpacity).';' : '';
    $heroHasImage = $heroBgUrl !== '';
    $heroTitleSizePx = max(12, min(50, (int) ($sectionData['title_font_size_px'] ?? 44)));
    $heroTitleSizePx = (int) (round($heroTitleSizePx / 2) * 2);
    $heroSubtitleSizePx = max(12, min(50, (int) ($sectionData['subtitle_font_size_px'] ?? 22)));
    $heroSubtitleSizePx = (int) (round($heroSubtitleSizePx / 2) * 2);
    $heroSubtitleWidthPct = max(30, min(100, (int) ($sectionData['subtitle_width_percent'] ?? 50)));
    $heroCaptionWidthPct = max(30, min(100, (int) ($sectionData['text_bg_width_percent'] ?? 70)));
    $heroCaptionWidthStyle = $heroHasTextBg ? '--hero-caption-width-pct: '.$heroCaptionWidthPct.';' : '';
    $heroTextPosition = $sectionData['text_position'] ?? 'center';
    $heroTextPosition = in_array($heroTextPosition, ['top', 'center', 'bottom'], true) ? $heroTextPosition : 'center';
    $heroCaptionPositionClass = match ($heroTextPosition) {
        'top' => 'items-start pt-6 pb-4 sm:pt-10 sm:pb-6',
        'bottom' => 'items-end pb-6 pt-10 sm:pb-10 sm:pt-14 md:pb-12 md:pt-16',
        default => 'items-center py-6 sm:py-8',
    };
@endphp
<!-- Hero -->
<section class="modern-home-hero relative overflow-hidden scroll-reveal-section {{ $heroBgUrl === '' ? 'py-16 md:py-24 bg-gradient-to-br from-blue-600 via-blue-700 to-purple-800 dark:from-gray-900 dark:via-blue-900 dark:to-purple-900' : 'modern-home-hero--has-image' }}" data-scroll-reveal>
    @if($heroBgUrl !== '')
    <div class="modern-home-hero__media relative z-0 w-full" aria-hidden="true">
        @if($heroHasSeparateDarkImage)
        {{-- Beide stacked; opacity-toggle houdt framing gelijk bij light/dark-wissel --}}
        <img src="{{ $heroBgUrlLight }}" alt="" class="modern-home-hero__image modern-home-hero__image--light" loading="eager" decoding="async" referrerpolicy="no-referrer">
        <img src="{{ $heroBgUrlDark }}" alt="" class="modern-home-hero__image modern-home-hero__image--dark" loading="eager" decoding="async" referrerpolicy="no-referrer">
        @else
        <img src="{{ $heroBgUrl }}" alt="" class="modern-home-hero__image" loading="eager" decoding="async" referrerpolicy="no-referrer">
        @endif
    </div>
    <div class="absolute inset-0 z-[1] pointer-events-none" style="{{ $heroOverlayStyle }}" aria-hidden="true"></div>
    @endif
    @if(!empty($sectionData['overlay']))
    <div class="absolute inset-0 z-[2] bg-black/10 dark:bg-black/20 pointer-events-none" aria-hidden="true"></div>
    @endif
    <div class="{{ $heroHasImage ? 'modern-home-hero__caption-overlay z-10 flex justify-center px-3 sm:px-5 pointer-events-none ' . $heroCaptionPositionClass : '' }}">
    <div class="website-section-inner {{ $heroHasImage ? 'w-full relative pointer-events-auto modern-home-hero__caption-inner' : 'relative z-10' }}">
        @php
            $heroRevealDur = '0.7s';
            $heroRevealEase = 'cubic-bezier(0.25, 0.46, 0.45, 0.94)';
            $heroRevealStyle = function ($delayMs) use ($heroRevealDur, $heroRevealEase) {
                return 'transition: opacity ' . $heroRevealDur . ' ' . $heroRevealEase . ', transform ' . $heroRevealDur . ' ' . $heroRevealEase . '; transition-delay: ' . (int) $delayMs . 'ms;';
            };
        @endphp
        <div class="w-full text-center">
            @if($heroHasTextBg)
            <div class="hero-caption-width-context w-full mx-auto box-border" style="{{ $heroCaptionWidthStyle }}">
            <div class="hero-caption-text-block carousel-caption-text-block rounded-lg px-3 py-2 sm:px-4 sm:py-3 md:px-6 md:py-4 shadow-md mx-auto" style="{{ $heroCaptionWidthStyle }}{{ $heroTextBgStyle }}">
            @endif
            @if($v('_title'))
            @php
                $heroTitle = $sectionData['title'] ?? 'Vind je droombaan met AI';
                $heroHighlight = $sectionData['title_highlight'] ?? 'droombaan';
                $heroHighlightColor = trim((string) ($sectionData['title_highlight_color'] ?? ''));
                $heroHighlightColor = preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $heroHighlightColor) ? $heroHighlightColor : '';
                $heroTitleParts = $heroHighlight !== '' ? explode($heroHighlight, $heroTitle, 2) : [$heroTitle];
                $heroTitleRightDelayMs = 500;
            @endphp
            <h1 class="{{ $heroHasImage ? 'hero-caption-title font-bold text-white mb-2 sm:mb-3 leading-snug' : 'text-4xl md:text-6xl font-bold text-white mb-6 leading-tight' }}"@if($heroHasImage) style="--hero-title-size-max: {{ $heroTitleSizePx }}px;"@endif>
                @if(preg_match('/\R/u', (string) $heroTitle) || str_contains((string) $heroHighlight, '|'))
                    {!! nexa_hero_title_html($heroTitle, $heroHighlight, $heroHighlightColor, $heroHighlightColor === '' ? 'text-blue-200 dark:text-blue-300' : '') !!}
                @elseif(count($heroTitleParts) === 2)
                    <span class="scroll-reveal-item hero-reveal-title-left hero-title-part inline-block" style="{{ $heroRevealStyle(0) }}">{{ trim($heroTitleParts[0]) }}</span><span class="hero-title-spacer inline-block" aria-hidden="true">&nbsp;</span><span class="scroll-reveal-item hero-reveal-title-right hero-title-part inline-block" style="{{ $heroRevealStyle($heroTitleRightDelayMs) }}"><span @class(['text-blue-200 dark:text-blue-300' => $heroHighlightColor === '']) @if($heroHighlightColor !== '') style="color: {{ $heroHighlightColor }};" @endif>{{ $heroHighlight }}</span>{{ trim($heroTitleParts[1]) !== '' ? ' ' . trim($heroTitleParts[1]) : '' }}</span>
                @else
                    @php
                        $heroTitleSplit = preg_split('/\s+/', trim($heroTitle), 2, PREG_SPLIT_NO_EMPTY);
                        $heroTitleLeft = $heroTitleSplit[0] ?? '';
                        $heroTitleRest = $heroTitleSplit[1] ?? '';
                    @endphp
                    @if($heroTitleRest !== '')
                        <span class="scroll-reveal-item hero-reveal-title-left hero-title-part inline-block" style="{{ $heroRevealStyle(0) }}">{{ $heroTitleLeft }}</span><span class="hero-title-spacer inline-block" aria-hidden="true">&nbsp;</span><span class="scroll-reveal-item hero-reveal-title-right hero-title-part inline-block" style="{{ $heroRevealStyle($heroTitleRightDelayMs) }}">{{ $heroTitleRest }}</span>
                    @else
                        <span class="scroll-reveal-item hero-reveal-title-left hero-title-part inline-block" style="{{ $heroRevealStyle(0) }}">{{ $heroTitle }}</span>
                    @endif
                @endif
            </h1>
            @endif
            @if($v('_subtitle'))
            @php
                $heroSubtitleColor = trim((string) ($sectionData['subtitle_color'] ?? ''));
                $heroSubtitleColorStyle = ($heroSubtitleColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $heroSubtitleColor)) ? 'color: ' . $heroSubtitleColor . ';' : '';
            @endphp
            <div class="scroll-reveal-item hero-reveal-zoom hero-caption-subtitle w-full mx-auto {{ $heroHasImage ? 'prose prose-invert prose-p:my-1 prose-ul:my-1 prose-ol:my-1 leading-snug' : 'text-xl mb-8 leading-relaxed prose prose-invert prose-p:my-2 prose-ul:my-2 prose-ol:my-2' }} {{ $heroSubtitleColorStyle === '' ? 'text-blue-100 dark:text-blue-200' : '' }}" style="{{ $heroRevealStyle(320) }}{{ $heroSubtitleColorStyle }}--hero-subtitle-width-pct: {{ $heroSubtitleWidthPct }};@if($heroHasImage) --hero-subtitle-size-max: {{ $heroSubtitleSizePx }}px;@endif">
                {!! $sectionData['subtitle'] ?? 'Ons geavanceerde AI-platform matcht jouw vaardigheden met de perfecte vacatures van topbedrijven. Start vandaag nog je carrière.' !!}
            </div>
            @endif
            @if($heroHasTextBg)
            </div>
            </div>
            @endif
            @if($v('_cta') && ($v('_cta_primary') || $v('_cta_secondary')))
            @php
                $heroPrimaryStyle = '';
                if (!empty($sectionData['cta_primary_bg']) || !empty($sectionData['cta_primary_border']) || !empty($sectionData['cta_primary_text_color'])) {
                    $heroPrimaryStyle = 'background-color:' . ($sectionData['cta_primary_bg'] ?? 'inherit') . ';border: 2px solid ' . ($sectionData['cta_primary_border'] ?? 'transparent') . ';color:' . ($sectionData['cta_primary_text_color'] ?? 'inherit') . ';';
                }
                $heroSecondaryStyle = '';
                if (!empty($sectionData['cta_secondary_bg']) || !empty($sectionData['cta_secondary_border']) || !empty($sectionData['cta_secondary_text_color'])) {
                    $heroSecondaryStyle = 'background-color:' . ($sectionData['cta_secondary_bg'] ?? 'transparent') . ';border: 2px solid ' . ($sectionData['cta_secondary_border'] ?? 'currentColor') . ';color:' . ($sectionData['cta_secondary_text_color'] ?? 'inherit') . ';';
                }
            @endphp
            @php
                $heroBtnPrimaryDelayMs = 400;
                $heroBtnSecondaryDelayMs = 560;
                $heroBtnPrimaryFullStyle = trim($heroRevealStyle($heroBtnPrimaryDelayMs) . ' ' . $heroPrimaryStyle);
                $heroBtnSecondaryFullStyle = trim($heroRevealStyle($heroBtnSecondaryDelayMs) . ' ' . $heroSecondaryStyle);
            @endphp
            <div class="flex flex-col sm:flex-row gap-4 justify-center mt-6 sm:mt-8">
                @if($v('_cta_primary'))
                <a href="{{ $url($sectionData['cta_primary_url'] ?? '/register') }}" class="scroll-reveal-item hero-reveal-btn hero-reveal-btn-primary inline-flex items-center justify-center px-8 py-4 rounded-lg font-semibold bg-white text-blue-600 hover:bg-blue-50 dark:bg-blue-600 dark:text-white dark:hover:bg-blue-700 transition-[transform,opacity,box-shadow,background-color,border-color,color] duration-200 shadow-lg hover:shadow-xl hover:-translate-y-0.5" @if($heroBtnPrimaryFullStyle !== '') style="{{ $heroBtnPrimaryFullStyle }}" @endif>
                    {{ $sectionData['cta_primary_text'] ?? 'Gratis account aanmaken' }}
                </a>
                @endif
                @if($v('_cta_secondary'))
                <a href="{{ $url($sectionData['cta_secondary_url'] ?? '/jobs') }}" class="scroll-reveal-item hero-reveal-btn hero-reveal-btn-secondary inline-flex items-center justify-center px-8 py-4 bg-transparent hover:bg-white text-white hover:text-blue-600 dark:hover:text-blue-700 font-semibold rounded-lg border-2 border-white hover:border-white shadow-lg hover:shadow-xl transition-[transform,opacity,box-shadow,background-color,border-color,color] duration-200 hover:-translate-y-0.5" @if($heroBtnSecondaryFullStyle !== '') style="{{ $heroBtnSecondaryFullStyle }}" @endif>
                    {{ $sectionData['cta_secondary_text'] ?? 'Vacatures bekijken' }}
                </a>
                @endif
            </div>
            @endif
        </div>
    </div>
    @if($heroBgUrl !== '')
    </div>
    @endif
</section>
    @endif

    @if($base === 'stats' && $v(''))
        @include('frontend.website.blocks.stats', ['sectionData' => $sectionData, 'visibility' => $visibility, 'sectionKey' => $sectionKey])
    @endif

    @if($base === 'why_nexa' && $v(''))
@php $whyBg = \App\Models\WebsitePage::whyNexaBackgroundPresentation($sectionData); @endphp
<!-- Waarom Nexa -->
<section class="modern-home-waarom why-nexa-reveal-section pt-8 md:pt-10 pb-12 md:pb-16 scroll-reveal-section {{ $whyBg['surface_class'] }} {{ $whyBg['wrapper_class'] }}" data-scroll-reveal @if($whyBg['color_style'] !== '') style="{{ $whyBg['color_style'] }}" @endif>
    @include('frontend.website.partials.why-nexa-background-layers')
    <div class="website-section-inner relative z-10">
        <div class="max-w-5xl mx-auto text-center">
            @if($v('_title'))
            <h2 class="why-nexa-reveal-title text-3xl md:text-4xl font-bold mb-6 {{ $whyBg['title_color_style'] === '' ? 'text-gray-900 dark:text-white' : '' }}" @if($whyBg['title_color_style'] !== '') style="{{ $whyBg['title_color_style'] }}" @endif>
                {{ $sectionData['title'] ?? 'Waarom kiezen voor Nexa?' }}
            </h2>
            @endif
            @if($v('_subtitle'))
            @php
                $whySubtitleColor = trim((string) ($sectionData['subtitle_color'] ?? ''));
                $whySubtitleColorStyle = ($whySubtitleColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $whySubtitleColor)) ? 'color: ' . $whySubtitleColor . ';' : '';
            @endphp
            <div class="why-nexa-reveal-subtitle text-xl leading-relaxed prose prose-gray dark:prose-invert prose-p:my-2 prose-ul:my-2 prose-ol:my-2 max-w-none mx-auto {{ $whySubtitleColorStyle === '' ? 'text-gray-600 dark:text-gray-300' : '' }}" @if($whySubtitleColorStyle !== '') style="{{ $whySubtitleColorStyle }}" @endif>
                {!! $sectionData['subtitle'] ?? 'Onze geavanceerde AI-technologie maakt het vinden van de perfecte baan eenvoudiger dan ooit.' !!}
            </div>
            @endif
        </div>
    </div>
</section>
@push('styles')
<style>
    .why-nexa-reveal-title {
        clip-path: inset(0 100% 0 0);
        opacity: 0;
        transition: clip-path 0.9s cubic-bezier(0.65, 0, 0.35, 1), opacity 0.25s ease;
    }
    .why-nexa-reveal-section.is-in-view .why-nexa-reveal-title {
        clip-path: inset(0 0 0 0);
        opacity: 1;
    }
    .why-nexa-reveal-subtitle {
        opacity: 0;
        transform: translateY(18px);
        transition: opacity 0.7s ease 0.35s, transform 0.7s cubic-bezier(0.16, 1, 0.3, 1) 0.35s;
    }
    .why-nexa-reveal-section.is-in-view .why-nexa-reveal-subtitle {
        opacity: 1;
        transform: translateY(0);
    }
    @media (prefers-reduced-motion: reduce) {
        .why-nexa-reveal-title,
        .why-nexa-reveal-subtitle {
            clip-path: none;
            opacity: 1;
            transform: none;
            transition: none;
        }
    }
</style>
@endpush
    @endif

    @if($base === 'features' && $v(''))
@php
    $featuresRevealDuration = '0.95s';
    $featuresEasing = 'cubic-bezier(0.22, 0.61, 0.36, 1)';
    $featuresRevealStyle = 'transition: opacity ' . $featuresRevealDuration . ' ' . $featuresEasing . ', transform ' . $featuresRevealDuration . ' ' . $featuresEasing . ';';
@endphp
<!-- Wat Wij Bieden -->
<section class="modern-home-features pt-8 md:pt-10 pb-12 md:pb-16 bg-white dark:bg-gray-900 scroll-reveal-section" data-scroll-reveal>
    <div class="website-section-inner">
        <div class="max-w-5xl mx-auto">
            @if($visibility[$sectionKey . '_section_title'] ?? $visibility['features_section_title'] ?? true)
            <div class="scroll-reveal-item text-center mb-8" data-scroll-reveal-item style="{{ $featuresRevealStyle }}">
                <h2 class="text-3xl md:text-4xl font-bold text-gray-900 dark:text-white">
                    {{ $sectionData['section_title'] ?? 'Wat Wij Bieden' }}
                </h2>
            </div>
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-stretch">
                @foreach(($sectionData['items'] ?? []) as $fi => $item)
                @if($visibility[$sectionKey . '_item_' . $fi] ?? $visibility['features_item_'.$fi] ?? true)
                <div class="scroll-reveal-item h-full flex" data-scroll-reveal-item style="{{ $featuresRevealStyle }}">
                    @include('frontend.website.components.features-card', ['item' => $item, 'index' => $fi, 'class' => 'h-full w-full'])
                </div>
                @endif
                @endforeach
            </div>
        </div>
    </div>
</section>
@push('styles')
<style>
    /* Elke kaart vliegt in wanneer die in beeld scrollt, niet als de hele sectie zichtbaar wordt */
    .modern-home-features.scroll-reveal-section .scroll-reveal-item {
        opacity: 0;
        transform: translateY(48px) scale(0.98);
        transform-origin: center center;
        will-change: opacity, transform;
    }
    .modern-home-features.scroll-reveal-section .scroll-reveal-item.is-in-view {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
    .modern-home-features .grid {
        grid-auto-rows: 1fr;
        align-items: stretch;
    }
    .modern-home-features .grid > .scroll-reveal-item {
        min-height: 0;
    }
    .modern-home-features .grid > .scroll-reveal-item .features-card {
        display: flex;
        flex-direction: column;
        height: 100%;
        width: 100%;
    }
    .modern-home-features .grid > .scroll-reveal-item .features-card > div {
        flex: 1 1 auto;
        height: 100%;
    }
    @media (min-width: 768px) {
        .modern-home-features.scroll-reveal-section .grid > .scroll-reveal-item:nth-child(even) {
            transition-delay: 0.16s;
        }
        .modern-home-features.scroll-reveal-section .grid > .scroll-reveal-item:last-child:nth-child(odd) {
            grid-column: 1 / -1;
            justify-self: center;
            width: calc((100% - 2rem) / 2);
        }
    }
    @media (prefers-reduced-motion: reduce) {
        .modern-home-features.scroll-reveal-section .scroll-reveal-item {
            opacity: 1;
            transform: none;
            transition: none;
        }
    }
</style>
@endpush
    @endif

    @if($base === 'cards_ronde_hoeken' && $v(''))
        @include('frontend.website.partials.cards-ronde-hoeken', ['items' => $sectionData['items'] ?? [], 'visibility' => $visibility, 'sectionKey' => $sectionKey, 'cards_per_row' => $sectionData['cards_per_row'] ?? 4])
    @endif
    @if($base === 'featured_services' && $v(''))
        @include('frontend.website.blocks.featured_services', ['block' => ['data' => $sectionData]])
    @endif

    @if($base === 'carousel' && $v(''))
        @include('frontend.website.partials.carousel', ['items' => $sectionData['items'] ?? [], 'carouselId' => 'modern-home-' . preg_replace('/[^a-z0-9_-]/i', '', $sectionKey), 'intervalSeconds' => (int) ($sectionData['interval_seconds'] ?? 5), 'maxHeightPercent' => (int) ($sectionData['max_height_percent'] ?? 0)])
    @endif

    @if($base === 'email_template' && $v(''))
        @php
            $emailTemplateForSection = $emailTemplateBySectionKey[$sectionKey] ?? null;
            $sectionFormFields = $emailTemplateForSection ? $emailTemplateForSection->getOrderedFormFields() : collect();
            if ($sectionFormFields->isEmpty()) {
                $sectionFormFields = $infoRequestFormFields ?? collect();
            }
        @endphp
        @if($emailTemplateForSection)
            @include('frontend.website.components.email-template-section', ['sectionData' => $sectionData, 'sectionKey' => $sectionKey, 'emailTemplate' => $emailTemplateForSection, 'formFields' => $sectionFormFields])
        @endif
    @endif

    @if($base === 'text_block' && $v(''))
        @include('frontend.website.components.text-block-section', ['sectionData' => $sectionData, 'sectionKey' => $sectionKey, 'homeSections' => $homeSections, 'emailTemplateBySectionKey' => $emailTemplateBySectionKey])
    @endif

    @if($base === 'cta' && $v(''))
@php
    $ctaBgUrl = !empty($sectionData['background_image_url']) ? app(\App\Services\WebsiteBuilderService::class)->storageUrlToDisplayUrl($sectionData['background_image_url']) : '';
    $ctaBgStyle = $ctaBgUrl !== '' ? 'background-image: url(' . e($ctaBgUrl) . ');' : '';
@endphp
<!-- CTA -->
<section class="modern-home-cta pt-8 md:pt-10 pb-12 md:pb-16 relative overflow-hidden scroll-reveal-section {{ $ctaBgUrl === '' ? 'bg-gray-100 dark:bg-gray-900' : '' }}" data-scroll-reveal>
    @if($ctaBgUrl !== '')
    <div class="absolute inset-0 z-0 bg-cover bg-center bg-no-repeat" style="{{ $ctaBgStyle }}" aria-hidden="true"></div>
    <div class="absolute inset-0 z-[1] bg-gray-900/70 dark:bg-gray-900/80" aria-hidden="true"></div>
    @endif
    @php
        $ctaRevealDurTitle = '0.78s';
        $ctaRevealDurFast = '0.39s';
        $ctaRevealDurFastMs = 390;
        $ctaRevealDurBtn = '0.72s';
        $ctaRevealEase = 'cubic-bezier(0.2, 0.85, 0.25, 1)';
        $ctaSubtitleDelayMs = 360;
        $ctaBtnPrimaryDelayMs = $ctaSubtitleDelayMs + $ctaRevealDurFastMs + 50;
        $ctaBtnSecondaryDelayMs = $ctaBtnPrimaryDelayMs + 100;
        $ctaRevealStyleRiseTitle = function ($delayMs) use ($ctaRevealDurTitle, $ctaRevealEase) {
            return 'transition: opacity ' . $ctaRevealDurTitle . ' ' . $ctaRevealEase . ', transform ' . $ctaRevealDurTitle . ' ' . $ctaRevealEase . '; transition-delay: ' . (int) $delayMs . 'ms;';
        };
        $ctaRevealStyleRiseFast = function ($delayMs) use ($ctaRevealDurFast, $ctaRevealEase) {
            return 'transition: opacity ' . $ctaRevealDurFast . ' ' . $ctaRevealEase . ', transform ' . $ctaRevealDurFast . ' ' . $ctaRevealEase . '; transition-delay: ' . (int) $delayMs . 'ms;';
        };
        $ctaRevealStyleBtn = function ($delayMs) use ($ctaRevealDurBtn, $ctaRevealEase) {
            return 'transition: opacity ' . $ctaRevealDurBtn . ' ' . $ctaRevealEase . ', transform ' . $ctaRevealDurBtn . ' ' . $ctaRevealEase . '; transition-delay: ' . (int) $delayMs . 'ms;';
        };
    @endphp
    <div class="website-section-inner relative z-10 text-center {{ $ctaBgUrl !== '' ? 'text-white' : '' }}">
        @if($v('_title'))
        <h2 class="scroll-reveal-item cta-reveal-rise text-3xl md:text-4xl font-bold {{ $ctaBgUrl !== '' ? 'text-white' : 'text-gray-900 dark:text-white' }} mb-4" style="{{ $ctaRevealStyleRiseTitle(0) }}">{{ $sectionData['title'] ?? 'Klaar om je carrière te starten?' }}</h2>
        @endif
        @if($v('_subtitle'))
        @php
            $ctaSubtitleColor = trim((string) ($sectionData['subtitle_color'] ?? ''));
            $ctaSubtitleColorStyle = ($ctaSubtitleColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $ctaSubtitleColor)) ? 'color: ' . $ctaSubtitleColor . ';' : '';
            $ctaSubtitleThemeClasses = $ctaSubtitleColorStyle === '' ? ($ctaBgUrl !== '' ? 'text-blue-100' : 'text-gray-600 dark:text-gray-300') : '';
        @endphp
        <div class="scroll-reveal-item cta-reveal-rise text-lg {{ $ctaSubtitleThemeClasses }} mb-8 prose {{ $ctaBgUrl !== '' ? 'prose-invert prose-p:my-2 prose-ul:my-2 prose-ol:my-2' : 'prose-gray dark:prose-invert prose-p:my-2 prose-ul:my-2 prose-ol:my-2' }} max-w-none" style="{{ $ctaRevealStyleRiseFast($ctaSubtitleDelayMs) }}{{ $ctaSubtitleColorStyle }}">{!! $sectionData['subtitle'] ?? 'Sluit je aan bij duizenden professionals die hun droombaan hebben gevonden.' !!}</div>
        @endif
        @if($v('_buttons') && ($v('_cta_primary') || $v('_cta_secondary')))
        @php
            $ctaPrimaryStyle = !empty($sectionData['cta_primary_bg']) ? 'background-color:' . $sectionData['cta_primary_bg'] . ';' : 'background-color: var(--theme-primary);';
            $ctaPrimaryStyle .= !empty($sectionData['cta_primary_text_color']) ? 'color:' . $sectionData['cta_primary_text_color'] . ';' : 'color: #fff;';
            if (!empty($sectionData['cta_primary_border'])) { $ctaPrimaryStyle .= 'border: 2px solid ' . $sectionData['cta_primary_border'] . ';'; }
            $ctaSecondaryStyle = '';
            if (!empty($sectionData['cta_secondary_bg'])) { $ctaSecondaryStyle .= 'background-color:' . $sectionData['cta_secondary_bg'] . ';'; }
            if (!empty($sectionData['cta_secondary_border'])) { $ctaSecondaryStyle .= 'border: 2px solid ' . $sectionData['cta_secondary_border'] . ';'; }
            if (!empty($sectionData['cta_secondary_text_color'])) { $ctaSecondaryStyle .= 'color:' . $sectionData['cta_secondary_text_color'] . ';'; }
            $ctaBtnPrimaryFullStyle = trim($ctaRevealStyleBtn($ctaBtnPrimaryDelayMs) . ' ' . $ctaPrimaryStyle);
            $ctaBtnSecondaryFullStyle = trim($ctaRevealStyleBtn($ctaBtnSecondaryDelayMs) . ' ' . $ctaSecondaryStyle);
        @endphp
        <div class="flex flex-col sm:flex-row gap-4 justify-center">
            @if($v('_cta_primary'))
            <a href="{{ $url($sectionData['cta_primary_url'] ?? '/register') }}" class="scroll-reveal-item cta-reveal-btn cta-reveal-btn-left inline-flex items-center justify-center px-8 py-4 rounded-lg font-semibold text-white transition-[transform,opacity,box-shadow,background-color,border-color,color] duration-200 hover:opacity-90 hover:shadow-lg hover:-translate-y-0.5" @if($ctaBtnPrimaryFullStyle !== '') style="{{ $ctaBtnPrimaryFullStyle }}" @endif>{{ $sectionData['cta_primary_text'] ?? 'Gratis account aanmaken' }}</a>
            @endif
            @if($v('_cta_secondary'))
            <a href="{{ $url($sectionData['cta_secondary_url'] ?? '/jobs') }}" class="scroll-reveal-item cta-reveal-btn cta-reveal-btn-right inline-flex items-center justify-center px-8 py-4 rounded-lg font-semibold border-2 bg-white border-gray-800 text-gray-900 hover:bg-gray-800 hover:text-white hover:border-gray-800 dark:bg-gray-700 dark:border-gray-300 dark:text-white dark:hover:bg-gray-700 dark:hover:text-white dark:hover:border-gray-300 dark:hover:shadow-none dark:hover:translate-y-0 hover:shadow-lg hover:-translate-y-0.5 transition-[transform,opacity,box-shadow,background-color,border-color,color] duration-200 focus-visible:outline focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-gray-900 dark:focus-visible:ring-gray-100" @if($ctaBtnSecondaryFullStyle !== '') style="{{ $ctaBtnSecondaryFullStyle }}" @endif>{{ $sectionData['cta_secondary_text'] ?? 'Vacatures bekijken' }}</a>
            @endif
        </div>
        @endif
    </div>
</section>
    @endif
    @endif
@endforeach
@push('styles')
<style>
    /* Hero titel: helft van links, helft van rechts (+500ms via inline delay) */
    .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-title-left {
        opacity: 0;
        transform: translateX(-56px);
        will-change: opacity, transform;
    }
    .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-title-right {
        opacity: 0;
        transform: translateX(56px);
        will-change: opacity, transform;
    }
    .modern-home-hero.scroll-reveal-section.is-in-view .scroll-reveal-item.hero-reveal-title-left,
    .modern-home-hero.scroll-reveal-section.is-in-view .scroll-reveal-item.hero-reveal-title-right {
        opacity: 1;
        transform: translateX(0);
    }
    /* Hero subtitel: zoom omhoog (ongewijzigd patroon) */
    .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-zoom {
        opacity: 0;
        transform: translateY(40px) scale(0.94);
        transform-origin: center center;
        will-change: opacity, transform;
    }
    .modern-home-hero.scroll-reveal-section.is-in-view .scroll-reveal-item.hero-reveal-zoom {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
    /* Hero knoppen: eerst linksonder, dan rechtsonder, fade omhoog */
    .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-btn-primary {
        opacity: 0;
        transform: translateY(52px) translateX(-36px);
        will-change: opacity, transform;
    }
    .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-btn-secondary {
        opacity: 0;
        transform: translateY(52px) translateX(36px);
        will-change: opacity, transform;
    }
    .modern-home-hero.scroll-reveal-section.is-in-view .scroll-reveal-item.hero-reveal-btn-primary,
    .modern-home-hero.scroll-reveal-section.is-in-view .scroll-reveal-item.hero-reveal-btn-secondary {
        opacity: 1;
        transform: translate(0, 0);
    }
    /* CTA titel + subtitel: van onder omhoog faden (subtitel ~360ms na titel; knoppen kort na subtitel-einde; subtitel 0.39s, knoppen langzamer 0.72s) */
    .modern-home-cta.scroll-reveal-section .scroll-reveal-item.cta-reveal-rise {
        opacity: 0;
        transform: translateY(120px);
        transform-origin: center top;
        will-change: opacity, transform;
    }
    .modern-home-cta.scroll-reveal-section.is-in-view .scroll-reveal-item.cta-reveal-rise {
        opacity: 1;
        transform: translateY(0);
    }
    /* CTA knoppen: ver van links / rechts invliegen (transition-duration in Blade: $ctaRevealDurBtn) */
    .modern-home-cta.scroll-reveal-section .scroll-reveal-item.cta-reveal-btn-left {
        opacity: 0;
        transform: translateX(-120px);
        will-change: opacity, transform;
    }
    .modern-home-cta.scroll-reveal-section .scroll-reveal-item.cta-reveal-btn-right {
        opacity: 0;
        transform: translateX(120px);
        will-change: opacity, transform;
    }
    .modern-home-cta.scroll-reveal-section.is-in-view .scroll-reveal-item.cta-reveal-btn-left,
    .modern-home-cta.scroll-reveal-section.is-in-view .scroll-reveal-item.cta-reveal-btn-right {
        opacity: 1;
        transform: translateX(0);
    }
    @media (prefers-reduced-motion: reduce) {
        .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-title-left,
        .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-title-right,
        .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-zoom,
        .modern-home-hero.scroll-reveal-section .scroll-reveal-item.hero-reveal-btn,
        .modern-home-cta.scroll-reveal-section .scroll-reveal-item.cta-reveal-rise,
        .modern-home-cta.scroll-reveal-section .scroll-reveal-item.cta-reveal-btn {
            opacity: 1 !important;
            transform: none !important;
            transition: none !important;
        }
    }
</style>
@endpush
