@php
    $sections = $homeSections ?? \App\Models\WebsitePage::defaultHomeSections();
    $hero = $sections['hero'] ?? [];
    $stats = $sections['stats'] ?? [];
    $whyNexa = $sections['why_nexa'] ?? [];
    $features = $sections['features'] ?? [];
    $cta = $sections['cta'] ?? [];
    $footer = $sections['footer'] ?? [];
    $copyright = $sections['copyright'] ?? '';
    $visibility = $sections['visibility'] ?? [];
    $featureItems = array_values($features['items'] ?? []);
    if (count($featureItems) < 2) {
        $defItems = (\App\Models\WebsitePage::defaultHomeSections())['features']['items'] ?? [['title'=>'','description'=>'','icon'=>'bulb'],['title'=>'','description'=>'','icon'=>'lightning']];
        $featureItems = array_merge($featureItems, array_slice($defItems, count($featureItems), 2 - count($featureItems)));
    }
    $imagePreviewUrl = function($url) {
        return app(\App\Services\WebsiteBuilderService::class)->storageUrlToDisplayUrl($url ?? '');
    };
    // Normaliseer hex naar #rrggbb voor type="color" (picker accepteert alleen 6-digit)
    $hexForPicker = function($v) {
        if ($v === null || $v === '') return '';
        $v = trim((string) $v);
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $v, $m)) return '#' . $m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
        if (preg_match('/^#?([0-9a-fA-F]{6})$/', $v, $m)) return '#' . $m[1];
        return '';
    };
    $themeSlugForOrder = $themeSlug ?? 'modern';
    $isNonHome = $isNonHomePage ?? false;
    $defaultSectionOrder = $isNonHome
        ? ((\App\Models\WebsitePage::defaultPageSectionsForNonHome($themeSlugForOrder))['section_order'] ?? ['hero'])
        : ((\App\Models\WebsitePage::defaultHomeSectionsForTheme($themeSlugForOrder))['section_order'] ?? ['hero', 'stats', 'why_nexa', 'features', 'cta']);
    $sectionOrder = $sections['section_order'] ?? $defaultSectionOrder;
    if (is_string($sectionOrder) && $sectionOrder !== '') {
        $sectionOrder = array_values(array_filter(array_map('trim', explode(',', $sectionOrder))));
    }
    if (!is_array($sectionOrder) || empty($sectionOrder)) {
        $sectionOrder = $defaultSectionOrder;
    } else {
        $sectionOrder = array_values($sectionOrder);
    }
    $singleSectionForFetch = (isset($sectionCardOnly) && $sectionCardOnly) && count($sectionOrder) === 1;
    // Niet ontbrekende default-secties terugzetten: opgeslagen section_order is bron van waarheid, zodat verwijderde secties/componenten weg blijven.
    // Normaliseer component-keys naar "component:id" (lowercase, geen dubbele prefix); verwijder duplicaten
    $sectionOrder = array_map(function ($k) {
        if (is_string($k) && str_starts_with(strtolower($k), 'component:')) {
            $rest = preg_replace('/^component:+/i', '', $k);
            return $rest !== '' ? 'component:' . $rest : $k;
        }
        return $k;
    }, $sectionOrder);
    $sectionOrder = array_values(array_unique($sectionOrder, SORT_REGULAR));
    $removedComponentKeys = array_fill_keys(\App\Services\FrontendComponentService::removedComponentSectionKeys(), true);
    $sectionOrder = array_values(array_filter($sectionOrder, static fn ($k) => ! isset($removedComponentKeys[$k])));
    $sectionOrder = array_values($sectionOrder);
    // Niet sectionOrder vervangen door thema-default: opgeslagen volgorde is bron van waarheid (verwijderde secties blijven weg).
    $componentService = app(\App\Services\FrontendComponentService::class);
    $baseTypes = ['hero', 'stats', 'why_nexa', 'features', 'cta', 'carousel', 'cards_ronde_hoeken', 'featured_services', 'email_template', 'text_block'];
    $baseType = function($key) use ($baseTypes) {
        if (in_array($key, $baseTypes, true)) return $key;
        $base = preg_replace('/_\d+$/', '', $key);
        return in_array($base, $baseTypes, true) ? $base : null;
    };
    // Zelfde titelnamen als in het "Sectie toevoegen" menu (getAvailableHomeSectionTypesForTheme)
    $sectionTypeLabels = [];
    foreach (\App\Models\WebsitePage::getAvailableHomeSectionTypesForTheme($themeSlugForOrder) as $st) {
        $sectionTypeLabels[$st['type']] = __($st['label']);
    }
    $sectionLabel = function($base) use ($sectionTypeLabels) {
        return $sectionTypeLabels[$base] ?? match($base) {
            'hero' => __('Hero (banner)'),
            'stats' => __('Stats (4 cijfers)'),
            'why_nexa' => __('Waarom Nexa'),
            'features' => __('Kenmerken'),
            'cta' => 'CTA',
            'carousel' => 'Carousel',
            'cards_ronde_hoeken' => __('Cards ronde hoeken'),
            'featured_services' => __('Dienstenblok (icoon-uitvouw)'),
            'email_template' => __('E-mailtemplate (informatieaanvraag)'),
            'text_block' => __('Tekstblok (rich text + component)'),
            default => $base,
        };
    };
    $emailTemplatesForSelect = $emailTemplates ?? collect();
    $emailTemplateSelectedIds = $emailTemplateSelectedIds ?? [];
    // Alleen secties tonen die voor dit thema beschikbaar zijn (add-menu = bron van waarheid)
    $allowedBaseTypesForTheme = array_column(\App\Models\WebsitePage::getAvailableHomeSectionTypesForTheme($themeSlugForOrder), 'type');
    $sectionOrder = array_values(array_filter($sectionOrder, function($key) use ($allowedBaseTypesForTheme) {
        if (is_string($key) && str_starts_with($key, 'component:')) return true;
        $baseTypes = ['hero', 'stats', 'why_nexa', 'features', 'cta', 'carousel', 'cards_ronde_hoeken', 'featured_services', 'email_template', 'text_block'];
        $base = in_array($key, $baseTypes, true) ? $key : preg_replace('/_\d+$/', '', (string)$key);
        if (!in_array($base, $baseTypes, true)) return false;
        return in_array($base, $allowedBaseTypesForTheme, true);
    }));
    $adminCollapsed = $sections['admin_collapsed'] ?? [];
    if (!is_array($adminCollapsed)) {
        $adminCollapsed = [];
    }
    if (empty($adminCollapsed) && !empty($collapseSectionsByDefault ?? false)) {
        $adminCollapsed = \App\Models\WebsitePage::defaultAdminCollapsedKeys($sectionOrder);
    }
    $isFooterCollapsed = in_array('footer', $adminCollapsed, true);
    $isCopyrightCollapsed = in_array('copyright', $adminCollapsed, true);
    // Voor "Component naast de tekst" altijd alle beschikbare types + huidige section_order tonen, zodat de dropdown direct gevuld is ook bij nieuw toegevoegde tekstblokken (sectionCardOnly).
    $availableTypesForTheme = array_column(\App\Models\WebsitePage::getAvailableHomeSectionTypesForTheme($themeSlugForOrder), 'type');
    $sideComponentOptionKeys = array_values(array_unique(array_merge($availableTypesForTheme, $sectionOrder)));
    $sideComponentOptionKeys = array_values(array_filter($sideComponentOptionKeys, function ($k) use ($baseType) {
        if ($k === 'text_block' || in_array($k, ['footer', 'copyright'], true)) {
            return false;
        }
        if ($baseType($k) === 'email_template') {
            return true;
        }
        if (\App\Services\FrontendComponentService::isComponentKey($k)) {
            $componentId = \App\Services\FrontendComponentService::componentIdFromKey(
                \App\Services\FrontendComponentService::normalizeComponentSectionKey($k)
            );

            return strtolower((string) $componentId) === 'website.email_template_section';
        }

        return false;
    }));
    if (! in_array('email_template', $sideComponentOptionKeys, true)) {
        $sideComponentOptionKeys[] = 'email_template';
    }
    $websitePageCompanyIdForTaxiVehicles = isset($websitePageCompanyId) && $websitePageCompanyId !== null && $websitePageCompanyId !== '' ? (int) $websitePageCompanyId : null;
@endphp
{{-- Heroicons: eye (tonen) en eye-slash (verborgen op website) --}}
<input type="hidden" name="home_sections[section_order]" id="home-sections-order-input" value="{{ implode(',', $sectionOrder) }}">
<input type="hidden" name="home_sections[removed_section_keys]" id="home-sections-removed-keys-input" value="">
<input type="hidden" name="home_sections[admin_collapsed]" id="admin-collapsed-input" value="{{ implode(',', $adminCollapsed) }}">
<div id="home-sections-meta" class="hidden" data-section-card-url="{{ route('admin.website-pages.section-card-html') }}" data-component-section-url="{{ route('admin.website-pages.component-section-html') }}" data-theme-slug="{{ $themeSlugForOrder }}" data-section-labels="{{ json_encode($sectionTypeLabels) }}" data-website-page-company-id="{{ $websitePageCompanyIdForTaxiVehicles !== null ? (string) $websitePageCompanyIdForTaxiVehicles : '' }}" data-website-media-delete-url="{{ url('/admin/website-media') }}" data-website-media-serve-base="{{ url('/website-media') }}"></div>
{{-- Carousel slide: thumbnail groot bekijken --}}
<div id="carousel-slide-preview-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm" aria-hidden="true" role="dialog" aria-modal="true" aria-label="{{ __('Carousel-afbeelding groot') }}">
    <div class="relative max-h-[90vh] max-w-[90vw] p-4" id="carousel-slide-preview-modal-inner">
        <button type="button" id="carousel-slide-preview-modal-close" class="absolute -top-2 -right-2 z-10 flex h-10 w-10 items-center justify-center rounded-full bg-background border border-input text-foreground shadow-md hover:bg-muted" aria-label="{{ __('Sluiten') }}">
            <i class="ki-filled ki-cross text-xl"></i>
        </button>
        <img id="carousel-slide-preview-modal-img" src="" alt="Carousel-afbeelding" class="max-h-[85vh] w-auto max-w-full object-contain rounded-lg shadow-xl">
    </div>
</div>
<div id="home-sections-sortable" class="space-y-6" data-admin-collapsed="{{ json_encode($adminCollapsed) }}">
    @foreach($sectionOrder as $sectionKey)
    @php
        $base = $baseType($sectionKey);
        $sectionData = $sections[$sectionKey] ?? [];
        $vis = function($suffix) use ($visibility, $sectionKey, $base) {
            return $visibility[$sectionKey . $suffix] ?? $visibility[$base . $suffix] ?? true;
        };
        $isCardCollapsed = in_array($sectionKey, $adminCollapsed, true);
    @endphp
    @if($base === 'hero')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--hero flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('hero') }}{{ $sectionKey !== 'hero' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($vis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-3">
            <div class="row-visibility-row flex flex-col gap-3">
                <div class="w-full">
                    <div class="flex items-center gap-2 mb-1">
                        <label class="text-sm font-medium text-secondary-foreground">{{ __('Titel') }}</label>
                        <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_title]" id="visibility-{{ $sectionKey }}_title" value="{{ $vis('_title') ? '1' : '0' }}">
                        <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_title" title="{{ __('Zichtbaar op website') }}" aria-label="{{ __('Titel tonen/verbergen') }}">@if($vis('_title'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                    </div>
                    <textarea name="home_sections[{{ $sectionKey }}][title]" class="kt-input w-full max-w-4xl" rows="3" placeholder="Vind je droombaan met AI">{{ old('home_sections.'.$sectionKey.'.title', $sectionData['title'] ?? 'Vind je droombaan met AI') }}</textarea>
                </div>
                <div class="w-full relative">
                    @php
                        $titleHighlightColorDefault = '#93c5fd';
                        $titleHighlightColor = old('home_sections.'.$sectionKey.'.title_highlight_color', $sectionData['title_highlight_color'] ?? '');
                        $titleHighlightColor = is_string($titleHighlightColor) ? trim($titleHighlightColor) : '';
                        if ($titleHighlightColor !== '' && ! preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $titleHighlightColor)) {
                            $titleHighlightColor = '';
                        }
                        $titleHighlightColorPicker = $titleHighlightColor !== '' ? $titleHighlightColor : $titleHighlightColorDefault;
                    @endphp
                    <label class="block text-sm font-medium text-secondary-foreground mb-1" for="hero-{{ $sectionKey }}-title_highlight">{{ __('Woord benadrukt') }}</label>
                    <input type="text"
                           name="home_sections[{{ $sectionKey }}][title_highlight]"
                           id="hero-{{ $sectionKey }}-title_highlight"
                           class="kt-input w-full max-w-md"
                           value="{{ old('home_sections.'.$sectionKey.'.title_highlight', $sectionData['title_highlight'] ?? 'droombaan') }}"
                           placeholder="zelf boeken | boek">
                    <p class="text-xs text-muted-foreground mt-1 mb-3">{{ __('Meerdere woorden: scheid met | — bijvoorbeeld zelf boeken | boek') }}</p>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1" for="hero-{{ $sectionKey }}-title_highlight_color">{{ __('Kleur benadrukking') }}</label>
                    <div class="flex items-center gap-2 max-w-md">
                        <input type="color"
                               id="hero-{{ $sectionKey }}-title_highlight_color_color"
                               class="hero-title-highlight-color-picker h-10 w-14 rounded border border-input cursor-pointer shrink-0"
                               value="{{ $titleHighlightColorPicker }}"
                               title="{{ __('Kleur kiezen') }}"
                               data-target-input="hero-{{ $sectionKey }}-title_highlight_color">
                        <div class="home-section-hex-input-wrap shrink-0">
                        <input type="text"
                               name="home_sections[{{ $sectionKey }}][title_highlight_color]"
                               id="hero-{{ $sectionKey }}-title_highlight_color"
                               class="kt-input w-full font-mono text-sm home-section-hex-input hero-title-highlight-hex-input"
                               value="{{ $titleHighlightColor }}"
                               placeholder="{{ $titleHighlightColorDefault }}"
                               maxlength="7"
                               data-skip-validation-wrapper="1">
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Het woord uit de titel dat in deze kleur wordt getoond. Leeg = standaard themakleur.') }}</p>
                </div>
            </div>
            @if(($themeSlugForOrder ?? '') === 'atom-v2')
            <div class="row-visibility-row flex flex-wrap items-center gap-2">
                <label class="block text-sm font-medium text-secondary-foreground">{{ __('Donker overlay over hero') }}</label>
                <input type="hidden" name="home_sections[{{ $sectionKey }}][overlay]" value="0">
                <input type="checkbox" name="home_sections[{{ $sectionKey }}][overlay]" class="kt-switch kt-switch-sm" value="1" {{ (old('home_sections.'.$sectionKey.'.overlay', $sectionData['overlay'] ?? true)) ? 'checked' : '' }}>
                <span class="text-xs text-muted-foreground">{{ __('De laag over de gradient (bg-black/10) die tekst beter leesbaar maakt.') }}</span>
            </div>
            @endif
            {{-- Hero-afbeeldingen: per thema andere velden --}}
            @if(in_array($themeSlugForOrder ?? '', ['nextly-template', 'next-landing-vpn', 'landwind', 'play-tailwind', 'vue-material-kit'], true))
            @php
                $defaultHeroImg = match ($themeSlugForOrder ?? '') {
                    'next-landing-vpn' => asset('frontend-themes/next-landing-vpn/public/assets/Illustration1.png'),
                    'landwind' => asset('frontend-themes/landwind/images/hero.png'),
                    'play-tailwind' => asset('frontend-themes/play-tailwind/assets/images/hero/hero-image.jpg'),
                    'vue-material-kit' => asset('frontend-themes/vue-material-kit/src/assets/img/vue-mk-header.jpg'),
                    default => asset('frontend-themes/nextly-template/public/img/hero.png'),
                };
                $heroPreviewSrc = !empty($sectionData['author_image_url']) ? $sectionData['author_image_url'] : $defaultHeroImg;
            @endphp
            <div class="row-visibility-row">
                <label class="block text-sm font-medium text-secondary-foreground mb-1">Hero-afbeelding</label>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Afbeelding naast of achter de titel.') }}</p>
                <div class="flex flex-wrap items-stretch gap-3">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Hero afbeelding') }}" id="hero-{{ $sectionKey }}-author-preview" class="w-full max-w-[200px] max-h-40 object-contain border border-border rounded-lg {{ $heroPreviewSrc ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($heroPreviewSrc) }}" data-default-src="{{ $defaultHeroImg ?? '' }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-author_image_url" data-preview-id="hero-{{ $sectionKey }}-author-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="author_image_url">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="author_image_url">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][author_image_url]" id="hero-{{ $sectionKey }}-author_image_url" value="{{ old('home_sections.'.$sectionKey.'.author_image_url', $sectionData['author_image_url'] ?? '') }}">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_url]" id="hero-{{ $sectionKey }}-background_image_url" value="{{ old('home_sections.'.$sectionKey.'.background_image_url', $sectionData['background_image_url'] ?? '') }}">
            </div>
            @else
            @if(($themeSlugForOrder ?? '') === 'modern')
            {{-- Metronic thema: light + dark achtergrond --}}
            <div class="row-visibility-row grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="min-w-0 flex flex-col gap-2">
                    <label class="block text-sm font-medium text-secondary-foreground mb-0">{{ __('Achtergrond light mode') }}</label>
                    <p class="text-xs text-muted-foreground mb-0">{{ __('Hero-afbeelding in light mode.') }}</p>
                    <div class="flex flex-wrap items-stretch gap-3">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Hero achtergrond light') }}" id="hero-{{ $sectionKey }}-bg-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image_url']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image_url'] ?? '') }}">
                            <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image_url" data-preview-id="hero-{{ $sectionKey }}-bg-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="background_image_url">
                            <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                            <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image_url">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_url]" id="hero-{{ $sectionKey }}-background_image_url" value="{{ old('home_sections.'.$sectionKey.'.background_image_url', $sectionData['background_image_url'] ?? '') }}">
                </div>
                <div class="min-w-0 flex flex-col gap-2">
                    <label class="block text-sm font-medium text-secondary-foreground mb-0">{{ __('Achtergrond dark mode') }}</label>
                    <p class="text-xs text-muted-foreground mb-0">{{ __('Hero-afbeelding in dark mode. Leeg = zelfde als light.') }}</p>
                    <div class="flex flex-wrap items-stretch gap-3">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Hero achtergrond dark') }}" id="hero-{{ $sectionKey }}-background_image_url_dark-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image_url_dark']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image_url_dark'] ?? '') }}">
                            <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image_url_dark" data-preview-id="hero-{{ $sectionKey }}-background_image_url_dark-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="background_image_url_dark">
                            <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                            <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image_url_dark">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_url_dark]" id="hero-{{ $sectionKey }}-background_image_url_dark" value="{{ old('home_sections.'.$sectionKey.'.background_image_url_dark', $sectionData['background_image_url_dark'] ?? '') }}">
                </div>
                <input type="hidden" name="home_sections[{{ $sectionKey }}][author_image_url]" id="hero-{{ $sectionKey }}-author_image_url" value="{{ old('home_sections.'.$sectionKey.'.author_image_url', $sectionData['author_image_url'] ?? '') }}">
            </div>
            @else
            {{-- Atom-v2 e.d.: achtergrond + ronde foto --}}
            <div class="row-visibility-row grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="min-w-0 flex flex-col gap-2">
                    <label class="block text-sm font-medium text-secondary-foreground">{{ __('Achtergrond banner') }}</label>
                    <p class="text-xs text-muted-foreground">{{ __('Afbeelding achter de gradient. (Atom-v2 thema)') }}</p>
                    <div class="flex flex-wrap items-stretch gap-3">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Hero achtergrond') }}" id="hero-{{ $sectionKey }}-bg-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image_url']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image_url'] ?? '') }}">
                            <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image_url" data-preview-id="hero-{{ $sectionKey }}-bg-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="background_image_url">
                            <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                            <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image_url">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_url]" id="hero-{{ $sectionKey }}-background_image_url" value="{{ old('home_sections.'.$sectionKey.'.background_image_url', $sectionData['background_image_url'] ?? '') }}">
                </div>
                <div class="min-w-0 flex flex-col gap-2">
                    <label class="block text-sm font-medium text-secondary-foreground">{{ __('Foto in banner (ronde afbeelding)') }}</label>
                    <p class="text-xs text-muted-foreground">{{ __('Ronde foto naast de titel. (Atom-v2 thema)') }}</p>
                    <div class="flex flex-wrap items-stretch gap-3">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Hero foto') }}" id="hero-{{ $sectionKey }}-author-preview" class="w-20 h-20 rounded-full object-cover border border-border {{ !empty($sectionData['author_image_url']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['author_image_url'] ?? '') }}">
                            <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-author_image_url" data-preview-id="hero-{{ $sectionKey }}-author-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="author_image_url">
                            <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                            <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="author_image_url">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][author_image_url]" id="hero-{{ $sectionKey }}-author_image_url" value="{{ old('home_sections.'.$sectionKey.'.author_image_url', $sectionData['author_image_url'] ?? '') }}">
                </div>
            </div>
            @endif
            @endif
            {{-- Overloop (gradient) over achtergrond: kleur van/naar + helderheid — alleen bij thema's met hero-achtergrond --}}
            @if(in_array($themeSlugForOrder ?? '', ['modern', 'atom-v2'], true))
            <div class="row-visibility-row grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-border hero-overlay-row" data-section-key="{{ $sectionKey }}">
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Overloop kleur van') }}</label>
                    <div class="flex items-center gap-2">
                        <input type="color" id="hero-{{ $sectionKey }}-overlay_color_from_color" class="hero-overlay-color-picker h-10 w-14 rounded border border-input cursor-pointer" value="{{ old('home_sections.'.$sectionKey.'.overlay_color_from', $sectionData['overlay_color_from'] ?? '#1e3a8a') }}" title="{{ __('Kleur kiezen') }}" data-target-input="hero-{{ $sectionKey }}-overlay_color_from">
                        <div class="home-section-hex-input-wrap shrink-0">
                        <input type="text" name="home_sections[{{ $sectionKey }}][overlay_color_from]" id="hero-{{ $sectionKey }}-overlay_color_from" class="kt-input w-full font-mono text-sm home-section-hex-input hero-overlay-hex-input" value="{{ old('home_sections.'.$sectionKey.'.overlay_color_from', $sectionData['overlay_color_from'] ?? '#1e3a8a') }}" placeholder="#1e3a8a" maxlength="7" data-skip-validation-wrapper="1">
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Startkleur van de gradient over de afbeelding.') }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Overloop kleur naar') }}</label>
                    <div class="flex items-center gap-2">
                        <input type="color" id="hero-{{ $sectionKey }}-overlay_color_to_color" class="hero-overlay-color-picker h-10 w-14 rounded border border-input cursor-pointer" value="{{ old('home_sections.'.$sectionKey.'.overlay_color_to', $sectionData['overlay_color_to'] ?? '#312e81') }}" title="{{ __('Kleur kiezen') }}" data-target-input="hero-{{ $sectionKey }}-overlay_color_to">
                        <div class="home-section-hex-input-wrap shrink-0">
                        <input type="text" name="home_sections[{{ $sectionKey }}][overlay_color_to]" id="hero-{{ $sectionKey }}-overlay_color_to" class="kt-input w-full font-mono text-sm home-section-hex-input hero-overlay-hex-input" value="{{ old('home_sections.'.$sectionKey.'.overlay_color_to', $sectionData['overlay_color_to'] ?? '#312e81') }}" placeholder="#312e81" maxlength="7" data-skip-validation-wrapper="1">
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Eindkleur van de gradient.') }}</p>
                </div>
                <div class="md:col-span-2">
                    @php
                        $overlayOpacityVal = (int) old('home_sections.'.$sectionKey.'.overlay_opacity', $sectionData['overlay_opacity'] ?? 85);
                        $overlayOpacityVal = max(0, min(100, $overlayOpacityVal));
                    @endphp
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="text-sm font-medium text-secondary-foreground" for="hero-{{ $sectionKey }}-overlay_opacity">{{ __('Helderheid overloop') }}</label>
                        <span id="hero-{{ $sectionKey }}-overlay_opacity-value"
                              class="hero-overlay-opacity-value inline-flex items-center justify-center min-w-[3.25rem] rounded-md bg-muted px-2 py-0.5 text-sm font-semibold tabular-nums text-foreground"
                              aria-live="polite">{{ $overlayOpacityVal }}%</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-muted-foreground shrink-0">{{ __('Lichter (afbeelding duidelijker)') }}</span>
                        <div class="hero-overlay-opacity-slider flex-1 min-w-0">
                            <input type="range"
                                   name="home_sections[{{ $sectionKey }}][overlay_opacity]"
                                   id="hero-{{ $sectionKey }}-overlay_opacity"
                                   class="hero-overlay-opacity-range w-full"
                                   min="0"
                                   max="100"
                                   step="1"
                                   value="{{ $overlayOpacityVal }}"
                                   aria-valuemin="0"
                                   aria-valuemax="100"
                                   aria-valuenow="{{ $overlayOpacityVal }}"
                                   aria-describedby="hero-{{ $sectionKey }}-overlay_opacity-value">
                        </div>
                        <span class="text-xs text-muted-foreground shrink-0">{{ __('Donkerder') }}</span>
                    </div>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('0 = overloop bijna transparant (achtergrond goed zichtbaar), 100 = donkerste overloop.') }}</p>
                </div>
            </div>
            @endif
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Ondertitel') }}</label>
                    <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_subtitle]" id="visibility-{{ $sectionKey }}_subtitle" value="{{ $vis('_subtitle') ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_subtitle" title="{{ __('Zichtbaar op website') }}" aria-label="{{ __('Ondertitel tonen/verbergen') }}">@if($vis('_subtitle'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                                @include('admin.website-pages.partials.subtitle-color-fields', ['sectionKey' => $sectionKey, 'sectionData' => $sectionData, 'subtitleColorDefault' => '#bfdbfe'])
                @php
                    $heroSubtitleWidthPct = (int) old('home_sections.'.$sectionKey.'.subtitle_width_percent', $sectionData['subtitle_width_percent'] ?? 50);
                    $heroSubtitleWidthPct = max(30, min(100, $heroSubtitleWidthPct));
                @endphp
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 mb-2">
                    <label class="text-sm font-medium text-secondary-foreground shrink-0" for="hero-{{ $sectionKey }}-subtitle_width_percent">{{ __('Breedte ondertitel') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][subtitle_width_percent]" id="hero-{{ $sectionKey }}-subtitle_width_percent" class="kt-input text-sm w-full max-w-[8rem]" title="{{ __('Breedte ondertitel (%)') }}">
                        @foreach ([100, 90, 80, 70, 60, 50, 40, 30] as $pct)
                            <option value="{{ $pct }}" @selected($heroSubtitleWidthPct === $pct)>{{ $pct }}%</option>
                        @endforeach
                    </select>
                    <span class="text-xs text-muted-foreground">{{ __('Percentage van de bannerbreedte') }}</span>
                </div>
                @include('admin.website-pages.partials.hero-text-bg-color-fields', ['sectionKey' => $sectionKey, 'sectionData' => $sectionData])
                @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'hero-' . $sectionKey . '-subtitle', 'name' => 'home_sections['.$sectionKey.'][subtitle]', 'value' => old('home_sections.'.$sectionKey.'.subtitle', $sectionData['subtitle'] ?? ''), 'placeholder' => 'Ons geavanceerde AI-platform...', 'textareaId' => 'home-'.$sectionKey.'-subtitle'])
            </div>
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-2">
                    <span class="text-sm font-medium text-secondary-foreground">{{ __('Knoppen (CTA)') }}</span>
                    <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_cta]" id="visibility-{{ $sectionKey }}_cta" value="{{ $vis('_cta') ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_cta" title="{{ __('Zichtbaar op website') }}" aria-label="{{ __('Knoppen tonen/verbergen') }}">@if($vis('_cta'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 1 tekst') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_text]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_text', $sectionData['cta_primary_text'] ?? 'Gratis account aanmaken') }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 1 URL') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_url]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_url', $sectionData['cta_primary_url'] ?? '/register') }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 2 tekst') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_text]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_text', $sectionData['cta_secondary_text'] ?? 'Vacatures bekijken') }}">
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 2 URL') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_url]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_url', $sectionData['cta_secondary_url'] ?? '/jobs') }}">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 pt-3 border-t border-border">
                <div class="space-y-2">
                    <label class="block text-sm font-medium text-secondary-foreground">{{ __('Knop 1 kleuren') }}</label>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Achtergrond') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-primary-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_bg'] ?? '') ?: '#ffffff' }}" title="{{ __('Achtergrond') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_bg]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_bg', $sectionData['cta_primary_bg'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-bg">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Tekstkleur') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-primary-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_text_color'] ?? '') ?: '#1e3a8a' }}" title="{{ __('Tekstkleur') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_text_color]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_text_color', $sectionData['cta_primary_text_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-text-color">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#1e3a8a"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Border') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-primary-border" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_border'] ?? '') ?: '#1e40af' }}" title="{{ __('Borderkleur') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_border]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_border', $sectionData['cta_primary_border'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-border">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#1e40af"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        @include('admin.website-pages.partials.home-section-cta-hover-colors', ['hoverPrefix' => 'cta_primary', 'hoverDefaults' => ['bg' => '#ffffff', 'text' => '#1e3a8a', 'border' => '#1e40af']])
                    </div>
                </div>
                <div class="space-y-2">
                    <label class="block text-sm font-medium text-secondary-foreground">{{ __('Knop 2 kleuren') }}</label>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Achtergrond') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-secondary-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_bg'] ?? '') ?: '#ffffff' }}" title="{{ __('Achtergrond') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_bg]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_bg', $sectionData['cta_secondary_bg'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-bg">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Tekstkleur') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-secondary-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_text_color'] ?? '') ?: '#1e40af' }}" title="{{ __('Tekstkleur') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_text_color]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_text_color', $sectionData['cta_secondary_text_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-text-color">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#1e40af"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Border') }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="{{ $sectionKey }}-cta-secondary-border" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_border'] ?? '') ?: '#1e40af' }}" title="{{ __('Borderkleur') }}">
                                <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_border]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_border', $sectionData['cta_secondary_border'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-border">
                                <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#1e40af"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                            </div>
                        </div>
                        @include('admin.website-pages.partials.home-section-cta-hover-colors', ['hoverPrefix' => 'cta_secondary', 'hoverDefaults' => ['bg' => '#ffffff', 'text' => '#1e40af', 'border' => '#1e40af']])
                    </div>
                </div>
            </div>
            <p class="text-xs text-muted-foreground mt-2">{{ __('Achtergrond, tekstkleur, border en hoverkleuren per knop. Lege hoverkleur = dezelfde kleur als de knop. Gebruik hex (bijv. #2563eb).') }}</p>
            </div>
        </div>
    </div>
    @elseif($base === 'stats')
    @php
        $statsItems = isset($sectionData['items']) && is_array($sectionData['items']) ? $sectionData['items'] : (is_array($sectionData) ? array_values($sectionData) : []);
        $statsItems = array_slice(array_merge($statsItems, [['value'=>'','label'=>''],['value'=>'','label'=>''],['value'=>'','label'=>''],['value'=>'','label'=>'']]), 0, 4);
    @endphp
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--stats flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('stats') }}{{ $sectionKey !== 'stats' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($vis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-3">
            @foreach([0, 1, 2, 3] as $i)
            <div class="row-visibility-row flex flex-wrap items-start gap-2 space-y-2">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_{{ $i }}]" id="visibility-{{ $sectionKey }}_{{ $i }}" value="{{ ($visibility[$sectionKey.'_'.$i] ?? $visibility['stats_'.$i] ?? true) ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0 mt-8" data-target="visibility-{{ $sectionKey }}_{{ $i }}" title="{{ __('Stat :n tonen/verbergen', ['n' => $i + 1]) }}" aria-label="{{ __('Stat :n', ['n' => $i + 1]) }}">@if($visibility[$sectionKey.'_'.$i] ?? $visibility['stats_'.$i] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <div class="flex-1 min-w-0 space-y-2">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Waarde :n', ['n' => $i + 1]) }}</label>
                            <input type="text" name="home_sections[{{ $sectionKey }}][{{ $i }}][value]" class="kt-input home-section-input-400" value="{{ old("home_sections.{$sectionKey}.{$i}.value", ($statsItems[$i]['value'] ?? '')) }}" placeholder="10,000+">
                            @php
                                $statsDefaultColors = ['#2563eb', '#16a34a', '#111827', '#ea580c'];
                                $statsPickerColor = !empty($statsItems[$i]['value_color']) ? $statsItems[$i]['value_color'] : ($statsDefaultColors[$i] ?? '#2563eb');
                            @endphp
                            <div class="flex flex-wrap items-center gap-3 pt-1">
                                <div class="flex items-center gap-1.5">
                                    <label class="text-xs text-muted-foreground shrink-0">{{ __('Kleur waarde') }}</label>
                                    <input type="color" id="stats_value_color_picker_{{ $sectionKey }}_{{ $i }}" class="h-8 w-10 cursor-pointer rounded border border-input bg-background p-0.5 shrink-0" value="{{ $statsPickerColor }}" title="{{ __('Kleur waarde') }}" aria-label="{{ __('Kleur waarde') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][{{ $i }}][value_color]" class="kt-input text-xs font-mono home-section-hex-input" value="{{ old("home_sections.{$sectionKey}.{$i}.value_color", $statsItems[$i]['value_color'] ?? '') }}" placeholder="#hex" maxlength="7">
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <label class="text-xs text-muted-foreground shrink-0">{{ __('Grootte waarde') }}</label>
                                    @php
                                        $currentValueSize = $statsItems[$i]['value_size'] ?? '22';
                                        $currentValueSize = in_array($currentValueSize, ['small', 'medium', 'large'], true) ? (match($currentValueSize) { 'small' => 18, 'large' => 28, default => 22 }) : (int) $currentValueSize;
                                        if (!in_array($currentValueSize, range(10, 30, 2), true)) { $currentValueSize = 22; }
                                    @endphp
                                    <select name="home_sections[{{ $sectionKey }}][{{ $i }}][value_size]" class="kt-input text-sm w-auto min-w-[5rem]">
                                        @foreach(range(10, 30, 2) as $pt)
                                        <option value="{{ $pt }}" {{ $currentValueSize === $pt ? 'selected' : '' }}>{{ $pt }}pt</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Label :n', ['n' => $i + 1]) }}</label>
                            <input type="text" name="home_sections[{{ $sectionKey }}][{{ $i }}][label]" class="kt-input home-section-input-400" value="{{ old("home_sections.{$sectionKey}.{$i}.label", ($statsItems[$i]['label'] ?? '')) }}" placeholder="Actieve vacatures">
                            <div class="flex items-center gap-1.5 pt-1">
                                <label class="text-xs text-muted-foreground shrink-0">{{ __('Grootte label') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][{{ $i }}][label_size]" class="kt-input text-sm w-auto min-w-[5rem]">
                                    @php
                                        $currentLabelSize = $statsItems[$i]['label_size'] ?? '16';
                                        $currentLabelSize = in_array($currentLabelSize, ['small', 'medium', 'large'], true) ? (match($currentLabelSize) { 'small' => 12, 'large' => 20, default => 16 }) : (int) $currentLabelSize;
                                        if (!in_array($currentLabelSize, range(10, 30, 2), true)) { $currentLabelSize = 16; }
                                    @endphp
                                    @foreach(range(10, 30, 2) as $pt)
                                    <option value="{{ $pt }}" {{ $currentLabelSize === $pt ? 'selected' : '' }}>{{ $pt }}pt</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endforeach
            <div class="row-visibility-row space-y-2 pt-2 border-t border-border">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Achtergrondplaatje') }}</label>
                </div>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Leeg = geen achtergrondafbeelding.') }}</p>
                <div class="flex flex-wrap items-start gap-2">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Stats achtergrond') }}" id="hero-{{ $sectionKey }}-background_image-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image'] ?? '') }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image" data-preview-id="hero-{{ $sectionKey }}-background_image-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" data-field="background_image" style="width: 500px; min-width: 500px; height: 130px;">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/svg+xml,image/png,image/jpeg,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image]" id="hero-{{ $sectionKey }}-background_image" value="{{ old('home_sections.'.$sectionKey.'.background_image', $sectionData['background_image'] ?? '') }}">
            </div>
            <div class="space-y-2 pt-2 border-t border-border">
                <label class="block text-sm font-medium text-secondary-foreground">{{ __('Achtergrondkleur sectie') }}</label>
                <div class="flex items-center gap-2 w-full">
                    <input type="color" id="stats_bg_picker_{{ $sectionKey }}" class="h-9 w-14 cursor-pointer rounded border border-input bg-background p-1 shrink-0" value="{{ !empty($sectionData['background']) ? $sectionData['background'] : '#f3f4f6' }}" title="{{ __('Kies kleur') }}" aria-label="{{ __('Achtergrondkleur') }}">
                    <div class="home-section-hex-input-wrap shrink-0">
                    <input type="text" name="home_sections[{{ $sectionKey }}][background]" id="stats_bg_input_{{ $sectionKey }}" class="kt-input text-sm w-full font-mono home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.background', $sectionData['background'] ?? '') }}" placeholder="#f3f4f6" maxlength="7" data-skip-validation-wrapper="1">
                    </div>
                    <button type="button" class="stats-bg-reset kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" title="{{ __('Terugzetten naar standaard') }}" aria-label="{{ __('Achtergrondkleur resetten') }}" data-picker-id="stats_bg_picker_{{ $sectionKey }}" data-input-id="stats_bg_input_{{ $sectionKey }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg></button>
                </div>
            </div>
        </div>
    </div>
    @elseif($base === 'why_nexa')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--why flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('why_nexa') }}{{ $sectionKey !== 'why_nexa' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($vis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-3">
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Titel') }}</label>
                    <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_title]" id="visibility-{{ $sectionKey }}_title" value="{{ $vis('_title') ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_title" aria-label="{{ __('Titel tonen/verbergen') }}">@if($vis('_title'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                <input type="text" name="home_sections[{{ $sectionKey }}][title]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.title', $sectionData['title'] ?? 'Waarom kiezen voor Nexa?') }}">
            </div>
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Ondertitel') }}</label>
                    <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_subtitle]" id="visibility-{{ $sectionKey }}_subtitle" value="{{ $vis('_subtitle') ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_subtitle" aria-label="{{ __('Ondertitel tonen/verbergen') }}">@if($vis('_subtitle'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                                @include('admin.website-pages.partials.subtitle-color-fields', ['sectionKey' => $sectionKey, 'sectionData' => $sectionData, 'subtitleColorDefault' => '#4b5563'])
                @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'hero-' . $sectionKey . '-subtitle', 'name' => 'home_sections['.$sectionKey.'][subtitle]', 'value' => old('home_sections.'.$sectionKey.'.subtitle', $sectionData['subtitle'] ?? ''), 'placeholder' => __('Ondertitel...'), 'textareaId' => 'home-'.$sectionKey.'-subtitle'])
            </div>
            <div class="row-visibility-row space-y-2 pt-2 border-t border-border">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Achtergrond light mode') }}</label>
                </div>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Voor de lichte weergave. Wordt over de volle paginabreedte getoond.') }}</p>
                <div class="flex flex-wrap items-start gap-2">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Waarom Nexa achtergrond light') }}" id="hero-{{ $sectionKey }}-background_image-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image'] ?? '') }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image" data-preview-id="hero-{{ $sectionKey }}-background_image-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" data-field="background_image" style="width: 500px; min-width: 500px; height: 130px;">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/svg+xml,image/png,image/jpeg,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image]" id="hero-{{ $sectionKey }}-background_image" value="{{ old('home_sections.'.$sectionKey.'.background_image', $sectionData['background_image'] ?? '') }}">
            </div>
            <div class="row-visibility-row space-y-2 pt-2 border-t border-border">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Achtergrond dark mode') }}</label>
                </div>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Voor de donkere weergave. Leeg = het light-mode plaatje.') }}</p>
                <div class="flex flex-wrap items-start gap-2">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Waarom Nexa achtergrond dark') }}" id="hero-{{ $sectionKey }}-background_image_dark-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($sectionData['background_image_dark']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($sectionData['background_image_dark'] ?? '') }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-background_image_dark" data-preview-id="hero-{{ $sectionKey }}-background_image_dark-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" data-field="background_image_dark" style="width: 500px; min-width: 500px; height: 130px;">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/svg+xml,image/png,image/jpeg,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="background_image_dark">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_dark]" id="hero-{{ $sectionKey }}-background_image_dark" value="{{ old('home_sections.'.$sectionKey.'.background_image_dark', $sectionData['background_image_dark'] ?? '') }}">
            </div>
            <div class="space-y-2 pt-2 border-t border-border">
                <label class="block text-sm font-medium text-secondary-foreground">{{ __('Achtergrondkleur') }}</label>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Wordt over de volle paginabreedte getoond. Leeg = standaard.') }}</p>
                <div class="flex items-center gap-2 w-full">
                    <input type="color" id="why_bg_picker_{{ $sectionKey }}" class="h-9 w-14 cursor-pointer rounded border border-input bg-background p-1 shrink-0" value="{{ !empty($sectionData['background']) ? $sectionData['background'] : '#ffffff' }}" title="{{ __('Kies kleur') }}" aria-label="{{ __('Achtergrondkleur') }}">
                    <div class="home-section-hex-input-wrap shrink-0">
                    <input type="text" name="home_sections[{{ $sectionKey }}][background]" id="why_bg_input_{{ $sectionKey }}" class="kt-input text-sm w-full font-mono home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.background', $sectionData['background'] ?? '') }}" placeholder="#ffffff" maxlength="7" data-skip-validation-wrapper="1">
                    </div>
                    <button type="button" class="stats-bg-reset kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" title="{{ __('Terugzetten naar standaard') }}" aria-label="{{ __('Achtergrondkleur resetten') }}" data-picker-id="why_bg_picker_{{ $sectionKey }}" data-input-id="why_bg_input_{{ $sectionKey }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg></button>
                </div>
            </div>
            @php
                $whyTitleColor = old('home_sections.'.$sectionKey.'.title_color', $sectionData['title_color'] ?? '');
                $whyTitleColor = is_string($whyTitleColor) ? trim($whyTitleColor) : '';
                if ($whyTitleColor !== '' && ! preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $whyTitleColor)) {
                    $whyTitleColor = '';
                }
                $whyTitleColorPicker = $whyTitleColor !== '' ? $whyTitleColor : '#111827';
            @endphp
            <div class="space-y-2 pt-2 border-t border-border max-w-md">
                <label class="block text-sm font-medium text-secondary-foreground" for="hero-{{ $sectionKey }}-title_color">{{ __('Titelkleur') }}</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="hero-{{ $sectionKey }}-title_color_color" class="hero-subtitle-color-picker h-10 w-14 rounded border border-input cursor-pointer shrink-0" value="{{ $whyTitleColorPicker }}" title="{{ __('Kleur kiezen') }}" data-target-input="hero-{{ $sectionKey }}-title_color">
                    <div class="home-section-hex-input-wrap shrink-0">
                        <input type="text" name="home_sections[{{ $sectionKey }}][title_color]" id="hero-{{ $sectionKey }}-title_color" class="kt-input w-full font-mono text-sm home-section-hex-input hero-subtitle-color-hex-input" value="{{ $whyTitleColor }}" placeholder="#111827" maxlength="7" data-skip-validation-wrapper="1">
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">{{ __('Handig bij een donkere achtergrond. Leeg = standaard.') }}</p>
            </div>
        </div>
    </div>
    @elseif($base === 'features')
    @php
        $featureSectionData = $sectionData;
        $featureSectionKey = $sectionKey;
        $featureVis = $vis;
        $featureItems = array_values($featureSectionData['items'] ?? []);
        if (count($featureItems) < 2) {
            $defItems = (\App\Models\WebsitePage::defaultHomeSections())['features']['items'] ?? [['title' => '', 'description' => '', 'icon' => 'light-bulb'], ['title' => '', 'description' => '', 'icon' => 'bolt']];
            $featureItems = array_merge($featureItems, array_slice($defItems, count($featureItems), 2 - count($featureItems)));
        }
        $heroiconList = \App\Support\HeroiconSelectOptions::sortedLabelsById();
        $heroiconSizes = config('heroicons.sizes', ['small' => ['label' => 'Klein'], 'medium' => ['label' => 'Normaal'], 'large' => ['label' => 'Groot']]);
    @endphp
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--features flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('features') }}{{ $sectionKey !== 'features' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $featureSectionKey }}]" id="visibility-{{ $featureSectionKey }}" value="{{ $featureVis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $featureSectionKey }}" title="{{ $featureVis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($featureVis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            @if(($themeSlugForOrder ?? '') === 'next-landing-vpn')
            @php
                $defaultFeaturesImg = asset('frontend-themes/next-landing-vpn/public/assets/Illustration2.png');
                $featuresPreviewSrc = !empty($featureSectionData['illustration_url']) ? $featureSectionData['illustration_url'] : $defaultFeaturesImg;
            @endphp
            <div class="row-visibility-row">
                <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Illustratie Kenmerken-sectie') }}</label>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Afbeelding naast de kenmerken. Standaard: Illustration2.png.') }}</p>
                <div class="flex flex-wrap items-start gap-2">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Kenmerken illustratie') }}" id="hero-{{ $featureSectionKey }}-author-preview" class="w-full max-w-[200px] max-h-40 object-contain border border-border rounded-lg {{ $featuresPreviewSrc ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($featuresPreviewSrc) }}" data-default-src="{{ $defaultFeaturesImg ?? '' }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $featureSectionKey }}-illustration_url" data-preview-id="hero-{{ $featureSectionKey }}-author-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $featureSectionKey }}" data-field="illustration_url" style="width: 500px; min-width: 500px; height: 130px;">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $featureSectionKey }}" data-field="illustration_url">
                <input type="hidden" name="home_sections[{{ $featureSectionKey }}][illustration_url]" id="hero-{{ $featureSectionKey }}-illustration_url" value="{{ old('home_sections.'.$featureSectionKey.'.illustration_url', $featureSectionData['illustration_url'] ?? '') }}">
            </div>
            @endif
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Sectietitel') }}</label>
                    <input type="hidden" name="home_sections[visibility][{{ $featureSectionKey }}_section_title]" id="visibility-{{ $featureSectionKey }}_section_title" value="{{ ($visibility[$featureSectionKey.'_section_title'] ?? $visibility['features_section_title'] ?? true) ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $featureSectionKey }}_section_title" aria-label="{{ __('Sectietitel tonen/verbergen') }}">@if($visibility[$featureSectionKey.'_section_title'] ?? $visibility['features_section_title'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                <input type="text" name="home_sections[{{ $featureSectionKey }}][section_title]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$featureSectionKey.'.section_title', $featureSectionData['section_title'] ?? 'Kenmerken') }}">
            </div>
            <div class="features-items-sortable space-y-4" data-section-key="{{ $featureSectionKey }}" data-icon-options="{{ json_encode($heroiconList) }}" data-size-options="{{ json_encode(collect($heroiconSizes)->map(fn($v) => $v['label'] ?? '')->all()) }}">
            @foreach($featureItems as $i => $item)
            <div class="features-item-row row-visibility-row border border-border rounded-lg p-4 space-y-3 flex gap-3" data-features-index="{{ $i }}">
                <span class="features-item-drag-handle cursor-grab active:cursor-grabbing touch-none shrink-0 mt-1 p-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
                <div class="flex-1 min-w-0 space-y-3">
                    <div class="flex items-center gap-2 mb-1 flex-wrap">
                        <p class="text-sm font-medium text-secondary-foreground">{{ __('Kaart') }} <span class="features-item-num">{{ $i + 1 }}</span></p>
                        <input type="hidden" name="home_sections[visibility][{{ $featureSectionKey }}_item_{{ $i }}]" id="visibility-{{ $featureSectionKey }}_item_{{ $i }}" value="{{ ($visibility[$featureSectionKey.'_item_'.$i] ?? $visibility['features_item_'.$i] ?? true) ? '1' : '0' }}">
                        <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $featureSectionKey }}_item_{{ $i }}" aria-label="{{ __('Kaart tonen/verbergen') }}">@if($visibility[$featureSectionKey.'_item_'.$i] ?? $visibility['features_item_'.$i] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                        <button type="button" class="features-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Kaart verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div>
                        <label class="block text-xs text-muted-foreground mb-1">{{ __('Titel') }}</label>
                        <input type="text" name="home_sections[{{ $featureSectionKey }}][items][{{ $i }}][title]" class="kt-input home-section-input-400 features-item-title" value="{{ old("home_sections.".$featureSectionKey.".items.{$i}.title", $item['title'] ?? '') }}">
                    </div>
                    <div>
                        <label class="block text-xs text-muted-foreground mb-1">{{ __('Beschrijving') }}</label>
                        @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'home-'.$featureSectionKey.'-item-'.$i.'-description', 'name' => 'home_sections['.$featureSectionKey.'][items]['.$i.'][description]', 'value' => old('home_sections.'.$featureSectionKey.'.items.'.$i.'.description', $item['description'] ?? ''), 'placeholder' => '', 'textareaId' => 'home-'.$featureSectionKey.'-item-'.$i.'-description'])
                    </div>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">{{ __('Icoon (Heroicon)') }}</label>
                            <select name="home_sections[{{ $featureSectionKey }}][items][{{ $i }}][icon]" class="kt-input w-44 shrink-0 features-item-icon">
                                @foreach($heroiconList as $iconId => $iconLabel)
                                <option value="{{ $iconId }}" {{ ($item['icon'] ?? ($i === 0 ? 'light-bulb' : 'bolt')) === $iconId ? 'selected' : '' }}>{{ $iconLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">{{ __('Grootte icoon') }}</label>
                            <select name="home_sections[{{ $featureSectionKey }}][items][{{ $i }}][icon_size]" class="kt-input w-44 shrink-0 features-item-icon-size">
                                @foreach($heroiconSizes as $sizeId => $sizeData)
                                <option value="{{ $sizeId }}" {{ ($item['icon_size'] ?? 'medium') === $sizeId ? 'selected' : '' }}>{{ __($sizeData['label'] ?? $sizeId) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">{{ __('Positie titel en icoon') }}</label>
                            <select name="home_sections[{{ $featureSectionKey }}][items][{{ $i }}][icon_align]" class="kt-input w-44 shrink-0 features-item-icon-align">
                                <option value="left" {{ ($item['icon_align'] ?? 'center') === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                                <option value="center" {{ ($item['icon_align'] ?? 'center') === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                                <option value="right" {{ ($item['icon_align'] ?? 'center') === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            @endforeach
            </div>
            <div class="mt-4">
                <button type="button" class="features-item-add kt-btn kt-btn-sm kt-btn-outline" data-section-key="{{ $featureSectionKey }}"><svg class="w-4 h-4 me-1 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>{{ __('Kaart toevoegen') }}</button>
            </div>
        </div>
    </div>
    @elseif($base === 'cards_ronde_hoeken')
    @php
        $cardsItems = array_values($sectionData['items'] ?? [['image_url' => '', 'text' => '', 'font_size' => 14, 'font_style' => 'normal', 'card_size' => 'normal', 'text_align' => 'left']]);
        if (empty($cardsItems)) {
            $cardsItems = [['image_url' => '', 'text' => '', 'font_size' => 14, 'font_style' => 'normal', 'card_size' => 'normal', 'text_align' => 'left']];
        }
        $cardsFontStyles = ['normal' => __('Normaal'), 'bold' => __('Vet'), 'italic' => __('Cursief')];
        $cardsCardSizes = ['small' => __('Klein (300px)'), 'normal' => __('Normaal (400px)'), 'large' => __('Groot (600px)'), 'xlarge' => __('Extra groot (800px)'), 'max' => __('Maximaal (volledige breedte)'), 'total_width' => __('Totaalformaat cards')];
        $cardsTextAligns = ['left' => __('Links'), 'center' => __('Midden'), 'right' => __('Rechts')];
        $cardsImagePaddings = [0 => '0px'] + array_combine($a = range(2, 30, 2), array_map(fn($v) => $v . 'px', $a));
    @endphp
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--cards flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('cards_ronde_hoeken') }}{{ $sectionKey !== 'cards_ronde_hoeken' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}"><svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <div class="flex flex-col gap-2">
                <p class="text-sm text-muted-foreground">{{ __('Kaarten met afbeelding en tekst eronder. Tekst per kaart kan met het oogje uitgeschakeld worden.') }}</p>
                <div class="flex items-center gap-2">
                    <label class="text-sm text-muted-foreground shrink-0">{{ __('Kaarten per regel:') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][cards_per_row]" class="kt-input w-20 text-sm">
                        @foreach([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6'] as $val => $label)
                        <option value="{{ $val }}" {{ (int)($sectionData['cards_per_row'] ?? 4) === (int)$val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div id="cards-ronde-hoeken-items-{{ $sectionKey }}" class="space-y-4" data-section-key="{{ $sectionKey }}">
                @foreach($cardsItems as $i => $cardItem)
                @php
                    $cardBodyFontPx = max(10, min(24, (int) old('home_sections.'.$sectionKey.'.items.'.$i.'.font_size', $cardItem['font_size'] ?? 14)));
                @endphp
                <div class="cards-ronde-hoeken-item border border-border rounded-lg p-4 space-y-3" style="--card-fs: {{ $cardBodyFontPx }}px;" data-cards-index="{{ $i }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium">{{ __('Kaart :n', ['n' => $i + 1]) }}</span>
                        <button type="button" class="cards-ronde-hoeken-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Kaart verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="flex flex-wrap items-start gap-2">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Kaart :n', ['n' => $i + 1]) }}" id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url-preview" class="cards-ronde-hoeken-upload-preview w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ !empty($cardItem['image_url']) ? '' : 'hidden' }}" src="{{ $imagePreviewUrl($cardItem['image_url'] ?? '') }}">
                            <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url" data-preview-id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" data-field="items_{{ $i }}_image_url" data-url-input-id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url" data-file-input-id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url-file" data-preview-id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url-preview" style="width: 500px; min-width: 500px; height: 130px;">
                            <span class="text-xs text-muted-foreground">{{ __('Klik of sleep afbeelding') }}</span>
                            <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url-file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="items_{{ $i }}_image_url">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_url]" id="hero-{{ $sectionKey }}-items_{{ $i }}_image_url" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.image_url', $cardItem['image_url'] ?? '') }}">
                    <div class="space-y-2 mt-3">
                        <div class="flex flex-wrap items-center gap-4">
                            <label class="text-sm font-medium text-secondary-foreground shrink-0">{{ __('Tekst onder afbeelding') }}</label>
                            <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_item_{{ $i }}]" id="visibility-{{ $sectionKey }}_item_{{ $i }}" value="{{ ($visibility[$sectionKey.'_item_'.$i] ?? true) ? '1' : '0' }}">
                            <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_item_{{ $i }}" aria-label="{{ __('Tekst tonen/verbergen') }}">@if($visibility[$sectionKey.'_item_'.$i] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                        </div>
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Kaartgrootte') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][card_size]" class="kt-input w-36 text-sm">
                                    @foreach($cardsCardSizes as $val => $label)
                                    <option value="{{ $val }}" {{ ($cardItem['card_size'] ?? 'normal') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Stijl') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][font_style]" class="kt-input w-28 text-sm">
                                    @foreach($cardsFontStyles as $val => $label)
                                    <option value="{{ $val }}" {{ ($cardItem['font_style'] ?? 'normal') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <input type="hidden" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][font_size]" value="{{ $cardBodyFontPx }}">
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Uitlijning') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][text_align]" class="kt-input w-28 text-sm">
                                    @foreach($cardsTextAligns as $val => $label)
                                    <option value="{{ $val }}" {{ ($cardItem['text_align'] ?? 'left') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @php $cardImagePadding = isset($cardItem['image_padding']) ? max(0, min(30, (int) $cardItem['image_padding'])) : 2; $cardImagePadding = (int) (round($cardImagePadding / 2) * 2); @endphp
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Padding afbeelding') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_padding]" class="kt-input w-24 text-sm">
                                    @foreach($cardsImagePaddings as $px => $label)
                                    <option value="{{ $px }}" {{ $cardImagePadding === (int)$px ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Achtergrondkleur afbeelding') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="cards-{{ $sectionKey }}-item-{{ $i }}-image-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($cardItem['image_bg_color'] ?? '') ?: '#e5e7eb' }}" title="{{ __('Achtergrondkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_bg_color]" id="cards-{{ $sectionKey }}-item-{{ $i }}-image-bg-hex" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.image_bg_color', $cardItem['image_bg_color'] ?? '') }}" placeholder="{{ __('#hex of leeg') }}" maxlength="7" data-sync-from="cards-{{ $sectionKey }}-item-{{ $i }}-image-bg">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#e5e7eb"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Tekstkleur') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="cards-{{ $sectionKey }}-item-{{ $i }}-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($cardItem['text_color'] ?? '') ?: '#374151' }}" title="{{ __('Tekstkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][text_color]" id="cards-{{ $sectionKey }}-item-{{ $i }}-text-color-hex" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.text_color', $cardItem['text_color'] ?? '') }}" placeholder="{{ __('#hex of leeg') }}" maxlength="7" data-sync-from="cards-{{ $sectionKey }}-item-{{ $i }}-text-color">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#374151"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                        </div>
                        <div class="w-full min-w-0">
                            @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'home-cards-'.$sectionKey.'-item-'.$i.'-text', 'name' => 'home_sections['.$sectionKey.'][items]['.$i.'][text]', 'value' => old('home_sections.'.$sectionKey.'.items.'.$i.'.text', $cardItem['text'] ?? ''), 'placeholder' => __('Tekst onder de afbeelding (rich text)'), 'textareaId' => 'home-cards-'.$sectionKey.'-item-'.$i.'-text', 'contentMinHeightPx' => 200, 'contentMaxHeightPx' => 220])
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
            <div class="mt-4">
                <button type="button" class="cards-ronde-hoeken-item-add kt-btn kt-btn-sm kt-btn-outline" data-section-key="{{ $sectionKey }}"><svg class="w-4 h-4 me-1 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>{{ __('Card toevoegen') }}</button>
            </div>
        </div>
    </div>
    @elseif($base === 'featured_services')
    @php
        $fsItems = array_values($sectionData['items'] ?? []);
        if (empty($fsItems)) {
            $fsItems = [['icon' => 'light-bulb', 'title' => '', 'description' => '']];
        }
        $heroiconListFs = \App\Support\HeroiconSelectOptions::sortedLabelsById(['bulb', 'lightning']);
        $allowedFsHeadingPx = range(10, 40, 2);
        $fsTitlePxSel = (int) old('home_sections.'.$sectionKey.'.title_font_size_px', (int) ($sectionData['title_font_size_px'] ?? 24));
        if (! in_array($fsTitlePxSel, $allowedFsHeadingPx, true)) {
            $fsTitlePxSel = 24;
        }
        $fsSubtitlePxSel = (int) old('home_sections.'.$sectionKey.'.subtitle_font_size_px', (int) ($sectionData['subtitle_font_size_px'] ?? 18));
        if (! in_array($fsSubtitlePxSel, $allowedFsHeadingPx, true)) {
            $fsSubtitlePxSel = 18;
        }
        $fsItemTitlePxSel = (int) old('home_sections.'.$sectionKey.'.item_title_font_size_px', (int) ($sectionData['item_title_font_size_px'] ?? 18));
        if (! in_array($fsItemTitlePxSel, $allowedFsHeadingPx, true)) {
            $fsItemTitlePxSel = 18;
        }
        $fsItemDescPxSel = (int) old('home_sections.'.$sectionKey.'.item_description_font_size_px', (int) ($sectionData['item_description_font_size_px'] ?? 14));
        if (! in_array($fsItemDescPxSel, $allowedFsHeadingPx, true)) {
            $fsItemDescPxSel = 14;
        }
    @endphp
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--featured-services flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('featured_services') }}{{ $sectionKey !== 'featured_services' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}"><svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-6">
            <p class="text-sm text-muted-foreground">{{ __('Dienstenblok met scroll-animatie. Titel, ondertitel en per blok icoon, titel en beschrijving bewerkbaar.') }}</p>
            <div class="grid gap-x-4" style="grid-template-columns: 11rem minmax(18rem, 1fr); row-gap: 1rem;">
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Blokken per regel') }}</label>
                <select name="home_sections[{{ $sectionKey }}][blocks_per_row]" class="kt-input text-sm w-full">
                    @foreach([2 => '2', 3 => '3', 4 => '4'] as $val => $label)
                    <option value="{{ $val }}" {{ (int)($sectionData['blocks_per_row'] ?? 3) === (int)$val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Grootte blokken') }}</label>
                <select name="home_sections[{{ $sectionKey }}][block_size]" class="kt-input text-sm w-full">
                    <option value="small" {{ ($sectionData['block_size'] ?? 'medium') === 'small' ? 'selected' : '' }}>{{ __('Klein (300px)') }}</option>
                    <option value="medium" {{ ($sectionData['block_size'] ?? 'medium') === 'medium' ? 'selected' : '' }}>{{ __('Middel (500px)') }}</option>
                    <option value="large" {{ ($sectionData['block_size'] ?? 'medium') === 'large' ? 'selected' : '' }}>{{ __('Groot (700px)') }}</option>
                    <option value="full" {{ ($sectionData['block_size'] ?? 'medium') === 'full' ? 'selected' : '' }}>{{ __('Hele breedte') }}</option>
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Uitlijning') }}</label>
                <select name="home_sections[{{ $sectionKey }}][block_align]" class="kt-input text-sm w-full">
                    <option value="left" {{ ($sectionData['block_align'] ?? 'center') === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                    <option value="center" {{ ($sectionData['block_align'] ?? 'center') === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                    <option value="right" {{ ($sectionData['block_align'] ?? 'center') === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-start gap-1 self-start">{{ __('Breedte blokkenrij') }} <span class="font-normal text-muted-foreground">(%)</span></label>
                <div class="w-full">
                    <input type="number" name="home_sections[{{ $sectionKey }}][blocks_row_width_percent]" class="kt-input text-sm w-full" min="1" max="100" step="1" value="{{ old('home_sections.'.$sectionKey.'.blocks_row_width_percent', (int)($sectionData['blocks_row_width_percent'] ?? 100)) }}" title="{{ __('Ten opzichte van de inhoudscontainer op de website (100 = volle breedte)') }}">
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Beperkt de breedte van het raster met de dienstblokken; uitlijning hierboven bepaalt de positie.') }}</p>
                </div>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Icoon grootte') }}</label>
                <select name="home_sections[{{ $sectionKey }}][icon_size]" class="kt-input text-sm w-full">
                    <option value="small" {{ ($sectionData['icon_size'] ?? 'medium') === 'small' ? 'selected' : '' }}>{{ __('Klein (20px)') }}</option>
                    <option value="medium" {{ ($sectionData['icon_size'] ?? 'medium') === 'medium' ? 'selected' : '' }}>{{ __('Midden (30px)') }}</option>
                    <option value="large" {{ ($sectionData['icon_size'] ?? 'medium') === 'large' ? 'selected' : '' }}>{{ __('Groot (40px)') }}</option>
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Icoon uitlijning') }}</label>
                <select name="home_sections[{{ $sectionKey }}][icon_align]" class="kt-input text-sm w-full">
                    <option value="top" {{ ($sectionData['icon_align'] ?? 'center') === 'top' ? 'selected' : '' }}>{{ __('Boven') }}</option>
                    <option value="center" {{ ($sectionData['icon_align'] ?? 'center') === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                    <option value="bottom" {{ ($sectionData['icon_align'] ?? 'center') === 'bottom' ? 'selected' : '' }}>{{ __('Onder') }}</option>
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Animatiesnelheid') }}</label>
                <select name="home_sections[{{ $sectionKey }}][animation_speed]" class="kt-input text-sm w-full">
                    <option value="fast" {{ ($sectionData['animation_speed'] ?? 'slow') === 'fast' ? 'selected' : '' }}>{{ __('Snel (0,4 s)') }}</option>
                    <option value="normal" {{ ($sectionData['animation_speed'] ?? 'slow') === 'normal' ? 'selected' : '' }}>{{ __('Normaal (0,6 s)') }}</option>
                    <option value="slow" {{ ($sectionData['animation_speed'] ?? 'slow') === 'slow' ? 'selected' : '' }}>{{ __('Langzaam (0,9 s)') }}</option>
                    <option value="slower" {{ ($sectionData['animation_speed'] ?? 'slow') === 'slower' ? 'selected' : '' }}>{{ __('Zeer langzaam (1,2 s)') }}</option>
                </select>
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Achtergrondkleur kaarten') }}</label>
                <div class="flex items-center gap-2 w-full">
                    <input type="color" id="featured_services_card_bg_picker_{{ $sectionKey }}" class="h-9 w-14 cursor-pointer rounded border border-input bg-background p-1" value="{{ !empty($sectionData['card_bg_color']) ? $sectionData['card_bg_color'] : '#ffffff' }}" title="{{ __('Kies kleur') }}" aria-label="{{ __('Kies achtergrondkleur') }}">
                    <div class="home-section-hex-input-wrap shrink-0">
                    <input type="text" name="home_sections[{{ $sectionKey }}][card_bg_color]" id="featured_services_card_bg_input_{{ $sectionKey }}" class="kt-input text-sm w-full font-mono home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.card_bg_color', $sectionData['card_bg_color'] ?? '') }}" placeholder="#f3f4f6" maxlength="7" pattern="^#?([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})?$" data-skip-validation-wrapper="1">
                    </div>
                    <button type="button" class="featured-services-card-bg-reset kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" title="{{ __('Terugzetten naar standaard') }}" aria-label="{{ __('Achtergrondkleur resetten') }}" data-picker-id="featured_services_card_bg_picker_{{ $sectionKey }}" data-input-id="featured_services_card_bg_input_{{ $sectionKey }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg></button>
                </div>
            </div>
            <div class="space-y-2 max-w-xl mt-3">
                <div>
                    <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Sectietitel') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][title]" class="kt-input w-full" value="{{ old('home_sections.'.$sectionKey.'.title', $sectionData['title'] ?? 'Diensten') }}" placeholder="Bijv. Diensten">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2">
                    <div>
                        <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Tekstgrootte titel') }}</label>
                        <select name="home_sections[{{ $sectionKey }}][title_font_size_px]" class="kt-input text-sm w-full" title="{{ __('Pixelgrootte op de website') }}">
                            @foreach(range(10, 40, 2) as $fsPx)
                            <option value="{{ $fsPx }}" {{ $fsTitlePxSel === (int) $fsPx ? 'selected' : '' }}>{{ $fsPx }} px</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Tekstgrootte ondertitel') }}</label>
                        <select name="home_sections[{{ $sectionKey }}][subtitle_font_size_px]" class="kt-input text-sm w-full" title="{{ __('Pixelgrootte op de website') }}">
                            @foreach(range(10, 40, 2) as $fsPx)
                            <option value="{{ $fsPx }}" {{ $fsSubtitlePxSel === (int) $fsPx ? 'selected' : '' }}>{{ $fsPx }} px</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Ondertitel') }}</label>
                    <textarea name="home_sections[{{ $sectionKey }}][subtitle]" class="kt-input w-full min-h-[52px]" rows="2" placeholder="{{ __('Korte ondertitel') }}">{{ old('home_sections.'.$sectionKey.'.subtitle', $sectionData['subtitle'] ?? '') }}</textarea>
                </div>
            </div>
            <div class="space-y-2 max-w-xl mt-4 pt-3 border-t border-border">
                <p class="text-sm font-medium text-secondary-foreground">{{ __('Tekst in de kaarten') }} <span class="font-normal text-muted-foreground">{{ __('(geldt voor alle blokken)') }}</span></p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2">
                    <div>
                        <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Titel per blok') }}</label>
                        <select name="home_sections[{{ $sectionKey }}][item_title_font_size_px]" class="kt-input text-sm w-full" title="{{ __('Pixelgrootte op de website') }}">
                            @foreach(range(10, 40, 2) as $fsPx)
                            <option value="{{ $fsPx }}" {{ $fsItemTitlePxSel === (int) $fsPx ? 'selected' : '' }}>{{ $fsPx }} px</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-secondary-foreground block mb-1">{{ __('Beschrijving per blok') }}</label>
                        <select name="home_sections[{{ $sectionKey }}][item_description_font_size_px]" class="kt-input text-sm w-full" title="{{ __('Pixelgrootte op de website') }}">
                            @foreach(range(10, 40, 2) as $fsPx)
                            <option value="{{ $fsPx }}" {{ $fsItemDescPxSel === (int) $fsPx ? 'selected' : '' }}>{{ $fsPx }} px</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div class="featured-services-items space-y-4 mt-3" data-section-key="{{ $sectionKey }}" id="featured-services-items-{{ $sectionKey }}" data-icon-options="{{ json_encode($heroiconListFs) }}">
                @foreach($fsItems as $i => $fsItem)
                <div class="featured-services-item border border-border rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium">{{ __('Blok :n', ['n' => $i + 1]) }}</span>
                        <button type="button" class="featured-services-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Blok verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="flex gap-2 items-center">
                        <label class="text-sm text-muted-foreground shrink-0 w-24">{{ __('Icoon') }}</label>
                        <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][icon]" class="kt-input text-sm w-auto min-w-[10rem] max-w-full">
                            @foreach($heroiconListFs as $ic => $lbl)
                                <option value="{{ $ic }}" {{ ($fsItem['icon'] ?? 'light-bulb') === $ic ? 'selected' : '' }}>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex gap-2 items-center">
                        <label class="text-sm text-muted-foreground shrink-0 w-24">{{ __('Icoonkleur') }}</label>
                        <div class="flex items-center gap-2">
                            <input type="color" class="featured-services-icon-color-picker h-9 w-14 cursor-pointer rounded border border-input bg-background p-1" value="{{ !empty($fsItem['icon_color']) ? $fsItem['icon_color'] : '#2563eb' }}" title="{{ __('Kies icoonkleur') }}" aria-label="{{ __('Icoonkleur') }}">
                            <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][icon_color]" class="kt-input text-sm font-mono home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.icon_color', $fsItem['icon_color'] ?? '') }}" placeholder="#hex" maxlength="7" pattern="^#?([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})?$">
                        </div>
                    </div>
                    <div>
                        <label class="text-sm text-muted-foreground block mb-1">{{ __('Titel blok') }}</label>
                        <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title]" class="kt-input w-full max-w-[50%] text-sm" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.title', $fsItem['title'] ?? '') }}" placeholder="{{ __('Titel') }}">
                    </div>
                    <div>
                        <label class="text-sm text-muted-foreground block mb-1">{{ __('Beschrijving') }}</label>
                        <textarea name="home_sections[{{ $sectionKey }}][items][{{ $i }}][description]" class="kt-input w-full max-w-[50%] text-sm min-h-[60px]" rows="2" placeholder="{{ __('Beschrijving') }}">{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.description', $fsItem['description'] ?? '') }}</textarea>
                    </div>
                </div>
                @endforeach
            </div>
            <div class="mt-4">
                <button type="button" class="featured-services-item-add kt-btn kt-btn-sm kt-btn-outline" data-section-key="{{ $sectionKey }}"><svg class="w-4 h-4 me-1 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>{{ __('Blok toevoegen') }}</button>
            </div>
        </div>
    </div>
    @elseif($base === 'email_template')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--email-template flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('email_template') }}{{ $sectionKey !== 'email_template' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}"><svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <p class="text-sm text-muted-foreground">{{ __('Toon een formulier op de website waarmee bezoekers een e-mail kunnen versturen op basis van een gekozen template (bijv. informatieaanvraag). Kies hier het e-mailtemplate dat gebruikt wordt.') }}</p>
            <div class="grid gap-x-4" style="grid-template-columns: 10rem 1fr; row-gap: 1rem;">
                <label class="text-sm font-medium text-secondary-foreground flex items-center">{{ __('Sectietitel') }}</label>
                <input type="text" name="home_sections[{{ $sectionKey }}][title]" class="kt-input w-full max-w-xl" value="{{ old('home_sections.'.$sectionKey.'.title', $sectionData['title'] ?? 'Informatie aanvragen') }}" placeholder="Informatie aanvragen">
                <label class="text-sm font-medium text-secondary-foreground flex items-center">E-mailtemplate</label>
                @php
                    $selectedTemplateId = (int) old('home_sections.'.$sectionKey.'.template_id', $emailTemplateSelectedIds[$sectionKey] ?? $sectionData['template_id'] ?? 0);
                @endphp
                <input type="hidden" name="_email_template_tid_{{ $sectionKey }}" id="email-template-tid-{{ $sectionKey }}" value="{{ $selectedTemplateId ?: '' }}" data-email-template-fallback>
                <select name="home_sections[{{ $sectionKey }}][template_id]" id="home_sections_{{ $sectionKey }}_template_id" class="kt-input w-full max-w-xl" data-email-template-select data-fallback-input-id="email-template-tid-{{ $sectionKey }}" data-selected-template-id="{{ $selectedTemplateId ?: '' }}">
                    <option value="">{{ __('— Geen template gekozen —') }}</option>
                    @foreach($emailTemplatesForSelect as $et)
                        <option value="{{ $et->id }}" {{ $selectedTemplateId === (int) $et->id ? 'selected' : '' }}>{{ $et->name }} ({{ $et->type }})</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    @elseif($base === 'text_block')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--text-block flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('text_block') }}{{ $sectionKey !== 'text_block' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}"><svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <p class="text-sm text-muted-foreground">{{ __('Rich-tekstblok met optioneel een component (bijv. formulier) ernaast. Kies de uitlijning van de tekst en eventueel welk component rechts of links van de tekst getoond moet worden.') }}</p>
            <div class="row-visibility-row">
                <label class="block text-sm font-medium text-secondary-foreground mb-2">{{ __('Tekst (rich text)') }}</label>
                @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'text-block-' . $sectionKey . '-content', 'name' => 'home_sections['.$sectionKey.'][content]', 'value' => old('home_sections.'.$sectionKey.'.content', $sectionData['content'] ?? ''), 'placeholder' => __('Voeg hier uw tekst toe...'), 'textareaId' => 'text-block-'.$sectionKey.'-content-input'])
            </div>
            <div class="row-visibility-row grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Tekstuitlijning op de website') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][alignment]" id="text-block-{{ $sectionKey }}-alignment" class="kt-input w-full max-w-xs">
                        @php $textBlockAlignment = old('home_sections.'.$sectionKey.'.alignment', $sectionData['alignment'] ?? 'left'); @endphp
                        <option value="left" {{ $textBlockAlignment === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                        <option value="center" {{ $textBlockAlignment === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                        <option value="right" {{ $textBlockAlignment === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                        <option value="full" {{ $textBlockAlignment === 'full' ? 'selected' : '' }}>{{ __('Volledige breedte') }}</option>
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Links/Rechts: ruimte voor een afbeelding ernaast. Midden: tekst in het midden van het scherm.') }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Component naast de tekst') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][side_component_key]" id="text-block-{{ $sectionKey }}-side-component" class="kt-input w-full max-w-md">
                        <option value="">{{ __('— Geen —') }}</option>
                        @foreach($sideComponentOptionKeys as $sk)
                            @if($sk !== $sectionKey)
                                @php $skBase = $baseType($sk); $skLabel = $sectionLabel($skBase ?? $sk) . ($sk !== ($skBase ?? $sk) ? ' – ' . $sk : ''); @endphp
                                <option value="{{ $sk }}" {{ old('home_sections.'.$sectionKey.'.side_component_key', $sectionData['side_component_key'] ?? '') === $sk ? 'selected' : '' }}>{{ $skLabel }}</option>
                            @endif
                        @endforeach
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Toon een informatieaanvraag-formulier naast de tekst. Alleen bij uitlijning Links of Rechts.') }}</p>
                </div>
                <div id="text-block-{{ $sectionKey }}-side-template-row" class="{{ old('home_sections.'.$sectionKey.'.side_component_key', $sectionData['side_component_key'] ?? '') !== '' ? '' : 'hidden' }}">
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('E-mailtemplate voor het formulier') }}</label>
                    @php
                        $textBlockSideTemplateId = (int) old('home_sections.'.$sectionKey.'.side_template_id', $sectionData['side_template_id'] ?? 0);
                        $textBlockSideKey = old('home_sections.'.$sectionKey.'.side_component_key', $sectionData['side_component_key'] ?? '');
                        if ($textBlockSideTemplateId <= 0 && $textBlockSideKey !== '' && preg_replace('/_\d+$/', '', $textBlockSideKey) === 'email_template') {
                            $linkedSection = $sections[$textBlockSideKey] ?? [];
                            $textBlockSideTemplateId = (int) ($linkedSection['template_id'] ?? 0);
                        }
                    @endphp
                    <select name="home_sections[{{ $sectionKey }}][side_template_id]" id="text-block-{{ $sectionKey }}-side-template-id" class="kt-input w-full max-w-xl">
                        <option value="">{{ __('— Kies een e-mailtemplate —') }}</option>
                        @foreach($emailTemplatesForSelect as $et)
                            <option value="{{ $et->id }}" {{ $textBlockSideTemplateId === (int) $et->id ? 'selected' : '' }}>{{ $et->name }} ({{ $et->type }})</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Verplicht wanneer u een formulier naast de tekst toont. U hoeft geen aparte e-mailtemplate-sectie op de pagina te plaatsen.') }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Sectiebreedte op de website') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][width_percent]" id="text-block-{{ $sectionKey }}-width-percent" class="kt-input w-full max-w-xs">
                        @php $textBlockWidth = (int) old('home_sections.'.$sectionKey.'.width_percent', $sectionData['width_percent'] ?? 100); $textBlockWidth = max(30, min(100, $textBlockWidth)); @endphp
                        <option value="100" {{ $textBlockWidth === 100 ? 'selected' : '' }}>100%</option>
                        <option value="90" {{ $textBlockWidth === 90 ? 'selected' : '' }}>90%</option>
                        <option value="80" {{ $textBlockWidth === 80 ? 'selected' : '' }}>80%</option>
                        <option value="70" {{ $textBlockWidth === 70 ? 'selected' : '' }}>70%</option>
                        <option value="60" {{ $textBlockWidth === 60 ? 'selected' : '' }}>60%</option>
                        <option value="50" {{ $textBlockWidth === 50 ? 'selected' : '' }}>50%</option>
                        <option value="40" {{ $textBlockWidth === 40 ? 'selected' : '' }}>40%</option>
                        <option value="30" {{ $textBlockWidth === 30 ? 'selected' : '' }}>30%</option>
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Breedte van de sectie ten opzichte van de pagina (in procenten).') }}</p>
                </div>
            </div>
            <div class="row-visibility-row">
                <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Afbeelding naast de tekst') }}</label>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Optioneel: toon een afbeelding links of rechts van de tekst (zelfde zijde als het component). Alleen bij uitlijning Links of Rechts.') }}</p>
                @php $textBlockImageUrl = old('home_sections.'.$sectionKey.'.image_url', $sectionData['image_url'] ?? ''); @endphp
                <div class="flex flex-wrap items-stretch gap-3">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Tekstblok afbeelding') }}" id="hero-{{ $sectionKey }}-image_url-preview" class="w-full max-w-[200px] max-h-40 object-contain border border-border rounded-lg {{ $textBlockImageUrl ? '' : 'hidden' }}" src="{{ $textBlockImageUrl ? $imagePreviewUrl($textBlockImageUrl) : '' }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-image_url" data-preview-id="hero-{{ $sectionKey }}-image_url-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" style="width: 500px; min-width: 500px; height: 130px;" data-section-key="{{ $sectionKey }}" data-field="image_url" data-url-input-id="hero-{{ $sectionKey }}-image_url" data-preview-id="hero-{{ $sectionKey }}-image_url-preview">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="image_url">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][image_url]" id="hero-{{ $sectionKey }}-image_url" value="{{ $textBlockImageUrl }}">
            </div>
        </div>
    </div>
    @elseif($base === 'cta')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--cta flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('cta') }}{{ $sectionKey !== 'cta' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($vis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-3">
            {{-- Achtergrondafbeelding CTA (Atom-v2 thema) --}}
            <div class="row-visibility-row">
                <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Achtergrondafbeelding') }}</label>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Afbeelding achter de CTA-sectie. (Atom-v2 thema)') }}</p>
                <div class="flex flex-wrap items-start gap-2">
                    <div class="shrink-0 flex flex-col items-center {{ !empty($sectionData['background_image_url']) ? '' : 'hidden' }}" id="cta-{{ $sectionKey }}-bg-preview-wrapper">
                        <img alt="{{ __('CTA achtergrond') }}" id="cta-{{ $sectionKey }}-bg-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded" src="{{ $imagePreviewUrl($sectionData['background_image_url'] ?? '') }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="cta-{{ $sectionKey }}-background_image_url" data-preview-id="cta-{{ $sectionKey }}-bg-preview" data-preview-wrapper-id="cta-{{ $sectionKey }}-bg-preview-wrapper" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="cta-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" style="width: 500px; min-width: 500px; height: 130px;">
                        <span class="text-xs text-muted-foreground text-center">{{ __('Klik of sleep afbeelding') }}</span>
                        <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                    </div>
                </div>
                <input type="file" class="cta-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}">
                <input type="hidden" name="home_sections[{{ $sectionKey }}][background_image_url]" id="cta-{{ $sectionKey }}-background_image_url" value="{{ old('home_sections.'.$sectionKey.'.background_image_url', $sectionData['background_image_url'] ?? '') }}">
            </div>
            <div class="row-visibility-row">
                <div class="w-full min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                        <label class="text-sm font-medium text-secondary-foreground">{{ __('Titel') }}</label>
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_title]" id="visibility-{{ $sectionKey }}_title" value="{{ $vis('_title') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_title" aria-label="{{ __('Titel tonen/verbergen') }}">@if($vis('_title'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                    </div>
                    <input type="text" name="home_sections[{{ $sectionKey }}][title]" class="kt-input w-full max-w-4xl" value="{{ old('home_sections.'.$sectionKey.'.title', $sectionData['title'] ?? 'Klaar om je carrière te starten?') }}">
                </div>
            </div>
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Ondertitel') }}</label>
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_subtitle]" id="visibility-{{ $sectionKey }}_subtitle" value="{{ $vis('_subtitle') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_subtitle" aria-label="{{ __('Ondertitel tonen/verbergen') }}">@if($vis('_subtitle'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                                @include('admin.website-pages.partials.subtitle-color-fields', ['sectionKey' => $sectionKey, 'sectionData' => $sectionData, 'subtitleColorDefault' => '#e5e7eb'])
                @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'cta-' . $sectionKey . '-subtitle', 'name' => 'home_sections['.$sectionKey.'][subtitle]', 'value' => old('home_sections.'.$sectionKey.'.subtitle', $sectionData['subtitle'] ?? ''), 'placeholder' => '', 'textareaId' => 'home-'.$sectionKey.'-subtitle'])
            </div>
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-2">
                    <span class="text-sm font-medium text-secondary-foreground">{{ __('Knoppen') }}</span>
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}_buttons]" id="visibility-{{ $sectionKey }}_buttons" value="{{ $vis('_buttons') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-{{ $sectionKey }}_buttons" aria-label="{{ __('Knoppen tonen/verbergen') }}">@if($vis('_buttons'))<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 1 tekst') }}</label>
                        <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_text]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_text', $sectionData['cta_primary_text'] ?? '') }}">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 1 URL') }}</label>
                        <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_url]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_url', $sectionData['cta_primary_url'] ?? '/register') }}">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 2 tekst') }}</label>
                        <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_text]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_text', $sectionData['cta_secondary_text'] ?? '') }}">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Knop 2 URL') }}</label>
                        <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_url]" class="kt-input home-section-input-400" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_url', $sectionData['cta_secondary_url'] ?? '/jobs') }}">
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 pt-3 border-t border-border">
                    <div class="space-y-2">
                        <label class="block text-sm font-medium text-secondary-foreground">{{ __('Knop 1 kleuren') }}</label>
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Achtergrond') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-primary-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_bg'] ?? '') ?: '#2563eb' }}" title="{{ __('Achtergrond') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_bg]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_bg', $sectionData['cta_primary_bg'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-bg">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#2563eb"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Tekstkleur') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-primary-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_text_color'] ?? '') ?: '#ffffff' }}" title="{{ __('Tekstkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_text_color]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_text_color', $sectionData['cta_primary_text_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-text-color">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Border') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-primary-border" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_primary_border'] ?? '') ?: '#ffffff' }}" title="{{ __('Borderkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_primary_border]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_primary_border', $sectionData['cta_primary_border'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-primary-border">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="block text-sm font-medium text-secondary-foreground">{{ __('Knop 2 kleuren') }}</label>
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Achtergrond') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-secondary-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_bg'] ?? '') ?: '#ffffff' }}" title="{{ __('Achtergrond') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_bg]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_bg', $sectionData['cta_secondary_bg'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-bg">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Tekstkleur') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-secondary-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_text_color'] ?? '') ?: '#ffffff' }}" title="{{ __('Tekstkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_text_color]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_text_color', $sectionData['cta_secondary_text_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-text-color">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#ffffff"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="block text-xs font-medium text-muted-foreground w-28 shrink-0">{{ __('Border') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="{{ $sectionKey }}-cta-secondary-border" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($sectionData['cta_secondary_border'] ?? '') ?: '#1f2937' }}" title="{{ __('Borderkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][cta_secondary_border]" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.cta_secondary_border', $sectionData['cta_secondary_border'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="{{ $sectionKey }}-cta-secondary-border">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" aria-label="{{ __('Leegmaken') }}" data-color-default="#1f2937"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground mt-2">{{ __('Achtergrond, tekstkleur en border per knop. Laat leeg voor standaardkleuren. Gebruik hex (bijv. #2563eb).') }}</p>
            </div>
        </div>
    </div>
    @elseif($base === 'carousel')
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--carousel flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $sectionLabel('carousel') }}{{ $sectionKey !== 'carousel' ? ' – ' . $sectionKey : '' }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($vis(''))
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
                <button type="button" class="home-section-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Sectie verwijderen') }}" aria-label="{{ __('Sectie verwijderen') }}">
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        <div class="home-section-card-body home-section-field-panels-skip kt-card-table p-4 space-y-3">
            @php
                $carouselIntervalSeconds = (int) old('home_sections.'.$sectionKey.'.interval_seconds', $sectionData['interval_seconds'] ?? 5);
                $carouselIntervalSeconds = max(0, min(120, $carouselIntervalSeconds));
                $carouselMaxHeightPercent = old('home_sections.'.$sectionKey.'.max_height_percent', $sectionData['max_height_percent'] ?? 0);
                $carouselMaxHeightPercent = max(0, min(100, (int) $carouselMaxHeightPercent));
            @endphp
            <style>
                .carousel-slide-caption-options,
                .carousel-slide-caption-timing-options { display: flex; flex-wrap: nowrap; align-items: flex-end; gap: 0.5rem; }
                .carousel-slide-caption-options .carousel-slide-caption-field,
                .carousel-slide-caption-timing-options .carousel-slide-caption-field { flex: 0 0 auto !important; width: auto !important; max-width: none !important; }
            </style>
            <p class="text-sm text-muted-foreground mb-3">{{ __('Carousel-slides (website media, versleuteld opgeslagen). Upload via de zone hieronder; per slide een omschrijving (alt-tekst). Sleep slides via het icoon links om de volgorde te wijzigen.') }}</p>
            <div class="flex flex-wrap gap-4 max-w-2xl">
                <div class="max-w-xs flex-1 min-w-[10rem]">
                    <label for="carousel-interval-{{ $sectionKey }}" class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Wisselinterval (seconden)') }}</label>
                    <input type="number"
                           id="carousel-interval-{{ $sectionKey }}"
                           name="home_sections[{{ $sectionKey }}][interval_seconds]"
                           class="kt-input w-full"
                           min="0"
                           max="120"
                           step="1"
                           value="{{ $carouselIntervalSeconds }}">
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Tijd tussen slides op de website. 0 = geen automatisch wisselen (alleen pijltjes/indicators).') }}</p>
                </div>
                <div class="max-w-xs flex-1 min-w-[10rem]">
                    <label for="carousel-max-height-{{ $sectionKey }}" class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Maximale hoogte (% scherm)') }}</label>
                    <input type="number"
                           id="carousel-max-height-{{ $sectionKey }}"
                           name="home_sections[{{ $sectionKey }}][max_height_percent]"
                           class="kt-input w-full"
                           min="0"
                           max="100"
                           step="1"
                           value="{{ $carouselMaxHeightPercent }}">
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Percentage van de schermhoogte (bijv. 45). Afbeeldingen schalen automatisch mee. 0 = geen limiet.') }}</p>
                </div>
            </div>
            <div class="carousel-upload-area hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30 mb-3 cursor-pointer text-center"
                 data-section-key="{{ $sectionKey }}"
                 data-upload-url="{{ route('admin.website-media.upload') }}"
                 role="button"
                 tabindex="0"
                 aria-label="{{ __('Carousel-afbeeldingen uploaden') }}">
                <span class="text-sm font-medium text-secondary-foreground">{{ __('Klik of sleep afbeeldingen') }}</span>
                <span class="text-xs text-muted-foreground mt-1">{{ __('JPG, PNG, WebP (max. 5MB per bestand, meerdere tegelijk)') }}</span>
                <span class="carousel-upload-status text-xs text-primary mt-2 hidden" aria-live="polite"></span>
            </div>
            <input type="file"
                   id="carousel-upload-{{ $sectionKey }}"
                   class="carousel-upload-file-input hidden"
                   accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                   multiple>
            <div id="carousel-slides-{{ $sectionKey }}" class="carousel-slides-sortable space-y-2" data-section-key="{{ $sectionKey }}">
                @foreach (($sectionData['items'] ?? []) as $idx => $item)
                    @php
                        $uuid = $item['uuid'] ?? '';
                        $alt = $item['alt'] ?? '';
                        $slideTextColor = old('home_sections.'.$sectionKey.'.items.'.$idx.'.text_color', $item['text_color'] ?? '');
                        $slideTextColor = is_string($slideTextColor) ? trim($slideTextColor) : '';
                        if ($slideTextColor !== '' && ! preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $slideTextColor)) {
                            $slideTextColor = '';
                        }
                        $slideTextColorPicker = $slideTextColor !== '' ? $slideTextColor : '#ffffff';
                    @endphp
                    <div class="carousel-slide-row flex flex-wrap items-start gap-3 rounded-lg border border-border p-3 bg-muted/20" data-uuid="{{ $uuid }}">
                        <span class="carousel-slide-drag-handle cursor-grab active:cursor-grabbing touch-none shrink-0 p-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
                        @include('admin.website-pages.partials.carousel-slide-image-preview', ['uuid' => $uuid])
                        <div class="carousel-slide-row-fields flex-1 min-w-[12rem] space-y-1">
                            <label class="block text-xs font-medium text-muted-foreground">{{ __('Slide') }} <span class="carousel-slide-num">{{ $idx + 1 }}</span> {{ __('· tekst op carousel') }}</label>
                            <div class="flex flex-wrap items-center gap-2">
                                @include('admin.website-pages.partials.carousel-slide-alt-input', ['sectionKey' => $sectionKey, 'idx' => $idx, 'alt' => $alt])
                                <input type="color"
                                       id="carousel-text-color-{{ $sectionKey }}-{{ $idx }}_color"
                                       class="carousel-slide-text-color-picker h-10 w-14 rounded border border-input cursor-pointer shrink-0"
                                       value="{{ $slideTextColorPicker }}"
                                       title="{{ __('Tekstkleur op carousel') }}"
                                       data-target-input="carousel-text-color-{{ $sectionKey }}-{{ $idx }}">
                                <div class="carousel-slide-hex-input-wrap relative shrink-0 flex-none w-[90px] min-w-[90px] max-w-[90px]">
                                    <input type="text"
                                           name="home_sections[{{ $sectionKey }}][items][{{ $idx }}][text_color]"
                                           id="carousel-text-color-{{ $sectionKey }}-{{ $idx }}"
                                           class="carousel-slide-text-color-hex-input kt-input w-full font-mono text-sm home-section-hex-input"
                                           value="{{ $slideTextColor }}"
                                           placeholder="#ffffff"
                                           maxlength="7"
                                           data-skip-validation-wrapper="1">
                                </div>
                            </div>
                            @include('admin.website-pages.partials.carousel-slide-text-bg-color', ['sectionKey' => $sectionKey, 'idx' => $idx, 'item' => $item])
                            <p class="text-xs text-muted-foreground">{{ __('Tekstkleur leeg = wit. Kies grootte, positie en animatie voor de tekst op de website.') }}</p>
                            @include('admin.website-pages.partials.carousel-slide-caption-fields', ['sectionKey' => $sectionKey, 'idx' => $idx, 'item' => $item])
                        </div>
                        <input type="hidden" name="home_sections[{{ $sectionKey }}][items][{{ $idx }}][uuid]" value="{{ $uuid }}">
                        <button type="button" class="carousel-slide-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive shrink-0" title="{{ __('Slide verwijderen') }}" aria-label="{{ __('Slide verwijderen') }}">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @elseif($sectionKey === 'component:taxi.tarieven' || $sectionKey === 'component:taxiroyaal.tarieven')
            @php
                $tarievenSectionData = $sections[$sectionKey] ?? [];
                $tarievenItems = array_values($tarievenSectionData['items'] ?? [['rate_type' => '1-4', 'title' => 't/m 4 personen'], ['rate_type' => '5-8', 'title' => '5 t/m 8 personen']]);
                if (empty($tarievenItems)) {
                    $tarievenItems = [['rate_type' => '1-4', 'title' => 't/m 4 personen'], ['rate_type' => '5-8', 'title' => '5 t/m 8 personen']];
                }
                $tarievenRateTypes = ['1-4' => __('t/m 4 personen'), '5-8' => __('5 t/m 8 personen'), 'overige_kosten' => __('Overige kosten')];
                $tarievenVehicles = app(\App\Services\NexaTaxiVehicleDisplayService::class)->getVehiclesForSelect($websitePageCompanyIdForTaxiVehicles);
                $tarievenVehiclesForJs = array_map(function($v) {
                    $url = $v['image_url'] ?? null;
                    $url = $url ? (str_starts_with($url, 'http') ? $url : asset(ltrim($url, '/'))) : null;
                    return ['id' => $v['id'], 'name' => $v['name'], 'image_url' => $url];
                }, $tarievenVehicles);
                $tarievenCardSizes = ['small' => __('Klein (400px)'), 'normal' => __('Normaal (600px)'), 'large' => __('Groot (800px)'), 'max' => __('Maximaal (volledige breedte)'), 'total_width' => __('Totaalformaat cards')];
                $tarievenFontStyles = ['normal' => __('Normaal'), 'bold' => __('Vet'), 'italic' => __('Cursief')];
                $tarievenFontFamilies = ['' => __('Standaard'), 'sans-serif' => 'Sans-serif', 'serif' => 'Serif', 'monospace' => 'Monospace', 'Inter' => 'Inter', 'Georgia' => 'Georgia'];
                $tarievenFontSizes = ['' => __('Standaard')];
                foreach (range(10, 40, 2) as $px) { $tarievenFontSizes[$px . 'px'] = $px . 'px'; }
                $tarievenTextAligns = ['left' => __('Links'), 'center' => __('Midden'), 'right' => __('Rechts')];
                $tarievenBlockTitle = old('home_sections.'.$sectionKey.'.title', $tarievenSectionData['title'] ?? 'Onze tarieven');
                $tarievenImagePaddings = [0 => '0px'] + array_combine($a = range(2, 30, 2), array_map(fn($v) => $v . 'px', $a));
                $tarievenRatesData = app(\App\Services\NexaTaxiPublicRatesService::class)->getRatesForDisplay($websitePageCompanyIdForTaxiVehicles);
                $tarievenCleaning1_4 = $tarievenRatesData && $tarievenRatesData['rates_1_4'] !== null && $tarievenRatesData['rates_1_4']->cleaning_costs !== null ? (float) $tarievenRatesData['rates_1_4']->cleaning_costs : null;
                $tarievenCleaning5_8 = $tarievenRatesData && $tarievenRatesData['rates_5_8'] !== null && $tarievenRatesData['rates_5_8']->cleaning_costs !== null ? (float) $tarievenRatesData['rates_5_8']->cleaning_costs : null;
            @endphp
    <div class="kt-card home-section-card home-section-card--component home-section-card--module @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--component flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ __('Nexa Taxi tarieven') }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Component van pagina verwijderen') }}" aria-label="{{ __('Component verwijderen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <p class="text-sm text-muted-foreground">{{ __('Per kaart: tarief, titel, afbeelding (voertuig of eigen upload), kaartgrootte, stijl en kleuren. Op de website verschijnt de titel en de prijzen voor het gekozen tarief.') }}</p>
            <div class="flex flex-col gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Blokinstellingen') }}">
                <div class="flex items-center gap-3">
                    <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Bloktitel') }}</label>
                    <input type="text" name="home_sections[{{ $sectionKey }}][title]" class="kt-input flex-1 max-w-md text-sm" value="{{ $tarievenBlockTitle }}" placeholder="Onze tarieven">
                </div>
                <div class="flex items-center gap-3">
                    <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Bloktitel grootte') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][title_font_size]" class="kt-input w-28 text-sm">
                        @foreach($tarievenFontSizes as $val => $label)
                        <option value="{{ $val }}" {{ (old('home_sections.'.$sectionKey.'.title_font_size', $tarievenSectionData['title_font_size'] ?? '')) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-3">
                    <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Bloktitel stijl') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][title_font_style]" class="kt-input w-28 text-sm">
                        @foreach($tarievenFontStyles as $val => $label)
                        <option value="{{ $val }}" {{ (old('home_sections.'.$sectionKey.'.title_font_style', $tarievenSectionData['title_font_style'] ?? 'normal')) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-3">
                    <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Bloktitel uitlijning') }}</label>
                    <select name="home_sections[{{ $sectionKey }}][title_align]" class="kt-input w-28 text-sm">
                        @foreach($tarievenTextAligns as $val => $label)
                        <option value="{{ $val }}" {{ (old('home_sections.'.$sectionKey.'.title_align', $tarievenSectionData['title_align'] ?? 'left')) === $val ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-start gap-3">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][price_animation]" value="0">
                    <div class="flex flex-col text-sm text-muted-foreground shrink-0 w-40">
                        <span class="block">{{ __('Telleranimatie') }}</span>
                        <span class="block">{{ __('(prijzen tellen omhoog)') }}</span>
                    </div>
                    <label class="shrink-0 cursor-pointer pt-0.5">
                        <input type="checkbox" name="home_sections[{{ $sectionKey }}][price_animation]" value="1" class="kt-switch kt-switch-sm" {{ (old('home_sections.'.$sectionKey.'.price_animation', $tarievenSectionData['price_animation'] ?? true)) ? 'checked' : '' }}>
                    </label>
                </div>
                <div class="flex items-center gap-3">
                    <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Plaatjes fade-in (ms)') }}</label>
                    <input type="number" name="home_sections[{{ $sectionKey }}][image_fade_duration]" value="{{ old('home_sections.'.$sectionKey.'.image_fade_duration', $tarievenSectionData['image_fade_duration'] ?? 1200) }}" min="300" max="5000" step="100" class="kt-input w-28 text-sm">
                </div>
            </div>
            <div id="nexataxi-tarieven-items-{{ $sectionKey }}" class="space-y-4" data-panel-title="{{ __('Tarievenkaarten') }}" data-section-key="{{ $sectionKey }}" data-vehicles="{{ json_encode($tarievenVehiclesForJs) }}" data-card-sizes="{{ json_encode($tarievenCardSizes) }}" data-font-styles="{{ json_encode($tarievenFontStyles) }}" data-font-families="{{ json_encode($tarievenFontFamilies) }}" data-font-sizes="{{ json_encode($tarievenFontSizes) }}" data-text-aligns="{{ json_encode($tarievenTextAligns) }}" data-image-paddings="{{ json_encode($tarievenImagePaddings) }}" data-cleaning-1-4="{{ $tarievenCleaning1_4 !== null ? number_format($tarievenCleaning1_4, 2, ',', '.') : '' }}" data-cleaning-5-8="{{ $tarievenCleaning5_8 !== null ? number_format($tarievenCleaning5_8, 2, ',', '.') : '' }}">
                @foreach($tarievenItems as $i => $item)
                @php
                    $itemRateType = $item['rate_type'] ?? ($i === 1 ? '5-8' : '1-4');
                    $defaultItemTitle = $itemRateType === '5-8' ? '5 t/m 8 personen' : ($itemRateType === 'overige_kosten' ? 'Overige kosten' : 't/m 4 personen');
                    $itemTitle = old('home_sections.'.$sectionKey.'.items.'.$i.'.title', ($item['title'] ?? $defaultItemTitle));

                    $itemImageUrl = $item['image_url'] ?? '';
                    $itemVehicleId = $item['vehicle_id'] ?? null;
                    $fallbackVehicle = (!empty($tarievenVehicles) && $itemRateType !== 'overige_kosten')
                        ? ($tarievenVehicles[$i % count($tarievenVehicles)] ?? null)
                        : null;
                    $fallbackVehicleId = $fallbackVehicle['id'] ?? null;
                    if (!$itemVehicleId && $itemImageUrl === '' && $fallbackVehicleId) {
                        $itemVehicleId = $fallbackVehicleId;
                    }
                    $itemImageSource = $itemImageUrl !== '' ? 'custom' : ($itemVehicleId ? (string)$itemVehicleId : '');
                    $itemImagePadding = isset($item['image_padding']) ? max(0, min(30, (int)$item['image_padding'])) : 2;
                    $itemImagePadding = (int)(round($itemImagePadding / 2) * 2);
                @endphp
                <div class="nexataxi-tarieven-item border border-border rounded-lg p-4 space-y-3" data-tarieven-index="{{ $i }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-medium">{{ __('Kaart :n', ['n' => $i + 1]) }}</span>
                        <button type="button" class="nexataxi-tarieven-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Kaart verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="flex flex-wrap items-start gap-2">
                        <div class="shrink-0 flex flex-col items-center">
                            <img alt="{{ __('Kaart :n', ['n' => $i + 1]) }}" id="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded {{ ($itemImageUrl !== '' || $itemVehicleId) ? '' : 'hidden' }}" src="{{ $itemImageUrl !== '' ? $imagePreviewUrl($itemImageUrl) : ($itemVehicleId ? (app(\App\Services\NexaTaxiVehicleDisplayService::class)->getImageUrl((int) $itemVehicleId, $websitePageCompanyIdForTaxiVehicles) ?? '') : '') }}" data-nexataxi-preview>
                            <button type="button" class="nexataxi-image-remove-btn image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url" data-preview-id="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url-preview" title="{{ __('Afbeelding verwijderen') }}" aria-label="{{ __('Afbeelding verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                        </div>
                        <div class="flex flex-col gap-2 flex-1 min-w-0">
                            <div class="flex items-center gap-3">
                                <label class="nexataxi-image-label text-sm text-muted-foreground shrink-0 w-40 {{ ($itemImageUrl !== '' || $itemVehicleId) ? 'hidden' : '' }}">{{ __('Afbeelding') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][vehicle_id]" class="kt-input w-56 text-sm nexataxi-image-source-select" data-preview-target="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url-preview" data-upload-wrap="nexataxi-{{ $sectionKey }}-items-{{ $i }}-upload-wrap" data-image-url-input="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url" data-vehicles="{{ json_encode($tarievenVehiclesForJs) }}">
                                    <option value="">{{ __('Geen') }}</option>
                                    @foreach($tarievenVehicles as $v)
                                    @php
                                        $optImgUrl = $v['image_url'] ?? null;
                                        $optImgUrl = $optImgUrl ? (str_starts_with($optImgUrl, 'http') ? $optImgUrl : asset(ltrim($optImgUrl, '/'))) : null;
                                    @endphp
                                    <option value="{{ $v['id'] }}"@if($optImgUrl) data-image-url="{{ e($optImgUrl) }}"@endif {{ $itemVehicleId == $v['id'] ? 'selected' : '' }}>{{ $v['name'] }}</option>
                                    @endforeach
                                    <option value="custom" {{ $itemImageSource === 'custom' ? 'selected' : '' }}>{{ __('Eigen afbeelding') }}</option>
                                </select>
                            </div>
                            <div class="nexataxi-upload-wrap {{ $itemImageSource === 'custom' ? '' : 'hidden' }}" id="nexataxi-{{ $sectionKey }}-items-{{ $i }}-upload-wrap">
                                <div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="{{ $sectionKey }}" data-field="taxi_items_{{ $i }}_image_url" style="width: 100%; max-width: 500px; min-height: 130px;">
                                    <span class="text-xs text-muted-foreground">{{ __('Klik of sleep afbeelding') }}</span>
                                    <span class="text-xs text-muted-foreground">{{ __('JPG, PNG, WebP (max. 5MB)') }}</span>
                                </div>
                                <input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="{{ $sectionKey }}" data-field="taxi_items_{{ $i }}_image_url">
                            </div>
                            <input type="hidden" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_url]" id="hero-{{ $sectionKey }}-taxi_items_{{ $i }}_image_url" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.image_url', $itemImageUrl) }}">
                        </div>
                    </div>
                    <div class="flex flex-col gap-2 mt-3">
                        <div class="flex items-center gap-3">
                            <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Tarief') }}</label>
                            <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][rate_type]" class="kt-input w-48 text-sm">
                                @foreach($tarievenRateTypes as $val => $label)
                                <option value="{{ $val }}" {{ $itemRateType === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Titel kaart') }}</label>
                            <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title]" class="kt-input flex-1 max-w-md text-sm" value="{{ $itemTitle }}" placeholder="bijv. t/m 4 personen">
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Override overige kosten (€)') }}</label>
                            <input type="number" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][cleaning_costs]" class="kt-input w-28 text-sm" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.cleaning_costs', $item['cleaning_costs'] ?? '') }}" placeholder="{{ __('leeg = uit tarief') }}" step="0.01" min="0">
                            <span class="text-xs text-muted-foreground">{{ __('Optioneel; leeg = waarde uit gekozen tarief') }}</span>
                        </div>
                        <div class="home-section-field-panel home-section-field-panel--nested home-section-field-panel--collapsed nexataxi-tarieven-styles-panel">
                            <button type="button" class="home-section-field-panel-toggle" aria-expanded="false">
                                <span class="home-section-field-panel-title">{{ __('Stijl & opmaak') }}</span>
                                <svg class="home-section-field-panel-chevron w-5 h-5 shrink-0 text-muted-foreground" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                            </button>
                            <div class="home-section-field-panel-body" hidden>
                        <div class="flex flex-col gap-3">
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Kaartgrootte') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][card_size]" class="kt-input w-36 text-sm">
                                    @foreach($tarievenCardSizes as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['card_size'] ?? 'normal') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Stijl') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][font_style]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenFontStyles as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['font_style'] ?? 'normal') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Titel lettertype') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title_font_family]" class="kt-input w-40 text-sm">
                                    @foreach($tarievenFontFamilies as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['title_font_family'] ?? '') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Titel lettergrootte') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title_font_size]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenFontSizes as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['title_font_size'] ?? '') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Titel stijl') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title_font_style]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenFontStyles as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['title_font_style'] ?? ($item['font_style'] ?? 'normal')) === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Titel uitlijning') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][title_align]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenTextAligns as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['title_align'] ?? ($item['text_align'] ?? 'left')) === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Label lettergrootte') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][label_font_size]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenFontSizes as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['label_font_size'] ?? '') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Waarde lettergrootte') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][value_font_size]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenFontSizes as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['value_font_size'] ?? '') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Uitlijning') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][text_align]" class="kt-input w-28 text-sm">
                                    @foreach($tarievenTextAligns as $val => $label)
                                    <option value="{{ $val }}" {{ ($item['text_align'] ?? 'left') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Padding afbeelding') }}</label>
                                <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_padding]" class="kt-input w-24 text-sm">
                                    @foreach($tarievenImagePaddings as $px => $label)
                                    <option value="{{ $px }}" {{ $itemImagePadding === (int)$px ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Achtergrondkleur afbeelding') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="nexataxi-{{ $sectionKey }}-item-{{ $i }}-image-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($item['image_bg_color'] ?? '') ?: '#e5e7eb' }}" title="{{ __('Achtergrondkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][image_bg_color]" id="nexataxi-{{ $sectionKey }}-item-{{ $i }}-image-bg-hex" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.image_bg_color', $item['image_bg_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="nexataxi-{{ $sectionKey }}-item-{{ $i }}-image-bg">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" data-color-default="#e5e7eb"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="text-sm text-muted-foreground shrink-0 w-40">{{ __('Tekstkleur') }}</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="nexataxi-{{ $sectionKey }}-item-{{ $i }}-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="{{ $hexForPicker($item['text_color'] ?? '') ?: '#374151' }}" title="{{ __('Tekstkleur') }}">
                                    <input type="text" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][text_color]" id="nexataxi-{{ $sectionKey }}-item-{{ $i }}-text-color-hex" class="kt-input font-mono text-sm home-section-hex-input" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.text_color', $item['text_color'] ?? '') }}" placeholder="#hex" maxlength="7" data-sync-from="nexataxi-{{ $sectionKey }}-item-{{ $i }}-text-color">
                                    <button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="{{ __('Leegmaken') }}" data-color-default="#374151"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            </div>
                        </div>
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
            <div class="mt-4 pb-4">
                <button type="button" class="nexataxi-tarieven-item-add kt-btn kt-btn-sm kt-btn-outline" data-section-key="{{ $sectionKey }}"><svg class="w-4 h-4 me-1 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>{{ __('Tarievenkaart toevoegen') }}</button>
            </div>
        </div>
    </div>
    @elseif(in_array($sectionKey, [
        'component:taxi.boekingsmodule',
        'component:taxi.boekingsmodule_v2',
        'component:taxi.algemene_boekingsmodule',
        'component:taxiroyaal.boekingsmodule',
    ], true))
            @php
                $bookingData = app(\App\Services\NexaTaxiBookingPricingService::class)->mergeSectionConfig($sections[$sectionKey] ?? []);
                $bookingVehicles = app(\App\Services\NexaTaxiVehicleDisplayService::class)->getVehiclesForSelect($websitePageCompanyIdForTaxiVehicles);
                $offerPersonRangeOptions = [
                    '' => __('Alle personen'),
                    '1-4' => __('t/m 4 personen'),
                    '5-8' => __('5 t/m 8 personen'),
                ];
            @endphp
    <div class="kt-card home-section-card home-section-card--component home-section-card--module @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--boekingsmodule flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ __('Taxi boekingsmodule') }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Component van pagina verwijderen') }}" aria-label="{{ __('Component verwijderen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <p class="text-sm text-muted-foreground">{{ __('Meerstaps wizard voor bagage, aanbiedingen, reisgegevens en contactgegevens. Prijsberekening gebruikt route-afstand/tijd via Google Maps.') }}</p>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('App Store / Play Store') }}">
                @php
                    $bookingAppLinks = is_array($bookingData['app_links'] ?? null) ? $bookingData['app_links'] : [];
                    $bookingAppLinksEnabled = (string) old(
                        'home_sections.'.$sectionKey.'.app_links.enabled',
                        ! empty($bookingAppLinks['enabled']) ? '1' : '0'
                    ) === '1';
                @endphp
                <div class="lg:col-span-2">
                    <p class="text-sm text-muted-foreground mb-0">{{ __('Knoppen boven de boekingsmodule. Lege URL = verborgen. Fallback: NEXA_APP_STORE_URL / NEXA_PLAY_STORE_URL in .env.') }}</p>
                </div>
                <div class="flex items-center gap-3 p-2 rounded-lg lg:col-span-2">
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][app_links][enabled]" value="0">
                    <input type="checkbox" id="bookingsmodule-app-links-{{ $sectionKey }}" name="home_sections[{{ $sectionKey }}][app_links][enabled]" value="1" class="kt-switch kt-switch-sm" {{ $bookingAppLinksEnabled ? 'checked' : '' }}>
                    <label for="bookingsmodule-app-links-{{ $sectionKey }}" class="text-sm text-muted-foreground cursor-pointer">{{ __('App-downloadknoppen tonen') }}</label>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground" for="booking-app-heading-{{ $sectionKey }}">{{ __('Koptekst boven knoppen') }}</label>
                    <input type="text" id="booking-app-heading-{{ $sectionKey }}" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][app_links][heading]" value="{{ old('home_sections.'.$sectionKey.'.app_links.heading', $bookingAppLinks['heading'] ?? 'Download de Nexa Taxi-app') }}">
                </div>
                <div>
                    <label class="text-sm text-muted-foreground" for="booking-app-store-{{ $sectionKey }}">{{ __('App Store-URL') }}</label>
                    <input type="url" id="booking-app-store-{{ $sectionKey }}" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][app_links][app_store_url]" value="{{ old('home_sections.'.$sectionKey.'.app_links.app_store_url', $bookingAppLinks['app_store_url'] ?? '') }}" placeholder="https://apps.apple.com/…">
                </div>
                <div class="lg:col-span-2">
                    <label class="text-sm text-muted-foreground" for="booking-play-store-{{ $sectionKey }}">{{ __('Google Play-URL') }}</label>
                    <input type="url" id="booking-play-store-{{ $sectionKey }}" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][app_links][play_store_url]" value="{{ old('home_sections.'.$sectionKey.'.app_links.play_store_url', $bookingAppLinks['play_store_url'] ?? '') }}" placeholder="https://play.google.com/store/apps/…">
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Uiterlijk & titel') }}">
                <div><label class="text-sm text-muted-foreground">{{ __('Bloktitel') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][title]" value="{{ old('home_sections.'.$sectionKey.'.title', $bookingData['title'] ?? '') }}"></div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Kleur titel') }}</label>
                    <input type="color" class="kt-input mt-1 h-10 w-16 p-1" name="home_sections[{{ $sectionKey }}][style][title_color]" value="{{ old('home_sections.'.$sectionKey.'.style.title_color', $bookingData['style']['title_color'] ?? \App\Services\NexaTaxiBookingPricingService::DEFAULT_BRAND_ACCENT_HEX) }}">
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Tekstgrootte titel') }}</label>
                    @php $bookingTitleFontPx = old('home_sections.'.$sectionKey.'.style.title_font_size_px', $bookingData['style']['title_font_size_px'] ?? '24'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][title_font_size_px]">
                        @foreach(range(16, 72, 2) as $px)
                            <option value="{{ $px }}" {{ (string) $bookingTitleFontPx === (string) $px ? 'selected' : '' }}>{{ $px }} px</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="text-sm text-muted-foreground">{{ __('Subtitel') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][subtitle]" value="{{ old('home_sections.'.$sectionKey.'.subtitle', $bookingData['subtitle'] ?? '') }}"></div>
                <div><label class="text-sm text-muted-foreground">{{ __('Primair kleur') }}</label><input type="color" class="kt-input mt-1 h-10 w-16 p-1" name="home_sections[{{ $sectionKey }}][style][primary_color]" value="{{ old('home_sections.'.$sectionKey.'.style.primary_color', $bookingData['style']['primary_color'] ?? \App\Services\NexaTaxiBookingPricingService::DEFAULT_BRAND_ACCENT_HEX) }}"></div>
                <div><label class="text-sm text-muted-foreground">{{ __('Actieve tab kleur') }}</label><input type="color" class="kt-input mt-1 h-10 w-16 p-1" name="home_sections[{{ $sectionKey }}][style][active_tab_color]" value="{{ old('home_sections.'.$sectionKey.'.style.active_tab_color', $bookingData['style']['active_tab_color'] ?? \App\Services\NexaTaxiBookingPricingService::DEFAULT_BRAND_ACCENT_HEX) }}"></div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Tekstgrootte tabbladen') }}</label>
                    @php $bookingTabFontPx = old('home_sections.'.$sectionKey.'.style.tab_font_size_px', $bookingData['style']['tab_font_size_px'] ?? '14'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][tab_font_size_px]">
                        @foreach(range(10, 24, 2) as $px)
                            <option value="{{ $px }}" {{ (string) $bookingTabFontPx === (string) $px ? 'selected' : '' }}>{{ $px }} px</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Tekstgrootte stapkop (Reisgegevens e.d.)') }}</label>
                    @php $bookingStepHeadingFontPx = old('home_sections.'.$sectionKey.'.style.step_heading_font_size_px', $bookingData['style']['step_heading_font_size_px'] ?? '20'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][step_heading_font_size_px]">
                        @foreach(range(16, 48, 2) as $px)
                            <option value="{{ $px }}" {{ (string) $bookingStepHeadingFontPx === (string) $px ? 'selected' : '' }}>{{ $px }} px</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Tekstgrootte veldkoppen (Waar wil je heen? e.d.)') }}</label>
                    @php $bookingFieldHeadingFontPx = old('home_sections.'.$sectionKey.'.style.field_heading_font_size_px', $bookingData['style']['field_heading_font_size_px'] ?? '16'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][field_heading_font_size_px]">
                        @foreach(range(12, 28, 2) as $px)
                            <option value="{{ $px }}" {{ (string) $bookingFieldHeadingFontPx === (string) $px ? 'selected' : '' }}>{{ $px }} px</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Zoomniveau routekaarten (reis + bevestiging)') }}</label>
                    @php $bookingRouteMapZoom = old('home_sections.'.$sectionKey.'.style.route_map_zoom', $bookingData['style']['route_map_zoom'] ?? '14'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][route_map_zoom]">
                        @for($z = 1; $z <= 21; $z++)
                            <option value="{{ $z }}" {{ (string) $bookingRouteMapZoom === (string) $z ? 'selected' : '' }}>{{ $z }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Max breedte (%)') }}</label>
                    <input type="text" class="kt-input mt-1 w-28 text-sm text-left" name="home_sections[{{ $sectionKey }}][style][container_max_width]" value="{{ old('home_sections.'.$sectionKey.'.style.container_max_width', $bookingData['style']['container_max_width'] ?? '100%') }}" placeholder="100%">
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Min. hoogte blok') }}</label>
                    <input type="text" class="kt-input mt-1 w-28 text-sm text-left" name="home_sections[{{ $sectionKey }}][style][container_min_height]" value="{{ old('home_sections.'.$sectionKey.'.style.container_min_height', $bookingData['style']['container_min_height'] ?? '') }}" placeholder="{{ __('auto') }}">
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Leeg of auto = geen minimum. Bijv. 600px of 80vh.') }}</p>
                </div>
                <div><label class="text-sm text-muted-foreground">{{ __('Border radius (px)') }}</label><input type="number" min="0" max="40" class="kt-input mt-1 w-28 text-sm" name="home_sections[{{ $sectionKey }}][style][border_radius]" value="{{ old('home_sections.'.$sectionKey.'.style.border_radius', $bookingData['style']['border_radius'] ?? 12) }}"></div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Uitlijning blok') }}</label>
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][style][align]">
                        @php $bookingAlign = old('home_sections.'.$sectionKey.'.style.align', $bookingData['style']['align'] ?? 'center'); @endphp
                        <option value="left" {{ $bookingAlign === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                        <option value="center" {{ $bookingAlign === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                        <option value="right" {{ $bookingAlign === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Aanbiedingen tonen als') }}</label>
                    @php $offerDisplayMode = old('home_sections.'.$sectionKey.'.logic.offer_display_mode', $bookingData['logic']['offer_display_mode'] ?? 'vehicle'); @endphp
                    <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][offer_display_mode]">
                        <option value="vehicle" {{ $offerDisplayMode === 'vehicle' ? 'selected' : '' }}>{{ __('Per auto') }}</option>
                        <option value="person_range" {{ $offerDisplayMode === 'person_range' ? 'selected' : '' }}>{{ __('Per aantal personen') }}</option>
                    </select>
                </div>
                <div class="flex items-center gap-3 p-2 rounded-lg">
                    @php $useEveningNightTariff = old('home_sections.'.$sectionKey.'.logic.use_evening_night_tariff', $bookingData['logic']['use_evening_night_tariff'] ?? true); @endphp
                    <input type="hidden" name="home_sections[{{ $sectionKey }}][logic][use_evening_night_tariff]" value="0">
                    <input type="checkbox" id="bookingsmodule-use-evening-night-{{ $sectionKey }}" name="home_sections[{{ $sectionKey }}][logic][use_evening_night_tariff]" value="1" class="kt-switch kt-switch-sm" {{ $useEveningNightTariff ? 'checked' : '' }}>
                    <label for="bookingsmodule-use-evening-night-{{ $sectionKey }}" class="text-sm text-muted-foreground cursor-pointer">{{ __('Avond/nacht tarief toepassen (toeslag staat bij Tarieven)') }}</label>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-5 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Staplabels (tabs)') }}">
                @foreach(['step1','step2','step3','step4','step5'] as $stepKey)
                <div>
                    <label class="text-xs text-muted-foreground">{{ __(':step label', ['step' => strtoupper($stepKey)]) }}</label>
                    <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][step_labels][{{ $stepKey }}]" value="{{ old('home_sections.'.$sectionKey.'.step_labels.'.$stepKey, $bookingData['step_labels'][$stepKey] ?? '') }}">
                </div>
                @endforeach
            </div>

            @php
                $bookingStepOrder = old('home_sections.'.$sectionKey.'.step_order', $bookingData['step_order'] ?? ['trip', 'baggage', 'offers', 'contact', 'confirm']);
                if (!is_array($bookingStepOrder)) {
                    $bookingStepOrder = ['trip', 'baggage', 'offers', 'contact', 'confirm'];
                }
                $bookingStepOptions = [
                    'trip' => __('Reisgegevens'),
                    'baggage' => __('Bagage'),
                    'offers' => __('Aanbiedingen'),
                    'contact' => __('Contactgegevens'),
                    'confirm' => __('Bevestiging'),
                ];
                $baggageStepNumber = array_search('baggage', $bookingStepOrder, true);
                $offersStepNumber = array_search('offers', $bookingStepOrder, true);
                $baggageStepNumber = $baggageStepNumber === false ? null : ($baggageStepNumber + 1);
                $offersStepNumber = $offersStepNumber === false ? null : ($offersStepNumber + 1);
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Stapvolgorde') }}">
                @for($stepPos = 0; $stepPos < 5; $stepPos++)
                    <div>
                        <label class="text-xs text-muted-foreground">{{ __('Positie :n', ['n' => $stepPos + 1]) }}</label>
                        <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][step_order][]">
                            @foreach($bookingStepOptions as $stepValue => $stepName)
                                <option value="{{ $stepValue }}" {{ (($bookingStepOrder[$stepPos] ?? '') === $stepValue) ? 'selected' : '' }}>{{ $stepName }}</option>
                            @endforeach
                        </select>
                    </div>
                @endfor
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Logica & passagiers') }}">
                <div><label class="text-xs text-muted-foreground">{{ __('Min passagiers') }}</label><input type="number" min="1" max="8" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][min_passengers]" value="{{ old('home_sections.'.$sectionKey.'.logic.min_passengers', $bookingData['logic']['min_passengers'] ?? 1) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Max passagiers') }}</label><input type="number" min="1" max="20" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][max_passengers]" value="{{ old('home_sections.'.$sectionKey.'.logic.max_passengers', $bookingData['logic']['max_passengers'] ?? 8) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Default passagiers') }}</label><input type="number" min="1" max="20" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][default_passengers]" value="{{ old('home_sections.'.$sectionKey.'.logic.default_passengers', $bookingData['logic']['default_passengers'] ?? 1) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Max tussenstops') }}</label><input type="number" min="0" max="6" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][max_stopovers]" value="{{ old('home_sections.'.$sectionKey.'.logic.max_stopovers', $bookingData['logic']['max_stopovers'] ?? 3) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Retour multiplier') }}</label><input type="number" min="1" max="3" step="0.05" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][return_price_multiplier]" value="{{ old('home_sections.'.$sectionKey.'.logic.return_price_multiplier', $bookingData['logic']['return_price_multiplier'] ?? 2) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Standaard x prijs') }}</label><input type="number" min="0.1" max="5" step="0.05" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][person_range_base_price_multiplier]" value="{{ old('home_sections.'.$sectionKey.'.logic.person_range_base_price_multiplier', $bookingData['logic']['person_range_base_price_multiplier'] ?? 1) }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Standaard x oud') }}</label><input type="number" min="1" max="5" step="0.05" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][person_range_base_old_price_multiplier]" value="{{ old('home_sections.'.$sectionKey.'.logic.person_range_base_old_price_multiplier', $bookingData['logic']['person_range_base_old_price_multiplier'] ?? 1.2) }}"></div>
                <div class="col-span-2 lg:col-span-5 mt-8 flex flex-nowrap items-center gap-x-6 gap-y-2">
                    <label class="inline-flex items-center gap-2 text-sm whitespace-nowrap pr-4"><input type="checkbox" class="kt-switch kt-switch-sm" name="home_sections[{{ $sectionKey }}][logic][return_enabled_by_default]" value="1" {{ old('home_sections.'.$sectionKey.'.logic.return_enabled_by_default', $bookingData['logic']['return_enabled_by_default'] ?? false) ? 'checked' : '' }}> {{ __('Retour standaard aan') }}</label>
                    <label class="inline-flex items-center gap-2 text-sm whitespace-nowrap"><input type="checkbox" class="kt-switch kt-switch-sm" name="home_sections[{{ $sectionKey }}][logic][skip_baggage_step]" value="1" {{ old('home_sections.'.$sectionKey.'.logic.skip_baggage_step', $bookingData['logic']['skip_baggage_step'] ?? false) ? 'checked' : '' }}> {{ __('Bagage overslaan') }}</label>
                </div>
            </div>

            <div class="p-3 border border-border rounded-lg space-y-3">
                <h4 class="text-sm font-medium">{{ __('Bagage → bus/van') }}</h4>
                <p class="text-xs text-muted-foreground">{{ __('Welke combinatie nog in een normale taxi past, stel je in bij het menu Bagage. Dat geldt voor alle tenants, de website en de app. Dit vinkje zet alleen de omzetting naar bus/van aan of uit.') }}</p>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                    <label class="inline-flex items-center gap-2 text-sm md:col-span-2 lg:col-span-4">
                        <input type="checkbox" class="kt-switch kt-switch-sm" name="home_sections[{{ $sectionKey }}][logic][baggage_van_upgrade_enabled]" value="1" {{ old('home_sections.'.$sectionKey.'.logic.baggage_van_upgrade_enabled', $bookingData['logic']['baggage_van_upgrade_enabled'] ?? true) ? 'checked' : '' }}>
                        {{ __('Automatisch bus/van bij te veel bagage') }}
                    </label>
                    <div>
                        <label class="text-xs text-muted-foreground">{{ __('Max eenheden auto') }}</label>
                        <input type="number" min="0" max="50" step="1" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][baggage_car_max_units]" value="{{ old('home_sections.'.$sectionKey.'.logic.baggage_car_max_units', $bookingData['logic']['baggage_car_max_units'] ?? 4) }}">
                    </div>
                    <div>
                        <label class="text-xs text-muted-foreground">{{ __('Personenrange bus/van') }}</label>
                        <select class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][logic][baggage_upgrade_person_range]">
                            @foreach($offerPersonRangeOptions as $rangeValue => $rangeLabel)
                                @if($rangeValue !== '')
                                <option value="{{ $rangeValue }}" {{ old('home_sections.'.$sectionKey.'.logic.baggage_upgrade_person_range', $bookingData['logic']['baggage_upgrade_person_range'] ?? '5-8') === $rangeValue ? 'selected' : '' }}>{{ $rangeLabel }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-xs text-muted-foreground">{{ __('Melding op aanbiedingen-stap') }}</label>
                        <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][texts][baggage_van_upgrade_message]" value="{{ old('home_sections.'.$sectionKey.'.texts.baggage_van_upgrade_message', $bookingData['texts']['baggage_van_upgrade_message'] ?? 'Vanwege de hoeveelheid bagage tonen we bus- of van-aanbiedingen.') }}">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-4 gap-3 p-3 border border-border rounded-lg" data-panel-title="{{ __('Teksten & placeholders') }}">
                <div><label class="text-xs text-muted-foreground">{{ __('Placeholder ophaaladres') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][texts][pickup_placeholder]" value="{{ old('home_sections.'.$sectionKey.'.texts.pickup_placeholder', $bookingData['texts']['pickup_placeholder'] ?? '') }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Placeholder afzetadres') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][texts][dropoff_placeholder]" value="{{ old('home_sections.'.$sectionKey.'.texts.dropoff_placeholder', $bookingData['texts']['dropoff_placeholder'] ?? '') }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Tekst personenkaart') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][texts][person_range_feature_text]" value="{{ old('home_sections.'.$sectionKey.'.texts.person_range_feature_text', $bookingData['texts']['person_range_feature_text'] ?? 'Tarief op basis van aantal personen') }}"></div>
                <div><label class="text-xs text-muted-foreground">{{ __('Submit knoptekst') }}</label><input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][texts][submit_button_text]" value="{{ old('home_sections.'.$sectionKey.'.texts.submit_button_text', $bookingData['texts']['submit_button_text'] ?? '') }}"></div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between"><h4 class="text-sm font-medium" data-step-heading data-step-key="baggage" data-step-heading-base="{{ __('Bagage-items') }}">{{ __('Bagage-items') }} ({{ __('Stap') }} {{ $baggageStepNumber ?? '—' }})</h4><button type="button" class="kt-btn kt-btn-xs kt-btn-outline nexataxi-booking-item-add" data-list="baggage" data-section-key="{{ $sectionKey }}">{{ __('+ item') }}</button></div>
                <div class="space-y-2 nexataxi-booking-list" data-list="baggage" data-section-key="{{ $sectionKey }}">
                    @foreach(($bookingData['baggage_items'] ?? []) as $i => $row)
                    <div class="grid w-full gap-2 items-end border border-border rounded p-2 nexataxi-booking-row" data-list="baggage" style="grid-template-columns: minmax(0, 1fr) minmax(0, 2.2fr) minmax(0, 2.2fr) minmax(0, 1fr) minmax(0, 0.6fr) minmax(0, 0.6fr) auto;">
                        <div><label class="text-xs">{{ __('Key') }}</label><input class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][key]" value="{{ $row['key'] ?? '' }}"></div>
                        <div><label class="text-xs">{{ __('Titel') }}</label><input class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][title]" value="{{ $row['title'] ?? '' }}"></div>
                        <div><label class="text-xs">{{ __('Subtitel') }}</label><input class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][subtitle]" value="{{ $row['subtitle'] ?? '' }}"></div>
                        <div>
                            <label class="text-xs">{{ __('Prijs') }}</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">€</span>
                                <input type="number" min="0" step="0.01" class="kt-input w-full text-sm pl-6" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][price]" value="{{ $row['price'] ?? 0 }}">
                            </div>
                        </div>
                        <div><label class="text-xs">{{ __('Max') }}</label><input type="number" min="0" max="20" class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][max_qty]" value="{{ $row['max_qty'] ?? 4 }}"></div>
                        <div><label class="text-xs">{{ __('Eenheden') }}</label><input type="number" min="0" max="10" step="0.5" class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][baggage_items][{{ $i }}][baggage_units]" value="{{ $row['baggage_units'] ?? 1 }}" title="{{ __('Telt mee voor de kofferbak. 2 is één grote koffer, 0 is cabine.') }}"></div>
                        <div class="nexataxi-booking-item-remove-wrap"><button type="button" class="nexataxi-booking-item-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><i class="ki-filled ki-trash" aria-hidden="true"></i></button></div>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between"><h4 class="text-sm font-medium">{{ __('Speciale bagage') }}</h4><button type="button" class="kt-btn kt-btn-xs kt-btn-outline nexataxi-booking-item-add" data-list="special" data-section-key="{{ $sectionKey }}">{{ __('+ item') }}</button></div>
                <div class="space-y-2 nexataxi-booking-list" data-list="special" data-section-key="{{ $sectionKey }}">
                    @foreach(($bookingData['special_items'] ?? []) as $i => $row)
                    <div class="grid w-full gap-2 items-end border border-border rounded p-2 nexataxi-booking-row" data-list="special" style="grid-template-columns: minmax(0, 1.1fr) minmax(0, 3fr) minmax(0, 1.1fr) minmax(0, 0.7fr) minmax(0, 0.7fr) auto;">
                        <div><label class="text-xs">{{ __('Key') }}</label><input class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][special_items][{{ $i }}][key]" value="{{ $row['key'] ?? '' }}"></div>
                        <div><label class="text-xs">{{ __('Titel') }}</label><input class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][special_items][{{ $i }}][title]" value="{{ $row['title'] ?? '' }}"></div>
                        <div>
                            <label class="text-xs">{{ __('Prijs') }}</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">€</span>
                                <input type="number" min="0" step="0.01" class="kt-input w-full text-sm pl-6" name="home_sections[{{ $sectionKey }}][special_items][{{ $i }}][price]" value="{{ $row['price'] ?? 0 }}">
                            </div>
                        </div>
                        <div><label class="text-xs">{{ __('Max') }}</label><input type="number" min="0" max="20" class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][special_items][{{ $i }}][max_qty]" value="{{ $row['max_qty'] ?? 4 }}"></div>
                        <div><label class="text-xs">{{ __('Eenheden') }}</label><input type="number" min="0" max="10" step="0.5" class="kt-input w-full text-sm" name="home_sections[{{ $sectionKey }}][special_items][{{ $i }}][baggage_units]" value="{{ $row['baggage_units'] ?? 1 }}"></div>
                        <div class="nexataxi-booking-item-remove-wrap"><button type="button" class="nexataxi-booking-item-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><i class="ki-filled ki-trash" aria-hidden="true"></i></button></div>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between"><h4 class="text-sm font-medium" data-step-heading data-step-key="offers" data-step-heading-base="{{ __('Aanbiedingen') }}">{{ __('Aanbiedingen') }} ({{ __('Stap') }} {{ $offersStepNumber ?? '—' }})</h4><button type="button" class="kt-btn kt-btn-xs kt-btn-outline nexataxi-booking-item-add" data-list="offers" data-section-key="{{ $sectionKey }}">{{ __('+ kaart') }}</button></div>
                <div class="space-y-2 nexataxi-booking-list" data-list="offers" data-section-key="{{ $sectionKey }}">
                    @foreach(($bookingData['offers'] ?? []) as $i => $row)
                    <div class="overflow-x-auto">
                    <div class="grid gap-x-2 gap-y-1 items-center border border-border rounded p-2 nexataxi-booking-row" data-list="offers" style="min-width: 800px; grid-template-columns: minmax(56px, 0.6fr) minmax(100px, 1.6fr) minmax(115px, 1.2fr) minmax(100px, 1.2fr) minmax(115px, 1.3fr) minmax(56px, 0.55fr) minmax(56px, 0.55fr) auto;">
                        <label class="text-xs text-muted-foreground">ID</label>
                        <label class="text-xs text-muted-foreground">{{ __('Titel') }}</label>
                        <label class="text-xs text-muted-foreground">{{ __('Badge') }}</label>
                        <label class="text-xs text-muted-foreground">{{ __('Personen') }}</label>
                        <label class="text-xs text-muted-foreground">{{ __('Voertuig') }}</label>
                        <label class="text-xs text-muted-foreground">{{ __('x prijs') }}</label>
                        <label class="text-xs text-muted-foreground">{{ __('x oud') }}</label>
                        <div class="nexataxi-booking-item-remove-spacer" aria-hidden="true"></div>
                        <div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][id]" value="{{ $row['id'] ?? '' }}"></div>
                        <div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][title]" value="{{ $row['title'] ?? '' }}"></div>
                        <div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][badge]" value="{{ $row['badge'] ?? '' }}"></div>
                        <div class="min-w-0"><select class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][person_range]">@foreach($offerPersonRangeOptions as $rangeValue => $rangeLabel)<option value="{{ $rangeValue }}" {{ ($row['person_range'] ?? '') === $rangeValue ? 'selected' : '' }}>{{ $rangeLabel }}</option>@endforeach</select></div>
                        <div class="min-w-0"><select class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][vehicle_id]"><option value="">{{ __('Automatisch') }}</option>@foreach($bookingVehicles as $vehicle)<option value="{{ $vehicle['id'] }}" data-person-range="{{ e($vehicle['person_range'] ?? '') }}" {{ (int)($row['vehicle_id'] ?? 0) === (int)$vehicle['id'] ? 'selected' : '' }}>{{ $vehicle['name'] }}</option>@endforeach</select></div>
                        <div class="min-w-0"><input type="number" min="0.1" step="0.05" class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][price_multiplier]" value="{{ $row['price_multiplier'] ?? 1 }}"></div>
                        <div class="min-w-0"><input type="number" min="1" step="0.05" class="kt-input w-full min-w-0 text-sm" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][old_price_multiplier]" value="{{ $row['old_price_multiplier'] ?? 1.2 }}"></div>
                        <div class="nexataxi-booking-item-remove-wrap self-end"><button type="button" class="nexataxi-booking-item-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><i class="ki-filled ki-trash" aria-hidden="true"></i></button></div>
                        <div class="min-w-0" style="grid-column: 1 / -1;"><label class="text-xs text-muted-foreground block">{{ __('Features (1 per regel)') }}</label><textarea class="kt-input w-full min-w-0 text-sm pt-1" rows="2" name="home_sections[{{ $sectionKey }}][offers][{{ $i }}][features_text]">{{ implode("\n", $row['features'] ?? []) }}</textarea></div>
                    </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    @elseif($sectionKey === 'component:website.nexa_modules_overview')
            @php
                $modulesData = $sections[$sectionKey] ?? [];
                $modulesItems = isset($modulesData['items']) && is_array($modulesData['items']) ? array_values($modulesData['items']) : [];
                $nexaHeroiconsRaw = config('heroicons.icons', []);
                $nexaHeroiconKeys = is_array($nexaHeroiconsRaw) ? array_keys($nexaHeroiconsRaw) : [];
                sort($nexaHeroiconKeys, SORT_STRING);
                $nexaHeroiconOptions = [];
                foreach ($nexaHeroiconKeys as $hk) {
                    $def = $nexaHeroiconsRaw[$hk] ?? null;
                    if (! is_array($def)) {
                        continue;
                    }
                    $svg = (string) ($def['svg'] ?? '');
                    if ($svg === '') {
                        continue;
                    }
                    $nexaHeroiconOptions[] = [
                        'key' => (string) $hk,
                        'label' => __((string) ($def['label'] ?? $hk)),
                        'svg' => $svg,
                    ];
                }
                usort($nexaHeroiconOptions, static function (array $a, array $b): int {
                    $cmp = strcasecmp($a['label'], $b['label']);
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    return strcmp($a['key'], $b['key']);
                });
                $resolveNexaModuleHeroiconKey = static function (?string $rawIcon) use ($nexaHeroiconKeys): string {
                    $icon = trim((string) $rawIcon);
                    $legacyMap = [
                        'users' => 'user-group',
                        'car' => 'truck',
                        'wrench' => 'cog-6-tooth',
                        'bulb' => 'light-bulb',
                        'lightning' => 'bolt',
                    ];
                    if ($icon !== '' && isset($legacyMap[$icon])) {
                        $icon = $legacyMap[$icon];
                    }
                    if ($icon !== '' && in_array($icon, $nexaHeroiconKeys, true)) {
                        return $icon;
                    }

                    return 'user-group';
                };
                $defaultModuleItems = [
                    [
                        'name' => 'NEXA Skillmatching',
                        'description' => 'AI-gestuurde vacature-matching, kandidaatbeheer en sollicitatieflow. Van publicatie tot plaatsing in een gestroomlijnd proces.',
                        'features' => ['Vacaturebeheer met branches en functies', 'Kandidaat-pipeline en interviews', 'AI-matching op skills, locatie en ervaring'],
                        'badge' => 'Beschikbaar',
                        'badge_variant' => 'available',
                        'icon' => 'user-group',
                    ],
                    [
                        'name' => 'NEXA Taxi',
                        'description' => 'Compleet ritbeheer voor taxi- en vervoersbedrijven. Van boeking tot facturatie, met voertuig- en tarievenbeheer.',
                        'features' => ['Voertuigbeheer met foto\'s en kenmerken', 'Ritaanvragen en boekingen', 'Flexibele tarieven per voertuigtype'],
                        'badge' => 'Beschikbaar',
                        'badge_variant' => 'available',
                        'icon' => 'truck',
                    ],
                    [
                        'name' => 'NEXA Garage',
                        'description' => 'Werkplaatsbeheer voor garages en autobedrijven. Werkorders, planning, onderdelen en klantcommunicatie.',
                        'features' => ['Werkorderbeheer en planning', 'Voertuighistorie per klant', 'Onderdelenvoorraad en leveranciers'],
                        'badge' => 'Binnenkort',
                        'badge_variant' => 'soon',
                        'icon' => 'cog-6-tooth',
                    ],
                ];
                if (count($modulesItems) < 3) {
                    $modulesItems = array_merge($modulesItems, array_slice($defaultModuleItems, count($modulesItems)));
                }
            @endphp
    <div class="kt-card home-section-card home-section-card--component home-section-card--module @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--footer flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ __('NEXA modules overzicht (Algemeen)') }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Component van pagina verwijderen') }}" aria-label="{{ __('Component verwijderen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
            </div>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Boventitel') }}</label>
                    <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][eyebrow]" value="{{ old('home_sections.'.$sectionKey.'.eyebrow', $modulesData['eyebrow'] ?? 'Onze modules') }}">
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Titel') }}</label>
                    <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][title]" value="{{ old('home_sections.'.$sectionKey.'.title', $modulesData['title'] ?? 'Alles wat uw bedrijf nodig heeft') }}">
                </div>
                <div>
                    <label class="text-sm text-muted-foreground">{{ __('Subtitel') }}</label>
                    <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][subtitle]" value="{{ old('home_sections.'.$sectionKey.'.subtitle', $modulesData['subtitle'] ?? 'Elke module werkt standalone of in combinatie. Installeer alleen wat u nodig heeft.') }}">
                </div>
                <div>
                    @php $modulesWidth = (int) old('home_sections.'.$sectionKey.'.width_percent', $modulesData['width_percent'] ?? 100); $modulesWidth = max(30, min(100, $modulesWidth)); @endphp
                    <label class="text-sm text-muted-foreground" for="nexa-modules-{{ $sectionKey }}-width-percent">{{ __('Blokbreedte') }}</label>
                    <select id="nexa-modules-{{ $sectionKey }}-width-percent" name="home_sections[{{ $sectionKey }}][width_percent]" class="kt-input mt-1 w-full text-sm">
                        @foreach([100, 90, 80, 70, 60, 50, 40, 30] as $pct)
                            <option value="{{ $pct }}" {{ $modulesWidth === $pct ? 'selected' : '' }}>{{ $pct }}%</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">{{ __('Breedte van dit blok ten opzichte van de pagina.') }}</p>
                </div>
            </div>

            @foreach($modulesItems as $i => $item)
                @php
                    $nexaIconFromOld = old('home_sections.'.$sectionKey.'.items.'.$i.'.icon');
                    $nexaResolvedIconKey = $resolveNexaModuleHeroiconKey(is_string($nexaIconFromOld) ? $nexaIconFromOld : (isset($item['icon']) ? (string) $item['icon'] : null));
                    $nexaSelectedHeroicon = $nexaHeroiconsRaw[$nexaResolvedIconKey] ?? ($nexaHeroiconsRaw['user-group'] ?? null);
                    $nexaSelectedHeroiconLabel = is_array($nexaSelectedHeroicon) ? (string) ($nexaSelectedHeroicon['label'] ?? $nexaResolvedIconKey) : $nexaResolvedIconKey;
                    $nexaSelectedHeroiconSvg = is_array($nexaSelectedHeroicon) ? (string) ($nexaSelectedHeroicon['svg'] ?? '') : '';
                @endphp
                <div class="border border-border rounded-lg p-3 space-y-3">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h4 class="text-sm font-medium">{{ __('Moduleblok :n', ['n' => $i + 1]) }}</h4>
                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                            <label class="text-xs text-muted-foreground whitespace-nowrap">{{ __('Badge stijl') }}</label>
                            <select name="home_sections[{{ $sectionKey }}][items][{{ $i }}][badge_variant]" class="kt-input w-32 text-sm">
                                <option value="available" {{ ($item['badge_variant'] ?? 'available') === 'available' ? 'selected' : '' }}>{{ __('Beschikbaar') }}</option>
                                <option value="soon" {{ ($item['badge_variant'] ?? '') === 'soon' ? 'selected' : '' }}>{{ __('Binnenkort') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="text-xs text-muted-foreground">{{ __('Icoon (heroicons)') }}</label>
                        <input type="hidden" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][icon]" value="{{ $nexaResolvedIconKey }}" data-nexa-module-icon-input="1">
                        <details class="nexa-module-icon-details group mt-1 rounded-lg border border-border bg-background">
                            <summary class="list-none cursor-pointer select-none px-3 py-2 flex items-center justify-between gap-3 hover:bg-muted/40 rounded-lg">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="nexa-module-icon-summary-preview inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md border border-border bg-muted/30 text-foreground" aria-hidden="true">
                                        @if($nexaSelectedHeroiconSvg !== '')
                                            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">{!! $nexaSelectedHeroiconSvg !!}</svg>
                                        @endif
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-sm font-medium truncate"><span class="nexa-module-icon-summary-label">{{ $nexaSelectedHeroiconLabel }}</span></div>
                                        <div class="text-xs text-muted-foreground truncate"><span class="font-mono nexa-module-icon-summary-key">{{ $nexaResolvedIconKey }}</span></div>
                                    </div>
                                </div>
                                <span class="text-xs text-muted-foreground shrink-0">{{ __('Kiezen…') }}</span>
                            </summary>
                            <div class="p-2 border-t border-border max-h-64 overflow-y-auto">
                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2">
                                    @foreach($nexaHeroiconOptions as $opt)
                                        @php $isSelected = $opt['key'] === $nexaResolvedIconKey; @endphp
                                        <button type="button" class="nexa-heroicon-option flex items-center gap-2 rounded-md border px-2 py-2 text-left text-xs transition-colors {{ $isSelected ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/40' }}" data-heroicon-key="{{ $opt['key'] }}" data-heroicon-label="{{ e($opt['label']) }}" data-heroicon-svg="{{ e($opt['svg']) }}" aria-pressed="{{ $isSelected ? 'true' : 'false' }}">
                                            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-border bg-background text-foreground" aria-hidden="true">
                                                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">{!! $opt['svg'] !!}</svg>
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block font-medium leading-snug truncate">{{ $opt['label'] }}</span>
                                                <span class="block font-mono text-[10px] text-muted-foreground truncate">{{ $opt['key'] }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="text-sm text-muted-foreground">{{ __('Naam') }}</label>
                            <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][name]" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.name', $item['name'] ?? '') }}">
                        </div>
                        <div>
                            <label class="text-sm text-muted-foreground">{{ __('Badge tekst') }}</label>
                            <input type="text" class="kt-input mt-1 w-full text-sm" name="home_sections[{{ $sectionKey }}][items][{{ $i }}][badge]" value="{{ old('home_sections.'.$sectionKey.'.items.'.$i.'.badge', $item['badge'] ?? '') }}" placeholder="Beschikbaar of Binnenkort">
                        </div>
                    </div>
                    <div>
                        <label class="text-sm text-muted-foreground">{{ __('Beschrijving') }}</label>
                        @include('admin.website-pages.partials.flowbite-wysiwyg', [
                            'editorId' => 'home-' . $sectionKey . '-nexa-module-' . $i . '-description',
                            'name' => 'home_sections['.$sectionKey.'][items]['.$i.'][description]',
                            'value' => old('home_sections.'.$sectionKey.'.items.'.$i.'.description', $item['description'] ?? ''),
                            'placeholder' => __('Beschrijving van dit moduleblok...'),
                            'textareaId' => 'home-' . $sectionKey . '-nexa-module-' . $i . '-description',
                        ])
                    </div>
                    @php
                        $featuresFromOld = old('home_sections.'.$sectionKey.'.items.'.$i.'.features');
                        if (is_array($featuresFromOld)) {
                            $featuresRows = array_values(array_filter(array_map(function ($row) {
                                if (!is_array($row)) return '';
                                return trim((string) ($row['text'] ?? ''));
                            }, $featuresFromOld), fn ($v) => $v !== ''));
                        } else {
                            $featuresRows = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($item['features'] ?? [])), fn ($v) => $v !== ''));
                        }
                        if (empty($featuresRows)) {
                            $featuresRows = [''];
                        }
                    @endphp
                    <div>
                        <label class="text-sm text-muted-foreground">{{ __('Features') }}</label>
                        <div class="mt-2 space-y-2 nexa-module-features-list" data-features-list data-section-key="{{ $sectionKey }}" data-item-index="{{ $i }}">
                            @foreach($featuresRows as $featureIndex => $featureText)
                                <div class="flex items-center gap-2 nexa-feature-row" data-feature-row>
                                    <span class="text-emerald-500 text-sm font-semibold shrink-0" title="{{ __('Wordt met vinkje getoond op de website') }}">✓</span>
                                    <input type="text"
                                           class="kt-input w-full text-sm"
                                           name="home_sections[{{ $sectionKey }}][items][{{ $i }}][features][{{ $featureIndex }}][text]"
                                           value="{{ $featureText }}"
                                           placeholder="{{ __('Feature tekst') }}">
                                    <button type="button"
                                            class="kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive nexa-feature-remove"
                                            title="{{ __('Feature verwijderen') }}"
                                            aria-label="{{ __('Feature verwijderen') }}"
                                            data-feature-remove>
                                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                                    </button>
                                </div>
                            @endforeach
                        </div>
                        <button type="button"
                                class="kt-btn kt-btn-xs kt-btn-outline mt-2"
                                data-feature-add
                                data-section-key="{{ $sectionKey }}"
                                data-item-index="{{ $i }}">
                            {{ __('+ Feature toevoegen') }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @elseif($sectionKey === 'component:website.google_reviews' || $sectionKey === 'component:nexa.google_reviews')
        @include('admin.website-pages.partials.home-section-google-reviews-component')
    @elseif(str_starts_with(strtolower($sectionKey ?? ''), 'component:'))
            @php
                $rawCompId = $componentService::componentIdFromKey($sectionKey);
                $compId = $rawCompId !== null ? trim(ltrim((string)$rawCompId, ':')) : '';
                $comp = $compId !== '' ? $componentService->getById($compId) : null;
                $displayName = ($comp && isset($comp->name) && trim((string)$comp->name) !== '') ? trim($comp->name) : 'Recente Vacatures';
                $themeNameLabel = ($comp && isset($comp->theme_name) && trim((string) $comp->theme_name) !== '') ? trim((string) $comp->theme_name) : '';
                if ($themeNameLabel !== '') {
                    $componentTitle = $displayName.' (Thema: '.$themeNameLabel.')';
                } else {
                    $moduleLabel = ($comp && isset($comp->module_name) && trim((string)$comp->module_name) !== '') ? (trim(explode(' ', (string)$comp->module_name)[0] ?? '') ?: trim($comp->module_name)) : 'Nexa';
                    $componentTitle = $displayName . ' (' . $moduleLabel . ')';
                }
            @endphp
    <div class="kt-card home-section-card home-section-card--component home-section-card--module @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header home-section-header--component flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title">{{ $componentTitle }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][{{ $sectionKey }}]" id="visibility-{{ $sectionKey }}" value="{{ $vis('') ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-{{ $sectionKey }}" title="{{ $vis('') ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">@if($vis(''))<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Component van pagina verwijderen') }}" aria-label="{{ __('Component verwijderen') }}">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
        @if($comp && !empty($comp->description))
        <div class="home-section-card-body home-section-component-hint">
            <p class="text-sm text-muted-foreground leading-relaxed">{{ $comp->description }}</p>
        </div>
        @endif
        @if($comp && !empty($comp->theme_slug))
            @include('admin.website-pages.partials.home-section-theme-component-fields', ['comp' => $comp, 'compId' => $compId, 'sectionKey' => $sectionKey, 'sectionData' => $sectionData])
        @endif
    </div>
    @else
    {{-- Onbekende of dynamische sectie (bijv. hero_2): toon generieke kaart zodat volgorde zichtbaar blijft --}}
    <div class="kt-card home-section-card @if($isCardCollapsed) home-section-card--collapsed @endif" data-section="{{ $sectionKey }}">
        <div class="kt-card-header home-section-header flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title text-muted-foreground">{{ __('Sectie: :key', ['key' => $sectionKey]) }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
    </div>
    @endif
    @endforeach
</div>{{-- /#home-sections-sortable --}}
<template id="home-section-component-card-template">
    <div class="kt-card home-section-card home-section-card--component home-section-card--module" data-section="">
        <div class="kt-card-header home-section-header home-section-header--footer flex items-center justify-between gap-2">
            <span class="home-section-drag-handle cursor-grab active:cursor-grabbing touch-none p-1 -ml-1 rounded text-muted-foreground hover:text-foreground" title="{{ __('Sleep om volgorde te wijzigen') }}" aria-label="{{ __('Volgorde wijzigen') }}"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>
            <h3 class="kt-card-title component-card-title">{{ __('Component') }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" class="home-section-component-visibility-input" value="1" autocomplete="off">
                <button type="button" class="section-visibility-toggle home-section-component-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="" title="{{ __('Verbergen op website') }}" aria-label="{{ __('Zichtbaarheid') }}"><svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg></button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}"><svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg></button>
                <button type="button" class="home-section-component-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-destructive" title="{{ __('Component van pagina verwijderen') }}" aria-label="{{ __('Component verwijderen') }}">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                </button>
            </div>
        </div>
    </div>
</template>

<div class="space-y-6 mt-6">
    <div class="kt-card home-section-card home-section-card--no-drag @if($isFooterCollapsed) home-section-card--collapsed @endif" data-section="footer">
        <div class="kt-card-header home-section-header home-section-header--footer flex items-center justify-between gap-2">
            <h3 class="kt-card-title">{{ __('Footer (bovenste blok)') }}</h3>
            <div class="flex items-center gap-1 shrink-0">
                <input type="hidden" name="home_sections[visibility][footer]" id="visibility-footer" value="{{ ($visibility['footer'] ?? true) ? '1' : '0' }}">
                <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" data-target="visibility-footer" title="{{ ($visibility['footer'] ?? true) ? __('Verbergen op website') : __('Tonen op website') }}" aria-label="{{ __('Zichtbaarheid') }}">
                    @if($visibility['footer'] ?? true)
                    <svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    @else
                    <svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>
                    @endif
                </button>
                <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                    <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                </button>
            </div>
        </div>
        @if($isNonHomePage ?? false)
        <div class="flex items-center gap-3 p-3 mx-4 mt-3 rounded-lg border border-border bg-muted/20 flex-shrink-0" id="footer-inherit-from-home-row" data-field-panel-skip="1">
            <input type="hidden" name="home_sections[footer][inherit_from_home]" value="0">
            <input type="checkbox" name="home_sections[footer][inherit_from_home]" id="footer-inherit-from-home" value="1" class="kt-switch kt-switch-sm"
                {{ old('home_sections.footer.inherit_from_home', $footer['inherit_from_home'] ?? false) ? 'checked' : '' }}
                data-toggle-target="footer-config-content">
            <label for="footer-inherit-from-home" class="text-sm font-medium text-secondary-foreground cursor-pointer whitespace-nowrap shrink-0">{{ __('Overnemen van Home') }}</label>
            <span class="text-xs text-muted-foreground">{{ __('Als aan: de footer van de Home-pagina wordt op deze pagina getoond; onderstaande instellingen worden verborgen.') }}</span>
        </div>
        @endif
        <div class="home-section-card-body kt-card-table p-4 space-y-4">
            <div id="footer-config-content" class="space-y-6 home-section-panelize-children {{ ($isNonHomePage ?? false) && old('home_sections.footer.inherit_from_home', $footer['inherit_from_home'] ?? false) ? 'hidden' : '' }}">
            @php
                $footerLogoUrl = old('home_sections.footer.logo_url', $footer['logo_url'] ?? '');
                $footerLogoPreviewUrl = $footerLogoUrl ?: (app(\App\Services\WebsiteBuilderService::class)->getSiteBranding()['logo_url'] ?? '');
                $footerLogoHeight = (int) old('home_sections.footer.logo_height', $footer['logo_height'] ?? 12);
                if ($footerLogoHeight < 12 || $footerLogoHeight > 30) $footerLogoHeight = 12;
            @endphp
            <div class="space-y-4" data-panel-title="{{ __('Footer-logo') }}">
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">Footer-logo</label>
                    <input type="hidden" name="home_sections[visibility][footer_logo]" id="visibility-footer_logo" value="{{ ($visibility['footer_logo'] ?? true) ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_logo" aria-label="{{ __('Logo tonen/verbergen') }}">@if($visibility['footer_logo'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                <p class="text-xs text-muted-foreground mb-2">{{ __('Laat leeg om het logo uit Algemene instellingen te gebruiken.') }}</p>
                <div class="flex flex-col w-full min-w-0 gap-2 sm:flex-row sm:flex-wrap sm:items-start">
                    <div class="shrink-0 flex flex-col items-center">
                        <img alt="{{ __('Footer logo') }}" id="footer-logo-preview" class="w-auto border border-border rounded object-contain {{ $footerLogoPreviewUrl ? '' : 'hidden' }}" style="max-height: 80px;"
                             src="{{ $footerLogoPreviewUrl ? $imagePreviewUrl($footerLogoPreviewUrl) : '' }}">
                        <button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="footer-logo-url" data-preview-id="footer-logo-preview" title="{{ __('Logo verwijderen') }}" aria-label="{{ __('Logo verwijderen') }}"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg></button>
                    </div>
                    <div class="flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30 w-full min-w-0 max-w-full sm:max-w-[500px] min-h-[130px] flex-1" id="footer-logo-upload-area">
                        <div class="flex flex-col place-items-center place-content-center text-center w-full">
                            <div class="flex items-center mb-2.5">
                                <div class="relative size-11 shrink-0">
                                    <i class="ki-filled ki-picture text-2xl text-primary"></i>
                                </div>
                            </div>
                            <a class="text-mono text-xs font-medium hover:text-primary mb-px cursor-pointer" id="footer-logo-upload-link">{!! __('Klik of Sleep &amp; Drop') !!}</a>
                            <span class="text-xs text-muted-foreground">{{ __('SVG, PNG, JPG (max. 2MB)') }}</span>
                        </div>
                    </div>
                    <input type="file" id="footer-logo-input" accept="image/svg+xml,image/png,image/jpeg,image/jpg,image/gif" class="hidden">
                </div>
                <input type="hidden" name="home_sections[footer][logo_url]" id="footer-logo-url" value="{{ $footerLogoUrl }}">
            </div>
            <div class="flex flex-col w-full min-w-0 gap-4 sm:flex-row sm:flex-wrap sm:items-end">
                <div class="w-full min-w-0 sm:w-auto">
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Logo-hoogte (px)') }}</label>
                    <select name="home_sections[footer][logo_height]" id="footer-logo-height" class="kt-input w-full sm:w-32">
                        @foreach([12, 14, 16, 18, 20, 22, 24, 26, 28, 30] as $px)
                            <option value="{{ $px }}" {{ $footerLogoHeight === $px ? 'selected' : '' }}>{{ $px }}px</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-full min-w-0 sm:w-auto">
                    <label class="block text-sm font-medium text-secondary-foreground mb-1">Logo-uitlijning</label>
                    <select name="home_sections[footer][logo_align]" id="footer-logo-align" class="kt-input w-full sm:w-40">
                        @php $footerLogoAlign = old('home_sections.footer.logo_align', $footer['logo_align'] ?? 'left'); @endphp
                        <option value="left" {{ $footerLogoAlign === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                        <option value="center" {{ $footerLogoAlign === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                        <option value="right" {{ $footerLogoAlign === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Logo alt-tekst') }}</label>
                <input type="text" name="home_sections[footer][logo_alt]" class="kt-input home-section-input-400" value="{{ old('home_sections.footer.logo_alt', $footer['logo_alt'] ?? '') }}" placeholder="Bijv. Nexa Skillmatching">
            </div>
            </div>
            <div class="row-visibility-row" data-panel-title="{{ __('Footer-kaart (Google Maps)') }}">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Footer-kaart (Google Maps)') }}</label>
                    <input type="hidden" name="home_sections[visibility][footer_map]" id="visibility-footer_map" value="{{ ($visibility['footer_map'] ?? true) ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_map" aria-label="{{ __('Kaart tonen/verbergen') }}">@if($visibility['footer_map'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                @php
                    $mapCityOnly = (bool) old('home_sections.footer.map_city_only', $footer['map_city_only'] ?? false);
                @endphp
                <p class="text-xs text-muted-foreground mb-2">{{ __('Vul postcode en huisnummer in en klik op Zoeken, of kies "Alleen plaats invoeren". Plaats de kaart links of rechts (helft van de pagina) of onder de links (volle breedte; social media komt daaronder).') }}</p>
                <div class="flex items-center gap-2 mb-3">
                    <input type="hidden" name="home_sections[footer][map_city_only]" value="0">
                    <input type="checkbox"
                           name="home_sections[footer][map_city_only]"
                           id="footer-map-city-only"
                           class="kt-switch kt-switch-sm"
                           value="1"
                           {{ $mapCityOnly ? 'checked' : '' }}>
                    <label for="footer-map-city-only" class="text-sm font-medium text-secondary-foreground cursor-pointer">{{ __('Alleen plaats invoeren') }}</label>
                </div>
                <div class="flex flex-wrap items-start gap-6 w-full">
                    <div class="flex-1 min-w-0 w-full space-y-2">
                        <div class="flex flex-col w-full min-w-0 gap-3 sm:flex-row sm:flex-wrap sm:items-end mb-2">
                            <div>
                                <label class="block text-xs text-muted-foreground mb-1">{{ __('Postcode') }}</label>
                                <input type="text" name="home_sections[footer][map_postcode]" id="footer-map-postcode" class="kt-input w-24" value="{{ old('home_sections.footer.map_postcode', $footer['map_postcode'] ?? '') }}" placeholder="1234AB" maxlength="7" style="text-transform: uppercase;" {{ $mapCityOnly ? 'disabled' : '' }}>
                            </div>
                            <div>
                                <label class="block text-xs text-muted-foreground mb-1">{{ __('Huisnummer') }}</label>
                                <input type="text" name="home_sections[footer][map_huisnummer]" id="footer-map-huisnummer" class="kt-input w-20" value="{{ old('home_sections.footer.map_huisnummer', $footer['map_huisnummer'] ?? '') }}" placeholder="1" {{ $mapCityOnly ? 'disabled' : '' }}>
                            </div>
                            <button type="button" id="footer-map-lookup-btn" class="kt-btn kt-btn-sm kt-btn-outline" {{ $mapCityOnly ? 'disabled' : '' }}>{{ __('Zoeken') }}</button>
                        </div>
                        <div class="flex flex-col w-full min-w-0 gap-3 sm:flex-row sm:flex-wrap mb-2">
                            <div class="w-full min-w-0 sm:flex-1">
                                <label class="block text-xs text-muted-foreground mb-1">{{ __('Straat') }}</label>
                                <input type="text" name="home_sections[footer][map_street]" id="footer-map-street" class="kt-input w-full" value="{{ old('home_sections.footer.map_street', $footer['map_street'] ?? '') }}" readonly>
                            </div>
                            <div class="w-full min-w-0 sm:flex-1">
                                <label class="block text-xs text-muted-foreground mb-1">{{ __('Plaats') }}</label>
                                <input type="text" name="home_sections[footer][map_city]" id="footer-map-city" class="kt-input w-full" value="{{ old('home_sections.footer.map_city', $footer['map_city'] ?? '') }}" {{ $mapCityOnly ? '' : 'readonly' }}>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Positie') }}</label>
                            @php $mapPosition = old('home_sections.footer.map_position', $footer['map_position'] ?? 'bottom'); @endphp
                            <select name="home_sections[footer][map_position]" id="footer-map-position" class="kt-select admin-field-fit" data-kt-select="true">
                                <option value="left" {{ $mapPosition === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                                <option value="right" {{ $mapPosition === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                                <option value="bottom" {{ $mapPosition === 'bottom' ? 'selected' : '' }}>{{ __('Onder') }}</option>
                            </select>
                            <p class="text-xs text-muted-foreground mt-0.5">{{ __('Links/rechts: helft van de pagina. Onder: volle breedte onder de links, social media eronder.') }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Kaartgrootte') }}</label>
                            <select name="home_sections[footer][map_size]" id="footer-map-size" class="kt-input w-40">
                                <option value="small" {{ old('home_sections.footer.map_size', $footer['map_size'] ?? 'normal') === 'small' ? 'selected' : '' }}>{{ __('Klein') }}</option>
                                <option value="normal" {{ old('home_sections.footer.map_size', $footer['map_size'] ?? 'normal') === 'normal' ? 'selected' : '' }}>{{ __('Normaal') }}</option>
                                <option value="large" {{ old('home_sections.footer.map_size', $footer['map_size'] ?? 'normal') === 'large' ? 'selected' : '' }}>{{ __('Groot') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Zoomniveau') }}</label>
                            @php $mapZoom = (int) old('home_sections.footer.map_zoom', $footer['map_zoom'] ?? 17); $mapZoom = $mapZoom >= 1 && $mapZoom <= 20 ? $mapZoom : 17; @endphp
                            <select name="home_sections[footer][map_zoom]" id="footer-map-zoom" class="kt-input w-40">
                                @for($z = 10; $z <= 20; $z++)
                                <option value="{{ $z }}" {{ $mapZoom === $z ? 'selected' : '' }}>{{ $z }}</option>
                                @endfor
                            </select>
                            <p class="text-xs text-muted-foreground mt-0.5">{{ __('1 = ver, 20 = dichtbij') }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="hidden" name="home_sections[footer][map_show_address_balloon]" value="0">
                            <input type="checkbox" name="home_sections[footer][map_show_address_balloon]" id="footer-map-show-address-balloon" class="kt-switch kt-switch-sm" value="1" {{ old('home_sections.footer.map_show_address_balloon', $footer['map_show_address_balloon'] ?? false) ? 'checked' : '' }}>
                            <label for="footer-map-show-address-balloon" class="text-sm font-medium text-secondary-foreground cursor-pointer">{{ __('Adres in ballon tonen') }}</label>
                        </div>
                        <p class="text-xs text-muted-foreground">{{ __('Toont het adres in een ballon op de kaart bij de marker.') }}</p>
                    </div>
                </div>
                {{-- Voorbeeldkaart op eigen regel, volle breedte (voor alle thema's) --}}
                <div id="footer-map-preview-wrapper" class="w-full mt-4">
                    <label class="block text-xs text-muted-foreground mb-1">{{ __('Voorbeeld kaart') }}</label>
                    @if(!empty($googleMapsApiKey ?? ''))
                    <div id="footer-map-preview" class="w-full rounded-lg border border-border bg-muted/30 overflow-hidden transition-[width,height] duration-200" data-api-key="{{ $googleMapsApiKey }}" data-map-id="{{ $googleMapsMapId ?? '' }}" data-size="{{ old('home_sections.footer.map_size', $footer['map_size'] ?? 'normal') }}" data-zoom="{{ $mapZoom }}"></div>
                    @else
                    <div class="w-full rounded-lg border border-border bg-muted/30 flex items-center justify-center min-h-[200px] text-sm text-muted-foreground text-center p-4">{{ __('Stel een Google Maps API-sleutel in bij Algemene instellingen om de voorbeeldkaart te tonen.') }}</div>
                    @endif
                </div>
                <input type="hidden" name="home_sections[footer][map_lat]" id="footer-map-lat" value="{{ old('home_sections.footer.map_lat', $footer['map_lat'] ?? '') }}">
                <input type="hidden" name="home_sections[footer][map_lng]" id="footer-map-lng" value="{{ old('home_sections.footer.map_lng', $footer['map_lng'] ?? '') }}">
            </div>
            <div class="row-visibility-row" data-panel-title="{{ __('Tagline / korte omschrijving') }}">
                <div class="flex items-center gap-2 mb-1">
                    <label class="text-sm font-medium text-secondary-foreground">{{ __('Tagline / korte omschrijving') }}</label>
                    <input type="hidden" name="home_sections[visibility][footer_tagline]" id="visibility-footer_tagline" value="{{ ($visibility['footer_tagline'] ?? true) ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_tagline" aria-label="{{ __('Tagline tonen/verbergen') }}">@if($visibility['footer_tagline'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                @include('admin.website-pages.partials.flowbite-wysiwyg', ['editorId' => 'home-footer-tagline', 'name' => 'home_sections[footer][tagline]', 'value' => old('home_sections.footer.tagline', $footer['tagline'] ?? ''), 'placeholder' => 'Ontdek wat wij voor u kunnen betekenen...', 'textareaId' => 'home-footer-tagline'])
                <p class="text-xs text-muted-foreground mt-1">{{ __('Wordt onder het logo in de footer getoond. Gebruik de werkbalk voor bold, italic, lijsten, etc.') }}</p>
            </div>
            <div class="border border-border rounded-lg p-4 space-y-4" data-panel-title="{{ __('Snelle Links') }}">
                <div class="row-visibility-row">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-sm font-medium text-secondary-foreground">{{ __('Titel kolom Snelle Links') }}</span>
                        <input type="hidden" name="home_sections[visibility][footer_quick_links]" id="visibility-footer_quick_links" value="{{ ($visibility['footer_quick_links'] ?? true) ? '1' : '0' }}">
                        <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_quick_links" aria-label="{{ __('Snelle links tonen/verbergen') }}">@if($visibility['footer_quick_links'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                    </div>
                    <label class="block text-xs text-muted-foreground mb-1">{{ __('Titel kolom') }}</label>
                    <input type="text" name="home_sections[footer][quick_links_title]" class="kt-input w-full max-w-[300px] box-border" value="{{ old('home_sections.footer.quick_links_title', $footer['quick_links_title'] ?? 'Snelle Links') }}" placeholder="Snelle Links">
                    <label class="block text-xs text-muted-foreground mt-2 mb-1">{{ __('Uitlijning') }}</label>
                    @php $quickLinksAlign = old('home_sections.footer.quick_links_align', $footer['quick_links_align'] ?? 'left'); @endphp
                    <select name="home_sections[footer][quick_links_align]" class="kt-input w-40">
                        <option value="left" {{ $quickLinksAlign === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                        <option value="center" {{ $quickLinksAlign === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                        <option value="right" {{ $quickLinksAlign === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                    </select>
                </div>
                <div class="space-y-3">
                    <p class="text-sm font-medium text-secondary-foreground">{{ __('Snelle Links') }}</p>
                    <div id="footer-quick-links-list" class="space-y-3">
                        @php $quickLinks = $footer['quick_links'] ?? []; @endphp
                        @foreach($quickLinks as $i => $link)
                        <div class="footer-link-row flex flex-wrap items-center gap-3" data-index="{{ $i }}">
                            <input type="text" name="home_sections[footer][quick_links][{{ $i }}][label]" class="kt-input flex-1 min-w-[120px]" data-skip-minlength-validation="true" value="{{ old("home_sections.footer.quick_links.{$i}.label", $link['label'] ?? '') }}" placeholder="{{ __('Label') }}">
                            <input type="text" name="home_sections[footer][quick_links][{{ $i }}][url]" class="kt-input flex-1 min-w-[160px]" value="{{ old("home_sections.footer.quick_links.{$i}.url", $link['url'] ?? '') }}" placeholder="{{ __('/pad of https://...') }}">
                            <button type="button" class="footer-link-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-outline" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><i class="ki-filled ki-trash"></i></button>
                        </div>
                        @endforeach
                    </div>
                    <button type="button" id="footer-quick-links-add" class="kt-btn kt-btn-sm kt-btn-outline"><i class="ki-filled ki-plus me-1"></i>{{ __('Link toevoegen') }}</button>
                </div>
            </div>
            <div class="border border-border rounded-lg p-4 space-y-4" data-panel-title="{{ __('Ondersteuning-links') }}">
            <div class="row-visibility-row">
                <div class="flex items-center gap-2 mb-1">
                    <span class="text-sm font-medium text-secondary-foreground">Ondersteuning-links</span>
                    <input type="hidden" name="home_sections[visibility][footer_support_links]" id="visibility-footer_support_links" value="{{ ($visibility['footer_support_links'] ?? true) ? '1' : '0' }}">
                    <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_support_links" aria-label="{{ __('Ondersteuning-links tonen/verbergen') }}">@if($visibility['footer_support_links'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                </div>
                <label class="block text-xs text-muted-foreground mb-1">{{ __('Titel kolom Ondersteuning') }}</label>
                <input type="text" name="home_sections[footer][support_links_title]" class="kt-input w-full max-w-[300px] box-border" value="{{ old('home_sections.footer.support_links_title', $footer['support_links_title'] ?? 'Ondersteuning') }}" placeholder="Ondersteuning">
                <label class="block text-xs text-muted-foreground mt-2 mb-1">{{ __('Uitlijning') }}</label>
                @php $supportLinksAlign = old('home_sections.footer.support_links_align', $footer['support_links_align'] ?? 'left'); @endphp
                <select name="home_sections[footer][support_links_align]" class="kt-input w-40 mb-3">
                    <option value="left" {{ $supportLinksAlign === 'left' ? 'selected' : '' }}>{{ __('Links') }}</option>
                    <option value="center" {{ $supportLinksAlign === 'center' ? 'selected' : '' }}>{{ __('Midden') }}</option>
                    <option value="right" {{ $supportLinksAlign === 'right' ? 'selected' : '' }}>{{ __('Rechts') }}</option>
                </select>
            <div class="space-y-3">
                <p class="text-sm font-medium text-secondary-foreground">Ondersteuning-links</p>
                <div id="footer-support-links-list" class="space-y-3">
                    @php $supportLinks = $footer['support_links'] ?? []; @endphp
                    @foreach($supportLinks as $i => $link)
                    <div class="footer-link-row flex flex-wrap items-center gap-3" data-index="{{ $i }}">
                        <input type="text" name="home_sections[footer][support_links][{{ $i }}][label]" class="kt-input flex-1 min-w-[120px]" data-skip-minlength-validation="true" value="{{ old("home_sections.footer.support_links.{$i}.label", $link['label'] ?? '') }}" placeholder="{{ __('Label') }}">
                        <input type="text" name="home_sections[footer][support_links][{{ $i }}][url]" class="kt-input flex-1 min-w-[160px]" value="{{ old("home_sections.footer.support_links.{$i}.url", $link['url'] ?? '') }}" placeholder="{{ __('/pad of https://...') }}">
                        <button type="button" class="footer-link-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-outline" title="{{ __('Verwijderen') }}" aria-label="{{ __('Verwijderen') }}"><i class="ki-filled ki-trash"></i></button>
                    </div>
                    @endforeach
                </div>
                <button type="button" id="footer-support-links-add" class="kt-btn kt-btn-sm kt-btn-outline"><i class="ki-filled ki-plus me-1"></i>{{ __('Link toevoegen') }}</button>
            </div>
            </div>
            </div>
            <div class="border border-border rounded-lg p-4 space-y-4" data-panel-title="{{ __('Social media') }}">
                <div class="row-visibility-row">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="text-sm font-medium text-secondary-foreground">{{ __('Social media') }}</span>
                        <input type="hidden" name="home_sections[visibility][footer_social]" id="visibility-footer_social" value="{{ ($visibility['footer_social'] ?? true) ? '1' : '0' }}">
                        <button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-footer_social" aria-label="{{ __('Social media tonen/verbergen') }}">@if($visibility['footer_social'] ?? true)<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>@else<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>@endif</button>
                    </div>
                    <p class="text-xs text-muted-foreground mb-3">{{ __('Vul alleen de unieke identifier in (pagina-, kanaal- of gebruikersnaam). De basis-URL staat vast; alleen ingevulde velden worden als icoon getoond.') }}</p>
                    @php
                        $socialDisplay = function($val, $prefixes) {
                            $val = trim((string)$val);
                            foreach ((array)$prefixes as $p) {
                                if ($val !== '' && strpos($val, $p) === 0) return substr($val, strlen($p));
                            }
                            return $val;
                        };
                        $v = fn($k) => old('home_sections.footer.'.$k, $footer[$k] ?? '');
                        $fb = $socialDisplay($v('social_facebook'), ['https://www.facebook.com/', 'https://facebook.com/']);
                        $ig = $socialDisplay($v('social_instagram'), ['https://www.instagram.com/', 'https://instagram.com/']);
                        $x = $socialDisplay($v('social_x'), ['https://x.com/', 'https://twitter.com/', 'https://www.x.com/', 'https://www.twitter.com/']);
                        $li = $socialDisplay($v('social_linkedin'), ['https://www.linkedin.com/', 'https://linkedin.com/']);
                        $yt = $socialDisplay($v('social_youtube'), ['https://www.youtube.com/', 'https://youtube.com/']);
                        $tt = $socialDisplay($v('social_tiktok'), ['https://www.tiktok.com/@', 'https://tiktok.com/@']);
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        <div><label for="footer-social-facebook" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">facebook.com/</span> {{ __('Facebook') }}</label><input type="text" name="home_sections[footer][social_facebook]" id="footer-social-facebook" class="kt-input w-full" value="{{ $fb }}" placeholder="{{ __('jouwpagina') }}"></div>
                        <div><label for="footer-social-instagram" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">instagram.com/</span> {{ __('Instagram') }}</label><input type="text" name="home_sections[footer][social_instagram]" id="footer-social-instagram" class="kt-input w-full" value="{{ $ig }}" placeholder="{{ __('gebruikersnaam') }}"></div>
                        <div><label for="footer-social-x" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">x.com/</span> {{ __('X (Twitter)') }}</label><input type="text" name="home_sections[footer][social_x]" id="footer-social-x" class="kt-input w-full" value="{{ $x }}" placeholder="{{ __('handle') }}"></div>
                        <div><label for="footer-social-linkedin" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">linkedin.com/</span> {{ __('LinkedIn') }}</label><input type="text" name="home_sections[footer][social_linkedin]" id="footer-social-linkedin" class="kt-input w-full" value="{{ $li }}" placeholder="{{ __('company/bedrijfsnaam of in/naam') }}"></div>
                        <div><label for="footer-social-youtube" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">youtube.com/</span> {{ __('YouTube') }}</label><input type="text" name="home_sections[footer][social_youtube]" id="footer-social-youtube" class="kt-input w-full" value="{{ $yt }}" placeholder="{{ __('@kanaal of channel/UC...') }}"></div>
                        <div><label for="footer-social-tiktok" class="text-xs font-medium text-secondary-foreground block mb-1"><span class="text-muted-foreground font-normal">tiktok.com/@</span> {{ __('TikTok') }}</label><input type="text" name="home_sections[footer][social_tiktok]" id="footer-social-tiktok" class="kt-input w-full" value="{{ $tt }}" placeholder="{{ __('gebruikersnaam') }}"></div>
                    </div>
                </div>
            </div>
            </div>
        </div>
    </div>

    <div class="kt-card home-section-card home-section-card--no-drag @if($isCopyrightCollapsed) home-section-card--collapsed @endif" id="copyright-section-card" data-section="copyright">
        <div class="kt-card-header home-section-header home-section-header--copyright flex items-center justify-between gap-2">
            <h3 class="kt-card-title">{{ __('Copyright (onderste balk)') }}</h3>
            <button type="button" class="home-section-collapse-toggle kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-muted-foreground hover:text-foreground" title="{{ __('Inklappen') }}" aria-label="{{ __('Sectie inklappen of uitklappen') }}">
                <svg class="w-5 h-5 text-current home-section-collapse-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
            </button>
        </div>
        <div class="home-section-card-body kt-card-table p-4 space-y-3">
            @if($isNonHomePage ?? false)
            <div id="copyright-inherit-notice" class="rounded-lg border border-border bg-muted/30 p-3 text-sm text-muted-foreground {{ old('home_sections.footer.inherit_from_home', $footer['inherit_from_home'] ?? false) ? '' : 'hidden' }}">
                <p class="font-medium text-secondary-foreground mb-1">{{ __('Overgenomen van Home') }}</p>
                <p>{!! __('Als :option bij Footer aan staat, wordt de copyrighttekst op de website overgenomen van de Home-pagina. Zet die optie uit om hier een eigen copyrighttekst voor deze pagina in te stellen.', ['option' => '<strong>'.e(__('Overnemen van Home')).'</strong>']) !!}</p>
            </div>
            @endif
            <div id="copyright-editable-block" class="{{ ($isNonHomePage ?? false) && old('home_sections.footer.inherit_from_home', $footer['inherit_from_home'] ?? false) ? 'hidden' : '' }}">
                <label class="block text-sm font-medium text-secondary-foreground mb-1">{{ __('Copyrighttekst') }}</label>
                <input type="text" name="home_sections[copyright]" id="copyright-text-input" class="kt-input home-section-input-400" value="{{ old('home_sections.copyright', $copyright) }}" placeholder="© {year} [NEXA Suite](https://nexasuite.nl). Alle rechten voorbehouden.">
                <p class="text-xs text-muted-foreground mt-1 mb-0">{!! __('Gebruik :code voor het jaar. Link: :link.', ['code' => '<code>{year}</code>', 'link' => '<code>[NEXA Suite](https://nexasuite.nl)</code>']) !!}</p>
                <p class="text-xs text-muted-foreground mt-1">{!! __('Gebruik :code voor het huidige jaar.', ['code' => '<code>{year}</code>']) !!}</p>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js" crossorigin="anonymous"></script>
<script>
window.__websitePageModuleName = {!! json_encode($moduleNameForUploads ?? null) !!};
(function() {
    var inheritCheck = document.getElementById('footer-inherit-from-home');
    var footerConfig = document.getElementById('footer-config-content');
    var copyrightNotice = document.getElementById('copyright-inherit-notice');
    var copyrightEditable = document.getElementById('copyright-editable-block');
    function syncFooterInheritUi() {
        var on = inheritCheck && inheritCheck.checked;
        if (footerConfig) footerConfig.classList.toggle('hidden', !!on);
        if (copyrightNotice) copyrightNotice.classList.toggle('hidden', !on);
        if (copyrightEditable) copyrightEditable.classList.toggle('hidden', !!on);
        if (!on && typeof window.ensureFooterConfigFieldPanels === 'function') {
            window.ensureFooterConfigFieldPanels();
        }
    }
    if (inheritCheck) {
        inheritCheck.addEventListener('change', syncFooterInheritUi);
        syncFooterInheritUi();
    }
})();
(function() {
    var uploadUrl = {!! json_encode(route('admin.website-pages.upload-footer-logo')) !!};
    var csrfToken = document.querySelector('meta[name="csrf-token"]');
    if (!csrfToken) return;

    var preview = document.getElementById('footer-logo-preview');
    var urlInput = document.getElementById('footer-logo-url');
    var area = document.getElementById('footer-logo-upload-area');
    var linkEl = document.getElementById('footer-logo-upload-link');
    var fileInput = document.getElementById('footer-logo-input');

    if (area && fileInput && urlInput) {
        if (typeof window.bindAdminDropzoneClick === 'function') {
            window.bindAdminDropzoneClick(area, fileInput, linkEl || null, { clearInputFirst: false });
        } else {
            linkEl && linkEl.addEventListener('click', function(e) { e.preventDefault(); fileInput.click(); });
            area.addEventListener('click', function(e) { if (e.target === area || e.target.closest('#footer-logo-upload-area')) fileInput.click(); });
        }
        area.addEventListener('dragover', function(e) { e.preventDefault(); e.stopPropagation(); area.classList.add('border-primary'); });
        area.addEventListener('dragleave', function(e) { e.preventDefault(); area.classList.remove('border-primary'); });
        area.addEventListener('drop', function(e) {
            e.preventDefault();
            area.classList.remove('border-primary');
            if (e.dataTransfer.files.length) handleFooterLogoFile(e.dataTransfer.files[0]);
        });
        fileInput.addEventListener('change', function() { if (this.files && this.files.length) handleFooterLogoFile(this.files[0]); });

        function handleFooterLogoFile(file) {
            var allowed = ['image/svg+xml','image/png','image/jpeg','image/jpg','image/gif'];
            if (!allowed.includes(file.type)) { alert({!! json_encode(__('Alleen SVG, PNG, JPG en GIF zijn toegestaan.'), 15) !!}); fileInput.value = ''; return; }
            if (file.size > 2 * 1024 * 1024) { alert(@json(__('Max. 2MB.'))); fileInput.value = ''; return; }
            var reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden');
            };
            reader.readAsDataURL(file);
            var fd = new FormData();
            fd.append('logo', file);
            fd.append('_token', csrfToken.getAttribute('content'));
            if (window.__websitePageModuleName) fd.append('module', window.__websitePageModuleName);
            fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function(r) { return r.ok ? r.json() : r.json().then(function(d) { throw new Error(d.message || @json(__('Upload mislukt'))); }); })
                .then(function(d) {
                    if (d.success && d.logo_url) {
                        urlInput.value = d.logo_url;
                        var sep = d.logo_url.indexOf('?') >= 0 ? '&' : '?';
                        preview.src = d.logo_url + sep + 't=' + Date.now();
                        preview.classList.remove('hidden');
                    }
                    fileInput.value = '';
                })
                .catch(function(err) { alert(err.message || @json(__('Upload mislukt'))); fileInput.value = ''; });
        }
    }

    // Footer map: postcode lookup en sync zichtbare velden naar hidden
    var postcodeLookupUrl = {!! json_encode(route('admin.postcode.lookup')) !!};
    var footerMapPostcode = document.getElementById('footer-map-postcode');
    var footerMapHuisnummer = document.getElementById('footer-map-huisnummer');
    var footerMapStreet = document.getElementById('footer-map-street');
    var footerMapCity = document.getElementById('footer-map-city');
    var footerMapCityOnly = document.getElementById('footer-map-city-only');
    var footerMapLat = document.getElementById('footer-map-lat');
    var footerMapLng = document.getElementById('footer-map-lng');
    var footerMapLookupBtn = document.getElementById('footer-map-lookup-btn');
    function syncFooterMapCityMode() {
        var cityOnly = !!(footerMapCityOnly && footerMapCityOnly.checked);
        if (footerMapPostcode) footerMapPostcode.disabled = cityOnly;
        if (footerMapHuisnummer) footerMapHuisnummer.disabled = cityOnly;
        if (footerMapLookupBtn) footerMapLookupBtn.disabled = cityOnly;
        if (footerMapCity) footerMapCity.readOnly = !cityOnly;
        if (cityOnly) {
            if (footerMapStreet) footerMapStreet.value = '';
            if (footerMapPostcode) footerMapPostcode.value = '';
            if (footerMapHuisnummer) footerMapHuisnummer.value = '';
            if (footerMapLat) footerMapLat.value = '';
            if (footerMapLng) footerMapLng.value = '';
        }
    }
    if (footerMapCityOnly) {
        footerMapCityOnly.addEventListener('change', syncFooterMapCityMode);
    }
    syncFooterMapCityMode();
    if (footerMapLookupBtn && csrfToken) {
        footerMapLookupBtn.addEventListener('click', function() {
            if (footerMapCityOnly && footerMapCityOnly.checked) return;
            var postcode = (footerMapPostcode ? footerMapPostcode.value : '').trim().toUpperCase().replace(/\s+/g, '');
            var huisnummer = (footerMapHuisnummer ? footerMapHuisnummer.value : '').trim();
            if (!/^[1-9][0-9]{3}[A-Z]{2}$/.test(postcode)) { alert(@json(__('Ongeldig postcode formaat. Gebruik 1234AB'))); return; }
            if (!huisnummer) { alert(@json(__('Vul een huisnummer in.'))); return; }
            footerMapLookupBtn.disabled = true;
            fetch(postcodeLookupUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken.getAttribute('content') },
                body: JSON.stringify({ postcode: postcode, huisnummer: huisnummer })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    if (footerMapStreet) footerMapStreet.value = d.street || '';
                    if (footerMapCity) footerMapCity.value = d.city || '';
                    if (footerMapLat) footerMapLat.value = (d.latitude != null && d.longitude != null) ? d.latitude : '';
                    if (footerMapLng) footerMapLng.value = (d.latitude != null && d.longitude != null) ? d.longitude : '';
                    if (typeof window.updateFooterMapPreview === 'function' && d.latitude != null && d.longitude != null) {
                        window.updateFooterMapPreview(parseFloat(d.latitude), parseFloat(d.longitude));
                    }
                } else {
                    alert(d.message || @json(__('Adres niet gevonden.')));
                }
            })
            .catch(function() { alert(@json(__('Zoeken mislukt.'))); })
            .finally(function() { footerMapLookupBtn.disabled = false; });
        });
    }

    (function() {
        var previewEl = document.getElementById('footer-map-preview');
        if (!previewEl) return;
        var apiKey = (previewEl.getAttribute('data-api-key') || '').trim();
        if (!apiKey) return;
        var mapId = (previewEl.getAttribute('data-map-id') || '').trim();
        if (!mapId) mapId = 'DEMO_MAP_ID';
        var useAdvancedMarker = true;
        var footerMapPreviewMap = null;
        var footerMapPreviewMarker = null;
        var footerMapPreviewInfoWindow = null;
        var footerMapPreviewGeocoder = null;
        var footerMapGeocodeSeq = 0;
        var footerMapAuthFailed = false;
        function showFooterMapFallback() {
            footerMapAuthFailed = true;
            var wrapper = document.getElementById('footer-map-preview-wrapper');
            if (!previewEl || !wrapper) return;
            var errDialog = previewEl.querySelector('[role="alertdialog"], .xxGHyP-dialog-view, [aria-label="Fout"]');
            if (errDialog) errDialog.remove();
            previewEl.innerHTML = '<div class="footer-map-fallback p-3 text-sm text-muted-foreground bg-muted/50 rounded flex items-center justify-center h-full min-h-[120px] text-center">' + @json(__('Kaart niet beschikbaar. Voeg in Google Cloud Console bij API-sleutel restricties o.a. :origin toe en controleer of facturering is ingeschakeld.')).replace(':origin', '<code class="text-xs bg-muted px-1 rounded">' + (window.location.origin || 'http://localhost:8000') + '/*</code>') + '</div>';
            previewEl.classList.add('footer-map-fallback-active');
        }
        window.gm_authFailure = function() { showFooterMapFallback(); };
        function createPreviewMarker(position, map) {
            if (useAdvancedMarker && google.maps.marker && google.maps.marker.AdvancedMarkerElement) {
                return new google.maps.marker.AdvancedMarkerElement({ map: map, position: position });
            }
            return new google.maps.Marker({ position: position, map: map });
        }
        function removePreviewMarker(marker) {
            if (!marker) return;
            if (marker.setMap) marker.setMap(null);
            else if (marker.map !== undefined) marker.map = null;
        }
        function getPreviewAddress() {
            var street = (document.getElementById('footer-map-street') && document.getElementById('footer-map-street').value) || '';
            var huisnummer = (document.getElementById('footer-map-huisnummer') && document.getElementById('footer-map-huisnummer').value) || '';
            var postcode = (document.getElementById('footer-map-postcode') && document.getElementById('footer-map-postcode').value) || '';
            var city = (document.getElementById('footer-map-city') && document.getElementById('footer-map-city').value) || '';
            var parts = [street, huisnummer].filter(Boolean);
            var line1 = parts.length ? parts.join(' ') : '';
            parts = [postcode, city].filter(Boolean);
            var line2 = parts.length ? parts.join(' ') : '';
            return (line1 && line2) ? line1 + ', ' + line2 : (line1 || line2 || '');
        }
        function getPreviewZoom() {
            var zoomEl = document.getElementById('footer-map-zoom');
            var z = zoomEl ? parseInt(zoomEl.value, 10) : 17;
            return (z >= 1 && z <= 20) ? z : 17;
        }
        function updatePreviewBalloon() {
            if (!footerMapPreviewMap || !footerMapPreviewMarker) return;
            var showEl = document.getElementById('footer-map-show-address-balloon');
            if (footerMapPreviewInfoWindow) {
                footerMapPreviewInfoWindow.close();
                footerMapPreviewInfoWindow = null;
            }
            if (showEl && showEl.checked) {
                var addr = (getPreviewAddress() || '').trim();
                if (addr.length && google.maps.InfoWindow) {
                    footerMapPreviewInfoWindow = new google.maps.InfoWindow({ content: '<div style="padding: 4px 8px 6px; font-size: 14px; color: #000; line-height: 1.25; margin: 0;">' + addr.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>' });
                    var pos = footerMapPreviewMarker.position;
                    if (pos && (typeof pos.lat === 'function' ? pos.lat() : pos.lat) != null) {
                        footerMapPreviewInfoWindow.open(footerMapPreviewMap, footerMapPreviewMarker);
                    }
                }
            }
        }
        window.updateFooterMapPreview = function(lat, lng) {
            if (footerMapAuthFailed || typeof google === 'undefined' || !google.maps || !google.maps.Map) return;
            var center = { lat: lat, lng: lng };
            var zoom = getPreviewZoom();
            var mapOptions = {
                center: center,
                zoom: zoom,
                scrollwheel: false,
                mapTypeControl: true,
                streetViewControl: false,
                fullscreenControl: false,
                zoomControl: true
            };
            if (useAdvancedMarker && mapId) mapOptions.mapId = mapId;
            if (!footerMapPreviewMap) {
                footerMapPreviewMap = new google.maps.Map(previewEl, mapOptions);
                footerMapPreviewMarker = createPreviewMarker(center, footerMapPreviewMap);
            } else {
                footerMapPreviewMap.setCenter(center);
                footerMapPreviewMap.setZoom(zoom);
                removePreviewMarker(footerMapPreviewMarker);
                footerMapPreviewMarker = createPreviewMarker(center, footerMapPreviewMap);
            }
            updatePreviewBalloon();
        };
        function getPreviewSearchAddress() {
            var cityOnlyEl = document.getElementById('footer-map-city-only');
            var cityOnly = !!(cityOnlyEl && cityOnlyEl.checked);
            var street = (document.getElementById('footer-map-street') && document.getElementById('footer-map-street').value || '').trim();
            var huisnummer = (document.getElementById('footer-map-huisnummer') && document.getElementById('footer-map-huisnummer').value || '').trim();
            var postcode = (document.getElementById('footer-map-postcode') && document.getElementById('footer-map-postcode').value || '').trim();
            var city = (document.getElementById('footer-map-city') && document.getElementById('footer-map-city').value || '').trim();
            if (cityOnly) return city;
            var parts = [];
            if (street) parts.push(street);
            if (huisnummer) parts.push(huisnummer);
            if (postcode || city) parts.push([postcode, city].filter(Boolean).join(' '));
            return parts.join(', ').trim();
        }
        function updateFooterMapPreviewFromAddress(opts) {
            if (typeof google === 'undefined' || !google.maps || !google.maps.Geocoder) return;
            if (!footerMapPreviewGeocoder) footerMapPreviewGeocoder = new google.maps.Geocoder();
            var address = getPreviewSearchAddress();
            if (!address) return;
            var mySeq = ++footerMapGeocodeSeq;
            footerMapPreviewGeocoder.geocode({ address: address }, function(results, status) {
                if (mySeq !== footerMapGeocodeSeq) return;
                if (status === 'OK' && results && results[0] && results[0].geometry && results[0].geometry.location) {
                    var loc = results[0].geometry.location;
                    var lat = typeof loc.lat === 'function' ? loc.lat() : loc.lat;
                    var lng = typeof loc.lng === 'function' ? loc.lng() : loc.lng;
                    if (typeof lat === 'number' && typeof lng === 'number') {
                        if (footerMapLat) footerMapLat.value = String(lat);
                        if (footerMapLng) footerMapLng.value = String(lng);
                        window.updateFooterMapPreview(lat, lng);
                    }
                } else if (opts && opts.notifyOnFail) {
                    alert(@json(__('Kon geen locatie vinden voor deze invoer.')));
                }
            });
        }
        function initFooterMapPreview() {
            if (footerMapAuthFailed) return;
            if (typeof google === 'undefined' || !google.maps || !google.maps.Map) return;
            try {
                var latInp = document.getElementById('footer-map-lat');
                var lngInp = document.getElementById('footer-map-lng');
                var lat = latInp ? parseFloat(latInp.value) : NaN;
                var lng = lngInp ? parseFloat(lngInp.value) : NaN;
                if (!isNaN(lat) && !isNaN(lng)) window.updateFooterMapPreview(lat, lng);
                else updateFooterMapPreviewFromAddress({ notifyOnFail: false });
            } catch (e) {
                showFooterMapFallback();
            }
        }
        window.initFooterMapPreview = initFooterMapPreview;
        var sizeSelect = document.getElementById('footer-map-size');
        var zoomSelect = document.getElementById('footer-map-zoom');
        var previewWrapperEl = document.getElementById('footer-map-preview-wrapper');
        var sizeToHeights = { small: 200, normal: 300, large: 400 };
        if (zoomSelect) zoomSelect.addEventListener('change', function() { if (footerMapPreviewMap) footerMapPreviewMap.setZoom(getPreviewZoom()); });
        var balloonToggle = document.getElementById('footer-map-show-address-balloon');
        if (balloonToggle) balloonToggle.addEventListener('change', updatePreviewBalloon);
        function applyPreviewSize(size) {
            var h = sizeToHeights[size] || sizeToHeights.normal;
            previewEl.style.width = '100%';
            previewEl.style.height = h + 'px';
            previewEl.setAttribute('data-size', size);
            if (footerMapPreviewMap && typeof google !== 'undefined' && google.maps && google.maps.event) {
                setTimeout(function() { google.maps.event.trigger(footerMapPreviewMap, 'resize'); }, 100);
            }
        }
        if (sizeSelect) {
            sizeSelect.addEventListener('change', function() { applyPreviewSize(this.value); });
            applyPreviewSize(sizeSelect.value);
        }
        var geocodeTimer = null;
        function scheduleAddressGeocode(delayMs) {
            if (geocodeTimer) clearTimeout(geocodeTimer);
            geocodeTimer = setTimeout(function() {
                updateFooterMapPreviewFromAddress({ notifyOnFail: false });
            }, delayMs || 250);
        }
        if (footerMapCity) {
            footerMapCity.addEventListener('input', function() {
                if (footerMapCityOnly && footerMapCityOnly.checked) scheduleAddressGeocode(350);
            });
            footerMapCity.addEventListener('blur', function() {
                if (footerMapCityOnly && footerMapCityOnly.checked) updateFooterMapPreviewFromAddress({ notifyOnFail: false });
            });
        }
        if (footerMapPostcode) {
            footerMapPostcode.addEventListener('blur', function() {
                if (!(footerMapCityOnly && footerMapCityOnly.checked)) scheduleAddressGeocode(100);
            });
        }
        if (footerMapHuisnummer) {
            footerMapHuisnummer.addEventListener('blur', function() {
                if (!(footerMapCityOnly && footerMapCityOnly.checked)) scheduleAddressGeocode(100);
            });
        }
        if (footerMapCityOnly) {
            footerMapCityOnly.addEventListener('change', function() {
                scheduleAddressGeocode(50);
            });
        }
        var mo = new MutationObserver(function(mutations) {
            if (footerMapAuthFailed) return;
            var err = previewEl.querySelector('[role="alertdialog"][aria-label="Fout"], .xxGHyP-dialog-view, .CizjDb-degraded-map-dialog-view');
            if (err) showFooterMapFallback();
        });
        mo.observe(previewEl, { childList: true, subtree: true });
        var s = document.createElement('script');
        s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(apiKey) + '&libraries=marker&callback=initFooterMapPreview&loading=async';
        s.async = true;
        document.head.appendChild(s);
    })();

    var heroImageUploadUrl = {!! json_encode(route('admin.website-pages.upload-hero-image')) !!};
    /** Veilig id in [id="..."]; bij cards altijd eerst binnen .cards-ronde-hoeken-item zoeken (duplicate document id). */
    function escapeIdForAttrSelector(id) {
        return String(id).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    }
    function queryByIdInCardOrDocument(cardRow, id) {
        if (!id) return null;
        if (cardRow && cardRow.querySelector) {
            var scoped = cardRow.querySelector('[id="' + escapeIdForAttrSelector(id) + '"]');
            if (scoped) return scoped;
        }
        return document.getElementById(id);
    }
    /** Zet /storage/... (relatief of volledige URL) om naar /file/... zodat preview laadt. */
    function storageUrlToFileUrl(url) {
        if (!url || typeof url !== 'string') return url;
        var u = url.trim();
        var path = null;
        if (u.indexOf('/storage/') === 0) {
            path = u.replace(/^\/storage\//, '').split(/[#?]/)[0].replace(/\//g, '--');
        } else if (/^https?:\/\/[^/]+\/storage\//.test(u)) {
            path = u.replace(/^https?:\/\/[^/]+\/storage\//, '').split(/[#?]/)[0].replace(/\//g, '--');
        }
        if (path) return (window.location.origin || '') + '/file/' + path;
        return u;
    }
    function resolveCardsRondeHoekenPreviewImg(uploadAreaEl, previewEl) {
        if (uploadAreaEl && uploadAreaEl.closest) {
            var cardRow = uploadAreaEl.closest('.cards-ronde-hoeken-item');
            if (cardRow) {
                var scoped = cardRow.querySelector('img.cards-ronde-hoeken-upload-preview');
                if (scoped) return scoped;
            }
        }
        return previewEl || null;
    }
    function handleHeroImageFile(file, fileInput, urlInput, previewEl, wrapperEl, uploadAreaEl) {
        if (!file || !(file instanceof File)) { alert(@json(__('Geen bestand geselecteerd.'))); if (fileInput) fileInput.value = ''; return; }
        var allowed = ['image/jpeg','image/png','image/jpg','image/gif','image/webp'];
        if (!allowed.includes(file.type)) { alert({!! json_encode(__('Alleen JPEG, PNG, JPG, GIF en WebP zijn toegestaan.'), 15) !!}); fileInput.value = ''; return; }
        if (file.size > 5 * 1024 * 1024) { alert(@json(__('Max. 5MB.'))); fileInput.value = ''; return; }
        var fd = new FormData();
        fd.append('image', file);
        var tokenEl = document.querySelector('meta[name="csrf-token"]');
        if (tokenEl) fd.append('_token', tokenEl.getAttribute('content'));
        if (urlInput && urlInput.value && urlInput.value.trim()) fd.append('previous_url', urlInput.value.trim());
        if (window.__websitePageModuleName) fd.append('module', window.__websitePageModuleName);
        fetch(heroImageUploadUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function(r) {
                return r.text().then(function(text) {
                    var d;
                    try { d = text ? JSON.parse(text) : {}; } catch (e) { d = { message: r.status === 422 ? @json(__('Validatie mislukt.')) : @json(__('Upload mislukt.')) }; }
                    if (r.ok) return d;
                    var msg = d.message || @json(__('Upload mislukt'));
                    if (r.status === 403) msg = d.message || @json(__('Geen rechten om afbeeldingen te uploaden. Alleen super-admins hebben toegang.'));
                    else if (d.errors && typeof d.errors === 'object') {
                        var parts = [];
                        if (d.errors.image && Array.isArray(d.errors.image)) parts.push(d.errors.image.join(' '));
                        if (parts.length) msg = parts.join(' ');
                    }
                    throw new Error(msg);
                });
            })
            .then(function(d) {
                if (d.success && d.url) {
                    urlInput.value = d.url;
                    var imgTarget = resolveCardsRondeHoekenPreviewImg(uploadAreaEl, previewEl);
                    if (imgTarget) {
                        imgTarget.src = storageUrlToFileUrl(d.url);
                        imgTarget.classList.remove('hidden');
                        imgTarget.removeAttribute('srcset');
                    }
                    if (wrapperEl) wrapperEl.classList.remove('hidden');
                }
            })
            .catch(function(err) { alert(err.message || @json(__('Upload mislukt'))); });
        fileInput.value = '';
    }
    function bindHeroUploadAreasIn(container) {
        var root = container || document;
        root.querySelectorAll('.hero-image-upload-area').forEach(function(area) {
            if (area.getAttribute('data-hero-upload-area-bound') === '1') return;
            var sectionKey = area.getAttribute('data-section-key');
            var field = area.getAttribute('data-field');
            if (!sectionKey || !field) return;
            var urlInputId = area.getAttribute('data-url-input-id');
            var fileInputId = area.getAttribute('data-file-input-id');
            var previewId = area.getAttribute('data-preview-id') || (field === 'background_image_url' ? 'hero-' + sectionKey + '-bg-preview' : (field === 'author_image_url' ? 'hero-' + sectionKey + '-author-preview' : 'hero-' + sectionKey + '-' + field + '-preview'));
            var cardsItemRow = area.closest && area.closest('.cards-ronde-hoeken-item');
            var fileInput = (fileInputId && queryByIdInCardOrDocument(cardsItemRow, fileInputId)) || (function() {
                var scope = cardsItemRow || root;
                return scope.querySelector('.hero-image-file-input[data-section-key="' + sectionKey + '"][data-field="' + field + '"]');
            })();
            var urlInput = (urlInputId && queryByIdInCardOrDocument(cardsItemRow, urlInputId)) || document.getElementById('hero-' + sectionKey + '-' + field);
            var preview = (previewId && queryByIdInCardOrDocument(cardsItemRow, previewId)) || (function() {
                return (cardsItemRow || root).querySelector('[id="' + escapeIdForAttrSelector(previewId) + '"]');
            })();
            if (cardsItemRow) {
                var scopedPreview = cardsItemRow.querySelector('img.cards-ronde-hoeken-upload-preview');
                if (scopedPreview) preview = scopedPreview;
            }
            if (!fileInput || !urlInput) return;
            area.setAttribute('data-hero-upload-area-bound', '1');
            if (typeof window.bindAdminUploadAreaClick === 'function') {
                window.bindAdminUploadAreaClick(area, fileInput, { clearInputFirst: true });
            } else {
                area.addEventListener('click', function(e) {
                    e.preventDefault();
                    fileInput.value = '';
                    fileInput.click();
                });
            }
            area.addEventListener('dragover', function(e) { e.preventDefault(); e.stopPropagation(); area.classList.add('border-primary'); });
            area.addEventListener('dragleave', function(e) { e.preventDefault(); area.classList.remove('border-primary'); });
            area.addEventListener('drop', function(e) { e.preventDefault(); area.classList.remove('border-primary'); if (e.dataTransfer.files.length) handleHeroImageFile(e.dataTransfer.files[0], fileInput, urlInput, preview, undefined, area); });
            fileInput.addEventListener('change', function() { if (this.files && this.files.length) handleHeroImageFile(this.files[0], fileInput, urlInput, preview, undefined, area); });
        });
    }
    bindHeroUploadAreasIn(document);
    window.bindHeroUploadAreasIn = bindHeroUploadAreasIn;

    function expandShortHex(v) {
        if (!v || v.length !== 4 || v.charAt(0) !== '#') return v;
        return '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
    }
    function carouselSlideBgOpacityDefaultPercent(hex) {
        var h = (hex || '').trim();
        return /^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/.test(h) ? 88 : 78;
    }
    function carouselSlideBgOpacitySliderValue(hex, storedOpacity) {
        if (storedOpacity !== undefined && storedOpacity !== null && storedOpacity !== '') {
            return Math.max(0, Math.min(100, parseInt(storedOpacity, 10)));
        }
        return carouselSlideBgOpacityDefaultPercent(hex);
    }
    function carouselSlideBgRgba(hex, opacityPercent) {
        hex = (hex || '').trim();
        var hasHex = /^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/.test(hex);
        var alpha = Math.max(0, Math.min(100, parseInt(opacityPercent, 10) || 0)) / 100;
        if (!hasHex) {
            return 'rgba(0, 0, 0, ' + alpha + ')';
        }
        if (hex.length === 4) {
            hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
        }
        var r = parseInt(hex.slice(1, 3), 16);
        var g = parseInt(hex.slice(3, 5), 16);
        var b = parseInt(hex.slice(5, 7), 16);
        return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
    }
    var carouselSlideBgOpacityPreviewChecker = 'linear-gradient(45deg, #d1d5db 25%, transparent 25%), linear-gradient(-45deg, #d1d5db 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #d1d5db 75%), linear-gradient(-45deg, transparent 75%, #d1d5db 75%)';
    function carouselSlideBgOpacityPreviewBackground(hex, opacityPercent) {
        var rgba = carouselSlideBgRgba(hex, opacityPercent);
        return 'linear-gradient(' + rgba + ',' + rgba + '), ' + carouselSlideBgOpacityPreviewChecker;
    }
    function getCarouselSlideBgHexFromRow(row) {
        if (!row) return '';
        var hexInp = row.querySelector('.carousel-slide-text-bg-color-hex-input');
        var hex = hexInp ? (hexInp.value || '').trim() : '';
        if (/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/.test(hex)) return expandShortHex(hex);
        var picker = row.querySelector('.carousel-slide-text-bg-color-picker');
        return picker && picker.value ? picker.value : '';
    }
    function getTextBgFieldsRow(el) {
        if (!el || !el.closest) return null;
        return el.closest('.carousel-slide-row') || el.closest('.hero-text-bg-fields');
    }
    function syncCarouselSlideBgOpacityDisplay(range) {
        if (!range || !range.id) return;
        var valueEl = document.getElementById(range.id + '-value');
        var previewEl = document.getElementById(range.id + '-preview');
        var v = String(range.value);
        range.setAttribute('aria-valuenow', v);
        if (valueEl) valueEl.textContent = v + '%';
        if (previewEl) {
            var row = getTextBgFieldsRow(range);
            var hex = getCarouselSlideBgHexFromRow(row);
            previewEl.style.backgroundImage = carouselSlideBgOpacityPreviewBackground(hex, v);
            previewEl.style.backgroundSize = 'auto, 8px 8px, 8px 8px, 8px 8px, 8px 8px';
            previewEl.style.backgroundColor = 'transparent';
        }
    }
    function bindCarouselSlideBgOpacityIn(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-text-bg-opacity-range').forEach(syncCarouselSlideBgOpacityDisplay);
    }
    function carouselSlideBgWidthOptionsHtml(sectionKey, idx, selectedPct) {
        var pct = parseInt(selectedPct, 10);
        if (isNaN(pct) || pct < 30 || pct > 100) pct = 70;
        var options = [100, 90, 80, 70, 60, 50, 40, 30];
        var html = options.map(function(value) {
            return '<option value="' + value + '"' + (pct === value ? ' selected' : '') + '>' + value + '%</option>';
        }).join('');
        return '<div class="carousel-slide-bg-width-control flex flex-wrap items-center gap-x-2 gap-y-1 w-full basis-full mt-1">' +
            '<span class="text-xs font-medium text-muted-foreground shrink-0 w-24">' + @json(__('Breedte')) + '</span>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_bg_width_percent]" class="kt-input text-sm w-full max-w-[8rem] carousel-slide-text-bg-width-select" title="' + @json(__('Breedte tekstblok op slide (%)')) + '">' +
            html +
            '</select>' +
            '</div>';
    }
    function carouselSlideBgOpacityControlsHtml(sectionKey, idx, hex, storedOpacity, widthPercent) {
        var opacityId = 'carousel-bg-opacity-' + sectionKey + '-' + idx;
        var sliderVal = carouselSlideBgOpacitySliderValue(hex, storedOpacity);
        return '<div class="carousel-slide-bg-opacity-control flex flex-wrap items-center gap-x-2 gap-y-1 w-full basis-full">' +
            '<span class="text-xs font-medium text-muted-foreground shrink-0 w-24">' + @json(__('Transparantie')) + '</span>' +
            '<div class="carousel-slide-text-bg-opacity-slider hero-overlay-opacity-slider flex-1 min-w-[8rem] max-w-[14rem]">' +
            '<input type="range" name="home_sections[' + sectionKey + '][items][' + idx + '][text_bg_opacity]" id="' + opacityId + '" class="carousel-slide-text-bg-opacity-range hero-overlay-opacity-range w-full" min="0" max="100" step="1" value="' + sliderVal + '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + sliderVal + '" aria-describedby="' + opacityId + '-value" title="' + {!! json_encode(__('0 = volledig doorzichtig, 100 = ondoorzichtig'), 15) !!} + '">' +
            '</div>' +
            '<span id="' + opacityId + '-value" class="carousel-slide-text-bg-opacity-value inline-flex items-center justify-center min-w-[2.75rem] rounded-md bg-muted px-2 py-0.5 text-xs font-semibold tabular-nums text-foreground shrink-0" aria-live="polite">' + sliderVal + '%</span>' +
            '<span id="' + opacityId + '-preview" class="carousel-slide-text-bg-opacity-preview h-10 w-10 rounded border border-input shrink-0 shadow-sm" title="' + @json(__('Voorbeeld achtergrondvlak')) + '" role="img" aria-label="' + @json(__('Voorbeeld achtergrond')) + '"></span>' +
            '</div>' +
            carouselSlideBgWidthOptionsHtml(sectionKey, idx, widthPercent);
    }
    function syncHeroOverlayOpacityDisplay(range) {
        if (!range || !range.id) return;
        var valueEl = document.getElementById(range.id + '-value');
        var v = String(range.value);
        range.setAttribute('aria-valuenow', v);
        if (valueEl) valueEl.textContent = v + '%';
    }
    function bindHeroAdminColorControlsIn(container) {
        var root = container && container.querySelectorAll ? container : document;
        root.querySelectorAll('.hero-overlay-opacity-range').forEach(syncHeroOverlayOpacityDisplay);
    }
    window.bindHeroAdminColorControlsIn = bindHeroAdminColorControlsIn;
    bindHeroAdminColorControlsIn(document);
    function handleHeroAdminColorControlEvent(e) {
        var target = e.target;
        if (!target || !target.closest) return;
        var titlePicker = target.closest('.hero-title-highlight-color-picker');
        if (titlePicker) {
            var titleTargetId = titlePicker.getAttribute('data-target-input');
            var titleHex = titleTargetId && document.getElementById(titleTargetId);
            if (titleHex) titleHex.value = titlePicker.value;
            return;
        }
        var titleHexInp = target.closest('.hero-title-highlight-hex-input');
        if (titleHexInp && titleHexInp.id) {
            var titleCp = document.getElementById(titleHexInp.id + '_color');
            if (titleCp) {
                var tv = (titleHexInp.value || '').trim();
                if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(tv)) titleCp.value = expandShortHex(tv);
            }
            return;
        }
        var subtitlePicker = target.closest('.hero-subtitle-color-picker');
        if (subtitlePicker) {
            var subtitleTargetId = subtitlePicker.getAttribute('data-target-input');
            var subtitleHex = subtitleTargetId && document.getElementById(subtitleTargetId);
            if (subtitleHex) subtitleHex.value = subtitlePicker.value;
            return;
        }
        var subtitleHexInp = target.closest('.hero-subtitle-color-hex-input');
        if (subtitleHexInp && subtitleHexInp.id) {
            var subtitleCp = document.getElementById(subtitleHexInp.id + '_color');
            if (subtitleCp) {
                var sv = (subtitleHexInp.value || '').trim();
                if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(sv)) subtitleCp.value = expandShortHex(sv);
            }
            return;
        }
        var overlayPicker = target.closest('.hero-overlay-color-picker');
        if (overlayPicker) {
            var overlayTargetId = overlayPicker.getAttribute('data-target-input');
            var overlayHex = overlayTargetId && document.getElementById(overlayTargetId);
            if (overlayHex) overlayHex.value = overlayPicker.value;
            return;
        }
        var overlayHexInp = target.closest('.hero-overlay-hex-input');
        if (overlayHexInp && overlayHexInp.id) {
            var overlayCp = document.getElementById(overlayHexInp.id + '_color');
            if (overlayCp) {
                var ov = (overlayHexInp.value || '').trim();
                if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(ov)) overlayCp.value = expandShortHex(ov);
            }
            return;
        }
        var carouselTextPicker = target.closest('.carousel-slide-text-color-picker');
        if (carouselTextPicker) {
            var carouselTextTargetId = carouselTextPicker.getAttribute('data-target-input');
            var carouselTextHex = carouselTextTargetId && document.getElementById(carouselTextTargetId);
            if (carouselTextHex) carouselTextHex.value = carouselTextPicker.value;
            return;
        }
        var carouselTextHexInp = target.closest('.carousel-slide-text-color-hex-input');
        if (carouselTextHexInp && carouselTextHexInp.id) {
            var carouselTextCp = document.getElementById(carouselTextHexInp.id + '_color');
            if (carouselTextCp) {
                var cv = (carouselTextHexInp.value || '').trim();
                if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(cv)) carouselTextCp.value = expandShortHex(cv);
            }
            return;
        }
        var carouselBgPicker = target.closest('.carousel-slide-text-bg-color-picker');
        if (carouselBgPicker) {
            var carouselBgTargetId = carouselBgPicker.getAttribute('data-target-input');
            var carouselBgHex = carouselBgTargetId && document.getElementById(carouselBgTargetId);
            if (carouselBgHex) carouselBgHex.value = carouselBgPicker.value;
            var carouselBgRow = getTextBgFieldsRow(carouselBgPicker);
            var carouselBgOpacityRange = carouselBgRow && carouselBgRow.querySelector('.carousel-slide-text-bg-opacity-range');
            if (carouselBgOpacityRange) syncCarouselSlideBgOpacityDisplay(carouselBgOpacityRange);
            return;
        }
        var carouselBgHexInp = target.closest('.carousel-slide-text-bg-color-hex-input');
        if (carouselBgHexInp && carouselBgHexInp.id) {
            var carouselBgCp = document.getElementById(carouselBgHexInp.id + '_color');
            if (carouselBgCp) {
                var bgv = (carouselBgHexInp.value || '').trim();
                if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(bgv)) carouselBgCp.value = expandShortHex(bgv);
            }
            var carouselBgHexRow = getTextBgFieldsRow(carouselBgHexInp);
            var carouselBgHexOpacityRange = carouselBgHexRow && carouselBgHexRow.querySelector('.carousel-slide-text-bg-opacity-range');
            if (carouselBgHexOpacityRange) syncCarouselSlideBgOpacityDisplay(carouselBgHexOpacityRange);
            return;
        }
        var carouselBgOpacityRangeEvt = target.closest('.carousel-slide-text-bg-opacity-range');
        if (carouselBgOpacityRangeEvt) {
            syncCarouselSlideBgOpacityDisplay(carouselBgOpacityRangeEvt);
            return;
        }
        var opacityRange = target.closest('.hero-overlay-opacity-range');
        if (opacityRange) syncHeroOverlayOpacityDisplay(opacityRange);
    }
    document.addEventListener('input', handleHeroAdminColorControlEvent);
    document.addEventListener('change', handleHeroAdminColorControlEvent);

    document.querySelectorAll('.cta-image-upload-area').forEach(function(area) {
        var sectionKey = area.getAttribute('data-section-key');
        if (!sectionKey) return;
        var fileInput = document.querySelector('.cta-image-file-input[data-section-key="' + sectionKey + '"]');
        var urlInput = document.getElementById('cta-' + sectionKey + '-background_image_url');
        var preview = document.getElementById('cta-' + sectionKey + '-bg-preview');
        var wrapper = document.getElementById('cta-' + sectionKey + '-bg-preview-wrapper');
        if (!fileInput || !urlInput) return;
        if (typeof window.bindAdminUploadAreaClick === 'function') {
            window.bindAdminUploadAreaClick(area, fileInput, { clearInputFirst: false });
        } else {
            area.addEventListener('click', function(e) { e.preventDefault(); fileInput.click(); });
        }
        area.addEventListener('dragover', function(e) { e.preventDefault(); e.stopPropagation(); area.classList.add('border-primary'); });
        area.addEventListener('dragleave', function(e) { e.preventDefault(); area.classList.remove('border-primary'); });
        area.addEventListener('drop', function(e) { e.preventDefault(); area.classList.remove('border-primary'); if (e.dataTransfer.files.length) handleHeroImageFile(e.dataTransfer.files[0], fileInput, urlInput, preview, wrapper, area); });
        fileInput.addEventListener('change', function() { if (this.files && this.files.length) handleHeroImageFile(this.files[0], fileInput, urlInput, preview, wrapper, area); });
    });

    document.querySelectorAll('.image-remove-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var urlInputId = btn.getAttribute('data-url-input-id');
            var previewId = btn.getAttribute('data-preview-id');
            var wrapperId = btn.getAttribute('data-preview-wrapper-id');
            if (!urlInputId || !previewId) return;
            var cardItem = btn.closest && btn.closest('.cards-ronde-hoeken-item');
            var urlInput = document.getElementById(urlInputId);
            var preview = document.getElementById(previewId);
            if (cardItem) {
                var idEsc = String(urlInputId).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
                var scopedUrl = cardItem.querySelector('[id="' + idEsc + '"]');
                if (scopedUrl) urlInput = scopedUrl;
                var scopedPrev = cardItem.querySelector('img.cards-ronde-hoeken-upload-preview');
                if (scopedPrev) preview = scopedPrev;
            }
            var wrapper = wrapperId ? document.getElementById(wrapperId) : null;
            if (urlInput) urlInput.value = '';
            if (preview) {
                var defaultSrc = preview.getAttribute('data-default-src') || '';
                if (defaultSrc) {
                    preview.src = defaultSrc;
                    preview.classList.remove('hidden');
                    if (wrapper) wrapper.classList.remove('hidden');
                } else {
                    preview.src = '';
                    preview.classList.add('hidden');
                    if (wrapper) wrapper.classList.add('hidden');
                }
            }
        });
    });

    // Carousel: drag-and-drop upload + slides (website-media); bindCarouselSlidesIn voor dynamisch toegevoegde secties
    var carouselDragHandleHtml = '<span class="carousel-slide-drag-handle cursor-grab active:cursor-grabbing touch-none shrink-0 p-1 rounded text-muted-foreground hover:text-foreground" title="' + @json(__('Sleep om volgorde te wijzigen')) + '" aria-label="' + @json(__('Volgorde wijzigen')) + '"><svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg></span>';
    var carouselSlideImageTrashHtml = '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
    function getWebsiteMediaDeleteUrl(uuid) {
        var meta = document.getElementById('home-sections-meta');
        var base = meta && meta.getAttribute('data-website-media-delete-url');
        if (!base || !uuid) return '';
        return base.replace(/\/$/, '') + '/' + encodeURIComponent(uuid);
    }
    function getCarouselSlideMediaUrl(uuid) {
        uuid = (uuid || '').trim();
        if (!uuid) return '';
        var meta = document.getElementById('home-sections-meta');
        var base = meta && meta.getAttribute('data-website-media-serve-base');
        if (base) return base.replace(/\/$/, '') + '/' + encodeURIComponent(uuid);
        return '/website-media/' + encodeURIComponent(uuid);
    }
    function handleCarouselSlidePreviewImgError(img) {
        if (!img || img.getAttribute('data-carousel-preview-error-handled') === '1') return;
        img.setAttribute('data-carousel-preview-error-handled', '1');
        var row = img.closest('.carousel-slide-row');
        if (!row) return;
        var uuidInp = row.querySelector('input[name$="[uuid]"]');
        if (uuidInp) uuidInp.value = '';
        row.setAttribute('data-uuid', '');
        img.removeAttribute('data-carousel-preview-uuid');
        img.src = '';
        img.classList.add('hidden');
        var uploadZone = row.querySelector('.carousel-slide-preview-upload');
        if (uploadZone) {
            uploadZone.classList.remove('hidden');
            bindCarouselSlidePreviewUpload(row);
        }
        var removeBtn = row.querySelector('.carousel-slide-image-remove');
        if (removeBtn) removeBtn.classList.add('hidden');
    }
    function bindCarouselSlidePreviewImgError(img) {
        if (!img || img.getAttribute('data-carousel-preview-error-bound') === '1') return;
        img.setAttribute('data-carousel-preview-error-bound', '1');
        img.addEventListener('error', function() { handleCarouselSlidePreviewImgError(img); });
    }
    function bindCarouselSlidePreviewImgErrorsIn(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-preview-img').forEach(bindCarouselSlidePreviewImgError);
    }
    var carouselSlidePreviewModal = document.getElementById('carousel-slide-preview-modal');
    var carouselSlidePreviewModalImg = document.getElementById('carousel-slide-preview-modal-img');
    var carouselSlidePreviewModalClose = document.getElementById('carousel-slide-preview-modal-close');
    function openCarouselSlidePreviewModal(src) {
        if (!carouselSlidePreviewModal || !carouselSlidePreviewModalImg || !src) return;
        carouselSlidePreviewModalImg.src = src;
        carouselSlidePreviewModal.classList.remove('hidden');
        carouselSlidePreviewModal.classList.add('flex');
        carouselSlidePreviewModal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closeCarouselSlidePreviewModal() {
        if (!carouselSlidePreviewModal) return;
        carouselSlidePreviewModal.classList.add('hidden');
        carouselSlidePreviewModal.classList.remove('flex');
        carouselSlidePreviewModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        if (carouselSlidePreviewModalImg) carouselSlidePreviewModalImg.src = '';
    }
    function bindCarouselSlidePreviewLightbox(img) {
        if (!img || img.getAttribute('data-carousel-preview-lightbox-bound') === '1') return;
        if (img.classList.contains('hidden')) return;
        img.setAttribute('data-carousel-preview-lightbox-bound', '1');
        img.classList.add('cursor-zoom-in');
        if (!img.getAttribute('title')) img.setAttribute('title', @json(__('Klik om groot te bekijken')));
        if (!img.getAttribute('role')) img.setAttribute('role', 'button');
        if (!img.hasAttribute('tabindex')) img.setAttribute('tabindex', '0');
        img.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var src = img.currentSrc || img.src;
            if (!src || img.classList.contains('hidden')) return;
            openCarouselSlidePreviewModal(src);
        });
        img.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                e.stopPropagation();
                var src = img.currentSrc || img.src;
                if (src && !img.classList.contains('hidden')) openCarouselSlidePreviewModal(src);
            }
        });
    }
    function bindCarouselSlidePreviewLightboxIn(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-preview-img').forEach(function(img) {
            if (!img.classList.contains('hidden') && (img.src || img.getAttribute('src'))) {
                bindCarouselSlidePreviewLightbox(img);
            }
        });
    }
    function carouselSlideHexInputHtml(sectionKey, idx, field, value, id, placeholder, inputClass) {
        var safeVal = (value || '').replace(/"/g, '&quot;');
        return '<div class="carousel-slide-hex-input-wrap relative shrink-0 flex-none w-[90px] min-w-[90px] max-w-[90px]">' +
            '<input type="text" name="home_sections[' + sectionKey + '][items][' + idx + '][' + field + ']" id="' + id + '" class="' + inputClass + ' kt-input w-full font-mono text-sm home-section-hex-input" value="' + safeVal + '" placeholder="' + placeholder + '" maxlength="7" data-skip-validation-wrapper="1">' +
            '</div>';
    }
    function carouselSlideAltInputHtml(sectionKey, idx, alt) {
        var safeAlt = (alt || '').replace(/"/g, '&quot;');
        var clearHidden = (alt || '').trim() !== '' ? '' : ' hidden';
        return '<div class="carousel-slide-alt-input-wrap relative flex-1 min-w-0">' +
            '<input type="text" name="home_sections[' + sectionKey + '][items][' + idx + '][alt]" value="' + safeAlt + '" placeholder="Bijv. Comfortabel, betrouwbaar en altijd op tijd" class="kt-input carousel-slide-alt-input w-full min-w-0 text-sm pe-9">' +
            '<button type="button" class="carousel-slide-alt-clear kt-btn kt-btn-sm kt-btn-icon kt-btn-ghost absolute end-1 top-1/2 z-[2] -translate-y-1/2' + clearHidden + '" aria-label="' + @json(__('Tekst wissen')) + '" tabindex="-1" title="' + @json(__('Tekst wissen')) + '"><i class="ki-filled ki-cross text-sm"></i></button>' +
            '</div>';
    }
    function bindCarouselSlideAltClear(wrap) {
        if (!wrap || wrap.getAttribute('data-carousel-alt-clear-bound') === '1') return;
        var input = wrap.querySelector('.carousel-slide-alt-input');
        var btn = wrap.querySelector('.carousel-slide-alt-clear');
        if (!input || !btn) return;
        wrap.setAttribute('data-carousel-alt-clear-bound', '1');
        function syncClearBtn() {
            btn.classList.toggle('hidden', !String(input.value || '').trim());
        }
        input.addEventListener('input', syncClearBtn);
        input.addEventListener('change', syncClearBtn);
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            try { input.focus(); } catch (err) { /* ignore */ }
            syncClearBtn();
        });
        syncClearBtn();
    }
    function bindCarouselSlideAltClearIn(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-alt-input-wrap').forEach(bindCarouselSlideAltClear);
    }
    function fixCarouselHexInputLayout(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-text-bg-color-hex-input, .carousel-slide-text-color-hex-input').forEach(function(inp) {
            inp.style.paddingRight = '';
            inp.style.width = '';
            var iconWrap = inp.parentElement && inp.parentElement.querySelector('.validation-icon-wrapper');
            if (iconWrap) iconWrap.remove();
            var wrap = inp.closest('.carousel-slide-hex-input-wrap');
            if (!wrap) {
                wrap = document.createElement('div');
                wrap.className = 'carousel-slide-hex-input-wrap relative shrink-0 flex-none w-[90px] min-w-[90px] max-w-[90px]';
                inp.parentNode.insertBefore(wrap, inp);
                wrap.appendChild(inp);
            }
            wrap.classList.add('shrink-0', 'flex-none', 'w-[90px]', 'min-w-[90px]', 'max-w-[90px]');
            wrap.style.width = '90px';
            wrap.style.minWidth = '90px';
            wrap.style.maxWidth = '90px';
            var badWrapper = inp.parentElement;
            if (badWrapper && badWrapper !== wrap && badWrapper.classList.contains('relative') && badWrapper.style.width === '100%') {
                wrap.appendChild(inp);
                if (!badWrapper.querySelector('input, select, textarea') && !badWrapper.querySelector('.validation-icon-wrapper')) {
                    badWrapper.remove();
                }
            }
            var flexRow = inp.closest('.flex.items-center.gap-2');
            if (flexRow && flexRow.classList.contains('relative') && flexRow.style.width === '100%') {
                flexRow.classList.remove('relative');
                flexRow.style.width = '';
                flexRow.style.position = '';
            }
        });
    }
    if (carouselSlidePreviewModal) {
        if (carouselSlidePreviewModalClose) {
            carouselSlidePreviewModalClose.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                closeCarouselSlidePreviewModal();
            });
        }
        carouselSlidePreviewModal.addEventListener('click', function(e) {
            if (e.target === carouselSlidePreviewModal) closeCarouselSlidePreviewModal();
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && carouselSlidePreviewModal && !carouselSlidePreviewModal.classList.contains('hidden')) {
                closeCarouselSlidePreviewModal();
            }
        });
    }
    function setCarouselSlidePreviewImage(row, uuid, imageUrl) {
        uuid = (uuid || '').trim();
        var hasImage = uuid !== '';
        var resolvedUrl = hasImage ? (imageUrl || getCarouselSlideMediaUrl(uuid)) : '';
        var img = row.querySelector('.carousel-slide-preview-img');
        var uploadZone = row.querySelector('.carousel-slide-preview-upload');
        var removeBtn = row.querySelector('.carousel-slide-image-remove');
        var uuidInp = row.querySelector('input[name$="[uuid]"]');
        if (uuidInp) uuidInp.value = uuid;
        row.setAttribute('data-uuid', uuid);
        if (img) {
            img.removeAttribute('data-carousel-preview-error-handled');
            if (hasImage) {
                img.setAttribute('data-carousel-preview-uuid', uuid);
                img.src = resolvedUrl;
                img.classList.remove('hidden');
                bindCarouselSlidePreviewImgError(img);
                bindCarouselSlidePreviewLightbox(img);
            } else {
                img.removeAttribute('data-carousel-preview-uuid');
                img.src = '';
                img.classList.add('hidden');
            }
        }
        if (uploadZone) uploadZone.classList.toggle('hidden', hasImage);
        if (removeBtn) removeBtn.classList.toggle('hidden', !hasImage);
        if (!hasImage) bindCarouselSlidePreviewUpload(row);
    }
    function getCarouselUploadUrlForRow(row) {
        var cardBody = row.closest('.home-section-card-body');
        var area = cardBody && cardBody.querySelector('.carousel-upload-area[data-upload-url]');
        return area ? area.getAttribute('data-upload-url') : '';
    }
    function setCarouselSlidePreviewUploadStatus(row, message, isError) {
        var statusEl = row.querySelector('.carousel-slide-preview-upload-status');
        if (!statusEl) return;
        if (!message) {
            statusEl.textContent = '';
            statusEl.classList.add('hidden');
            statusEl.classList.remove('text-destructive');
            return;
        }
        statusEl.textContent = message;
        statusEl.classList.remove('hidden');
        statusEl.classList.toggle('text-destructive', !!isError);
        statusEl.classList.toggle('text-primary', !isError);
    }
    function uploadCarouselFileToRow(row, file) {
        var uploadUrl = getCarouselUploadUrlForRow(row);
        if (!uploadUrl || !file) return Promise.reject(new Error(@json(__('Upload niet beschikbaar.'))));
        if (!file.type || !file.type.startsWith('image/')) {
            return Promise.reject(new Error({!! json_encode(__('Alleen afbeeldingen (JPG, PNG, WebP).'), 15) !!}));
        }
        if (file.size > 5 * 1024 * 1024) {
            return Promise.reject(new Error(@json(__('Maximaal 5MB per afbeelding.'))));
        }
        var uploadZone = row.querySelector('.carousel-slide-preview-upload');
        var token = (csrfToken && csrfToken.getAttribute('content')) || '';
        if (uploadZone) {
            uploadZone.setAttribute('aria-busy', 'true');
            uploadZone.classList.add('pointer-events-none', 'opacity-70');
        }
        setCarouselSlidePreviewUploadStatus(row, @json(__('Uploaden...')), false);
        var fd = new FormData();
        fd.append('file', file);
        fd.append('_token', token);
        if (window.__websitePageModuleName) fd.append('module', window.__websitePageModuleName);
        return fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function(r) { return r.ok ? r.json() : r.json().then(function(d) { throw new Error(d.message || (d.errors && d.errors.file && d.errors.file[0]) || @json(__('Upload mislukt'))); }); })
            .then(function(d) {
                var uuid = (d && d.uuid) ? d.uuid : '';
                var url = (d && d.url) ? d.url : getCarouselSlideMediaUrl(uuid);
                setCarouselSlidePreviewImage(row, uuid, url);
                setCarouselSlidePreviewUploadStatus(row, @json(__('Geüpload')), false);
                setTimeout(function() { setCarouselSlidePreviewUploadStatus(row, ''); }, 2000);
                return d;
            })
            .catch(function(err) {
                setCarouselSlidePreviewUploadStatus(row, err.message || @json(__('Upload mislukt')), true);
                throw err;
            })
            .finally(function() {
                if (uploadZone) {
                    uploadZone.removeAttribute('aria-busy');
                    uploadZone.classList.remove('pointer-events-none', 'opacity-70');
                }
                var fileInput = row.querySelector('.carousel-slide-preview-file-input');
                if (fileInput) fileInput.value = '';
            });
    }
    function openCarouselSlideFilePicker(fileInput) {
        if (!fileInput) return;
        if (typeof window.openAdminFilePicker === 'function') {
            window.openAdminFilePicker(fileInput, { clearInputFirst: true });
        } else {
            try { fileInput.value = ''; } catch (err) { /* ignore */ }
            fileInput.click();
        }
    }
    function bindCarouselSlidePreviewUpload(row) {
        if (!row) return;
        var uploadZone = row.querySelector('.carousel-slide-preview-upload');
        var fileInput = row.querySelector('.carousel-slide-preview-file-input');
        if (!uploadZone || !fileInput || uploadZone.classList.contains('hidden')) return;
        if (uploadZone.getAttribute('data-carousel-preview-upload-bound') === '1') return;
        uploadZone.setAttribute('data-carousel-preview-upload-bound', '1');
        if (typeof window.bindAdminUploadAreaClick === 'function') {
            window.bindAdminUploadAreaClick(uploadZone, fileInput, { clearInputFirst: true });
        } else {
            uploadZone.addEventListener('click', function(e) {
                if (e.target.closest('.carousel-slide-image-remove')) return;
                e.preventDefault();
                e.stopPropagation();
                openCarouselSlideFilePicker(fileInput);
            });
        }
        uploadZone.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                e.stopPropagation();
                openCarouselSlideFilePicker(fileInput);
            }
        });
        uploadZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.stopPropagation();
            uploadZone.classList.add('border-primary');
        });
        uploadZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            uploadZone.classList.remove('border-primary');
        });
        uploadZone.addEventListener('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            uploadZone.classList.remove('border-primary');
            var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
            if (file) {
                uploadCarouselFileToRow(row, file).catch(function(err) { alert(err.message || @json(__('Upload mislukt.'))); });
            }
        });
        if (fileInput) {
            fileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    uploadCarouselFileToRow(row, this.files[0]).catch(function(err) { alert(err.message || @json(__('Upload mislukt.'))); });
                }
            });
        }
    }
    function bindCarouselSlidePreviewUploadIn(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slide-row').forEach(function(row) {
            bindCarouselSlidePreviewUpload(row);
        });
    }
    function carouselSlidePreviewHtml(uuid, imageUrl) {
        uuid = (uuid || '').trim();
        var hasImage = uuid !== '';
        var resolvedUrl = hasImage ? (imageUrl || getCarouselSlideMediaUrl(uuid)) : '';
        var safeUrl = resolvedUrl.replace(/"/g, '&quot;');
        var safeUuid = uuid.replace(/"/g, '&quot;');
        return '<div class="carousel-slide-preview shrink-0 flex flex-col items-center gap-1">' +
            '<div class="relative h-20 w-28 shrink-0">' +
            '<img src="' + safeUrl + '" alt="" class="carousel-slide-preview-img absolute inset-0 h-full w-full object-cover rounded border border-border' + (hasImage ? ' cursor-zoom-in' : ' hidden') + '"' + (hasImage ? ' data-carousel-preview-uuid="' + safeUuid + '" title="' + @json(__('Klik om groot te bekijken')) + '" role="button" tabindex="0"' : '') + '>' +
            '<div class="carousel-slide-preview-upload absolute inset-0 rounded border border-dashed border-border bg-muted/30 flex flex-col items-center justify-center gap-0.5 text-center px-1 cursor-pointer hover:border-primary hover:bg-muted/50' + (hasImage ? ' hidden' : '') + '" role="button" tabindex="0" aria-label="' + @json(__('Afbeelding uploaden voor deze slide')) + '">' +
            '<span class="text-xs font-medium text-secondary-foreground leading-tight">' + @json(__('Klik of sleep')) + '</span>' +
            '<span class="text-[10px] text-muted-foreground leading-tight">' + {!! json_encode(__('JPG, PNG, WebP'), 15) !!} + '</span>' +
            '<span class="carousel-slide-preview-upload-status text-[10px] text-primary hidden" aria-live="polite"></span></div>' +
            '<input type="file" class="carousel-slide-preview-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" tabindex="-1" aria-hidden="true">' +
            '</div>' +
            '<button type="button" class="carousel-slide-image-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive' + (hasImage ? '' : ' hidden') + '" title="' + @json(__('Afbeelding verwijderen')) + '" aria-label="' + @json(__('Afbeelding verwijderen')) + '">' +
            carouselSlideImageTrashHtml + '</button></div>';
    }
    var carouselCaptionAnimationOptions = [
        { value: 'rise', label: @json(__('Woorden omhoog')) },
        { value: 'fade', label: @json(__('Infaden')) },
        { value: 'slide_left', label: @json(__('Van links')) },
        { value: 'zoom', label: @json(__('Inzoomen')) },
        { value: 'blur', label: @json(__('Scherp worden')) }
    ];
    var carouselCaptionAnimationDurationOptions = [
        { value: 300, label: {!! json_encode(__('0,3 s'), 15) !!} },
        { value: 450, label: {!! json_encode(__('0,45 s'), 15) !!} },
        { value: 550, label: {!! json_encode(__('0,55 s (standaard)'), 15) !!} },
        { value: 800, label: {!! json_encode(__('0,8 s'), 15) !!} },
        { value: 1000, label: @json(__('1 s')) },
        { value: 1500, label: {!! json_encode(__('1,5 s'), 15) !!} },
        { value: 2000, label: @json(__('2 s')) },
        { value: 3000, label: @json(__('3 s')) },
        { value: 4000, label: @json(__('4 s')) }
    ];
    var carouselCaptionAnimationStaggerOptions = [
        { value: 0, label: @json(__('Geen')) },
        { value: 50, label: {!! json_encode(__('0,05 s'), 15) !!} },
        { value: 90, label: {!! json_encode(__('0,09 s (standaard)'), 15) !!} },
        { value: 120, label: {!! json_encode(__('0,12 s'), 15) !!} },
        { value: 150, label: {!! json_encode(__('0,15 s'), 15) !!} },
        { value: 200, label: {!! json_encode(__('0,2 s'), 15) !!} },
        { value: 300, label: {!! json_encode(__('0,3 s'), 15) !!} },
        { value: 500, label: {!! json_encode(__('0,5 s'), 15) !!} }
    ];
    function buildCarouselSlideBgColorHtml(sectionKey, idx, textBgColor, textBgOpacity, textBgWidthPercent) {
        var safeBg = (textBgColor || '').replace(/"/g, '&quot;');
        var bgId = 'carousel-bg-color-' + sectionKey + '-' + idx;
        var bgPickerVal = (safeBg && /^#/.test(safeBg)) ? safeBg : '#000000';
        return '<div class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-1">' +
            '<span class="text-xs font-medium text-muted-foreground shrink-0 w-24">' + @json(__('Achtergrond')) + '</span>' +
            '<input type="color" id="' + bgId + '_color" class="carousel-slide-text-bg-color-picker h-10 w-14 rounded border border-input cursor-pointer shrink-0" value="' + bgPickerVal + '" title="' + @json(__('Achtergrondkleur tekstblok')) + '" data-target-input="' + bgId + '">' +
            carouselSlideHexInputHtml(sectionKey, idx, 'text_bg_color', safeBg, bgId, '#000000', 'carousel-slide-text-bg-color-hex-input') +
            '</div>' +
            carouselSlideBgOpacityControlsHtml(sectionKey, idx, safeBg, textBgOpacity, textBgWidthPercent);
    }
    function buildCarouselSlideCaptionOptionsHtml(sectionKey, idx, opts) {
        opts = opts || {};
        var textSizePx = parseInt(opts.textSizePx, 10);
        if (isNaN(textSizePx) || textSizePx < 12 || textSizePx > 50) textSizePx = 24;
        textSizePx = Math.round(textSizePx / 2) * 2;
        var textPosition = opts.textPosition || 'bottom';
        if (['top', 'center', 'bottom'].indexOf(textPosition) === -1) textPosition = 'bottom';
        var textAnimation = opts.textAnimation || 'rise';
        var animDurationMs = parseInt(opts.textAnimationDurationMs, 10);
        if (isNaN(animDurationMs) || animDurationMs < 200 || animDurationMs > 5000) animDurationMs = 550;
        var animStaggerMs = parseInt(opts.textAnimationStaggerMs, 10);
        if (isNaN(animStaggerMs) || animStaggerMs < 0 || animStaggerMs > 1000) animStaggerMs = 90;
        var sizeHtml = '';
        for (var px = 12; px <= 50; px += 2) {
            sizeHtml += '<option value="' + px + '"' + (px === textSizePx ? ' selected' : '') + '>' + px + ' px</option>';
        }
        var posHtml = [
            { value: 'top', label: @json(__('Boven')) },
            { value: 'center', label: @json(__('Midden')) },
            { value: 'bottom', label: @json(__('Onder')) }
        ].map(function(p) {
            return '<option value="' + p.value + '"' + (textPosition === p.value ? ' selected' : '') + '>' + p.label + '</option>';
        }).join('');
        var animHtml = carouselCaptionAnimationOptions.map(function(a) {
            return '<option value="' + a.value + '"' + (textAnimation === a.value ? ' selected' : '') + '>' + a.label + '</option>';
        }).join('');
        var durationHtml = carouselCaptionAnimationDurationOptions.map(function(d) {
            return '<option value="' + d.value + '"' + (animDurationMs === d.value ? ' selected' : '') + '>' + d.label + '</option>';
        }).join('');
        var staggerHtml = carouselCaptionAnimationStaggerOptions.map(function(s) {
            return '<option value="' + s.value + '"' + (animStaggerMs === s.value ? ' selected' : '') + '>' + s.label + '</option>';
        }).join('');
        return '<div class="carousel-slide-caption-options flex flex-row flex-nowrap items-end gap-2 mt-2 max-w-full">' +
            '<div class="carousel-slide-caption-field w-28 flex-none"><label class="block text-xs font-medium text-muted-foreground mb-1">' + @json(__('Tekstgrootte')) + '</label>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_size_px]" class="kt-input w-full text-sm carousel-slide-text-size-select">' + sizeHtml + '</select></div>' +
            '<div class="carousel-slide-caption-field w-28 flex-none"><label class="block text-xs font-medium text-muted-foreground mb-1">' + @json(__('Positie')) + '</label>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_position]" class="kt-input w-full text-sm carousel-slide-text-position-select">' + posHtml + '</select></div>' +
            '<div class="carousel-slide-caption-field w-40 flex-none"><label class="block text-xs font-medium text-muted-foreground mb-1">' + @json(__('Animatie')) + '</label>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_animation]" class="kt-input w-full text-sm carousel-slide-text-animation-select">' + animHtml + '</select></div>' +
            '</div>' +
            '<div class="carousel-slide-caption-timing-options flex flex-row flex-nowrap items-end gap-2 mt-2 max-w-full">' +
            '<div class="carousel-slide-caption-field w-44 flex-none"><label class="block text-xs font-medium text-muted-foreground mb-1">' + @json(__('Animatieduur (per woord)')) + '</label>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_animation_duration_ms]" class="kt-input w-full text-sm carousel-slide-text-animation-duration-select">' + durationHtml + '</select></div>' +
            '<div class="carousel-slide-caption-field w-44 flex-none"><label class="block text-xs font-medium text-muted-foreground mb-1">' + @json(__('Pauze tussen woorden')) + '</label>' +
            '<select name="home_sections[' + sectionKey + '][items][' + idx + '][text_animation_stagger_ms]" class="kt-input w-full text-sm carousel-slide-text-animation-stagger-select">' + staggerHtml + '</select></div>' +
            '</div>';
    }
    function reindexCarouselRows(listEl, sectionKey) {
        var rows = listEl.querySelectorAll('.carousel-slide-row');
        rows.forEach(function(row, i) {
            var uuidInp = row.querySelector('input[name$="[uuid]"]');
            var altInp = row.querySelector('input[name$="[alt]"]');
            var textColorInp = row.querySelector('input[name$="[text_color]"]');
            var textColorId = 'carousel-text-color-' + sectionKey + '-' + i;
            if (uuidInp) uuidInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][uuid]';
            if (altInp) altInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][alt]';
            if (textColorInp) {
                textColorInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_color]';
                textColorInp.id = textColorId;
            }
            var textColorPicker = row.querySelector('.carousel-slide-text-color-picker');
            if (textColorPicker) {
                textColorPicker.id = textColorId + '_color';
                textColorPicker.setAttribute('data-target-input', textColorId);
            }
            var textBgColorInp = row.querySelector('input[name$="[text_bg_color]"]');
            var textBgColorId = 'carousel-bg-color-' + sectionKey + '-' + i;
            if (textBgColorInp) {
                textBgColorInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_bg_color]';
                textBgColorInp.id = textBgColorId;
            }
            var textBgColorPicker = row.querySelector('.carousel-slide-text-bg-color-picker');
            if (textBgColorPicker) {
                textBgColorPicker.id = textBgColorId + '_color';
                textBgColorPicker.setAttribute('data-target-input', textBgColorId);
            }
            var textBgOpacityRange = row.querySelector('.carousel-slide-text-bg-opacity-range');
            var textBgOpacityId = 'carousel-bg-opacity-' + sectionKey + '-' + i;
            if (textBgOpacityRange) {
                textBgOpacityRange.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_bg_opacity]';
                textBgOpacityRange.id = textBgOpacityId;
                textBgOpacityRange.setAttribute('aria-describedby', textBgOpacityId + '-value');
                var textBgOpacityValueEl = row.querySelector('.carousel-slide-text-bg-opacity-value');
                if (textBgOpacityValueEl) textBgOpacityValueEl.id = textBgOpacityId + '-value';
                var textBgOpacityPreviewEl = row.querySelector('.carousel-slide-text-bg-opacity-preview');
                if (textBgOpacityPreviewEl) textBgOpacityPreviewEl.id = textBgOpacityId + '-preview';
                syncCarouselSlideBgOpacityDisplay(textBgOpacityRange);
            }
            var textBgWidthSelect = row.querySelector('.carousel-slide-text-bg-width-select');
            if (textBgWidthSelect) {
                textBgWidthSelect.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_bg_width_percent]';
            }
            var sizeSel = row.querySelector('.carousel-slide-text-size-select');
            var posSel = row.querySelector('.carousel-slide-text-position-select');
            var animSel = row.querySelector('.carousel-slide-text-animation-select');
            var durationSel = row.querySelector('.carousel-slide-text-animation-duration-select');
            var staggerSel = row.querySelector('.carousel-slide-text-animation-stagger-select');
            if (sizeSel) sizeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_size_px]';
            if (posSel) posSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_position]';
            if (animSel) animSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_animation]';
            if (durationSel) durationSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_animation_duration_ms]';
            if (staggerSel) staggerSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_animation_stagger_ms]';
            var numEl = row.querySelector('.carousel-slide-num');
            if (numEl) numEl.textContent = i + 1;
        });
    }
    function initCarouselSlidesSortable(scope) {
        var root = scope && scope.nodeType === 1 ? scope : document;
        root.querySelectorAll('.carousel-slides-sortable:not([data-carousel-sortable-bound])').forEach(function(container) {
            container.setAttribute('data-carousel-sortable-bound', '1');
            var sectionKey = container.getAttribute('data-section-key');
            if (!sectionKey) return;
            if (typeof Sortable !== 'undefined' && !container._carouselSortable) {
                container._carouselSortable = new Sortable(container, {
                    handle: '.carousel-slide-drag-handle',
                    animation: 150,
                    ghostClass: 'opacity-50',
                    draggable: '.carousel-slide-row',
                    onEnd: function() { reindexCarouselRows(container, sectionKey); }
                });
            }
        });
    }
    function appendCarouselSlideRow(listEl, sectionKey, idx, uuid, url, alt, textColor) {
        var row = document.createElement('div');
        row.className = 'carousel-slide-row flex flex-wrap items-start gap-3 rounded-lg border border-border p-3 bg-muted/20';
        row.setAttribute('data-uuid', uuid || '');
        var safeUrl = (url || '').replace(/"/g, '&quot;');
        var safeUuid = (uuid || '').replace(/"/g, '&quot;');
        var safeAlt = (alt || '').replace(/"/g, '&quot;');
        var safeTextColor = (textColor || '').replace(/"/g, '&quot;');
        var textColorId = 'carousel-text-color-' + sectionKey + '-' + idx;
        var textColorPickerVal = (safeTextColor && /^#/.test(safeTextColor)) ? safeTextColor : '#ffffff';
        row.innerHTML = carouselDragHandleHtml +
            carouselSlidePreviewHtml(uuid, url) +
            '<div class="carousel-slide-row-fields flex-1 min-w-[12rem] space-y-1">' +
            '<label class="block text-xs font-medium text-muted-foreground">' + @json(__('Slide')) + ' <span class="carousel-slide-num">' + (idx + 1) + '</span> ' + @json(__('· tekst op carousel')) + '</label>' +
            '<div class="flex flex-wrap items-center gap-2">' +
            carouselSlideAltInputHtml(sectionKey, idx, alt) +
            '<input type="color" id="' + textColorId + '_color" class="carousel-slide-text-color-picker h-10 w-14 rounded border border-input cursor-pointer shrink-0" value="' + textColorPickerVal + '" title="' + @json(__('Tekstkleur op carousel')) + '" data-target-input="' + textColorId + '">' +
            carouselSlideHexInputHtml(sectionKey, idx, 'text_color', safeTextColor, textColorId, '#ffffff', 'carousel-slide-text-color-hex-input') +
            '</div>' +
            buildCarouselSlideBgColorHtml(sectionKey, idx, '', null, 70) +
            '<p class="text-xs text-muted-foreground">' + {!! json_encode(__('Tekstkleur leeg = wit. Kies grootte, positie en animatie voor de tekst op de website.'), 15) !!} + '</p>' +
            buildCarouselSlideCaptionOptionsHtml(sectionKey, idx, {}) +
            '</div>' +
            '<input type="hidden" name="home_sections[' + sectionKey + '][items][' + idx + '][uuid]" value="' + safeUuid + '">' +
            '<button type="button" class="carousel-slide-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive shrink-0" title="' + @json(__('Slide verwijderen')) + '" aria-label="' + @json(__('Slide verwijderen')) + '">' +
            '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>';
        listEl.appendChild(row);
        bindCarouselSlidePreviewUpload(row);
        var previewImg = row.querySelector('.carousel-slide-preview-img');
        if (previewImg) {
            bindCarouselSlidePreviewImgError(previewImg);
            bindCarouselSlidePreviewLightbox(previewImg);
        }
        var altWrap = row.querySelector('.carousel-slide-alt-input-wrap');
        if (altWrap) bindCarouselSlideAltClear(altWrap);
        var bgOpacityRange = row.querySelector('.carousel-slide-text-bg-opacity-range');
        if (bgOpacityRange) syncCarouselSlideBgOpacityDisplay(bgOpacityRange);
    }
    function setCarouselUploadStatus(area, message, isError) {
        var statusEl = area && area.querySelector('.carousel-upload-status');
        if (!statusEl) return;
        if (!message) {
            statusEl.textContent = '';
            statusEl.classList.add('hidden');
            statusEl.classList.remove('text-destructive');
            return;
        }
        statusEl.textContent = message;
        statusEl.classList.remove('hidden');
        statusEl.classList.toggle('text-destructive', !!isError);
        statusEl.classList.toggle('text-primary', !isError);
    }
    function processCarouselUploadFiles(area, fileList) {
        var sectionKey = area.getAttribute('data-section-key');
        var uploadUrl = area.getAttribute('data-upload-url');
        var listEl = sectionKey ? document.getElementById('carousel-slides-' + sectionKey) : null;
        var fileInput = sectionKey ? document.getElementById('carousel-upload-' + sectionKey) : null;
        if (!sectionKey || !uploadUrl || !listEl || !fileList || !fileList.length) return;
        var valid = [];
        for (var i = 0; i < fileList.length; i++) {
            var f = fileList[i];
            if (!f.type || !f.type.startsWith('image/')) continue;
            if (f.size > 5 * 1024 * 1024) continue;
            valid.push(f);
        }
        if (valid.length === 0) {
            setCarouselUploadStatus(area, {!! json_encode(__('Geen geldige afbeeldingen (max. 5MB, alleen JPG/PNG/WebP).'), 15) !!}, true);
            if (fileInput) fileInput.value = '';
            return;
        }
        var token = (csrfToken && csrfToken.getAttribute('content')) || '';
        area.setAttribute('aria-busy', 'true');
        area.classList.add('pointer-events-none', 'opacity-70');
        setCarouselUploadStatus(area, valid.length > 1 ? @json(__('Bezig met uploaden (:count afbeeldingen)...')).replace(':count', valid.length) : @json(__('Bezig met uploaden...')), false);
        var uploads = valid.map(function(file) {
            var fd = new FormData();
            fd.append('file', file);
            fd.append('_token', token);
            if (window.__websitePageModuleName) fd.append('module', window.__websitePageModuleName);
            return fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function(r) { return r.ok ? r.json() : r.json().then(function(d) { throw new Error(d.message || (d.errors && d.errors.file && d.errors.file[0]) || @json(__('Upload mislukt'))); }); });
        });
        Promise.all(uploads)
            .then(function(results) {
                var startIdx = listEl.querySelectorAll('.carousel-slide-row').length;
                results.forEach(function(d, i) {
                    var idx = startIdx + i;
                    var url = (d && d.url) ? d.url : ('/website-media/' + (d && d.uuid ? d.uuid : ''));
                    var uuid = (d && d.uuid) ? d.uuid : '';
                    appendCarouselSlideRow(listEl, sectionKey, idx, uuid, url, '');
                });
                setCarouselUploadStatus(area, valid.length > 1 ? @json(__(':count afbeeldingen toegevoegd.')).replace(':count', valid.length) : @json(__('Afbeelding toegevoegd.')), false);
                setTimeout(function() { setCarouselUploadStatus(area, ''); }, 2500);
            })
            .catch(function(err) {
                setCarouselUploadStatus(area, err.message || @json(__('Upload mislukt.')), true);
                alert(err.message || @json(__('Upload mislukt.')));
            })
            .finally(function() {
                area.removeAttribute('aria-busy');
                area.classList.remove('pointer-events-none', 'opacity-70');
                if (fileInput) fileInput.value = '';
            });
    }
    function bindCarouselSlidesIn(container) {
        var root = container || document;
        root.querySelectorAll('.carousel-upload-area').forEach(function(area) {
            if (area.getAttribute('data-carousel-upload-bound') === '1') return;
            var sectionKey = area.getAttribute('data-section-key');
            var fileInput = sectionKey ? document.getElementById('carousel-upload-' + sectionKey) : null;
            if (!sectionKey || !fileInput) return;
            area.setAttribute('data-carousel-upload-bound', '1');
            area.addEventListener('click', function(e) {
                if (e.target.closest('.carousel-slide-remove') || e.target.closest('.carousel-slide-image-remove')) return;
                e.preventDefault();
                fileInput.value = '';
                fileInput.click();
            });
            area.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    fileInput.value = '';
                    fileInput.click();
                }
            });
            area.addEventListener('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                area.classList.add('border-primary');
            });
            area.addEventListener('dragleave', function(e) {
                e.preventDefault();
                area.classList.remove('border-primary');
            });
            area.addEventListener('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                area.classList.remove('border-primary');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                    processCarouselUploadFiles(area, e.dataTransfer.files);
                }
            });
            fileInput.addEventListener('change', function() {
                if (this.files && this.files.length) processCarouselUploadFiles(area, this.files);
            });
        });
        initCarouselSlidesSortable(root);
        bindCarouselSlidePreviewUploadIn(root);
        bindCarouselSlidePreviewImgErrorsIn(root);
        bindCarouselSlidePreviewLightboxIn(root);
        bindCarouselSlideAltClearIn(root);
        bindCarouselSlideBgOpacityIn(root);
        fixCarouselHexInputLayout(root);
    }
    if (!window._carouselSlideRemoveDelegated) {
        window._carouselSlideRemoveDelegated = true;
        document.addEventListener('click', function(e) {
            var imageRemoveBtn = e.target.closest('.carousel-slide-image-remove');
            if (imageRemoveBtn) {
                var imageRow = imageRemoveBtn.closest('.carousel-slide-row');
                if (!imageRow) return;
                var uuidInp = imageRow.querySelector('input[name$="[uuid]"]');
                var mediaUuid = (uuidInp && uuidInp.value) ? uuidInp.value.trim() : (imageRow.getAttribute('data-uuid') || '').trim();
                if (!mediaUuid) return;
                var doDeleteImage = function () {
                    var deleteUrl = getWebsiteMediaDeleteUrl(mediaUuid);
                    if (!deleteUrl) return;
                    var token = (csrfToken && csrfToken.getAttribute('content')) || '';
                    imageRemoveBtn.disabled = true;
                    fetch(deleteUrl, {
                        method: 'DELETE',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        }
                    })
                        .then(function(r) {
                            return r.ok ? r.json() : r.json().then(function(d) { throw new Error(d.message || @json(__('Verwijderen mislukt'))); });
                        })
                        .then(function() {
                            setCarouselSlidePreviewImage(imageRow, '', '');
                        })
                        .catch(function(err) {
                            alert(err.message || @json(__('Afbeelding verwijderen mislukt.')));
                        })
                        .finally(function() {
                            imageRemoveBtn.disabled = false;
                        });
                };
                if (typeof window.showAdminConfirm === 'function') {
                    window.showAdminConfirm({
                        title: @json(__('Afbeelding verwijderen')),
                        message: @json(__('Afbeelding verwijderen? Het bestand wordt permanent van de server verwijderd. De tekstinstellingen van deze slide blijven behouden.')),
                        confirmLabel: {!! json_encode(__('Verwijderen'), 15) !!}
                    }).then(function (ok) {
                        if (ok) {
                            doDeleteImage();
                        }
                    });
                    return;
                }
                if (!confirm(@json(__('Afbeelding verwijderen? Het bestand wordt permanent van de server verwijderd. De tekstinstellingen van deze slide blijven behouden.')))) return;
                doDeleteImage();
                return;
            }
            var btn = e.target.closest('.carousel-slide-remove');
            if (!btn) return;
            var row = btn.closest('.carousel-slide-row');
            var listEl = btn.closest('[id^="carousel-slides-"]');
            if (!row || !listEl) return;
            var sectionKey = listEl.getAttribute('data-section-key');
            row.remove();
            if (sectionKey) reindexCarouselRows(listEl, sectionKey);
        });
    }
    bindCarouselSlidesIn(document);
    bindCarouselSlideBgOpacityIn(document);
    fixCarouselHexInputLayout(document);
    setTimeout(function() { fixCarouselHexInputLayout(document); bindCarouselSlideBgOpacityIn(document); }, 300);
    window.bindCarouselSlidesIn = bindCarouselSlidesIn;
    window.initCarouselSlidesSortable = initCarouselSlidesSortable;
    initCarouselSlidesSortable(document);

    function makeLinkRow(prefix, index, label, url) {
        var div = document.createElement('div');
        div.className = 'footer-link-row flex flex-wrap items-center gap-3';
        div.setAttribute('data-index', index);
        div.innerHTML = '<input type="text" name="' + prefix + '[' + index + '][label]" class="kt-input flex-1 min-w-[120px]" data-skip-minlength-validation="true" value="' + (label || '').replace(/"/g, '&quot;') + '" placeholder="' + @json(__('Label')) + '">' +
            '<input type="text" name="' + prefix + '[' + index + '][url]" class="kt-input flex-1 min-w-[160px]" value="' + (url || '').replace(/"/g, '&quot;') + '" placeholder="' + @json(__('/pad of https://...')) + '">' +
            '<button type="button" class="footer-link-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-outline" title="' + @json(__('Verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '"><i class="ki-filled ki-trash"></i></button>';
        return div;
    }
    function reindexLinkRows(container, prefix) {
        var rows = container.querySelectorAll('.footer-link-row');
        rows.forEach(function(row, i) {
            row.setAttribute('data-index', i);
            var labelInp = row.querySelector('input[name$="[label]"]');
            var urlInp = row.querySelector('input[name$="[url]"]');
            if (labelInp) labelInp.name = prefix + '[' + i + '][label]';
            if (urlInp) urlInp.name = prefix + '[' + i + '][url]';
        });
    }
    function bindRemove(container, prefix) {
        container.querySelectorAll('.footer-link-remove').forEach(function(btn) {
            btn.onclick = function() {
                btn.closest('.footer-link-row').remove();
                reindexLinkRows(container, prefix);
            };
        });
    }
    var quickList = document.getElementById('footer-quick-links-list');
    var quickAdd = document.getElementById('footer-quick-links-add');
    var quickPrefix = 'home_sections[footer][quick_links]';
    if (quickList && quickAdd) {
        quickAdd.addEventListener('click', function() {
            var n = quickList.querySelectorAll('.footer-link-row').length;
            var row = makeLinkRow(quickPrefix, n, '', '');
            quickList.appendChild(row);
            bindRemove(quickList, quickPrefix);
        });
        bindRemove(quickList, quickPrefix);
    }
    var supportList = document.getElementById('footer-support-links-list');
    var supportAdd = document.getElementById('footer-support-links-add');
    var supportPrefix = 'home_sections[footer][support_links]';
    if (supportList && supportAdd) {
        supportAdd.addEventListener('click', function() {
            var n = supportList.querySelectorAll('.footer-link-row').length;
            var row = makeLinkRow(supportPrefix, n, '', '');
            supportList.appendChild(row);
            bindRemove(supportList, supportPrefix);
        });
        bindRemove(supportList, supportPrefix);
    }
})();

    // Section visibility toggle (eye = tonen, eye-slash = verborgen op website)
    // Gebruik event delegation zodat alle knoppen werken (incl. footer Snelle Links/Ondersteuning)
    var eyeSvg = '<svg class="w-5 h-5 text-current" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>';
    var eyeSlashSvg = '<svg class="w-5 h-5 text-current opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>';
    var eyeSvgSmall = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>';
    var eyeSlashSvgSmall = '<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>';
    function applyVisibilityTargets(id) {
        var input = document.getElementById(id);
        if (!input) return;
        document.querySelectorAll('[data-visibility-target="' + id + '"]').forEach(function(el) {
            if (input.value === '0') el.classList.add('hidden'); else el.classList.remove('hidden');
        });
    }
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.section-visibility-toggle');
        if (!btn) return;
        var id = btn.getAttribute('data-target');
        var input = id ? document.getElementById(id) : null;
        if (!input) return;
        var visible = input.value !== '1';
        input.value = visible ? '1' : '0';
        btn.setAttribute('title', visible ? @json(__('Verbergen op website')) : @json(__('Tonen op website')));
        btn.innerHTML = btn.classList.contains('kt-btn-xs') ? (visible ? eyeSvgSmall : eyeSlashSvgSmall) : (visible ? eyeSvg : eyeSlashSvg);
        applyVisibilityTargets(id);
    });
    document.querySelectorAll('input[id^="visibility-"]').forEach(function(input) { applyVisibilityTargets(input.id); });

    // Collapse/expand sectie-kaarten (rechts van het oogje in de header)
    function setSectionCollapsed(card, collapsed) {
        var body = card && card.querySelector('.home-section-card-body');
        var btn = card && card.querySelector('.home-section-collapse-toggle');
        if (!card) return;
        if (collapsed) {
            card.classList.add('home-section-card--collapsed');
            if (btn) { btn.setAttribute('title', @json(__('Uitklappen'))); btn.setAttribute('aria-label', @json(__('Sectie uitklappen'))); }
        } else {
            card.classList.remove('home-section-card--collapsed');
            if (btn) { btn.setAttribute('title', @json(__('Inklappen'))); btn.setAttribute('aria-label', @json(__('Sectie inklappen'))); }
        }
        if (body) {
            body.removeAttribute('hidden');
            body.style.removeProperty('display');
        }
    }
    function updateCollapseAllButton() {
        var cardWrapper = document.getElementById('home_sections_card');
        var allBtn = document.getElementById('home-sections-collapse-all-btn');
        var iconEl = document.getElementById('home-sections-collapse-all-icon');
        if (!cardWrapper || !allBtn) return;
        var cards = cardWrapper.querySelectorAll('.home-section-card');
        var allCollapsed = cards.length > 0 && [].slice.call(cards).every(function(c) { return c.classList.contains('home-section-card--collapsed'); });
        var title = allCollapsed ? @json(__('Alles uitklappen')) : @json(__('Alles inklappen'));
        allBtn.setAttribute('title', title);
        allBtn.setAttribute('aria-label', title);
        if (iconEl) {
            iconEl.outerHTML = allCollapsed
                ? '<svg class="w-5 h-5 text-current" id="home-sections-collapse-all-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>'
                : '<svg class="w-5 h-5 text-current" id="home-sections-collapse-all-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 7.5m0 0L7.5 12m4.5-4.5V21" /></svg>';
        }
    }
    // Sync color picker naar tekstveld (featured_services + stats + stats value color + featured-services icoonkleur)
    document.addEventListener('input', function(e) {
        if (e.target.matches && e.target.matches('input[type=color]')) {
            var next = e.target.nextElementSibling;
            var isKnown = next && (next.tagName === 'INPUT' || next.tagName === 'input') && (e.target.id.indexOf('featured_services_card_bg_picker_') === 0 || e.target.id.indexOf('stats_bg_picker_') === 0 || e.target.id.indexOf('stats_value_color_picker_') === 0 || e.target.classList.contains('featured-services-icon-color-picker'));
            if (isKnown) next.value = e.target.value;
        }
        // Sync icoonkleur-tekstveld naar color picker (vorige sibling)
        if (e.target.matches && e.target.matches('input[type=text][name*="[icon_color]"]')) {
            var val = (e.target.value || '').trim();
            if (/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/.test(val)) {
                var prev = e.target.previousElementSibling;
                if (prev && prev.type === 'color') prev.value = val;
            }
        }
        // Google Reviews: sectie-achtergrond tekst → color picker (#rgb uitbreiden naar #rrggbb)
        if (e.target.matches && e.target.matches('input[type=text][name*="[section_background]"]')) {
            var valBg = (e.target.value || '').trim();
            var prevBg = e.target.previousElementSibling;
            if (!prevBg || prevBg.type !== 'color') return;
            if (valBg === '') {
                prevBg.value = '#f3f4f6';
                return;
            }
            var h = valBg[0] === '#' ? valBg : '#' + valBg;
            if (/^#([A-Fa-f0-9]{3})$/.test(h)) {
                h = '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3];
            }
            if (/^#([A-Fa-f0-9]{6})$/.test(h)) {
                prevBg.value = h.toLowerCase();
            }
        }
    });
    // Reset achtergrondkleur naar standaard (featured_services + stats)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.featured-services-card-bg-reset');
        if (btn) {
            var picker = document.getElementById(btn.getAttribute('data-picker-id'));
            var input = document.getElementById(btn.getAttribute('data-input-id'));
            if (input) { input.value = ''; }
            if (picker) { picker.value = '#ffffff'; }
            return;
        }
        btn = e.target.closest('.stats-bg-reset');
        if (btn) {
            var picker = document.getElementById(btn.getAttribute('data-picker-id'));
            var input = document.getElementById(btn.getAttribute('data-input-id'));
            if (input) { input.value = ''; }
            if (picker) { picker.value = '#f3f4f6'; }
        }
    });
    // Event delegation: collapse werkt voor alle sectiekaarten (in sortable + Footer/Copyright)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.home-section-collapse-toggle');
        if (!btn) return;
        var card = btn.closest('.home-section-card');
        if (!card) return;
        var willBeCollapsed = !card.classList.contains('home-section-card--collapsed');
        setSectionCollapsed(card, willBeCollapsed);
        updateCollapseAllButton();
        if (typeof window.persistWebsitePageEditorState === 'function') {
            window.persistWebsitePageEditorState();
        }
    });
    var collapseAllBtn = document.getElementById('home-sections-collapse-all-btn');
    if (collapseAllBtn) {
        collapseAllBtn.addEventListener('click', function() {
            var cardWrapper = document.getElementById('home_sections_card');
            if (!cardWrapper) return;
            var cards = cardWrapper.querySelectorAll('.home-section-card');
            var allCollapsed = cards.length > 0 && [].slice.call(cards).every(function(c) { return c.classList.contains('home-section-card--collapsed'); });
            cards.forEach(function(card) { setSectionCollapsed(card, !allCollapsed); });
            updateCollapseAllButton();
            if (typeof window.persistWebsitePageEditorState === 'function') {
                window.persistWebsitePageEditorState();
            }
        });
    }
    updateCollapseAllButton();
    document.querySelectorAll('.home-section-card.home-section-card--collapsed').forEach(function(card) {
        setSectionCollapsed(card, true);
    });
    updateCollapseAllButton();

    // Herstel ingeklapte staat uit opgeslagen admin_collapsed (na refresh/save)
    var sortableForCollapsed = document.getElementById('home-sections-sortable');
    if (sortableForCollapsed) {
        var collapsedJson = sortableForCollapsed.getAttribute('data-admin-collapsed');
        if (collapsedJson) {
            try {
                var collapsedKeys = JSON.parse(collapsedJson);
                if (Array.isArray(collapsedKeys) && collapsedKeys.length > 0) {
                    var cardsInSortable = sortableForCollapsed.querySelectorAll('.home-section-card');
                    collapsedKeys.forEach(function(key) {
                        [].slice.call(cardsInSortable).forEach(function(card) {
                            if (card.getAttribute('data-section') === key) setSectionCollapsed(card, true);
                        });
                        var footerCard = document.querySelector('.home-section-card[data-section="footer"]');
                        var copyrightCard = document.getElementById('copyright-section-card');
                        if (key === 'footer' && footerCard) setSectionCollapsed(footerCard, true);
                        if (key === 'copyright' && copyrightCard) setSectionCollapsed(copyrightCard, true);
                    });
                    updateCollapseAllButton();
                }
            } catch (err) {}
        }
    }

    function trackRemovedSectionKey(sectionKey) {
        if (!sectionKey) return;
        var removedInp = document.getElementById('home-sections-removed-keys-input');
        if (!removedInp) return;
        var removed = (removedInp.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
        if (removed.indexOf(sectionKey) === -1) {
            removed.push(sectionKey);
            removedInp.value = removed.join(',');
        }
        var removedFallback = document.getElementById('removed-section-keys-fallback');
        if (removedFallback) removedFallback.value = removedInp.value;
    }

    // Sectie of componentkaart verwijderen: event delegation (normale secties .home-section-remove, componenten .home-section-component-remove)
    var sortableContainerRemove = document.getElementById('home-sections-sortable');
    if (sortableContainerRemove) {
        sortableContainerRemove.addEventListener('click', function(e) {
            var btn = e.target.closest('.home-section-remove, .home-section-component-remove');
            if (!btn) return;
            var card = btn.closest('.home-section-card');
            if (!card) return;
            var sectionKey = card.getAttribute('data-section');
            if (!sectionKey) return;
            trackRemovedSectionKey(sectionKey);
            if (typeof window.destroyFlowbiteWysiwygIn === 'function') window.destroyFlowbiteWysiwygIn(card);
            if (typeof tinymce !== 'undefined') {
                card.querySelectorAll('textarea[id]').forEach(function(ta) {
                    var id = ta.id;
                    if (id && tinymce.get(id)) {
                        try { tinymce.get(id).remove(); } catch (err) {}
                    }
                });
                [].slice.call(tinymce.editors || []).forEach(function(ed) {
                    try {
                        var container = ed.getContainer && ed.getContainer();
                        if (container && card.contains(container)) ed.remove();
                    } catch (err) {}
                });
            }
            card.remove();
            var orderInput = document.getElementById('home-sections-order-input');
            if (orderInput) {
                var order = (orderInput.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
                var idx = order.indexOf(sectionKey);
                if (idx !== -1) { order.splice(idx, 1); orderInput.value = order.join(','); }
                var fallbackRem = document.getElementById('section-order-fallback');
                if (fallbackRem) fallbackRem.value = orderInput.value;
            }
            updateCollapseAllButton();
        });
    }

    // Kleurvelden: color-picker en hex-tekstveld synchen (container = element of document)
    function normalizeHex(v) {
        if (!v || typeof v !== 'string') return '';
        v = v.trim().toLowerCase();
        if (/^#[0-9a-f]{3}$/.test(v)) return v[0] + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
        if (/^#[0-9a-f]{6}$/.test(v)) return v;
        if (/^[0-9a-f]{6}$/.test(v)) return '#' + v;
        return '';
    }
    function bindColorSyncIn(container) {
        var root = container && container.querySelectorAll ? container : document;
        root.querySelectorAll('input[data-sync-from]').forEach(function(textInp) {
            var colorId = textInp.getAttribute('data-sync-from');
            var colorInp = document.getElementById(colorId);
            if (!colorInp) return;
            colorInp.addEventListener('input', function() { textInp.value = colorInp.value; });
            colorInp.addEventListener('change', function() { textInp.value = colorInp.value; });
            textInp.addEventListener('input', function() {
                var hex = normalizeHex(textInp.value);
                if (hex) colorInp.value = hex;
            });
            textInp.addEventListener('change', function() {
                var hex = normalizeHex(textInp.value);
                if (hex) colorInp.value = hex;
            });
        });
    }
    window.bindColorSyncIn = bindColorSyncIn;
    bindColorSyncIn(document);

    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.hex-clear-btn');
        if (!btn) return;
        e.preventDefault();
        var hexInput = btn.previousElementSibling;
        if (!hexInput || !hexInput.matches || !hexInput.matches('input[data-sync-from]')) return;
        hexInput.value = '';
        var colorId = hexInput.getAttribute('data-sync-from');
        var defaultHex = btn.getAttribute('data-color-default') || '#e5e7eb';
        var colorInp = document.getElementById(colorId);
        if (colorInp) colorInp.value = defaultHex;
    });

    // Sleepbare volgorde van home-sectie componenten
    (function() {
        var container = document.getElementById('home-sections-sortable');
        var input = document.getElementById('home-sections-order-input');
        if (!container || !input) return;
        function updateOrder() {
            var order = [];
            [].slice.call(container.children).forEach(function(el) {
                var s = el.getAttribute('data-section');
                if (s) order.push(s);
            });
            input.value = order.join(',');
            var fallback = document.getElementById('section-order-fallback');
            if (fallback) fallback.value = input.value;
        }
        var desired = (input.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
        if (desired.length) {
            var cards = [].slice.call(container.children);
            desired.forEach(function(key) {
                var card = cards.filter(function(c) { return c.getAttribute('data-section') === key; })[0];
                if (card) container.appendChild(card);
            });
        }
        if (typeof Sortable !== 'undefined') {
            new Sortable(container, {
                handle: '.home-section-drag-handle',
                animation: 150,
                ghostClass: 'opacity-50',
                onEnd: updateOrder
            });
        }
    })();

    // Feature-kaarten: sortable, toevoegen, verwijderen, reindex (alle Kenmerken-secties, ook features_2)
    (function() {
        var sortableRoot = document.getElementById('home-sections-sortable');
        if (!sortableRoot) return;

        var eyeSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>';
        var dragSvg = '<svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9h16.5m-16.5 6.75h16.5" /></svg>';
        var trashSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>';

        function dedupeFlowbiteEditors(scope) {
            var root = scope && scope.nodeType === 1 ? scope : sortableRoot;
            var seen = new Set();
            root.querySelectorAll('[data-flowbite-wysiwyg]').forEach(function(wrapper) {
                var editorId = wrapper.getAttribute('data-editor-id') || '';
                if (!editorId) return;
                if (seen.has(editorId)) {
                    wrapper.remove();
                    return;
                }
                seen.add(editorId);
            });
        }

        function getFlowbiteWysiwygHtml(editorId, name, textareaId, placeholder, heightOpts) {
            heightOpts = heightOpts || {};
            var minH = heightOpts.minH != null ? String(heightOpts.minH) : '300';
            var maxH = heightOpts.maxH != null ? String(heightOpts.maxH) : minH;
            var tpl = document.getElementById('flowbite-wysiwyg-tpl');
            if (!tpl || !tpl.textContent) return '';
            return tpl.textContent
                .replace(/__FLOWBITE_EDITOR_ID__/g, editorId)
                .replace(/__FLOWBITE_NAME__/g, name)
                .replace(/__FLOWBITE_TEXTAREA_ID__/g, textareaId)
                .replace(/__FLOWBITE_PLACEHOLDER__/g, placeholder || '')
                .replace(/__FLOWBITE_MIN_H__/g, minH)
                .replace(/__FLOWBITE_MAX_H__/g, maxH);
        }
        window.getFlowbiteWysiwygHtml = getFlowbiteWysiwygHtml;

        function resolveFeaturesSectionKey(container, card) {
            return container.getAttribute('data-section-key')
                || (card && card.getAttribute('data-section'))
                || 'features';
        }

        function reindexFeaturesItems(container, sectionKey) {
            var rows = container.querySelectorAll('.features-item-row');
            rows.forEach(function(row, i) {
                row.setAttribute('data-features-index', i);
                var numEl = row.querySelector('.features-item-num');
                if (numEl) numEl.textContent = i + 1;
                var titleInp = row.querySelector('.features-item-title');
                if (titleInp) titleInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][title]';
                var iconInp = row.querySelector('.features-item-icon');
                if (iconInp) iconInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][icon]';
                var iconSizeInp = row.querySelector('.features-item-icon-size');
                if (iconSizeInp) iconSizeInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][icon_size]';
                var iconAlignInp = row.querySelector('.features-item-icon-align');
                if (iconAlignInp) iconAlignInp.name = 'home_sections[' + sectionKey + '][items][' + i + '][icon_align]';
                var visInput = row.querySelector('input[type="hidden"][name*="visibility"]');
                if (visInput) {
                    visInput.name = 'home_sections[visibility][' + sectionKey + '_item_' + i + ']';
                    visInput.id = 'visibility-' + sectionKey + '_item_' + i;
                }
                var visToggle = row.querySelector('.section-visibility-toggle[data-target]');
                if (visToggle) visToggle.setAttribute('data-target', 'visibility-' + sectionKey + '_item_' + i);
                var wrapper = row.querySelector('[data-flowbite-wysiwyg]');
                var ta = wrapper ? wrapper.querySelector('[data-editor-input]') : row.querySelector('textarea');
                var editorId = 'home-' + sectionKey + '-item-' + i + '-description';
                if (ta) {
                    ta.name = 'home_sections[' + sectionKey + '][items][' + i + '][description]';
                    ta.id = editorId;
                }
                if (wrapper) wrapper.setAttribute('data-editor-id', editorId);
            });
        }

        function initFeaturesItemsSection(scope) {
            var root = scope && scope.nodeType === 1 ? scope : sortableRoot;
            root.querySelectorAll('.features-items-sortable:not([data-features-bound])').forEach(function(container) {
                container.setAttribute('data-features-bound', '1');
                var card = container.closest('.home-section-card');
                var sectionKey = resolveFeaturesSectionKey(container, card);
                container.setAttribute('data-section-key', sectionKey);
                container.querySelectorAll('.features-item-add').forEach(function(btn) {
                    btn.setAttribute('data-section-key', sectionKey);
                });
                dedupeFlowbiteEditors(container);
                if (typeof Sortable !== 'undefined' && !container._featuresSortable) {
                    container._featuresSortable = new Sortable(container, {
                        handle: '.features-item-drag-handle',
                        animation: 150,
                        ghostClass: 'opacity-50',
                        onEnd: function() { reindexFeaturesItems(container, sectionKey); }
                    });
                }
            });
        }
        window.initFeaturesItemsSection = initFeaturesItemsSection;

        sortableRoot.addEventListener('click', function(e) {
            var addBtn = e.target.closest('.features-item-add');
            if (addBtn) {
                e.preventDefault();
                var card = addBtn.closest('.home-section-card');
                var container = card ? card.querySelector('.features-items-sortable') : null;
                if (!container) return;
                var sectionKey = resolveFeaturesSectionKey(container, card);
                var rows = container.querySelectorAll('.features-item-row');
                var nextIndex = rows.length;
                var iconOpts = '';
                try {
                    var iconData = JSON.parse(container.getAttribute('data-icon-options') || '{}');
                    for (var k in iconData) {
                        if (!Object.prototype.hasOwnProperty.call(iconData, k)) continue;
                        iconOpts += '<option value="' + k + '">' + (iconData[k] || k) + '</option>';
                    }
                } catch (err) {
                    iconOpts = '<option value="light-bulb">' + @json(__('Gloeilamp')) + '</option><option value="bolt">' + @json(__('Bliksem')) + '</option><option value="key">' + @json(__('Sleutel')) + '</option>';
                }
                var sizeOpts = '';
                try {
                    var sizeData = JSON.parse(container.getAttribute('data-size-options') || '{}');
                    for (var s in sizeData) {
                        if (!Object.prototype.hasOwnProperty.call(sizeData, s)) continue;
                        sizeOpts += '<option value="' + s + '"' + (s === 'medium' ? ' selected' : '') + '>' + (sizeData[s] || s) + '</option>';
                    }
                } catch (err2) {
                    sizeOpts = '<option value="small">' + @json(__('Klein')) + '</option><option value="medium" selected>' + @json(__('Normaal')) + '</option><option value="large">' + @json(__('Groot')) + '</option>';
                }
                var editorId = 'home-' + sectionKey + '-item-' + nextIndex + '-description';
                var div = document.createElement('div');
                div.className = 'features-item-row row-visibility-row border border-border rounded-lg p-4 space-y-3 flex gap-3';
                div.setAttribute('data-features-index', nextIndex);
                div.innerHTML = '<span class="features-item-drag-handle cursor-grab active:cursor-grabbing touch-none shrink-0 mt-1 p-1 rounded text-muted-foreground hover:text-foreground" title="' + @json(__('Sleep om volgorde te wijzigen')) + '" aria-label="' + @json(__('Volgorde wijzigen')) + '">' + dragSvg + '</span>' +
                    '<div class="flex-1 min-w-0 space-y-3">' +
                    '<div class="flex items-center gap-2 mb-1 flex-wrap">' +
                    '<p class="text-sm font-medium text-secondary-foreground">' + @json(__('Kaart')) + ' <span class="features-item-num">' + (nextIndex + 1) + '</span></p>' +
                    '<input type="hidden" name="home_sections[visibility][' + sectionKey + '_item_' + nextIndex + ']" id="visibility-' + sectionKey + '_item_' + nextIndex + '" value="1">' +
                    '<button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-' + sectionKey + '_item_' + nextIndex + '" aria-label="' + @json(__('Kaart tonen/verbergen')) + '">' + eyeSvg + '</button>' +
                    '<button type="button" class="features-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="' + @json(__('Kaart verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '">' + trashSvg + '</button>' +
                    '</div>' +
                    '<div><label class="block text-xs text-muted-foreground mb-1">' + @json(__('Titel')) + '</label><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title]" class="kt-input home-section-input-400 features-item-title" value=""></div>' +
                    '<div><label class="block text-xs text-muted-foreground mb-1">' + @json(__('Beschrijving')) + '</label>' + getFlowbiteWysiwygHtml(editorId, 'home_sections[' + sectionKey + '][items][' + nextIndex + '][description]', editorId, '') + '</div>' +
                    '<div class="flex flex-col gap-2"><div class="flex items-center gap-3"><label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">' + @json(__('Icoon (Heroicon)')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][icon]" class="kt-input w-44 shrink-0 features-item-icon">' + iconOpts + '</select></div><div class="flex items-center gap-3"><label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">' + @json(__('Grootte icoon')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][icon_size]" class="kt-input w-44 shrink-0 features-item-icon-size">' + sizeOpts + '</select></div><div class="flex items-center gap-3"><label class="block text-xs font-medium text-muted-foreground w-40 shrink-0">' + @json(__('Positie titel en icoon')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][icon_align]" class="kt-input w-44 shrink-0 features-item-icon-align"><option value="left">' + @json(__('Links')) + '</option><option value="center" selected>' + @json(__('Midden')) + '</option><option value="right">' + @json(__('Rechts')) + '</option></select></div></div>' +
                    '</div>';
                container.appendChild(div);
                dedupeFlowbiteEditors(container);
                if (typeof window.initFlowbiteWysiwyg === 'function') window.initFlowbiteWysiwyg(div);
                return;
            }
            var removeBtn = e.target.closest('.features-item-remove');
            if (!removeBtn) return;
            var row = removeBtn.closest('.features-item-row');
            if (!row) return;
            var container = row.closest('.features-items-sortable');
            if (!container) return;
            var card = container.closest('.home-section-card');
            var sectionKey = resolveFeaturesSectionKey(container, card);
            var rows = container.querySelectorAll('.features-item-row');
            if (rows.length <= 1) return;
            if (typeof window.destroyFlowbiteWysiwygIn === 'function') window.destroyFlowbiteWysiwygIn(row);
            var ta = row.querySelector('textarea');
            if (ta && typeof tinymce !== 'undefined' && tinymce.get(ta.id)) tinymce.get(ta.id).remove();
            row.remove();
            reindexFeaturesItems(container, sectionKey);
        });

        initFeaturesItemsSection(sortableRoot);
    })();
    // Cards ronde hoeken: card toevoegen/verwijderen en hero-upload voor nieuwe rijen
    (function() {
        function bindOneHeroUpload(area) {
            if (!area || typeof window.bindHeroUploadAreasIn !== 'function') return;
            var card = area.closest && area.closest('.cards-ronde-hoeken-item');
            if (!card) return;
            window.bindHeroUploadAreasIn(card);
        }
        document.addEventListener('click', function(e) {
            var addBtn = e.target.closest('.cards-ronde-hoeken-item-add');
            if (addBtn) {
                e.preventDefault();
                var sectionKey = addBtn.getAttribute('data-section-key');
                var container = document.getElementById('cards-ronde-hoeken-items-' + sectionKey);
                if (!container) return;
                var items = container.querySelectorAll('.cards-ronde-hoeken-item');
                var nextIndex = items.length;
                var trashSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>';
                var eyeSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>';
                var eyeSlashSvg = '<svg class="w-4 h-4 opacity-60" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>';
                var div = document.createElement('div');
                div.className = 'cards-ronde-hoeken-item border border-border rounded-lg p-4 space-y-3';
                div.setAttribute('data-cards-index', nextIndex);
                div.style.setProperty('--card-fs', '14px');
                var urlInputId = 'hero-' + sectionKey + '-items_' + nextIndex + '_image_url';
                var fileInputId = urlInputId + '-file';
                var previewId = urlInputId + '-preview';
                div.innerHTML = '<div class="flex items-center justify-between gap-2"><span class="text-sm font-medium">Kaart ' + (nextIndex + 1) + '</span><button type="button" class="cards-ronde-hoeken-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="' + @json(__('Kaart verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '">' + trashSvg + '</button></div>' +
                    '<div class="flex flex-wrap items-start gap-2"><div class="shrink-0 flex flex-col items-center"><img alt="Kaart ' + (nextIndex + 1) + '" id="' + previewId + '" class="cards-ronde-hoeken-upload-preview w-full max-w-[200px] max-h-24 object-cover border border-border rounded hidden" src=""><button type="button" class="image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="' + urlInputId + '" data-preview-id="' + previewId + '" title="' + @json(__('Afbeelding verwijderen')) + '" aria-label="' + @json(__('Afbeelding verwijderen')) + '">' + trashSvg + '</button></div>' +
                    '<div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="' + sectionKey + '" data-field="items_' + nextIndex + '_image_url" data-url-input-id="' + urlInputId + '" data-file-input-id="' + fileInputId + '" data-preview-id="' + previewId + '" style="width: 500px; min-width: 500px; height: 130px;"><span class="text-xs text-muted-foreground">' + @json(__('Klik of sleep afbeelding')) + '</span><span class="text-xs text-muted-foreground">' + {!! json_encode(__('JPG, PNG, WebP (max. 5MB)'), 15) !!} + '</span></div></div>' +
                    '<input type="file" id="' + fileInputId + '" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="' + sectionKey + '" data-field="items_' + nextIndex + '_image_url">' +
                    '<input type="hidden" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_url]" id="' + urlInputId + '" value="">' +
                    '<div class="space-y-2 mt-3"><div class="flex flex-wrap items-center gap-4"><label class="text-sm font-medium text-secondary-foreground shrink-0">' + @json(__('Tekst onder afbeelding')) + '</label><input type="hidden" name="home_sections[visibility][' + sectionKey + '_item_' + nextIndex + ']" id="visibility-' + sectionKey + '_item_' + nextIndex + '" value="1"><button type="button" class="section-visibility-toggle kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-foreground shrink-0" data-target="visibility-' + sectionKey + '_item_' + nextIndex + '" aria-label="' + @json(__('Tekst tonen/verbergen')) + '">' + eyeSvg + '</button></div>' +
                    '<div class="flex flex-col gap-2"><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Kaartgrootte')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][card_size]" class="kt-input w-36 text-sm"><option value="small">' + @json(__('Klein (300px)')) + '</option><option value="normal" selected>' + @json(__('Normaal (400px)')) + '</option><option value="large">' + @json(__('Groot (600px)')) + '</option><option value="xlarge">' + @json(__('Extra groot (800px)')) + '</option><option value="max">' + @json(__('Maximaal (volledige breedte)')) + '</option><option value="total_width">' + @json(__('Totaalformaat cards')) + '</option></select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Stijl')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][font_style]" class="kt-input w-28 text-sm"><option value="normal" selected>' + @json(__('Normaal')) + '</option><option value="bold">' + @json(__('Vet')) + '</option><option value="italic">' + @json(__('Cursief')) + '</option></select></div><input type="hidden" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][font_size]" value="14"><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Uitlijning')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][text_align]" class="kt-input w-28 text-sm"><option value="left" selected>' + @json(__('Links')) + '</option><option value="center">' + @json(__('Midden')) + '</option><option value="right">' + @json(__('Rechts')) + '</option></select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Padding afbeelding')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_padding]" class="kt-input w-24 text-sm">' + (function(){ var o = ['<option value="0">0px</option>']; for (var px = 2; px <= 30; px += 2) o.push('<option value="' + px + '"' + (px === 2 ? ' selected' : '') + '>' + px + 'px</option>'); return o.join(''); })() + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Achtergrondkleur afbeelding')) + '</label><div class="flex items-center gap-2"><input type="color" id="cards-' + sectionKey + '-item-' + nextIndex + '-image-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="#e5e7eb" title="' + @json(__('Achtergrondkleur')) + '"><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_bg_color]" id="cards-' + sectionKey + '-item-' + nextIndex + '-image-bg-hex" class="kt-input font-mono text-sm home-section-hex-input" value="" placeholder="#hex of leeg" maxlength="7" data-sync-from="cards-' + sectionKey + '-item-' + nextIndex + '-image-bg"><button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="' + @json(__('Leegmaken')) + '" aria-label="' + @json(__('Leegmaken')) + '" data-color-default="#e5e7eb"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button></div></div></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Tekstkleur')) + '</label><div class="flex items-center gap-2"><input type="color" id="cards-' + sectionKey + '-item-' + nextIndex + '-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="#374151" title="' + @json(__('Tekstkleur')) + '"><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][text_color]" id="cards-' + sectionKey + '-item-' + nextIndex + '-text-color-hex" class="kt-input font-mono text-sm home-section-hex-input" value="" placeholder="#hex of leeg" maxlength="7" data-sync-from="cards-' + sectionKey + '-item-' + nextIndex + '-text-color"><button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" title="' + @json(__('Leegmaken')) + '" aria-label="' + @json(__('Leegmaken')) + '" data-color-default="#374151"><svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button></div></div></div>' +
                    '<div class="w-full min-w-0">' + (function(){ var editorId = 'home-cards-' + sectionKey + '-item-' + nextIndex + '-text'; var name = 'home_sections[' + sectionKey + '][items][' + nextIndex + '][text]'; return (typeof window.getFlowbiteWysiwygHtml === 'function' ? window.getFlowbiteWysiwygHtml(editorId, name, editorId, @json(__('Tekst onder de afbeelding (rich text)')), { minH: 200, maxH: 220 }) : '<textarea name="' + name + '" id="' + editorId + '" class="kt-input w-full" rows="6"></textarea>'); })() + '</div></div>';
                container.appendChild(div);
                var newArea = div.querySelector('.hero-image-upload-area');
                if (newArea) bindOneHeroUpload(newArea);
                if (typeof window.initFlowbiteWysiwyg === 'function') window.initFlowbiteWysiwyg(div);
                if (typeof window.bindColorSyncIn === 'function') window.bindColorSyncIn(div);
                var newToggle = div.querySelector('.section-visibility-toggle');
                if (newToggle) {
                    newToggle.addEventListener('click', function() {
                        var id = this.getAttribute('data-target');
                        var input = document.getElementById(id);
                        if (!input) return;
                        var visible = input.value !== '1';
                        input.value = visible ? '1' : '0';
                        this.innerHTML = visible ? eyeSvg : eyeSlashSvg;
                    });
                }
                return;
            }
            var removeBtn = e.target.closest('.cards-ronde-hoeken-item-remove');
            if (removeBtn) {
                e.preventDefault();
                var row = removeBtn.closest('.cards-ronde-hoeken-item');
                var container = row && row.parentElement;
                if (row && container && container.querySelectorAll('.cards-ronde-hoeken-item').length > 1) {
                    row.remove();
                }
                return;
            }
            var fsAddBtn = e.target.closest('.featured-services-item-add');
            if (fsAddBtn) {
                e.preventDefault();
                var sectionKey = fsAddBtn.getAttribute('data-section-key');
                var container = document.getElementById('featured-services-items-' + sectionKey) || document.querySelector('.featured-services-items[data-section-key="' + sectionKey + '"]');
                if (!container) return;
                var items = container.querySelectorAll('.featured-services-item');
                var nextIndex = items.length;
                var iconSelect = '';
                try {
                    var fsIconData = JSON.parse(container.getAttribute('data-icon-options') || '{}');
                    for (var fsIconKey in fsIconData) {
                        if (!Object.prototype.hasOwnProperty.call(fsIconData, fsIconKey)) continue;
                        iconSelect += '<option value="' + fsIconKey + '">' + (fsIconData[fsIconKey] || fsIconKey) + '</option>';
                    }
                } catch (fsIconErr) {
                    iconSelect = '<option value="light-bulb">' + @json(__('Gloeilamp')) + '</option>';
                }
                var trashSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>';
                var div = document.createElement('div');
                div.className = 'featured-services-item border border-border rounded-lg p-3 space-y-2';
                div.innerHTML = '<div class="flex items-center justify-between gap-2"><span class="text-sm font-medium">Blok ' + (nextIndex + 1) + '</span><button type="button" class="featured-services-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="' + @json(__('Blok verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '">' + trashSvg + '</button></div>' +
                    '<div class="flex gap-2 items-center"><label class="text-sm text-muted-foreground shrink-0 w-24">' + @json(__('Icoon')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][icon]" class="kt-input text-sm w-auto min-w-[10rem] max-w-full">' + iconSelect + '</select></div>' +
                    '<div class="flex gap-2 items-center"><label class="text-sm text-muted-foreground shrink-0 w-24">' + @json(__('Icoonkleur')) + '</label><div class="flex items-center gap-2"><input type="color" class="featured-services-icon-color-picker h-9 w-14 cursor-pointer rounded border border-input bg-background p-1" value="#2563eb" title="' + @json(__('Kies icoonkleur')) + '" aria-label="' + @json(__('Icoonkleur')) + '"><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][icon_color]" class="kt-input text-sm font-mono home-section-hex-input" value="" placeholder="#hex" maxlength="7"></div></div>' +
                    '<div><label class="text-sm text-muted-foreground block mb-1">' + @json(__('Titel blok')) + '</label><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title]" class="kt-input w-full max-w-[50%] text-sm" value="" placeholder="' + @json(__('Titel')) + '"></div>' +
                    '<div><label class="text-sm text-muted-foreground block mb-1">' + @json(__('Beschrijving')) + '</label><textarea name="home_sections[' + sectionKey + '][items][' + nextIndex + '][description]" class="kt-input w-full max-w-[50%] text-sm min-h-[60px]" rows="2" placeholder="' + @json(__('Beschrijving')) + '"></textarea></div>';
                container.appendChild(div);
                return;
            }
            var fsRemoveBtn = e.target.closest('.featured-services-item-remove');
            if (fsRemoveBtn) {
                e.preventDefault();
                var row = fsRemoveBtn.closest('.featured-services-item');
                if (row) row.remove();
                return;
            }
        });
    })();

    // Nexa Taxi tarieven: image-source select, kaart toevoegen/verwijderen
    (function() {
        var heroImageUploadUrl = {!! json_encode(route('admin.website-pages.upload-hero-image')) !!};
        function getNexaTaxiVehiclesJsonForSelect(sel) {
            if (!sel) return [];
            function tryParse(attr) {
                try { return JSON.parse(attr || '[]'); } catch (x) { return []; }
            }
            var fromSel = tryParse(sel.getAttribute('data-vehicles'));
            if (fromSel.length) return fromSel;
            var container = sel.closest('[id^="nexataxi-tarieven-items-"]');
            if (container) return tryParse(container.getAttribute('data-vehicles'));
            return [];
        }
        function escapeAttrUrl(url) {
            if (!url || typeof url !== 'string') return '';
            return url.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        }
        function resolveNexaTaxiPreviewRow(sel) {
            var row = sel && sel.closest ? sel.closest('.nexataxi-tarieven-item') : null;
            var previewId = sel ? sel.getAttribute('data-preview-target') : null;
            var preview = previewId ? document.getElementById(previewId) : null;
            if (!preview && row) preview = row.querySelector('img[data-nexataxi-preview]');
            return preview;
        }
        function applyNexaTaxiImageSourceSelect(sel) {
            if (!sel || !sel.classList || !sel.classList.contains('nexataxi-image-source-select')) return;
            var val = sel.value;
            var row = sel.closest('.nexataxi-tarieven-item');
            var wrap = document.getElementById(sel.getAttribute('data-upload-wrap'));
            var preview = resolveNexaTaxiPreviewRow(sel);
            var urlInput = document.getElementById(sel.getAttribute('data-image-url-input'));
            if (wrap) wrap.classList.toggle('hidden', val !== 'custom');
            if (urlInput && val !== 'custom') urlInput.value = '';
            if (preview) {
                if (val === '' || val === 'custom') {
                    preview.classList.add('hidden');
                    if (val === 'custom' && urlInput && urlInput.value) {
                        preview.removeAttribute('srcset');
                        preview.src = storageUrlToFileUrl(urlInput.value);
                        preview.classList.remove('hidden');
                    }
                } else {
                    var opt = sel.options[sel.selectedIndex];
                    var dataUrl = opt && opt.getAttribute('data-image-url');
                    if (dataUrl) {
                        preview.removeAttribute('srcset');
                        preview.src = storageUrlToFileUrl(dataUrl);
                        preview.classList.remove('hidden');
                    } else {
                        var vehicles = getNexaTaxiVehiclesJsonForSelect(sel);
                        var vid = parseInt(val, 10);
                        var v = vehicles.find(function(x) { return Number(x.id) === vid || String(x.id) === String(val); });
                        if (v && v.image_url) {
                            preview.removeAttribute('srcset');
                            preview.src = storageUrlToFileUrl(v.image_url);
                            preview.classList.remove('hidden');
                        } else {
                            preview.classList.add('hidden');
                        }
                    }
                }
            }
            if (row) updateNexaTaxiImageLabel(row);
        }
        function updateNexaTaxiImageLabel(row) {
            if (!row) return;
            var label = row.querySelector('.nexataxi-image-label');
            if (!label) return;
            var preview = row.querySelector('[data-nexataxi-preview]');
            var hasVisiblePreview = !!(preview && !preview.classList.contains('hidden') && (preview.getAttribute('src') || '').trim() !== '');
            label.classList.toggle('hidden', hasVisiblePreview);
        }
        document.addEventListener('click', function(e) {
            var removeBtn = e.target.closest('.nexataxi-image-remove-btn');
            if (removeBtn) {
                e.preventDefault();
                var urlInputId = removeBtn.getAttribute('data-url-input-id');
                var previewId = removeBtn.getAttribute('data-preview-id');
                if (urlInputId) { var u = document.getElementById(urlInputId); if (u) u.value = ''; }
                if (previewId) { var p = document.getElementById(previewId); if (p) { p.src = ''; p.classList.add('hidden'); } }
                var row = removeBtn.closest('.nexataxi-tarieven-item');
                var sel = row ? row.querySelector('.nexataxi-image-source-select') : null;
                if (sel) sel.value = '';
                var wrap = row ? row.querySelector('.nexataxi-upload-wrap') : null;
                if (wrap) wrap.classList.add('hidden');
                if (row) updateNexaTaxiImageLabel(row);
                return;
            }
        });
        document.addEventListener('change', function(e) {
            var sel = e.target.closest('.nexataxi-image-source-select');
            if (sel) applyNexaTaxiImageSourceSelect(sel);
        });
        document.addEventListener('input', function(e) {
            var sel = e.target.closest('.nexataxi-image-source-select');
            if (sel) applyNexaTaxiImageSourceSelect(sel);
        });
        function reindexNexaTaxiTarievenItems(container, sectionKey) {
            var rows = container ? container.querySelectorAll('.nexataxi-tarieven-item') : [];
            rows.forEach(function(row, i) {
                row.setAttribute('data-tarieven-index', i);
                var titleEl = row.querySelector('.text-sm.font-medium');
                if (titleEl) titleEl.textContent = @json(__('Kaart :n')).replace(':n', i + 1);

                var field = 'taxi_items_' + i + '_image_url';
                var previewId = 'hero-' + sectionKey + '-' + field + '-preview';
                var hiddenId = 'hero-' + sectionKey + '-' + field;
                var uploadWrapId = 'nexataxi-' + sectionKey + '-items-' + i + '-upload-wrap';

                var preview = row.querySelector('[data-nexataxi-preview]');
                if (preview) {
                    preview.id = previewId;
                    preview.alt = @json(__('Kaart :n')).replace(':n', i + 1);
                }
                var imageRemoveBtn = row.querySelector('.nexataxi-image-remove-btn');
                if (imageRemoveBtn) {
                    imageRemoveBtn.setAttribute('data-url-input-id', hiddenId);
                    imageRemoveBtn.setAttribute('data-preview-id', previewId);
                }
                var sourceSelect = row.querySelector('.nexataxi-image-source-select');
                if (sourceSelect) {
                    sourceSelect.name = 'home_sections[' + sectionKey + '][items][' + i + '][vehicle_id]';
                    sourceSelect.setAttribute('data-preview-target', previewId);
                    sourceSelect.setAttribute('data-upload-wrap', uploadWrapId);
                    sourceSelect.setAttribute('data-image-url-input', hiddenId);
                    var tarievenContainer = row.closest('[id^="nexataxi-tarieven-items-"]');
                    if (tarievenContainer) {
                        sourceSelect.setAttribute('data-vehicles', tarievenContainer.getAttribute('data-vehicles') || '[]');
                    }
                }
                var uploadWrap = row.querySelector('.nexataxi-upload-wrap');
                if (uploadWrap) uploadWrap.id = uploadWrapId;
                var uploadArea = row.querySelector('.hero-image-upload-area');
                if (uploadArea) uploadArea.setAttribute('data-field', field);
                var uploadInput = row.querySelector('.hero-image-file-input');
                if (uploadInput) uploadInput.setAttribute('data-field', field);
                var hiddenImageInput = row.querySelector('input[type="hidden"][name*="[image_url]"]');
                if (hiddenImageInput) {
                    hiddenImageInput.name = 'home_sections[' + sectionKey + '][items][' + i + '][image_url]';
                    hiddenImageInput.id = hiddenId;
                }

                var rateTypeSel = row.querySelector('select[name*="[rate_type]"]');
                if (rateTypeSel) rateTypeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][rate_type]';
                var titleInput = row.querySelector('input[name*="[title]"]');
                if (titleInput) titleInput.name = 'home_sections[' + sectionKey + '][items][' + i + '][title]';
                var cleaningInput = row.querySelector('input[name*="[cleaning_costs]"]');
                if (cleaningInput) cleaningInput.name = 'home_sections[' + sectionKey + '][items][' + i + '][cleaning_costs]';
                var cardSizeSel = row.querySelector('select[name*="[card_size]"]');
                if (cardSizeSel) cardSizeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][card_size]';
                var fontStyleSel = row.querySelector('select[name*="[font_style]"]');
                if (fontStyleSel) fontStyleSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][font_style]';
                var titleFontFamilySel = row.querySelector('select[name*="[title_font_family]"]');
                if (titleFontFamilySel) titleFontFamilySel.name = 'home_sections[' + sectionKey + '][items][' + i + '][title_font_family]';
                var titleFontSizeSel = row.querySelector('select[name*="[title_font_size]"]');
                if (titleFontSizeSel) titleFontSizeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][title_font_size]';
                var titleFontStyleSel = row.querySelector('select[name*="[title_font_style]"]');
                if (titleFontStyleSel) titleFontStyleSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][title_font_style]';
                var titleAlignSel = row.querySelector('select[name*="[title_align]"]');
                if (titleAlignSel) titleAlignSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][title_align]';
                var labelFontSizeSel = row.querySelector('select[name*="[label_font_size]"]');
                if (labelFontSizeSel) labelFontSizeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][label_font_size]';
                var valueFontSizeSel = row.querySelector('select[name*="[value_font_size]"]');
                if (valueFontSizeSel) valueFontSizeSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][value_font_size]';
                var textAlignSel = row.querySelector('select[name*="[text_align]"]');
                if (textAlignSel) textAlignSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_align]';
                var imagePaddingSel = row.querySelector('select[name*="[image_padding]"]');
                if (imagePaddingSel) imagePaddingSel.name = 'home_sections[' + sectionKey + '][items][' + i + '][image_padding]';

                var imageBgColorPicker = row.querySelector('input[type="color"][id*="-image-bg"]');
                var imageBgColorText = row.querySelector('input[type="text"][name*="[image_bg_color]"]');
                if (imageBgColorPicker && imageBgColorText) {
                    var imageBgId = 'nexataxi-' + sectionKey + '-item-' + i + '-image-bg';
                    imageBgColorPicker.id = imageBgId;
                    imageBgColorText.name = 'home_sections[' + sectionKey + '][items][' + i + '][image_bg_color]';
                    imageBgColorText.id = imageBgId + '-hex';
                    imageBgColorText.setAttribute('data-sync-from', imageBgId);
                }

                var textColorPicker = row.querySelector('input[type="color"][id*="-text-color"]');
                var textColorText = row.querySelector('input[type="text"][name*="[text_color]"]');
                if (textColorPicker && textColorText) {
                    var textColorId = 'nexataxi-' + sectionKey + '-item-' + i + '-text-color';
                    textColorPicker.id = textColorId;
                    textColorText.name = 'home_sections[' + sectionKey + '][items][' + i + '][text_color]';
                    textColorText.id = textColorId + '-hex';
                    textColorText.setAttribute('data-sync-from', textColorId);
                }
                updateNexaTaxiImageLabel(row);
            });
        }
        function wrapNexataxiTarievenStylesPanel(innerHtml) {
            return '<div class="home-section-field-panel home-section-field-panel--nested home-section-field-panel--collapsed nexataxi-tarieven-styles-panel">' +
                '<button type="button" class="home-section-field-panel-toggle" aria-expanded="false">' +
                '<span class="home-section-field-panel-title">' + @json(__('Stijl & opmaak')) + '</span>' +
                '<svg class="home-section-field-panel-chevron w-5 h-5 shrink-0 text-muted-foreground" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>' +
                '</button>' +
                '<div class="home-section-field-panel-body" hidden><div class="flex flex-col gap-3">' + innerHtml + '</div></div></div>';
        }
        document.addEventListener('click', function(e) {
            var addBtn = e.target.closest('.nexataxi-tarieven-item-add');
            if (addBtn) {
                e.preventDefault();
                var sectionKey = addBtn.getAttribute('data-section-key');
                var container = document.getElementById('nexataxi-tarieven-items-' + sectionKey);
                if (!container) return;
                reindexNexaTaxiTarievenItems(container, sectionKey);
                var items = container.querySelectorAll('.nexataxi-tarieven-item');
                var nextIndex = items.length;
                var vehicles = []; var cardSizes = {}; var fontStyles = {}; var fontFamilies = {}; var fontSizes = {}; var textAligns = {}; var imagePaddings = {};
                try { vehicles = JSON.parse(container.getAttribute('data-vehicles') || '[]'); } catch (x) {}
                try { cardSizes = JSON.parse(container.getAttribute('data-card-sizes') || '{}'); } catch (x) {}
                try { fontStyles = JSON.parse(container.getAttribute('data-font-styles') || '{}'); } catch (x) {}
                try { fontFamilies = JSON.parse(container.getAttribute('data-font-families') || '{}'); } catch (x) {}
                try { fontSizes = JSON.parse(container.getAttribute('data-font-sizes') || '{}'); } catch (x) {}
                try { textAligns = JSON.parse(container.getAttribute('data-text-aligns') || '{}'); } catch (x) {}
                try { imagePaddings = JSON.parse(container.getAttribute('data-image-paddings') || '{}'); } catch (x) {}
                var field = 'taxi_items_' + nextIndex + '_image_url';
                var vehicleOpts = '<option value="">' + @json(__('Geen')) + '</option>';
                vehicles.forEach(function(v) {
                    var rawUrl = v.image_url ? String(v.image_url) : '';
                    var attr = rawUrl ? ' data-image-url="' + escapeAttrUrl(rawUrl) + '"' : '';
                    vehicleOpts += '<option value="' + v.id + '"' + attr + '>' + (v.name || '') + '</option>';
                });
                vehicleOpts += '<option value="custom">' + @json(__('Eigen afbeelding')) + '</option>';
                var cardSizeOpts = ''; for (var k in cardSizes) cardSizeOpts += '<option value="' + k + '"' + (k === 'normal' ? ' selected' : '') + '>' + cardSizes[k] + '</option>';
                var fontStyleOpts = ''; for (var k in fontStyles) fontStyleOpts += '<option value="' + k + '"' + (k === 'normal' ? ' selected' : '') + '>' + fontStyles[k] + '</option>';
                var fontFamilyOpts = ''; for (var k in fontFamilies) fontFamilyOpts += '<option value="' + k + '"' + (k === '' ? ' selected' : '') + '>' + fontFamilies[k] + '</option>';
                var fontSizeOpts = ''; for (var k in fontSizes) fontSizeOpts += '<option value="' + k + '"' + (k === '' ? ' selected' : '') + '>' + fontSizes[k] + '</option>';
                var textAlignOpts = ''; for (var k in textAligns) textAlignOpts += '<option value="' + k + '"' + (k === 'left' ? ' selected' : '') + '>' + textAligns[k] + '</option>';
                var paddingOpts = ''; for (var k in imagePaddings) paddingOpts += '<option value="' + k + '"' + (k === '2' ? ' selected' : '') + '>' + imagePaddings[k] + '</option>';
                var rateOpt1 = @json(__('t/m 4 personen'));
                var rateOpt2 = @json(__('5 t/m 8 personen'));
                var rateOpt3 = @json(__('Overige kosten'));
                var trashSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>';
                var hexClearSvg = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>';
                var div = document.createElement('div');
                div.className = 'nexataxi-tarieven-item border border-border rounded-lg p-4 space-y-3';
                div.setAttribute('data-tarieven-index', nextIndex);
                div.innerHTML = '<div class="flex items-center justify-between gap-2"><span class="text-sm font-medium">Kaart ' + (nextIndex + 1) + '</span><button type="button" class="nexataxi-tarieven-item-remove kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive" title="' + @json(__('Kaart verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '">' + trashSvg + '</button></div>' +
                    '<div class="flex flex-wrap items-start gap-2"><div class="shrink-0 flex flex-col items-center"><img alt="Kaart ' + (nextIndex + 1) + '" id="hero-' + sectionKey + '-' + field + '-preview" class="w-full max-w-[200px] max-h-24 object-cover border border-border rounded hidden" src="" data-nexataxi-preview><button type="button" class="nexataxi-image-remove-btn image-remove-btn kt-btn kt-btn-xs kt-btn-ghost text-destructive mt-1 shadow hover:bg-destructive/10" data-url-input-id="hero-' + sectionKey + '-' + field + '" data-preview-id="hero-' + sectionKey + '-' + field + '-preview" title="' + @json(__('Afbeelding verwijderen')) + '">' + trashSvg + '</button></div>' +
                    '<div class="flex flex-col gap-2 flex-1 min-w-0"><div class="flex items-center gap-3"><label class="nexataxi-image-label text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Afbeelding')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][vehicle_id]" class="kt-input w-56 text-sm nexataxi-image-source-select" data-preview-target="hero-' + sectionKey + '-' + field + '-preview" data-upload-wrap="nexataxi-' + sectionKey + '-items-' + nextIndex + '-upload-wrap" data-image-url-input="hero-' + sectionKey + '-' + field + '" data-vehicles="' + (container.getAttribute('data-vehicles') || '[]').replace(/"/g, '&quot;') + '">' + vehicleOpts + '</select></div>' +
                    '<div class="nexataxi-upload-wrap hidden" id="nexataxi-' + sectionKey + '-items-' + nextIndex + '-upload-wrap"><div class="hero-image-upload-area flex flex-col items-center justify-center p-5 lg:p-7 border border-input rounded-xl border-dashed bg-muted/30" data-section-key="' + sectionKey + '" data-field="' + field + '" style="width:100%;max-width:500px;min-height:130px"><span class="text-xs text-muted-foreground">' + @json(__('Klik of sleep afbeelding')) + '</span><span class="text-xs text-muted-foreground">' + {!! json_encode(__('JPG, PNG, WebP (max. 5MB)'), 15) !!} + '</span></div><input type="file" class="hero-image-file-input hidden" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" data-section-key="' + sectionKey + '" data-field="' + field + '"></div>' +
                    '<input type="hidden" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_url]" id="hero-' + sectionKey + '-' + field + '" value=""></div></div>' +
                    '<div class="flex flex-col gap-2 mt-3"><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Tarief')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][rate_type]" class="kt-input w-48 text-sm"><option value="1-4" selected>' + rateOpt1 + '</option><option value="5-8">' + rateOpt2 + '</option><option value="overige_kosten">' + rateOpt3 + '</option></select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Titel kaart')) + '</label><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title]" class="kt-input flex-1 max-w-md text-sm" value="" placeholder="bijv. t/m 4 personen"></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Override overige kosten (€)')) + '</label><input type="number" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][cleaning_costs]" class="kt-input w-28 text-sm" value="" step="0.01" min="0" placeholder="' + @json(__('leeg = uit tarief')) + '"><span class="text-xs text-muted-foreground">' + @json(__('Optioneel')) + '</span></div>' +
                    wrapNexataxiTarievenStylesPanel('<div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Kaartgrootte')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][card_size]" class="kt-input w-36 text-sm">' + cardSizeOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Stijl')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][font_style]" class="kt-input w-28 text-sm">' + fontStyleOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Titel lettertype')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title_font_family]" class="kt-input w-40 text-sm">' + fontFamilyOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Titel lettergrootte')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title_font_size]" class="kt-input w-28 text-sm">' + fontSizeOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Titel stijl')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title_font_style]" class="kt-input w-28 text-sm">' + fontStyleOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Titel uitlijning')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][title_align]" class="kt-input w-28 text-sm">' + textAlignOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Label lettergrootte')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][label_font_size]" class="kt-input w-28 text-sm">' + fontSizeOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Waarde lettergrootte')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][value_font_size]" class="kt-input w-28 text-sm">' + fontSizeOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Uitlijning')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][text_align]" class="kt-input w-28 text-sm">' + textAlignOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Padding afbeelding')) + '</label><select name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_padding]" class="kt-input w-24 text-sm">' + paddingOpts + '</select></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Achtergrondkleur')) + '</label><div class="flex items-center gap-2"><input type="color" id="nexataxi-' + sectionKey + '-item-' + nextIndex + '-image-bg" class="h-10 w-14 cursor-pointer rounded border border-input" value="#e5e7eb"><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][image_bg_color]" class="kt-input font-mono text-sm home-section-hex-input" value="" data-sync-from="nexataxi-' + sectionKey + '-item-' + nextIndex + '-image-bg"><button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" data-color-default="#e5e7eb">' + hexClearSvg + '</button></div></div><div class="flex items-center gap-3"><label class="text-sm text-muted-foreground shrink-0 w-40">' + @json(__('Tekstkleur')) + '</label><div class="flex items-center gap-2"><input type="color" id="nexataxi-' + sectionKey + '-item-' + nextIndex + '-text-color" class="h-10 w-14 cursor-pointer rounded border border-input" value="#374151"><input type="text" name="home_sections[' + sectionKey + '][items][' + nextIndex + '][text_color]" class="kt-input font-mono text-sm home-section-hex-input" value="" data-sync-from="nexataxi-' + sectionKey + '-item-' + nextIndex + '-text-color"><button type="button" class="hex-clear-btn kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive shrink-0" data-color-default="#374151">' + hexClearSvg + '</button></div></div>') + '</div>';
                container.appendChild(div);
                reindexNexaTaxiTarievenItems(container, sectionKey);
                if (typeof window.panelizeRepeatableElement === 'function') window.panelizeRepeatableElement(div);
                updateNexaTaxiImageLabel(div);
                if (typeof window.bindColorSyncIn === 'function') window.bindColorSyncIn(div);
                var newArea = div.querySelector('.hero-image-upload-area');
                if (newArea && heroImageUploadUrl) (function() {
                    var area = newArea;
                    var sk = sectionKey;
                    var f = field;
                    var scope = div;
                    var fileInput = scope.querySelector('.hero-image-file-input[data-section-key="' + sk + '"][data-field="' + f + '"]');
                    var urlInput = document.getElementById('hero-' + sk + '-' + f);
                    var preview = document.getElementById('hero-' + sk + '-' + f + '-preview');
                    if (!fileInput || !urlInput) return;
                    function handleFile(file) {
                        if (!file) return;
                        var allowed = ['image/jpeg','image/png','image/jpg','image/gif','image/webp'];
                        if (!allowed.includes(file.type)) { alert({!! json_encode(__('Alleen JPEG, PNG, JPG, GIF en WebP.'), 15) !!}); fileInput.value = ''; return; }
                        if (file.size > 5 * 1024 * 1024) { alert(@json(__('Max. 5MB.'))); fileInput.value = ''; return; }
                        var fd = new FormData();
                        fd.append('image', file);
                        fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
                        if (window.__websitePageModuleName) fd.append('module', window.__websitePageModuleName);
                        fetch(heroImageUploadUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function(r) { return r.ok ? r.json() : r.json().then(function(d) { throw new Error(d.message || @json(__('Upload mislukt'))); }); }).then(function(d) { if (d.success && d.url) { urlInput.value = d.url; if (preview) { preview.src = storageUrlToFileUrl(d.url); preview.classList.remove('hidden'); } } }).catch(function(err) { alert(err.message || @json(__('Upload mislukt'))); });
                        fileInput.value = '';
                    }
                    if (typeof window.bindAdminUploadAreaClick === 'function') {
                        window.bindAdminUploadAreaClick(area, fileInput, { clearInputFirst: false });
                    } else {
                        area.addEventListener('click', function(ev) { ev.preventDefault(); fileInput.click(); });
                    }
                    fileInput.addEventListener('change', function() { if (this.files && this.files.length) handleFile(this.files[0]); });
                })();
                return;
            }
            var removeBtn = e.target.closest('.nexataxi-tarieven-item-remove');
            if (removeBtn) {
                e.preventDefault();
                var row = removeBtn.closest('.nexataxi-tarieven-item');
                var container = row && row.parentElement;
                if (row && container && container.querySelectorAll('.nexataxi-tarieven-item').length > 1) {
                    row.remove();
                    reindexNexaTaxiTarievenItems(container, container.getAttribute('data-section-key') || '');
                }
            }
        });
        document.querySelectorAll('.nexataxi-tarieven-item').forEach(function(row) { updateNexaTaxiImageLabel(row); });
    })();

    // Header: + dropdown om sectie toe te voegen (kloneren van bestaand type)
    (function() {
        var addBtn = document.getElementById('home-sections-add-btn');
        var menu = document.getElementById('home-sections-add-menu');
        var orderInput = document.getElementById('home-sections-order-input');
        var sortableContainer = document.getElementById('home-sections-sortable');
        if (!addBtn || !menu || !orderInput || !sortableContainer) return;

        addBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            var isOpen = !menu.classList.contains('hidden');
            menu.classList.toggle('hidden', isOpen);
            addBtn.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');
        });
        document.addEventListener('click', function() {
            menu.classList.add('hidden');
            addBtn.setAttribute('aria-expanded', 'false');
        });
        menu.addEventListener('click', function(e) { e.stopPropagation(); });

        var metaEl = document.getElementById('home-sections-meta');
        var sectionCardUrl = metaEl ? (metaEl.getAttribute('data-section-card-url') || '') : '';
        var componentSectionUrl = metaEl ? (metaEl.getAttribute('data-component-section-url') || '') : '';
        var themeSlug = metaEl ? (metaEl.getAttribute('data-theme-slug') || 'modern') : 'modern';
        var sectionLabels = {};
        try {
            var raw = metaEl ? metaEl.getAttribute('data-section-labels') : '';
            if (raw) sectionLabels = JSON.parse(raw);
        } catch (e) {}
        var headerClassByType = { hero: 'hero', stats: 'stats', why_nexa: 'why', features: 'features', cta: 'cta', featured_services: 'features', carousel: 'cta', cards_ronde_hoeken: 'cta', email_template: 'cta' };

        function addSectionCard(baseType, newKey, sourceCard, done) {
            var clone = sourceCard.cloneNode(true);
            clone.setAttribute('data-section', newKey);
            setSectionCollapsed(clone, true);
            var walk = function(el, fn) {
                fn(el);
                var i = 0, ch = el.children;
                while (i < ch.length) walk(ch[i++], fn);
            };
            var escapedBase = baseType.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            var heroKeyPrefix = new RegExp('^hero-' + escapedBase + '-');
            var heroKeyPrefixReplacement = 'hero-' + newKey + '-';
            function remapHeroSectionKeyToken(value) {
                if (!value || typeof value !== 'string') return value;
                if (heroKeyPrefix.test(value)) return value.replace(heroKeyPrefix, heroKeyPrefixReplacement);
                if (value.indexOf('carousel-slides-' + baseType) === 0) {
                    return 'carousel-slides-' + newKey;
                }
                if (value.indexOf('carousel-upload-' + baseType) === 0) {
                    return 'carousel-upload-' + newKey;
                }
                if (value.indexOf('carousel-interval-' + baseType) === 0) {
                    return 'carousel-interval-' + newKey;
                }
                if (value.indexOf('carousel-text-color-' + baseType + '-') === 0) {
                    return 'carousel-text-color-' + newKey + value.slice(('carousel-text-color-' + baseType).length);
                }
                if (value.indexOf('carousel-bg-color-' + baseType + '-') === 0) {
                    return 'carousel-bg-color-' + newKey + value.slice(('carousel-bg-color-' + baseType).length);
                }
                if (value.indexOf('visibility-' + baseType) === 0) {
                    return 'visibility-' + newKey + value.slice(('visibility-' + baseType).length);
                }
                return value;
            }
            walk(clone, function(el) {
                if (el.name && el.name.indexOf('home_sections[') === 0) {
                    el.name = el.name.replace('home_sections[' + baseType + ']', 'home_sections[' + newKey + ']');
                    el.name = el.name.replace('home_sections[visibility][' + baseType, 'home_sections[visibility][' + newKey);
                }
                if (el.id) {
                    el.id = remapHeroSectionKeyToken(el.id);
                }
                if (el.getAttribute && el.getAttribute('data-editor-id')) {
                    var de = el.getAttribute('data-editor-id');
                    var deNew = remapHeroSectionKeyToken(de);
                    if (deNew !== de) el.setAttribute('data-editor-id', deNew);
                }
                if (el.getAttribute && el.getAttribute('data-target')) {
                    var t = el.getAttribute('data-target');
                    var tNew = remapHeroSectionKeyToken(t);
                    if (tNew !== t) el.setAttribute('data-target', tNew);
                }
                if (el.getAttribute && el.getAttribute('data-target-input')) {
                    var dt = el.getAttribute('data-target-input');
                    var dtNew = remapHeroSectionKeyToken(dt);
                    if (dtNew !== dt) el.setAttribute('data-target-input', dtNew);
                }
                if (el.getAttribute && el.getAttribute('aria-describedby')) {
                    var ad = el.getAttribute('aria-describedby');
                    var adNew = remapHeroSectionKeyToken(ad);
                    if (adNew !== ad) el.setAttribute('aria-describedby', adNew);
                }
                if (el.getAttribute && el.getAttribute('for')) {
                    var f = el.getAttribute('for');
                    var fNew = remapHeroSectionKeyToken(f);
                    if (fNew !== f) el.setAttribute('for', fNew);
                }
                if (el.getAttribute && el.getAttribute('data-section-key') === baseType) {
                    el.setAttribute('data-section-key', newKey);
                }
                if (el.tagName === 'TEXTAREA') { el.value = ''; el.style.display = ''; }
                if (el.tagName === 'INPUT' && el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button') {
                    if (el.type === 'color' && (el.classList.contains('hero-title-highlight-color-picker') || el.classList.contains('hero-subtitle-color-picker') || el.classList.contains('hero-overlay-color-picker') || el.classList.contains('carousel-slide-text-color-picker') || el.classList.contains('carousel-slide-text-bg-color-picker'))) {
                        return;
                    }
                    el.value = '';
                }
            });
            clone.querySelectorAll('.tox-tinymce').forEach(function(tox) { tox.remove(); });
            clone.querySelectorAll('textarea').forEach(function(ta) { ta.style.display = ''; ta.style.visibility = ''; });
            var body = clone.querySelector('.home-section-card-body');
            if (body) body.style.display = '';
            var titleEl = clone.querySelector('.kt-card-header .kt-card-title');
            if (titleEl && !titleEl.classList.contains('component-card-title')) {
                var label = sectionLabels[baseType] || baseType;
                titleEl.textContent = label + (newKey !== baseType ? ' – ' + newKey : '');
            }
                var headerEl = clone.querySelector('.kt-card-header.home-section-header');
            if (headerEl) {
                ['hero', 'stats', 'why', 'why_nexa', 'features', 'cta'].forEach(function(c) {
                    headerEl.classList.remove('home-section-header--' + c);
                });
                var headerMod = headerClassByType[baseType] || baseType;
                headerEl.classList.add('home-section-header--' + headerMod);
            }
            if (baseType === 'featured_services' && clone.querySelector) {
                var fsWrap = clone.querySelector('.featured-services-items');
                if (fsWrap) {
                    fsWrap.setAttribute('id', 'featured-services-items-' + newKey);
                    fsWrap.setAttribute('data-section-key', newKey);
                }
                clone.querySelectorAll('.featured-services-item-add').forEach(function(btn) { btn.setAttribute('data-section-key', newKey); });
            }
            if (baseType === 'features' && clone.querySelector) {
                clone.querySelectorAll('.features-items-sortable').forEach(function(wrap) {
                    wrap.removeAttribute('data-features-bound');
                    wrap._featuresSortable = null;
                    wrap.setAttribute('data-section-key', newKey);
                });
                clone.querySelectorAll('.features-item-add').forEach(function(btn) { btn.setAttribute('data-section-key', newKey); });
            }
            if (baseType === 'carousel' && clone.querySelector) {
                clone.querySelectorAll('.carousel-slides-sortable').forEach(function(wrap) {
                    wrap.removeAttribute('data-carousel-sortable-bound');
                    wrap._carouselSortable = null;
                    wrap.setAttribute('data-section-key', newKey);
                });
                clone.querySelectorAll('.carousel-upload-area').forEach(function(area) {
                    area.removeAttribute('data-carousel-upload-bound');
                });
            }
            sortableContainer.appendChild(clone);
            if (baseType === 'features' && typeof window.initFeaturesItemsSection === 'function') {
                window.initFeaturesItemsSection(clone);
            }
            if (typeof window.bindHeroUploadAreasIn === 'function') window.bindHeroUploadAreasIn(clone);
            if (typeof window.bindCarouselSlidesIn === 'function') window.bindCarouselSlidesIn(clone);
            if (typeof window.bindHeroAdminColorControlsIn === 'function') window.bindHeroAdminColorControlsIn(clone);
            /* Flowbite WYSIWYG (Tiptap): initialiseer editors in de nieuwe sectie; geen TinyMCE op deze textareas */
            var flowbiteWrappers = clone.querySelectorAll('[data-flowbite-wysiwyg]');
            if (flowbiteWrappers.length && typeof window.initFlowbiteWysiwyg === 'function') {
                window.initFlowbiteWysiwyg(clone);
            }
            var textareasToInit = [];
            clone.querySelectorAll('textarea').forEach(function(ta) {
                if (ta.closest('[data-flowbite-wysiwyg]')) return; /* skip Flowbite-editor textarea */
                if (!ta.classList.contains('home-section-tinymce')) ta.classList.add('home-section-tinymce', 'kt-input', 'w-full', 'pt-1');
                ta.rows = 10;
                if (ta.id) textareasToInit.push(ta.id);
            });
            if (textareasToInit.length && typeof window.initHomeSectionTinymce === 'function') {
                setTimeout(function() {
                    textareasToInit.forEach(function(id) {
                        var el = document.getElementById(id);
                        if (el && el.tagName === 'TEXTAREA' && !el.closest('.tox-tinymce')) {
                            window.initHomeSectionTinymce(id, 260);
                        }
                    });
                }, 200);
            }
            var order = (orderInput.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
            order.push(newKey);
            orderInput.value = order.join(',');
            var fallbackAdd = document.getElementById('section-order-fallback');
            if (fallbackAdd) fallbackAdd.value = orderInput.value;
            menu.classList.add('hidden');
            addBtn.setAttribute('aria-expanded', 'false');
            if (typeof done === 'function') done();
        }

        document.querySelectorAll('.home-sections-add-type').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var baseType = this.getAttribute('data-type');
                var existing = sortableContainer.querySelectorAll('[data-section^="' + baseType + '"]');
                var nextNum = existing.length;
                var newKey = nextNum === 0 ? baseType : (nextNum === 1 ? baseType + '_2' : baseType + '_' + (nextNum + 1));
                if (!sectionCardUrl) return;
                var url = sectionCardUrl + '?type=' + encodeURIComponent(baseType) + '&theme=' + encodeURIComponent(themeSlug);
                var btnEl = this;
                btnEl.disabled = true;
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
                    .then(function(r) { return r.text(); })
                    .then(function(html) {
                        var wrap = document.createElement('div');
                        wrap.innerHTML = html.trim();
                        var card = wrap.querySelector('.kt-card.home-section-card');
                        if (!card) {
                            btnEl.disabled = false;
                            return;
                        }
                        addSectionCard(baseType, newKey, card, function() { btnEl.disabled = false; });
                    })
                    .catch(function() { btnEl.disabled = false; });
            });
        });

        function reindexNexaTaxiBookingList(listEl) {
            if (!listEl) return;
            var sectionKey = listEl.getAttribute('data-section-key') || '';
            var listName = listEl.getAttribute('data-list') || '';
            var rowName = listName === 'special' ? 'special_items' : (listName === 'offers' ? 'offers' : 'baggage_items');
            var rows = listEl.querySelectorAll('.nexataxi-booking-row');
            rows.forEach(function(row, index) {
                row.querySelectorAll('input[name], select[name], textarea[name]').forEach(function(field) {
                    field.name = field.name.replace(/home_sections\[[^\]]+\]\[[^\]]+\]\[\d+\]/, 'home_sections[' + sectionKey + '][' + rowName + '][' + index + ']');
                });
            });
        }

        var nexaTaxiBookingRemoveBtnInner = '<button type="button" class="nexataxi-booking-item-remove kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive" title="' + @json(__('Verwijderen')) + '" aria-label="' + @json(__('Verwijderen')) + '"><i class="ki-filled ki-trash" aria-hidden="true"></i></button>';
        var nexaTaxiBookingRemoveBtnHtml = '<div class="nexataxi-booking-item-remove-wrap">' + nexaTaxiBookingRemoveBtnInner + '</div>';
        var nexaTaxiBookingRemoveBtnHtmlOffers = '<div class="nexataxi-booking-item-remove-wrap self-end">' + nexaTaxiBookingRemoveBtnInner + '</div>';

        function buildNexaTaxiBookingRowHtml(listName, sectionKey, index) {
            if (listName === 'offers') {
                var vehicleOptions = '<option value="">' + @json(__('Automatisch')) + '</option>';
                var container = document.querySelector('.nexataxi-booking-list[data-section-key="' + sectionKey + '"][data-list="offers"]');
                if (container) {
                    try {
                        var vehicleSelect = container.closest('.home-section-card-body').querySelector('select[name*="[offers][0][vehicle_id]"]');
                        if (vehicleSelect) {
                            vehicleOptions = vehicleSelect.innerHTML;
                        }
                    } catch (e) {}
                }
                return '<div class="overflow-x-auto"><div class="grid gap-x-2 gap-y-1 items-center border border-border rounded p-2 nexataxi-booking-row" data-list="offers" style="min-width: 800px; grid-template-columns: minmax(56px, 0.6fr) minmax(100px, 1.6fr) minmax(115px, 1.2fr) minmax(100px, 1.2fr) minmax(115px, 1.3fr) minmax(56px, 0.55fr) minmax(56px, 0.55fr) auto;">'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('ID')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('Titel')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('Badge')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('Personen')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('Voertuig')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('x prijs')) + '</label>'
                    + '<label class="text-xs text-muted-foreground">' + @json(__('x oud')) + '</label>'
                    + '<div class="nexataxi-booking-item-remove-spacer" aria-hidden="true"></div>'
                    + '<div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][id]" value="offer_' + (index + 1) + '"></div>'
                    + '<div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][title]" value=""></div>'
                    + '<div class="min-w-0"><input class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][badge]" value="Standaard taxi"></div>'
                    + '<div class="min-w-0"><select class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][person_range]"><option value="">' + @json(__('Alle personen')) + '</option><option value="1-4">' + @json(__('t/m 4 personen')) + '</option><option value="5-8">' + @json(__('5 t/m 8 personen')) + '</option></select></div>'
                    + '<div class="min-w-0"><select class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][vehicle_id]">' + vehicleOptions + '</select></div>'
                    + '<div class="min-w-0"><input type="number" min="0.1" step="0.05" class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][price_multiplier]" value="1"></div>'
                    + '<div class="min-w-0"><input type="number" min="1" step="0.05" class="kt-input w-full min-w-0 text-sm" name="home_sections[' + sectionKey + '][offers][' + index + '][old_price_multiplier]" value="1.2"></div>'
                    + nexaTaxiBookingRemoveBtnHtmlOffers
                    + '<div class="min-w-0" style="grid-column: 1 / -1;"><label class="text-xs text-muted-foreground block">' + @json(__('Features (1 per regel)')) + '</label><textarea class="kt-input w-full min-w-0 text-sm pt-1" rows="2" name="home_sections[' + sectionKey + '][offers][' + index + '][features_text]"></textarea></div>'
                    + '</div></div>';
            }

            if (listName === 'special') {
                return '<div class="grid w-full gap-2 items-end border border-border rounded p-2 nexataxi-booking-row" data-list="special" style="grid-template-columns: minmax(0, 1.1fr) minmax(0, 3fr) minmax(0, 1.1fr) minmax(0, 0.7fr) minmax(0, 0.7fr) auto;">'
                    + '<div><label class="text-xs">' + @json(__('Key')) + '</label><input class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][special_items][' + index + '][key]" value=""></div>'
                    + '<div><label class="text-xs">' + @json(__('Titel')) + '</label><input class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][special_items][' + index + '][title]" value=""></div>'
                    + '<div><label class="text-xs">' + @json(__('Prijs')) + '</label><div class="relative"><span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">€</span><input type="number" min="0" step="0.01" class="kt-input w-full text-sm pl-6" name="home_sections[' + sectionKey + '][special_items][' + index + '][price]" value="0"></div></div>'
                    + '<div><label class="text-xs">' + @json(__('Max')) + '</label><input type="number" min="0" max="20" class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][special_items][' + index + '][max_qty]" value="4"></div>'
                    + '<div><label class="text-xs">' + @json(__('Eenheden')) + '</label><input type="number" min="0" max="10" step="0.5" class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][special_items][' + index + '][baggage_units]" value="1"></div>'
                    + nexaTaxiBookingRemoveBtnHtml
                    + '</div>';
            }

            return '<div class="grid w-full gap-2 items-end border border-border rounded p-2 nexataxi-booking-row" data-list="baggage" style="grid-template-columns: minmax(0, 1fr) minmax(0, 2.2fr) minmax(0, 2.2fr) minmax(0, 1fr) minmax(0, 0.6fr) minmax(0, 0.6fr) auto;">'
                + '<div><label class="text-xs">' + @json(__('Key')) + '</label><input class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][key]" value=""></div>'
                + '<div><label class="text-xs">' + @json(__('Titel')) + '</label><input class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][title]" value=""></div>'
                + '<div><label class="text-xs">' + @json(__('Subtitel')) + '</label><input class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][subtitle]" value=""></div>'
                + '<div><label class="text-xs">' + @json(__('Prijs')) + '</label><div class="relative"><span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">€</span><input type="number" min="0" step="0.01" class="kt-input w-full text-sm pl-6" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][price]" value="0"></div></div>'
                + '<div><label class="text-xs">' + @json(__('Max')) + '</label><input type="number" min="0" max="20" class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][max_qty]" value="4"></div>'
                + '<div><label class="text-xs">' + @json(__('Eenheden')) + '</label><input type="number" min="0" max="10" step="0.5" class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][baggage_items][' + index + '][baggage_units]" value="1"></div>'
                + nexaTaxiBookingRemoveBtnHtml
                + '</div>';
        }

        function refreshNexaTaxiStepHeadings(scopeEl) {
            var scope = scopeEl || document;
            var stepOrderSelects = scope.querySelectorAll('select[name$="[step_order][]"]');
            if (!stepOrderSelects.length) return;
            var stepByKey = {};
            stepOrderSelects.forEach(function(select, idx) {
                var key = String(select.value || '').trim();
                if (key) stepByKey[key] = idx + 1;
            });
            scope.querySelectorAll('[data-step-heading]').forEach(function(heading) {
                var key = String(heading.getAttribute('data-step-key') || '').trim();
                if (!key) return;
                var base = heading.getAttribute('data-step-heading-base') || heading.textContent || '';
                var stepNumber = stepByKey[key];
                heading.textContent = base + ' (' + @json(__('Stap')) + ' ' + (stepNumber || '—') + ')';
            });
        }

        function syncNexaTaxiOfferVehicleOptions(rowEl) {
            if (!rowEl) return;
            var personRangeSelect = rowEl.querySelector('select[name*="[offers]["][name$="[person_range]"]');
            var vehicleSelect = rowEl.querySelector('select[name*="[offers]["][name$="[vehicle_id]"]');
            if (!personRangeSelect || !vehicleSelect) return;

            var selectedRange = String(personRangeSelect.value || '').trim();
            var currentVehicleValue = String(vehicleSelect.value || '');
            var hasCurrentVehicle = false;

            vehicleSelect.querySelectorAll('option').forEach(function(option) {
                var value = String(option.value || '');
                var vehicleRange = String(option.getAttribute('data-person-range') || '').trim();
                var isAutomatic = value === '';
                var visible = isAutomatic || selectedRange === '' || (vehicleRange !== '' && vehicleRange === selectedRange);

                option.hidden = !visible;
                option.disabled = !visible;
                if (visible && value === currentVehicleValue) {
                    hasCurrentVehicle = true;
                }
            });

            if (!hasCurrentVehicle) {
                vehicleSelect.value = '';
            }
        }

        menu.addEventListener('click', function(e) {
            var el = e.target;
            var btn = null;
            while (el && el !== menu) {
                if (el.classList && el.classList.contains('home-sections-add-component')) {
                    btn = el;
                    break;
                }
                el = el.parentElement;
            }
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            var sectionKey = btn.getAttribute('data-section');
            var name = btn.getAttribute('data-name') || @json(__('Component'));
            if (!sectionKey) return;
            var order = (orderInput.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
            if (order.indexOf(sectionKey) !== -1) {
                var msg = document.getElementById('home-sections-component-already-msg');
                if (msg) msg.remove();
                msg = document.createElement('div');
                msg.id = 'home-sections-component-already-msg';
                msg.setAttribute('role', 'alert');
                msg.className = 'px-3 py-2 text-sm text-red-600 dark:text-red-400 bg-gray-200 dark:bg-gray-700 rounded mt-1';
                msg.textContent = @json(__('‘:name’ staat al op de pagina. Verwijder het eerst om het opnieuw toe te voegen.')).replace(':name', name);
                menu.appendChild(msg);
                setTimeout(function() { if (msg.parentNode) msg.remove(); }, 4000);
                return;
            }
            var template = document.getElementById('home-section-component-card-template');
            var existingCard = sortableContainer.querySelector('.home-section-card--component[data-section="' + sectionKey + '"]');

            function finishAppendComponentCard(card) {
                if (!card) return;
                card.setAttribute('data-section', sectionKey);
                setSectionCollapsed(card, true);
                var visInput = card.querySelector('input.home-section-component-visibility-input');
                if (visInput) {
                    visInput.setAttribute('name', 'home_sections[visibility][' + sectionKey + ']');
                    visInput.id = 'visibility-' + sectionKey;
                }
                var visBtn = card.querySelector('button.home-section-component-visibility-toggle');
                if (visBtn && visInput) {
                    visBtn.setAttribute('data-target', visInput.id);
                }
                var titleEl = card.querySelector('.component-card-title');
                if (titleEl) titleEl.textContent = name + ' (' + (btn.getAttribute('data-module') || @json(__('Module'))) + ')';
                sortableContainer.appendChild(card);
                if (typeof window.bindHeroUploadAreasIn === 'function') window.bindHeroUploadAreasIn(card);
                if (typeof window.initGrwAdminStarPickers === 'function') window.initGrwAdminStarPickers(card);
                var orderNow = (orderInput.value || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
                orderNow.push(sectionKey);
                orderInput.value = orderNow.join(',');
                var fallbackComp = document.getElementById('section-order-fallback');
                if (fallbackComp) fallbackComp.value = orderInput.value;
                var cardBody = card.querySelector('.home-section-card-body');
                if (cardBody) {
                    refreshNexaTaxiStepHeadings(cardBody);
                    cardBody.querySelectorAll('.nexataxi-booking-row[data-list="offers"]').forEach(function(row) {
                        syncNexaTaxiOfferVehicleOptions(row);
                    });
                    if (typeof window.initHomeSectionFieldPanels === 'function') {
                        cardBody.removeAttribute('data-field-panels-init');
                        window.initHomeSectionFieldPanels(card);
                    }
                }
                menu.classList.add('hidden');
                addBtn.setAttribute('aria-expanded', 'false');
            }

            if (existingCard) {
                finishAppendComponentCard(existingCard.cloneNode(true));
                return;
            }

            var compIdRaw = String(sectionKey || '').replace(/^component:/i, '');
            if (componentSectionUrl && compIdRaw) {
                var moduleNameForFetch = (typeof window.__websitePageModuleName === 'string' && window.__websitePageModuleName)
                    ? window.__websitePageModuleName : '';
                var fetchUrl = componentSectionUrl + '?component=' + encodeURIComponent(compIdRaw) + '&theme=' + encodeURIComponent(themeSlug);
                if (moduleNameForFetch) fetchUrl += '&module_name=' + encodeURIComponent(moduleNameForFetch);
                var metaForCompany = document.getElementById('home-sections-meta');
                var cid = metaForCompany ? String(metaForCompany.getAttribute('data-website-page-company-id') || '').trim() : '';
                if (cid !== '') fetchUrl += '&company_id=' + encodeURIComponent(cid);
                btn.disabled = true;
                fetch(fetchUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin' })
                    .then(function(r) { return r.ok ? r.text() : Promise.reject(new Error('HTTP')); })
                    .then(function(html) {
                        var wrap = document.createElement('div');
                        wrap.innerHTML = html.trim();
                        var fetchedCard = wrap.querySelector('.kt-card.home-section-card');
                        if (!fetchedCard) return Promise.reject(new Error('empty'));
                        finishAppendComponentCard(fetchedCard);
                    })
                    .catch(function() {
                        var card = null;
                        if (template && template.content && template.content.firstElementChild) {
                            card = template.content.firstElementChild.cloneNode(true);
                        }
                        if (card) finishAppendComponentCard(card);
                    })
                    .finally(function() { btn.disabled = false; });
                return;
            }

            var card = null;
            if (template && template.content && template.content.firstElementChild) {
                card = template.content.firstElementChild.cloneNode(true);
            }
            if (card) finishAppendComponentCard(card);
        });

        document.addEventListener('click', function(e) {
            var addItemBtn = e.target.closest('.nexataxi-booking-item-add');
            if (addItemBtn) {
                e.preventDefault();
                var sectionKey = addItemBtn.getAttribute('data-section-key') || '';
                var listName = addItemBtn.getAttribute('data-list') || 'baggage';
                var listEl = document.querySelector('.nexataxi-booking-list[data-section-key="' + sectionKey + '"][data-list="' + listName + '"]');
                if (!listEl) return;
                var index = listEl.querySelectorAll('.nexataxi-booking-row').length;
                var rowHtml = buildNexaTaxiBookingRowHtml(listName, sectionKey, index);
                var wrap = document.createElement('div');
                wrap.innerHTML = rowHtml;
                if (wrap.firstElementChild) {
                    listEl.appendChild(wrap.firstElementChild);
                    syncNexaTaxiOfferVehicleOptions(wrap.firstElementChild);
                    if (typeof window.panelizeRepeatableElement === 'function') window.panelizeRepeatableElement(wrap.firstElementChild);
                }
                reindexNexaTaxiBookingList(listEl);
                return;
            }
            var removeBtn = e.target.closest('.nexataxi-booking-item-remove');
            if (removeBtn) {
                e.preventDefault();
                var row = removeBtn.closest('.nexataxi-booking-row');
                var listEl = row ? row.closest('.nexataxi-booking-list') : null;
                if (row) row.remove();
                reindexNexaTaxiBookingList(listEl);
            }
        });

        document.addEventListener('change', function(e) {
            var target = e.target;
            if (!target || !target.matches || !target.matches('select[name$="[step_order][]"]')) return;
            var cardBody = target.closest('.home-section-card-body');
            refreshNexaTaxiStepHeadings(cardBody || document);
        });

        document.addEventListener('change', function(e) {
            var target = e.target;
            if (!target || !target.matches || !target.matches('select[name*="[offers]["][name$="[person_range]"]')) return;
            var row = target.closest('.nexataxi-booking-row');
            syncNexaTaxiOfferVehicleOptions(row);
        });

        document.querySelectorAll('.home-section-card-body').forEach(function(cardBody) {
            refreshNexaTaxiStepHeadings(cardBody);
            cardBody.querySelectorAll('.nexataxi-booking-row[data-list="offers"]').forEach(function(row) {
                syncNexaTaxiOfferVehicleOptions(row);
            });
        });

        function renumberNexaModuleFeatureRows(listEl) {
            if (!listEl) return;
            var sectionKey = listEl.getAttribute('data-section-key');
            var itemIndex = listEl.getAttribute('data-item-index');
            if (!sectionKey || itemIndex === null) return;
            var rows = listEl.querySelectorAll('[data-feature-row]');
            rows.forEach(function(row, idx) {
                var input = row.querySelector('input[name*="[features]"]');
                if (!input) return;
                input.name = 'home_sections[' + sectionKey + '][items][' + itemIndex + '][features][' + idx + '][text]';
            });
        }

        function getNexaModuleFeaturesListFromButton(btn) {
            if (!btn) return null;
            var scope = btn.closest('.border.border-border.rounded-lg.p-3.space-y-3') || btn.parentElement;
            if (!scope) return null;
            return scope.querySelector('[data-features-list]');
        }

        document.addEventListener('click', function(e) {
            var addBtn = e.target.closest && e.target.closest('[data-feature-add]');
            if (addBtn) {
                e.preventDefault();
                var sectionKey = addBtn.getAttribute('data-section-key');
                var itemIndex = addBtn.getAttribute('data-item-index');
                var listEl = getNexaModuleFeaturesListFromButton(addBtn);
                if (!listEl || !sectionKey || itemIndex === null) return;
                var nextIndex = listEl.querySelectorAll('[data-feature-row]').length;
                var row = document.createElement('div');
                row.className = 'flex items-center gap-2 nexa-feature-row';
                row.setAttribute('data-feature-row', '1');
                row.innerHTML = '' +
                    '<span class="text-emerald-500 text-sm font-semibold shrink-0" title="' + @json(__('Wordt met vinkje getoond op de website')) + '">✓</span>' +
                    '<input type="text" class="kt-input w-full text-sm" name="home_sections[' + sectionKey + '][items][' + itemIndex + '][features][' + nextIndex + '][text]" placeholder="' + @json(__('Feature tekst')) + '">' +
                    '<button type="button" class="kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive nexa-feature-remove" title="' + @json(__('Feature verwijderen')) + '" aria-label="' + @json(__('Feature verwijderen')) + '" data-feature-remove>' +
                        '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>' +
                    '</button>';
                listEl.appendChild(row);
                renumberNexaModuleFeatureRows(listEl);
                var input = row.querySelector('input');
                if (input) input.focus();
                return;
            }

            var removeBtn = e.target.closest && e.target.closest('[data-feature-remove]');
            if (removeBtn) {
                e.preventDefault();
                var rowEl = removeBtn.closest('[data-feature-row]');
                var listEl = removeBtn.closest('[data-features-list]');
                if (!rowEl || !listEl) return;
                rowEl.remove();
                if (!listEl.querySelector('[data-feature-row]')) {
                    var sectionKey = listEl.getAttribute('data-section-key');
                    var itemIndex = listEl.getAttribute('data-item-index');
                    var row = document.createElement('div');
                    row.className = 'flex items-center gap-2 nexa-feature-row';
                    row.setAttribute('data-feature-row', '1');
                    row.innerHTML = '' +
                        '<span class="text-emerald-500 text-sm font-semibold shrink-0" title="' + @json(__('Wordt met vinkje getoond op de website')) + '">✓</span>' +
                        '<input type="text" class="kt-input w-full text-sm" placeholder="' + @json(__('Feature tekst')) + '">' +
                        '<button type="button" class="kt-btn kt-btn-icon kt-btn-xs kt-btn-ghost text-muted-foreground hover:text-destructive nexa-feature-remove" title="' + @json(__('Feature verwijderen')) + '" aria-label="' + @json(__('Feature verwijderen')) + '" data-feature-remove>' +
                            '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>' +
                        '</button>';
                    listEl.appendChild(row);
                }
                renumberNexaModuleFeatureRows(listEl);
                return;
            }
        });

        document.querySelectorAll('[data-features-list]').forEach(function(listEl) {
            renumberNexaModuleFeatureRows(listEl);
        });

        function setNexaModuleIconPickerSelection(detailsEl, key, label, svgInner) {
            if (!detailsEl) return;
            var hidden = detailsEl.querySelector('input[data-nexa-module-icon-input="1"]');
            if (hidden) hidden.value = key;
            var labelEl = detailsEl.querySelector('.nexa-module-icon-summary-label');
            if (labelEl) labelEl.textContent = label;
            var keyEl = detailsEl.querySelector('.nexa-module-icon-summary-key');
            if (keyEl) keyEl.textContent = key;
            var preview = detailsEl.querySelector('.nexa-module-icon-summary-preview');
            if (preview) {
                preview.innerHTML = '' +
                    '<svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">' +
                    (svgInner || '') +
                    '</svg>';
            }
            detailsEl.querySelectorAll('.nexa-heroicon-option').forEach(function(btn) {
                var pressed = btn.getAttribute('data-heroicon-key') === key;
                btn.setAttribute('aria-pressed', pressed ? 'true' : 'false');
                btn.classList.toggle('border-primary', pressed);
                btn.classList.toggle('bg-primary/5', pressed);
                btn.classList.toggle('border-border', !pressed);
                btn.classList.toggle('hover:bg-muted/40', !pressed);
            });
        }

        document.addEventListener('click', function(e) {
            var btn = e.target && e.target.closest ? e.target.closest('.nexa-heroicon-option') : null;
            if (!btn) return;
            e.preventDefault();
            var detailsEl = btn.closest('.nexa-module-icon-details');
            if (!detailsEl) return;
            var key = btn.getAttribute('data-heroicon-key') || '';
            var label = btn.getAttribute('data-heroicon-label') || key;
            var svgInner = btn.getAttribute('data-heroicon-svg') || '';
            setNexaModuleIconPickerSelection(detailsEl, key, label, svgInner);
            detailsEl.open = false;
        });

        // Bij submit: section_order uit DOM halen; ingeklapte secties verzamelen voor admin_collapsed
        var form = document.getElementById('website-page-form');
        if (form) {
            form.addEventListener('submit', function() {
                if (typeof window.syncWebsitePageSortOrderFallback === 'function') {
                    window.syncWebsitePageSortOrderFallback();
                }
                var sortable = document.getElementById('home-sections-sortable');
                var o = document.getElementById('home-sections-order-input');
                var f = document.getElementById('section-order-fallback');
                var collapsedInp = document.getElementById('admin-collapsed-input');
                if (sortable && o) {
                    document.querySelectorAll('[data-features-list]').forEach(function(listEl) {
                        renumberNexaModuleFeatureRows(listEl);
                    });
                    var order = [];
                    var collapsed = [];
                    [].slice.call(sortable.children).forEach(function(el) {
                        var s = el.getAttribute('data-section');
                        if (s) {
                            order.push(s);
                            if (el.classList.contains('home-section-card--collapsed')) collapsed.push(s);
                        }
                    });
                    var orderStr = order.join(',');
                    o.value = orderStr;
                    if (f) f.value = orderStr;
                    var footerCardSubmit = document.querySelector('.home-section-card[data-section="footer"]');
                    var copyrightCardSubmit = document.getElementById('copyright-section-card');
                    if (footerCardSubmit && footerCardSubmit.classList.contains('home-section-card--collapsed')) {
                        collapsed.push('footer');
                    }
                    if (copyrightCardSubmit && copyrightCardSubmit.classList.contains('home-section-card--collapsed')) {
                        collapsed.push('copyright');
                    }
                    if (collapsedInp) collapsedInp.value = collapsed.join(',');
                } else if (o && f) f.value = o.value;
            });
        }
    })();

    function runWebsitePageEditorUiInit() {
        if (typeof window.initHomeSectionFieldPanels === 'function') {
            window.initHomeSectionFieldPanels(document.getElementById('website-page-form') || document);
        } else if (typeof window.ensureFooterConfigFieldPanels === 'function') {
            window.ensureFooterConfigFieldPanels();
        }
        if (typeof window.restoreWebsitePageEditorState === 'function') {
            window.restoreWebsitePageEditorState();
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runWebsitePageEditorUiInit);
    } else {
        runWebsitePageEditorUiInit();
    }
    window.addEventListener('load', function() {
        if (typeof window.restoreWebsitePageEditorState === 'function') {
            window.restoreWebsitePageEditorState();
        }
    });
</script>

@push('styles')
<style>
    /* Field panels + tarievenkaarten: zelfde randkleur als sectiekaart (.kt-card) */
    #website-page-form .home-section-field-panel,
    #website-page-form .home-section-field-panel--nested {
        border: 1px solid var(--border) !important;
        border-style: solid !important;
    }
    .dark #website-page-form .home-section-field-panel,
    .dark #website-page-form .home-section-field-panel--nested {
        border-color: var(--border) !important;
    }
    /* Sectietitels (CTA, why_nexa, …): volle panelbreedte, niet inkrimpen op tekstlengte */
    #website-page-form .home-section-field-panel-body .row-visibility-row .kt-input.w-full,
    #website-page-form .home-section-field-panel-body .row-visibility-row .kt-input.max-w-4xl {
        width: 100% !important;
        max-width: min(100%, 56rem) !important;
        box-sizing: border-box;
    }
    /* Hex-kleurvelden: compact (#RRGGBB) */
    #website-page-form .home-section-hex-input-wrap,
    #website-page-form .carousel-slide-hex-input-wrap {
        flex: 0 0 auto;
        width: 5.625rem;
        min-width: 5.625rem;
        max-width: 5.625rem;
    }
    #website-page-form .home-section-hex-input-wrap > .kt-input,
    #website-page-form .carousel-slide-hex-input-wrap > .kt-input,
    #website-page-form input.kt-input.home-section-hex-input {
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        flex: 0 0 auto !important;
        padding-right: 0.5rem !important;
        box-sizing: border-box;
    }
    #website-page-form .nexataxi-tarieven-item.border {
        border-color: var(--border) !important;
    }

    #website-page-form .nexataxi-booking-item-remove-wrap {
        display: flex;
        align-items: flex-end;
        justify-content: flex-end;
        align-self: end;
    }

    #website-page-form .nexataxi-booking-item-remove {
        width: 2.25rem;
        height: 2.25rem;
        min-width: 2.25rem;
        min-height: 2.25rem;
        padding: 0;
        flex-shrink: 0;
    }

    #website-page-form .nexataxi-booking-item-remove i {
        font-size: 1.125rem;
        line-height: 1;
    }
    @media (max-width: 1023px) {
        #content > .kt-container-fixed:has(#website-page-form) {
            padding-left: max(0.375rem, env(safe-area-inset-left, 0px));
            padding-right: max(0.375rem, env(safe-area-inset-right, 0px));
        }
        #website-page-form > .kt-container-fixed.min-w-0 {
            padding-left: 0;
            padding-right: 0;
        }
        #home_sections_card > .kt-card-content,
        #home_sections_card > .kt-card-header.website-page-sections-header {
            padding-left: 0.5rem;
            padding-right: 0.5rem;
        }
        #website-page-form #home-sections-sortable .home-section-card-body,
        #website-page-form .space-y-6.mt-6 > .home-section-card .home-section-card-body {
            padding-left: 0.625rem;
            padding-right: 0.625rem;
        }
        .home-section-card-body > .grid[style*="grid-template-columns"] {
            grid-template-columns: 1fr !important;
        }
        #website-page-form .hero-image-upload-area[style*="min-width"],
        #website-page-form .cta-image-upload-area[style*="min-width"],
        #website-page-form #footer-logo-upload-area {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
        }
        .home-section-card[data-section*="tarieven"] .flex.items-center.gap-3,
        .home-section-card[data-section*="tarieven"] .flex.items-start.gap-3,
        .nexataxi-tarieven-item .flex.items-center.gap-3 {
            flex-direction: column;
            align-items: stretch;
        }
        .home-section-card[data-section*="tarieven"] label.text-sm.text-muted-foreground.shrink-0.w-40,
        .home-section-card[data-section*="tarieven"] .flex.flex-col.text-sm.text-muted-foreground.shrink-0.w-40,
        .nexataxi-tarieven-item label.text-sm.text-muted-foreground.shrink-0.w-40,
        .nexataxi-tarieven-item .nexataxi-image-label.w-40 {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            white-space: normal !important;
        }
        .home-section-card[data-section*="tarieven"] .kt-input,
        .home-section-card[data-section*="tarieven"] select,
        .nexataxi-tarieven-item .kt-input,
        .nexataxi-tarieven-item select {
            flex: 0 0 auto !important;
            width: 100% !important;
            max-width: 100% !important;
        }
        .home-section-card[data-section="footer"] #footer-logo-upload-area {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            height: auto !important;
            min-height: 130px;
        }
        .home-section-card[data-section="footer"] .footer-link-row {
            flex-direction: column;
            align-items: stretch;
        }
        .home-section-card[data-section="footer"] .footer-link-row .kt-input {
            width: 100% !important;
            min-width: 0 !important;
            flex: none !important;
        }
        #footer-inherit-from-home-row {
            flex-direction: column;
            align-items: flex-start;
        }
        #footer-inherit-from-home-row label[for="footer-inherit-from-home"] {
            white-space: normal !important;
        }
    }
    /* TinyMCE: zichtbaar en klikbaar (geen overlay, geen visibility:hidden) */
    .home-section-card-body .tox,
    .home-section-card-body .tox-tinymce,
    .home-section-card-body .tox .tox-edit-area,
    .home-section-card-body .tox .tox-edit-area__iframe {
        visibility: visible !important;
        pointer-events: auto !important;
    }
    .tox-tinymce { border-radius: var(--radius, 0.375rem) !important; border-color: var(--color-input, #e5e7eb) !important; }
    .dark .tox-tinymce { border-color: var(--color-input) !important; background-color: #1f2937 !important; }
    .dark .tox .tox-edit-area__iframe { background: #1f2937 !important; }
    /* Home-sectie inklappen: body verbergen wanneer ingeklapt (tot de smooth-accordion-wrapper klaar is) */
    .home-section-card--collapsed > .home-section-card-body { display: none !important; }
    /* NEXA modules overzicht: heroicon picker (details/summary) */
    .nexa-module-icon-details > summary { list-style: none; }
    .nexa-module-icon-details > summary::-webkit-details-marker { display: none; }
    /* Home-sectie kopjes + card body: duidelijke kleur per component */
    .home-section-header { border-left-width: 4px; border-radius: var(--radius, 0.375rem) var(--radius, 0.375rem) 0 0; }
    .home-section-header--hero { background-color: rgb(239 246 255); border-left-color: rgb(59 130 246); }
    .dark .home-section-header--hero { background-color: rgb(30 58 138 / 0.35); border-left-color: rgb(96 165 250); }
    .home-section-header--hero .kt-card-title { color: rgb(30 64 175); }
    .dark .home-section-header--hero .kt-card-title { color: rgb(191 219 254); }
    .home-section-card:has(.home-section-header--hero) .home-section-card-body { background-color: rgb(239 246 255 / 0.25); }
    .dark .home-section-card:has(.home-section-header--hero) .home-section-card-body { background-color: rgb(30 58 138 / 0.12); }
    .home-section-header--stats { background-color: rgb(240 253 244); border-left-color: rgb(34 197 94); }
    .dark .home-section-header--stats { background-color: rgb(20 83 45 / 0.35); border-left-color: rgb(74 222 128); }
    .home-section-header--stats .kt-card-title { color: rgb(21 128 61); }
    .dark .home-section-header--stats .kt-card-title { color: rgb(134 239 172); }
    .home-section-card:has(.home-section-header--stats) .home-section-card-body { background-color: rgb(240 253 244 / 0.4); }
    .dark .home-section-card:has(.home-section-header--stats) .home-section-card-body { background-color: rgb(20 83 45 / 0.15); }
    .home-section-header--why { background-color: rgb(238 242 255); border-left-color: rgb(99 102 241); }
    .dark .home-section-header--why { background-color: rgb(49 46 129 / 0.35); border-left-color: rgb(129 140 248); }
    .home-section-header--why .kt-card-title { color: rgb(67 56 202); }
    .dark .home-section-header--why .kt-card-title { color: rgb(165 180 252); }
    .home-section-card:has(.home-section-header--why) .home-section-card-body { background-color: rgb(238 242 255 / 0.3); }
    .dark .home-section-card:has(.home-section-header--why) .home-section-card-body { background-color: rgb(49 46 129 / 0.12); }
    .home-section-header--features { background-color: rgb(255 251 235); border-left-color: rgb(245 158 11); }
    .dark .home-section-header--features { background-color: rgb(120 53 15 / 0.35); border-left-color: rgb(251 191 36); }
    .home-section-header--features .kt-card-title { color: rgb(161 98 7); }
    .dark .home-section-header--features .kt-card-title { color: rgb(253 224 71); }
    .home-section-card:has(.home-section-header--features) .home-section-card-body { background-color: rgb(255 251 235 / 0.4); }
    .dark .home-section-card:has(.home-section-header--features) .home-section-card-body { background-color: rgb(120 53 15 / 0.15); }
    .home-section-header--cta { background-color: rgb(254 226 226); border-left-color: rgb(239 68 68); }
    .dark .home-section-header--cta { background-color: rgb(127 29 29 / 0.35); border-left-color: rgb(248 113 113); }
    .home-section-header--cta .kt-card-title { color: rgb(185 28 28); }
    .dark .home-section-header--cta .kt-card-title { color: rgb(252 165 165); }
    .home-section-card:has(.home-section-header--cta) .home-section-card-body { background-color: rgb(254 226 226 / 0.25); }
    .dark .home-section-card:has(.home-section-header--cta) .home-section-card-body { background-color: rgb(127 29 29 / 0.12); }
    .home-section-header--carousel { background-color: rgb(204 251 241); border-left-color: rgb(20 184 166); }
    .dark .home-section-header--carousel { background-color: rgb(19 78 74 / 0.4); border-left-color: rgb(45 212 191); }
    .home-section-header--carousel .kt-card-title { color: rgb(15 118 110); }
    .dark .home-section-header--carousel .kt-card-title { color: rgb(94 234 212); }
    .home-section-card:has(.home-section-header--carousel) .home-section-card-body { background-color: rgb(204 251 241 / 0.3); }
    .dark .home-section-card:has(.home-section-header--carousel) .home-section-card-body { background-color: rgb(19 78 74 / 0.15); }
    .home-section-header--cards { background-color: rgb(245 243 255); border-left-color: rgb(139 92 246); }
    .dark .home-section-header--cards { background-color: rgb(76 29 149 / 0.4); border-left-color: rgb(167 139 250); }
    .home-section-header--cards .kt-card-title { color: rgb(91 33 182); }
    .dark .home-section-header--cards .kt-card-title { color: rgb(216 180 254); }
    .home-section-card:has(.home-section-header--cards) .home-section-card-body { background-color: rgb(245 243 255 / 0.35); }
    .dark .home-section-card:has(.home-section-header--cards) .home-section-card-body { background-color: rgb(76 29 149 / 0.12); }
    .home-section-header--email-template { background-color: rgb(224 242 254); border-left-color: rgb(14 165 233); }
    .dark .home-section-header--email-template { background-color: rgb(12 74 110 / 0.4); border-left-color: rgb(56 189 248); }
    .home-section-header--email-template .kt-card-title { color: rgb(7 89 133); }
    .dark .home-section-header--email-template .kt-card-title { color: rgb(186 230 253); }
    .home-section-card:has(.home-section-header--email-template) .home-section-card-body { background-color: rgb(224 242 254 / 0.35); }
    .dark .home-section-card:has(.home-section-header--email-template) .home-section-card-body { background-color: rgb(12 74 110 / 0.12); }
    .home-section-header--text-block { background-color: rgb(252 231 243); border-left-color: rgb(219 39 119); }
    .dark .home-section-header--text-block { background-color: rgb(131 24 67 / 0.4); border-left-color: rgb(236 72 153); }
    .home-section-header--text-block .kt-card-title { color: rgb(157 23 77); }
    .dark .home-section-header--text-block .kt-card-title { color: rgb(251 207 232); }
    .home-section-card:has(.home-section-header--text-block) .home-section-card-body { background-color: rgb(252 231 243 / 0.3); }
    .dark .home-section-card:has(.home-section-header--text-block) .home-section-card-body { background-color: rgb(131 24 67 / 0.12); }
    .home-section-header--component { background-color: rgb(255 228 230); border-left-color: rgb(244 63 94); }
    .dark .home-section-header--component { background-color: rgb(127 29 63 / 0.4); border-left-color: rgb(251 113 133); }
    .home-section-header--component .kt-card-title { color: rgb(159 18 57); }
    .dark .home-section-header--component .kt-card-title { color: rgb(253 164 175); }
    .home-section-card--component.home-section-card--module .home-section-card-body:not(.home-section-component-hint) { padding-bottom: 1rem; }
    .home-section-card:has(.home-section-header--component) .home-section-card-body.home-section-component-hint {
        background-color: rgb(255 228 230 / 0.25);
        border-top: 1px solid rgb(254 205 211 / 0.6);
        padding: 0.875rem 1rem;
    }
    .dark .home-section-card:has(.home-section-header--component) .home-section-card-body.home-section-component-hint {
        background-color: rgb(127 29 63 / 0.12);
        border-top-color: rgb(190 18 60 / 0.35);
    }
    .home-section-component-hint p { margin: 0; }
    .home-section-header--footer { background-color: rgb(241 245 249); border-left-color: rgb(100 116 139); }
    .dark .home-section-header--footer { background-color: rgb(30 41 59 / 0.5); border-left-color: rgb(148 163 184); }
    .home-section-header--footer .kt-card-title { color: rgb(51 65 85); }
    .dark .home-section-header--footer .kt-card-title { color: rgb(203 213 225); }
    .home-section-card:has(.home-section-header--footer) .home-section-card-body { background-color: rgb(241 245 249 / 0.5); }
    .dark .home-section-card:has(.home-section-header--footer) .home-section-card-body { background-color: rgb(30 41 59 / 0.2); }
    .home-section-header--boekingsmodule { background-color: rgb(254 243 199); border-left-color: rgb(217 119 6); }
    .dark .home-section-header--boekingsmodule { background-color: rgb(124 45 18 / 0.4); border-left-color: rgb(251 146 60); }
    .home-section-header--boekingsmodule .kt-card-title { color: rgb(124 45 18); }
    .dark .home-section-header--boekingsmodule .kt-card-title { color: rgb(254 215 170); }
    .home-section-header--copyright { background-color: rgb(248 250 252); border-left-color: rgb(71 85 105); }
    .dark .home-section-header--copyright { background-color: rgb(30 41 59 / 0.4); border-left-color: rgb(100 116 139); }
    .home-section-header--copyright .kt-card-title { color: rgb(71 85 105); }
    .dark .home-section-header--copyright .kt-card-title { color: rgb(148 163 184); }
    .home-section-card:has(.home-section-header--copyright) .home-section-card-body { background-color: rgb(248 250 252 / 0.6); }
    .dark .home-section-card:has(.home-section-header--copyright) .home-section-card-body { background-color: rgb(30 41 59 / 0.18); }
    .home-section-header--featured-services { background-color: rgb(220 252 231); border-left-color: rgb(22 163 74); }
    .home-section-header--featured-services .kt-card-title { color: rgb(21 128 61); }
    .dark .home-section-header--featured-services { background-color: rgb(20 83 45 / 0.5); border-left-color: rgb(74 222 128); }
    .dark .home-section-header--featured-services .kt-card-title { color: rgb(187 247 208); }
    .dark .home-section-header--featured-services .text-muted-foreground { color: rgb(134 239 172); }
    .home-section-card:has(.home-section-header--featured-services) .home-section-card-body { background-color: rgb(220 252 231 / 0.3); }
    .dark .home-section-card:has(.home-section-header--featured-services) .home-section-card-body { background-color: rgb(20 83 45 / 0.15); }
    /* Hero overloop: duidelijke schuiflijn + bolletje (light + dark) */
    .hero-overlay-opacity-slider {
        display: flex;
        align-items: center;
        min-height: 1.75rem;
        padding: 0.25rem 0;
    }
    .hero-overlay-opacity-range {
        width: 100%;
        height: 1.25rem;
        margin: 0;
        padding: 0;
        cursor: pointer;
        background: transparent;
        -webkit-appearance: none;
        appearance: none;
    }
    .hero-overlay-opacity-range:focus {
        outline: none;
    }
    .hero-overlay-opacity-range:focus-visible::-webkit-slider-thumb {
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.35);
    }
    .hero-overlay-opacity-range:focus-visible::-moz-range-thumb {
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.35);
    }
    .hero-overlay-opacity-range::-webkit-slider-runnable-track {
        height: 6px;
        border-radius: 9999px;
        background: #64748b;
        border: 1px solid #475569;
    }
    html.dark .hero-overlay-opacity-range::-webkit-slider-runnable-track,
    .dark .hero-overlay-opacity-range::-webkit-slider-runnable-track {
        background: #9ca3af;
        border-color: #e5e7eb;
    }
    .hero-overlay-opacity-range::-webkit-slider-thumb {
        -webkit-appearance: none;
        appearance: none;
        width: 20px;
        height: 20px;
        margin-top: -8px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #2563eb;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.28);
    }
    html.dark .hero-overlay-opacity-range::-webkit-slider-thumb,
    .dark .hero-overlay-opacity-range::-webkit-slider-thumb {
        background: #f8fafc;
        border-color: #60a5fa;
        box-shadow: 0 1px 5px rgba(0, 0, 0, 0.45);
    }
    .hero-overlay-opacity-range::-moz-range-track {
        height: 6px;
        border-radius: 9999px;
        background: #64748b;
        border: 1px solid #475569;
    }
    html.dark .carousel-slide-text-bg-opacity-preview,
    .dark .carousel-slide-text-bg-opacity-preview {
        filter: brightness(0.92);
    }
    html.dark .hero-overlay-opacity-range::-moz-range-track,
    .dark .hero-overlay-opacity-range::-moz-range-track {
        background: #9ca3af;
        border-color: #e5e7eb;
    }
    .hero-overlay-opacity-range::-moz-range-thumb {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #ffffff;
        border: 2px solid #2563eb;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.28);
        box-sizing: border-box;
    }
    html.dark .hero-overlay-opacity-range::-moz-range-thumb,
    .dark .hero-overlay-opacity-range::-moz-range-thumb {
        background: #f8fafc;
        border-color: #60a5fa;
        box-shadow: 0 1px 5px rgba(0, 0, 0, 0.45);
    }
</style>
@endpush

@push('scripts')
@php
$flowbiteWysiwygTemplate = view('admin.website-pages.partials.flowbite-wysiwyg', [
    'editorId' => '__FLOWBITE_EDITOR_ID__',
    'name' => '__FLOWBITE_NAME__',
    'value' => '',
    'textareaId' => '__FLOWBITE_TEXTAREA_ID__',
    'placeholder' => '__FLOWBITE_PLACEHOLDER__',
    'contentMinHeightPx' => '__FLOWBITE_MIN_H__',
    'contentMaxHeightPx' => '__FLOWBITE_MAX_H__',
])->render();
@endphp
<script type="text/template" id="flowbite-wysiwyg-tpl">{!! $flowbiteWysiwygTemplate !!}</script>
<script>
(function() {
    function getFlowbiteWysiwygHtml(editorId, name, textareaId, placeholder, heightOpts) {
        heightOpts = heightOpts || {};
        var minH = heightOpts.minH != null ? String(heightOpts.minH) : '300';
        var maxH = heightOpts.maxH != null ? String(heightOpts.maxH) : minH;
        var tpl = document.getElementById('flowbite-wysiwyg-tpl');
        if (!tpl || !tpl.textContent) return '';
        return tpl.textContent
            .replace(/__FLOWBITE_EDITOR_ID__/g, editorId)
            .replace(/__FLOWBITE_NAME__/g, name)
            .replace(/__FLOWBITE_TEXTAREA_ID__/g, textareaId)
            .replace(/__FLOWBITE_PLACEHOLDER__/g, placeholder || '')
            .replace(/__FLOWBITE_MIN_H__/g, minH)
            .replace(/__FLOWBITE_MAX_H__/g, maxH);
    }
    window.getFlowbiteWysiwygHtml = getFlowbiteWysiwygHtml;
})();
</script>
<script type="importmap">
{"imports":{"https://esm.sh/v135/prosemirror-model@1.22.3/es2022/prosemirror-model.mjs":"https://esm.sh/v135/prosemirror-model@1.19.3/es2022/prosemirror-model.mjs","https://esm.sh/v135/prosemirror-model@1.22.1/es2022/prosemirror-model.mjs":"https://esm.sh/v135/prosemirror-model@1.19.3/es2022/prosemirror-model.mjs"}}
</script>
<script src="{{ asset('js/flowbite-wysiwyg-init.js') }}?v=20261007d"></script>
<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.2/tinymce.min.js" referrerpolicy="origin"></script>
<script>
(function() {
    function getHomeSectionTinymceConfig(height) {
        var isDark = document.documentElement.classList.contains('dark');
        var contentStyle = 'body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-size: 15px; line-height: 1.6; padding: 12px; } p { margin: 0 0 0.5em 0; } ul, ol { margin: 0 0 0.5em 0; padding-left: 1.5em; } a { color: #2563eb; }';
        if (isDark) {
            contentStyle = 'body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-size: 15px; line-height: 1.6; padding: 12px; background: #1f2937; color: #f3f4f6; } p { margin: 0 0 0.5em 0; } ul, ol { margin: 0 0 0.5em 0; padding-left: 1.5em; } a { color: #93c5fd; } img { max-width: 100%; height: auto; }';
        }
        return {
            base_url: 'https://cdn.jsdelivr.net/npm/tinymce@6.8.2',
            suffix: '.min',
            height: height || 260,
            menubar: false,
            plugins: 'lists link image',
            toolbar: 'undo redo | bold italic underline strikethrough | bullist numlist | link image | removeformat',
            skin: isDark ? 'oxide-dark' : 'oxide',
            content_css: isDark ? 'dark' : 'default',
            content_style: contentStyle,
            branding: false,
            promotion: false,
            resize: true,
            image_title: true,
            automatic_uploads: false,
            images_upload_url: '',
            file_picker_types: 'image',
            setup: function(editor) {
                editor.on('change keyup', function() { editor.save(); });
                editor.on('keydown', function(ev) {
                    // TinyMCE 6: modifiers/key staan vaak op originalEvent, niet op het wrapper-object
                    var e = (ev && ev.originalEvent) ? ev.originalEvent : ev;
                    var isS = (e.key === 's' || e.key === 'S' || e.keyCode === 83 || e.which === 83);
                    if (!(e.ctrlKey || e.metaKey) || !isS) return;
                    if (e.preventDefault) e.preventDefault();
                    if (e.stopPropagation) e.stopPropagation();
                    try { editor.save(); } catch (err) {}
                    if (typeof window.__submitWebsitePageFormFromShortcut === 'function') {
                        window.__submitWebsitePageFormFromShortcut();
                    }
                    return false;
                });
            },
            init_instance_callback: function(editor) {
                var container = editor.getContainer();
                if (container) {
                    if (container.style) {
                        container.style.visibility = 'visible';
                        container.style.removeProperty('visibility');
                        container.style.setProperty('pointer-events', 'auto', 'important');
                    }
                    var editArea = container.querySelector('.tox-edit-area');
                    if (editArea) {
                        editArea.style.setProperty('pointer-events', 'auto', 'important');
                        var iframe = editArea.querySelector('iframe');
                        if (iframe) {
                            iframe.style.setProperty('pointer-events', 'auto', 'important');
                            iframe.setAttribute('tabindex', '0');
                        }
                    }
                    container.addEventListener('mousedown', function(e) {
                        if (container.contains(e.target)) {
                            var ed = editor;
                            setTimeout(function() { try { ed.focus(); var b = ed.getBody(); if (b && b.focus) b.focus(); } catch (err) {} }, 0);
                        }
                    });
                }
            }
        };
    }
    window.getHomeSectionTinymceConfig = getHomeSectionTinymceConfig;
    window.initHomeSectionTinymce = function(idOrSelector, height) {
        if (typeof tinymce === 'undefined') return;
        var sel = (typeof idOrSelector === 'string' && idOrSelector.indexOf('#') !== 0) ? '#' + idOrSelector : idOrSelector;
        var config = getHomeSectionTinymceConfig(height || 260);
        config.selector = sel;
        tinymce.init(config);
    };
    window.initGrwAdminStarPickers = function(root) {
        var scope = root || document;
        scope.querySelectorAll('[data-grw-star-picker]:not([data-grw-star-picker-init])').forEach(function(picker) {
            picker.setAttribute('data-grw-star-picker-init', '1');
            var hiddenId = picker.getAttribute('data-grw-star-hidden');
            var hidden = hiddenId ? document.getElementById(hiddenId) : null;
            if (!hidden) return;
            var buttons = picker.querySelectorAll('.grw-admin-star');
            function updateStars(value) {
                var v = parseInt(value, 10) || 1;
                v = Math.max(1, Math.min(5, v));
                hidden.value = String(v);
                buttons.forEach(function(btn) {
                    var starVal = parseInt(btn.getAttribute('data-value'), 10);
                    if (starVal <= v) {
                        btn.classList.add('text-yellow-500', 'dark:text-yellow-400');
                        btn.classList.remove('text-muted-foreground');
                    } else {
                        btn.classList.remove('text-yellow-500', 'dark:text-yellow-400');
                        btn.classList.add('text-muted-foreground');
                    }
                });
            }
            buttons.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    updateStars(btn.getAttribute('data-value'));
                });
            });
            updateStars(hidden.value);
        });
    };
    function initAllHomeSectionTinymce() {
        var selector = '.home-section-tinymce';
        if (typeof tinymce === 'undefined' || !document.querySelector(selector)) return;
        var config = getHomeSectionTinymceConfig(260);
        config.selector = selector;
        tinymce.init(config);
    }
    function syncTextBlockSideTemplateRow(selectEl) {
        if (!selectEl || !selectEl.id) return;
        var match = selectEl.id.match(/^text-block-(.+)-side-component$/);
        if (!match) return;
        var row = document.getElementById('text-block-' + match[1] + '-side-template-row');
        if (row) row.classList.toggle('hidden', !selectEl.value);
    }
    function initTextBlockSideTemplateRows(root) {
        var scope = root || document;
        scope.querySelectorAll('[id^="text-block-"][id$="-side-component"]').forEach(syncTextBlockSideTemplateRow);
    }
    document.addEventListener('change', function(e) {
        if (e.target && e.target.matches && e.target.matches('[id^="text-block-"][id$="-side-component"]')) {
            syncTextBlockSideTemplateRow(e.target);
        }
    });
    function initHomeSectionAdminWidgets() {
        initAllHomeSectionTinymce();
        if (typeof window.initGrwAdminStarPickers === 'function') window.initGrwAdminStarPickers(document);
        initTextBlockSideTemplateRows(document);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initHomeSectionAdminWidgets);
    } else {
        initHomeSectionAdminWidgets();
    }
    // Sync editors naar textareas vóór form submit
    var form = document.getElementById('website-page-form');
    if (form) {
        form.addEventListener('submit', function() {
            if (typeof tinymce !== 'undefined' && tinymce.editors) tinymce.triggerSave();
            if (typeof window.syncAllFlowbiteWysiwygEditors === 'function') window.syncAllFlowbiteWysiwygEditors();
        }, true);
    }
})();
</script>
@endpush
