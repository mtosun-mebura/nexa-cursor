@php
    $sectionData = is_array($homeSections[$sectionKey] ?? null) ? $homeSections[$sectionKey] : [];
    $title = trim((string) ($sectionData['title'] ?? 'Live status in de app'));
    $body = trim((string) ($sectionData['body'] ?? ''));
    if ($body === '') {
        $body = "Wil je live zien of er een taxi is gekoppeld, wie je chauffeur is en de status van je rit? Download de Nexa Taxi-app op je mobiel via de App Store of Google Play Store en boek daar, dan volg je alles real-time.\nBoek je liever hier op de website, dan sturen we updates per WhatsApp en e-mail.";
    }
    $appStoreUrl = trim((string) ($sectionData['app_store_url'] ?? config('nexa.app_store_url', '')));
    $playStoreUrl = trim((string) ($sectionData['play_store_url'] ?? config('nexa.play_store_url', '')));
    $hasAppStore = $appStoreUrl !== '' && preg_match('#^https?://#i', $appStoreUrl);
    $hasPlayStore = $playStoreUrl !== '' && preg_match('#^https?://#i', $playStoreUrl);
@endphp
<style>
    /* Ruimte onder tip ≈ ruimte boven tip (boekingsmodule heeft anders te veel pt) */
    [data-nexataxi-app-booking-tip] + [data-nexataxi-booking-module] {
        padding-top: 1.25rem !important;
    }
    @media (min-width: 768px) {
        [data-nexataxi-app-booking-tip] + [data-nexataxi-booking-module] {
            padding-top: 1.5rem !important;
        }
    }
    /* Light: zelfde lijnkleur als boekingsmodule; dark: leesbare tint + tekst */
    [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__card {
        background: #f0f9ff;
        border: 1px solid var(--booking-skin-line, rgba(148, 163, 184, 0.28));
        color: #0f172a;
    }
    [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__title {
        color: #0f172a;
    }
    [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__body {
        color: #475569;
    }
    html.dark [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__card {
        background: #0f172a;
        border-color: var(--booking-skin-line, rgba(148, 163, 184, 0.28));
        color: #e2e8f0;
    }
    html.dark [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__title {
        color: #f8fafc;
    }
    html.dark [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__body {
        color: #cbd5e1;
    }
    html.dark [data-nexataxi-app-booking-tip] .nexataxi-app-booking-tip__icon {
        background: color-mix(in srgb, var(--theme-primary, #2563eb) 22%, #0f172a);
        color: #93c5fd;
    }
</style>
<section class="nexataxi-app-booking-tip scroll-reveal-section pt-5 pb-0 md:pt-6 md:pb-0" data-nexataxi-app-booking-tip data-scroll-reveal aria-label="{{ e($title) }}">
    <div class="website-section-inner w-full" style="max-width: 90%; margin-inline: auto;">
        <div class="nexataxi-app-booking-tip__card relative overflow-hidden rounded-2xl shadow-sm">
            <div class="absolute inset-y-0 left-0 w-1.5 bg-[var(--theme-primary,#2563eb)]" aria-hidden="true"></div>
            <div class="flex flex-col gap-3.5 sm:flex-row sm:items-center sm:gap-4 px-5 py-4 sm:px-6 sm:py-4 md:px-7 md:py-4">
                <div class="nexataxi-app-booking-tip__icon shrink-0 inline-flex h-11 w-11 items-center justify-center rounded-xl bg-[color-mix(in_srgb,var(--theme-primary,#2563eb)_16%,transparent)] text-[var(--theme-primary,#2563eb)]" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="7" y="2.5" width="10" height="19" rx="2.2"/>
                        <path stroke-linecap="round" d="M11 18.5h2"/>
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    @if($title !== '')
                        <h2 class="nexataxi-app-booking-tip__title text-base sm:text-lg font-semibold tracking-tight mt-0 mb-1.5">{{ e($title) }}</h2>
                    @endif
                    <p class="nexataxi-app-booking-tip__body text-sm sm:text-[0.95rem] leading-relaxed mt-0 mb-0 whitespace-pre-line">{{ e($body) }}</p>
                    @if($hasAppStore || $hasPlayStore)
                        <div class="mt-3 flex flex-wrap items-center gap-2.5">
                            @if($hasAppStore)
                                <a href="{{ e($appStoreUrl) }}"
                                   class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-white no-underline shadow-sm transition hover:opacity-95 hover:-translate-y-0.5"
                                   style="background:#111;"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   aria-label="{{ __('Download in de App Store') }}">
                                    <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 15.3 2.94 10.7 4.7 7.65c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M13 3.5c.73-.83 1.22-2 1.09-3.15-1.06.05-2.33.71-3.09 1.6-.67.77-1.25 2.02-1.09 3.21 1.16.09 2.35-.59 3.09-1.66"/>
                                    </svg>
                                    <span class="text-left leading-tight">
                                        <span class="block text-[9px] uppercase tracking-wide opacity-90">{{ __('Download in de') }}</span>
                                        <span class="block text-xs font-semibold">App Store</span>
                                    </span>
                                </a>
                            @endif
                            @if($hasPlayStore)
                                <a href="{{ e($playStoreUrl) }}"
                                   class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-white no-underline shadow-sm transition hover:opacity-95 hover:-translate-y-0.5"
                                   style="background:#111;"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   aria-label="{{ __('Ontdek het op Google Play') }}">
                                    <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                        <path fill="#EA4335" d="M3.6 2.2c-.3.2-.5.5-.5.9v17.8c0 .4.2.7.5.9l.1.1 9.9-9.9v-.1L3.7 2.1l-.1.1z"/>
                                        <path fill="#FBBC04" d="M16.5 15.1 13.1 11.7v-.1l3.4-3.4  .1.1 3.9 2.2c.9.5.9 1.3 0 1.8l-3.9 2.2-.1.1z"/>
                                        <path fill="#4285F4" d="m3.7 21.8 9.4-9.4 3.4 3.4-11.2 6.4c-.7.4-1.4.1-1.6-.4z"/>
                                        <path fill="#34A853" d="M3.7 2.2c.2-.5.9-.8 1.6-.4l11.2 6.4-3.4 3.4L3.7 2.2z"/>
                                    </svg>
                                    <span class="text-left leading-tight">
                                        <span class="block text-[9px] uppercase tracking-wide opacity-90">{{ __('Ontdek het op') }}</span>
                                        <span class="block text-xs font-semibold">Google Play</span>
                                    </span>
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
