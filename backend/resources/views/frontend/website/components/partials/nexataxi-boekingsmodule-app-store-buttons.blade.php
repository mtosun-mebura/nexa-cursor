@php
    $appLinks = is_array($bookingConfig['app_links'] ?? null) ? $bookingConfig['app_links'] : [];
    $appLinksEnabled = ! empty($appLinks['enabled']);
    $appStoreUrl = trim((string) ($appLinks['app_store_url'] ?? ''));
    $playStoreUrl = trim((string) ($appLinks['play_store_url'] ?? ''));
    $appLinksHeading = trim((string) ($appLinks['heading'] ?? 'Download de Nexa Taxi-app'));
    $hasAppStore = $appStoreUrl !== '' && preg_match('#^https?://#i', $appStoreUrl);
    $hasPlayStore = $playStoreUrl !== '' && preg_match('#^https?://#i', $playStoreUrl);
@endphp
@if($appLinksEnabled && ($hasAppStore || $hasPlayStore) && empty($bookingPortalMode))
    {{-- Alleen mobiel/tablet; desktop-website verbergt de store-knoppen --}}
    <div class="booking-app-store-bar mb-4 md:mb-5 lg:hidden" data-booking-app-store-bar>
        @if($appLinksHeading !== '')
            <p class="text-sm md:text-base font-semibold text-heading mb-2.5 text-center md:text-left">{{ e($appLinksHeading) }}</p>
        @endif
        <div class="flex flex-wrap items-center justify-center md:justify-start gap-3">
            @if($hasAppStore)
                <a href="{{ e($appStoreUrl) }}"
                   class="booking-app-store-btn inline-flex items-center gap-2.5 rounded-xl px-4 py-2.5 text-white no-underline shadow-sm transition hover:opacity-95 hover:-translate-y-0.5"
                   style="background:#000;"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="{{ __('Download in de App Store') }}">
                    <svg class="w-7 h-7 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 15.3 2.94 10.7 4.7 7.65c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M13 3.5c.73-.83 1.22-2 1.09-3.15-1.06.05-2.33.71-3.09 1.6-.67.77-1.25 2.02-1.09 3.21 1.16.09 2.35-.59 3.09-1.66"/>
                    </svg>
                    <span class="text-left leading-tight">
                        <span class="block text-[10px] uppercase tracking-wide opacity-90">{{ __('Download in de') }}</span>
                        <span class="block text-sm font-semibold">App Store</span>
                    </span>
                </a>
            @endif
            @if($hasPlayStore)
                <a href="{{ e($playStoreUrl) }}"
                   class="booking-app-store-btn inline-flex items-center gap-2.5 rounded-xl px-4 py-2.5 text-white no-underline shadow-sm transition hover:opacity-95 hover:-translate-y-0.5"
                   style="background:#000;"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="{{ __('Ontdek het op Google Play') }}">
                    <svg class="w-7 h-7 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#EA4335" d="M3.6 2.2c-.3.2-.5.5-.5.9v17.8c0 .4.2.7.5.9l.1.1 9.9-9.9v-.1L3.7 2.1l-.1.1z"/>
                        <path fill="#FBBC04" d="M16.5 15.1 13.1 11.7v-.1l3.4-3.4  .1.1 3.9 2.2c.9.5.9 1.3 0 1.8l-3.9 2.2-.1.1z"/>
                        <path fill="#4285F4" d="m3.7 21.8 9.4-9.4 3.4 3.4-11.2 6.4c-.7.4-1.4.1-1.6-.4z"/>
                        <path fill="#34A853" d="M3.7 2.2c.2-.5.9-.8 1.6-.4l11.2 6.4-3.4 3.4L3.7 2.2z"/>
                    </svg>
                    <span class="text-left leading-tight">
                        <span class="block text-[10px] uppercase tracking-wide opacity-90">{{ __('Ontdek het op') }}</span>
                        <span class="block text-sm font-semibold">Google Play</span>
                    </span>
                </a>
            @endif
        </div>
    </div>
@endif
