<?php

use App\Http\Controllers\Admin\AdminAiChatController;
use App\Http\Controllers\Admin\AdminAiImageGeneratorController;
use App\Http\Controllers\Admin\AdminPromoVideoController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminCandidateController;
use App\Http\Controllers\Admin\AdminCompanyBillingProfileController;
use App\Http\Controllers\Admin\AdminCompanyConfigAccessController;
use App\Http\Controllers\Admin\AdminCompanyController;
use App\Http\Controllers\Admin\AdminCompanyDomainController;
use App\Http\Controllers\Admin\AdminCompanyLocationController;
use App\Http\Controllers\Admin\AdminCompanySubscriptionController;
use App\Http\Controllers\Admin\AdminCompanyWizardController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminEmailTemplateController;
use App\Http\Controllers\Admin\AdminExplanationOverviewController;
use App\Http\Controllers\Admin\AdminTenantSetupChecklistController;
use App\Http\Controllers\Admin\AdminNexaNetworkGuideController;
use App\Http\Controllers\Admin\AdminPaymentFlowsGuideController;
use App\Http\Controllers\Admin\AdminFinancialOverviewController;
use App\Http\Controllers\Admin\AdminForcePasswordController;
use App\Http\Controllers\Admin\AdminFormFieldController;
use App\Http\Controllers\Admin\AdminFrontendComponentController;
use App\Http\Controllers\Admin\AdminFrontendThemeController;
use App\Http\Controllers\Admin\AdminHandleidingController;
use App\Http\Controllers\Admin\AdminIncidentController;
use App\Http\Controllers\Admin\AdminIncidentSettingsController;
use App\Http\Controllers\Admin\AdminInvoiceController;
use App\Http\Controllers\Admin\AdminJobConfigurationController;
use App\Http\Controllers\Admin\AdminLegacyVacancyRedirectController;
// AdminVacancyController moved to Skillmatching module
// AdminMatchController and AdminInterviewController moved to Skillmatching module
use App\Http\Controllers\Admin\AdminJobConfigurationTypeController;
use App\Http\Controllers\Admin\AdminModuleController;
use App\Http\Controllers\Admin\AdminMonitoringController;
use App\Http\Controllers\Admin\AdminNewsletterController;
use App\Http\Controllers\Admin\AdminTaxiPartnerFinderController;
use App\Http\Controllers\Admin\AdminNexaPricingController;
use App\Http\Controllers\Admin\AdminNexaSuiteMarketplaceController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminPaymentController;
use App\Http\Controllers\Admin\AdminPaymentProviderController;
use App\Http\Controllers\Admin\AdminPayoutIdentityController;
use App\Http\Controllers\Admin\AdminPermissionController;
use App\Http\Controllers\Admin\AdminPlatformBillingLineItemController;
use App\Http\Controllers\Admin\AdminPlatformBillingPackageController;
use App\Http\Controllers\Admin\AdminPlatformBillingSettingsController;
use App\Http\Controllers\Admin\AdminPlatformInvoiceController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminSettingsBankAccountController;
use App\Http\Controllers\Admin\AdminSystemUpgradeController;
use App\Http\Controllers\Admin\AdminTenantCustomerEmailController;
use App\Http\Controllers\Admin\AdminTenantCustomerInvoiceController;
use App\Http\Controllers\Admin\AdminTenantWebsiteBundleController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminWebManifestController;
use App\Http\Controllers\Admin\AdminWebsiteAiGeneratorController;
use App\Http\Controllers\Admin\AdminWebsiteMediaController;
use App\Http\Controllers\Admin\AdminWebsitePageController;
use App\Http\Controllers\Admin\AdminWelcomePageController;
use App\Http\Controllers\Admin\AdminWhatsAppPickupProposalMockController;
use App\Http\Controllers\Admin\AgendaController;
use App\Http\Controllers\Admin\ChatController;
use App\Http\Controllers\Admin\PipelineTemplateController;
use App\Http\Controllers\Admin\StageInstanceController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\EmailCompanyLogoController;
use App\Http\Controllers\Frontend\AiChatController;
use App\Http\Controllers\Frontend\ApplicationController;
use App\Http\Controllers\Frontend\ComingSoonController;
use App\Http\Controllers\Frontend\CompanyBrandLogoController;
use App\Http\Controllers\Frontend\DashboardController;
use App\Http\Controllers\Frontend\FavoriteController;
use App\Http\Controllers\Frontend\FrontendAuthController;
use App\Http\Controllers\Frontend\InfoRequestController;
use App\Http\Controllers\Frontend\MarketingPreviewController;
use App\Http\Controllers\Frontend\MatchController;
use App\Http\Controllers\Frontend\NexaTaxiBookingController;
use App\Http\Controllers\Frontend\ProfileController;
use App\Http\Controllers\Frontend\SettingsController;
use App\Http\Controllers\Frontend\WebsitePageController;
use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\PostcodeController;
use App\Http\Controllers\PublicVacancyController;
use App\Http\Controllers\SaasTrialStopController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\WebsiteMediaController;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vacancy;
use App\Modules\NexaTaxi\Controllers\TaxiBookingCancelController;
use App\Modules\NexaTaxi\Controllers\TaxiBookingPaymentController;
use App\Modules\NexaTaxi\Controllers\TaxiPortalAiChatController;
use App\Modules\NexaTaxi\Controllers\TaxiPortalApiController;
use App\Modules\NexaTaxi\Controllers\TaxiPortalController;
use App\Services\WebsiteBuilderService;
use App\Support\AdminLogo;
use App\Support\AdminReturnUrl;
use App\Support\ModuleSchemaAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::bind('job', function (string $value) {
    if (! ModuleSchemaAvailability::vacanciesTableExists()) {
        abort(404);
    }

    return Vacancy::whereKey($value)->firstOrFail();
});

Route::get('/proefperiode/beeindigd', [SaasTrialStopController::class, 'stopped'])->name('saas.trial.stopped');
Route::get('/proefperiode/{company}/stoppen', [SaasTrialStopController::class, 'show'])
    ->middleware('signed')
    ->name('saas.trial.stop.show');
Route::post('/proefperiode/stoppen', [SaasTrialStopController::class, 'store'])->name('saas.trial.stop');

// Debug route for upload limits (publiek)
Route::get('/debug-upload-limits', function () {
    return response()->json([
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'post_max_size' => ini_get('post_max_size'),
        'max_execution_time' => ini_get('max_execution_time'),
        'max_input_time' => ini_get('max_input_time'),
        'memory_limit' => ini_get('memory_limit'),
        'max_file_uploads' => ini_get('max_file_uploads'),
    ]);
});

// Direct file serving route (before any middleware)
Route::get('/file/{path}', function ($path) {
    $filePath = str_replace('--', '/', $path);
    $file = storage_path('app/public/'.$filePath);

    if (! file_exists($file) || ! is_file($file)) {
        abort(404);
    }

    $mimeType = mime_content_type($file);
    $content = file_get_contents($file);

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('path', '.*');

Route::get('/email-logo/{company}', EmailCompanyLogoController::class)
    ->name('email.company-logo');

// Browsers vragen vaak /favicon.ico aan (vóór <link rel="icon">). Geen leeg bestand in public/ gebruiken.
Route::get('/favicon.ico', function () {
    $meta = app(WebsiteBuilderService::class)->publicFaviconMeta();
    $url = (string) ($meta['url'] ?? '');
    $type = (string) ($meta['type'] ?? 'image/png');

    if (str_starts_with($url, 'data:')) {
        $parts = explode(',', $url, 2);
        if (count($parts) === 2) {
            $binary = base64_decode($parts[1], true);
            if ($binary !== false) {
                return response($binary, 200, [
                    'Content-Type' => $type,
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }
    }

    $path = parse_url($url, PHP_URL_PATH);
    if (is_string($path) && str_starts_with($path, '/file/')) {
        $storagePath = str_replace('--', '/', ltrim(substr($path, strlen('/file/')), '/'));
        $file = storage_path('app/public/'.$storagePath);
        if (is_file($file)) {
            return response(file_get_contents($file), 200, [
                'Content-Type' => $type,
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
    }

    if (is_string($path) && str_contains($path, '/brand/company/') && str_ends_with($path, '/favicon')) {
        if (preg_match('#/brand/company/(\d+)/favicon#', $path, $m)) {
            $company = Company::query()->find((int) $m[1]);
            if ($company && $company->favicon_blob) {
                $binary = base64_decode($company->favicon_blob, true);
                if ($binary !== false) {
                    return response($binary, 200, [
                        'Content-Type' => $company->favicon_mime_type ?: $type,
                        'Cache-Control' => 'public, max-age=86400',
                    ]);
                }
            }
        }
    }

    $fallback = public_path('images/nexa-x-logo.png');
    if (is_file($fallback)) {
        return response(file_get_contents($fallback), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    abort(404);
});

// BLOB photo serving route (authenticated users only)
Route::get('/user-photo/{id}', function ($id) {
    // Check if user is authenticated
    if (! Auth::check()) {
        abort(404);
    }

    $user = User::find($id);

    if (! $user || ! $user->photo_blob) {
        abort(404);
    }

    // Only allow users to view their own photo
    if (Auth::id() !== $user->id) {
        abort(404);
    }

    $content = base64_decode($user->photo_blob);
    $mimeType = $user->photo_mime_type ?: 'image/jpeg';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, max-age=3600', // Private cache, shorter duration
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('user.photo');

// Alternative secure photo route with token
Route::get('/secure-photo/{token}', function ($token) {
    // Decode and validate token
    $decoded = base64_decode($token);
    $parts = explode('|', $decoded);

    if (count($parts) !== 2) {
        abort(404);
    }

    $userId = $parts[0];
    $hash = $parts[1];

    // Verify token integrity
    $user = User::find($userId);
    if (! $user) {
        abort(404);
    }

    $expectedHash = hash('sha256', $userId.$user->updated_at.config('app.key'));
    if (! hash_equals($expectedHash, $hash)) {
        abort(404);
    }

    if (! $user->photo_blob) {
        abort(404);
    }

    $content = base64_decode($user->photo_blob);
    $mimeType = $user->photo_mime_type ?: 'image/jpeg';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, max-age=1800', // Even shorter cache for tokens
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('secure.photo');

// Company photo access route (for companies to view candidate photos)
Route::get('/candidate-photo/{token}', function ($token) {
    // Decode and validate company token
    $decoded = base64_decode($token);
    $parts = explode('|', $decoded);

    if (count($parts) !== 3) {
        abort(404);
    }

    $userId = $parts[0];
    $companyId = $parts[1];
    $hash = $parts[2];

    // Verify token integrity with company context
    $expectedHash = hash('sha256', $userId.$companyId.config('app.key'));
    if (! hash_equals($expectedHash, $hash)) {
        abort(404);
    }

    $user = User::find($userId);

    if (! $user || ! $user->photo_blob) {
        abort(404);
    }

    // Verify company exists and is active
    $company = Company::find($companyId);
    if (! $company || ! $company->is_active) {
        abort(404);
    }

    $content = base64_decode($user->photo_blob);
    $mimeType = $user->photo_mime_type ?: 'image/jpeg';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, max-age=3600', // 1 hour cache for companies
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('candidate.photo');

// Company logo serving route (authenticated admin users only)
Route::get('/company-logo/{company}', function ($companyId) {
    // Check if user is authenticated
    if (! Auth::check()) {
        abort(404);
    }

    $company = Company::find($companyId);

    if (! $company || ! $company->logo_blob) {
        abort(404);
    }

    if (! AdminLogo::userCanViewCompanyLogo(auth()->user(), $company)) {
        abort(403);
    }

    $content = base64_decode($company->logo_blob);
    $mimeType = $company->logo_mime_type ?: 'image/png';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('admin.companies.logo');

// Company logo donkere modus (optioneel; fallback in sidebar naar gewoon logo)
Route::get('/company-logo/{company}/dark', function ($companyId) {
    if (! Auth::check()) {
        abort(404);
    }

    $company = Company::find($companyId);

    if (! $company || ! $company->logo_dark_blob) {
        abort(404);
    }

    if (! AdminLogo::userCanViewCompanyLogo(auth()->user(), $company)) {
        abort(403);
    }

    $content = base64_decode($company->logo_dark_blob);
    $mimeType = $company->logo_dark_mime_type ?: 'image/png';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('admin.companies.logo.dark');

// Company favicon (admin preview)
Route::get('/company-favicon/{company}', function ($companyId) {
    if (! Auth::check()) {
        abort(404);
    }

    $company = Company::find($companyId);

    if (! $company || ! $company->favicon_blob) {
        abort(404);
    }

    if (! AdminLogo::userCanViewCompanyLogo(auth()->user(), $company)) {
        abort(403);
    }

    $content = base64_decode($company->favicon_blob);
    $mimeType = $company->favicon_mime_type ?: 'image/png';

    return response($content, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
    ]);
})->name('admin.companies.favicon');

// Bedrijfslogo voor frontend (tenant-domein of ingelogde gebruiker van hetzelfde bedrijf)
Route::get('/brand/company/{company}/logo', [CompanyBrandLogoController::class, 'show'])
    ->name('frontend.company-brand.logo');
Route::get('/brand/company/{company}/logo/dark', [CompanyBrandLogoController::class, 'showDark'])
    ->name('frontend.company-brand.logo.dark');
Route::get('/brand/company/{company}/favicon', [CompanyBrandLogoController::class, 'showFavicon'])
    ->name('frontend.company-brand.favicon');

// Publieke vacatures routes - redirect naar /jobs
Route::get('/vacatures', function () {
    return redirect()->route('jobs.index');
})->name('vacatures.index');
Route::get('/vacatures/{company:slug}/{vacancy}', [PublicVacancyController::class, 'show'])->name('vacatures.show');

// Frontend meld: sessie verlopen → direct naar login (geen tussenpagina)
Route::get('/meld/sessie-verlopen', function (Request $request) {
    $intended = $request->query('intended');
    if ($intended && is_string($intended)) {
        $path = parse_url($intended, PHP_URL_PATH) ?? '';
        if ($path !== '' && ! Str::startsWith($path, '/admin')) {
            session(['url.intended' => $intended]);
        }
    }

    $loginQuery = [];
    if ($intended && is_string($intended)) {
        $path = parse_url($intended, PHP_URL_PATH) ?? '';
        if ($path !== '' && ! Str::startsWith($path, '/admin')) {
            $loginQuery['intended'] = $intended;
        }
    }

    return redirect()->to('/login'.($loginQuery !== [] ? '?'.http_build_query($loginQuery) : ''));
})->name('meld.sessie-verlopen');

// Frontend vacancy details (company slug + vacancy id; no model binding to avoid type confusion)
Route::get('/vacature/{companySlug}/{vacancyId}', [PublicVacancyController::class, 'frontendShow'])->name('frontend.vacancy-details')->whereNumber('vacancyId');

// Legacy Skillmatching route(s) uitgefaseerd: centrale NEXA-welkomstpagina is leidend.
Route::get('/jobs', fn () => redirect()->route('home'))->name('jobs.index');
Route::get('/jobs/{job}', fn () => redirect()->route('home'))->name('jobs.show');

// Admin Authentication Routes (without admin middleware)
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('admin.login.post');
Route::post('/admin/login/first-code', [AdminAuthController::class, 'requestFirstLoginCode'])->middleware('throttle:admin-first-login')->name('admin.login.first-code');
Route::post('/admin/login/first-verify', [AdminAuthController::class, 'verifyFirstLoginCode'])->middleware('throttle:admin-first-login')->name('admin.login.first-verify');
Route::post('/admin/login/marketplace-code', [AdminAuthController::class, 'requestMarketplaceLoginCode'])->middleware('throttle:admin-first-login')->name('admin.login.marketplace-code');
Route::post('/admin/login/marketplace-register', [AdminAuthController::class, 'registerMarketplaceCompany'])->middleware('throttle:admin-first-login')->name('admin.login.marketplace-register');
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');
Route::get('/admin/manifest.webmanifest', AdminWebManifestController::class)->name('admin.manifest');

/*
| Sessiecheck voor JavaScript in de admin-layout: alleen web + auth (geen AdminMiddleware-rolcheck).
| Anders kan een AJAX-call 403 geven (bijv. edge cases met permissies) terwijl de pagina wél geladen is,
| wat tot een redirect naar login/meld leidt.
*/
Route::middleware(['web', 'auth:web'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('api/session-check', function () {
        return response()->noContent();
    })->name('api.session-check');
});

// Admin meld: sessie verlopen → direct naar login (geen tussenpagina)
Route::get('/admin/meld/sessie-verlopen', function (Request $request) {
    $intended = AdminReturnUrl::resolveIntended($request->query('intended'));
    if ($intended !== null) {
        session(['url.intended' => $intended]);
    }

    return redirect()->to(AdminReturnUrl::loginUrlWithIntended($intended));
})->name('admin.meld.sessie-verlopen');

// Password Reset Routes
Route::get('/admin/password/reset', [AdminAuthController::class, 'showLinkRequestForm'])->name('admin.password.request');
Route::post('/admin/password/email', [AdminAuthController::class, 'sendResetLinkEmail'])->middleware('throttle:6,1')->name('admin.password.email');
Route::get('/admin/password/reset/{token}', [AdminAuthController::class, 'showResetForm'])->name('admin.password.reset');
Route::post('/admin/password/reset', [AdminAuthController::class, 'reset'])->middleware('throttle:6,1')->name('admin.password.update');
Route::get('/admin/password/changed', [AdminAuthController::class, 'showPasswordChanged'])->name('admin.password.changed');

// Admin Protected Routes
Route::middleware(['web', 'admin', 'admin.password.changed', 'admin.tenant.sync'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('ai-chat/message', [AdminAiChatController::class, 'sendMessage'])
        ->middleware('throttle:60,1')
        ->name('ai-chat.message');

    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('locale/{locale}', [\App\Http\Controllers\Admin\AdminLocaleController::class, 'switch'])
        ->whereIn('locale', ['nl', 'en'])
        ->name('locale.switch');
    Route::post('/tenant/switch', [AdminDashboardController::class, 'switchTenant'])->name('tenant.switch');

    Route::middleware('role:super-admin')->group(function () {
        Route::get('tenant-configureren', [AdminTenantSetupChecklistController::class, 'index'])
            ->name('tenant-setup-checklist');
        Route::get('nexa-network', [AdminNexaNetworkGuideController::class, 'index'])
            ->name('nexa-network.guide');
        Route::get('uitleg', [AdminExplanationOverviewController::class, 'index'])
            ->name('uitleg');
        Route::get('payment-flows', [AdminPaymentFlowsGuideController::class, 'guide'])
            ->name('payment-flows.guide');
        Route::get('payment-flows/settlements', [AdminPaymentFlowsGuideController::class, 'settlements'])
            ->name('payment-flows.settlements');
        Route::post('payment-flows/settlements/process', [AdminPaymentFlowsGuideController::class, 'processQueue'])
            ->name('payment-flows.settlements.process');
        Route::post('payment-flows/settlements/{settlement}/retry', [AdminPaymentFlowsGuideController::class, 'retryPayout'])
            ->name('payment-flows.settlements.retry');
        Route::post('payment-flows/settlements/{settlement}/force-paid', [AdminPaymentFlowsGuideController::class, 'forcePaidOut'])
            ->name('payment-flows.settlements.force-paid');
    });

    Route::middleware('super-admin')->prefix('monitoring')->name('monitoring.')->group(function () {
        Route::get('/', [AdminMonitoringController::class, 'index'])->name('index');
        Route::get('status', [AdminMonitoringController::class, 'status'])->name('status');
        Route::post('vastgelopen/herstart', [AdminMonitoringController::class, 'restartStuck'])->name('jobs.restart-stuck');
        Route::post('vastgelopen/{id}/vrijgeven', [AdminMonitoringController::class, 'releaseStuck'])
            ->whereNumber('id')
            ->name('jobs.release');
        Route::post('mislukt/{uuid}/herstart', [AdminMonitoringController::class, 'retryFailed'])
            ->whereUuid('uuid')
            ->name('jobs.retry');
        Route::post('fouten/oplossen', [AdminMonitoringController::class, 'resolveErrors'])->name('errors.bulk-resolve');
        Route::post('fouten/{errorLog}/opgelost', [AdminMonitoringController::class, 'resolveError'])->name('errors.resolve');
    });

    // Legacy /admin/vacancies: nooit een kapotte 404; door naar skillmatching of dashboard.
    Route::any('vacancies/{path?}', AdminLegacyVacancyRedirectController::class)
        ->middleware('admin.skillmatching')
        ->where('path', '.*');
    Route::post('wachtwoord-wijzigen', [AdminForcePasswordController::class, 'update'])->name('password.force.update');

    Route::get('abonnementen', [AdminCompanySubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::post('abonnementen/upgrade', [AdminCompanySubscriptionController::class, 'upgrade'])->name('subscriptions.upgrade');
    Route::post('abonnementen/downgrade', [AdminCompanySubscriptionController::class, 'downgrade'])->name('subscriptions.downgrade');
    Route::post('abonnementen/opzeggen', [AdminCompanySubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
    Route::post('abonnementen/proef-stoppen', [AdminCompanySubscriptionController::class, 'endTrial'])->name('subscriptions.end-trial');
    Route::post('abonnementen/intrekken', [AdminCompanySubscriptionController::class, 'withdraw'])->name('subscriptions.withdraw');
    Route::post('abonnementen/modules/{addon}/opzeggen', [AdminCompanySubscriptionController::class, 'cancelAddon'])
        ->where('addon', 'extra_clients|gps_tracking|vloot')
        ->name('subscriptions.addons.cancel');
    Route::post('abonnementen/modules/{addon}/intrekken', [AdminCompanySubscriptionController::class, 'withdrawAddon'])
        ->where('addon', 'extra_clients|gps_tracking|vloot')
        ->name('subscriptions.addons.withdraw');

    // Payout identities (company settlement; controller enforces payment-provider permissions)
    Route::get('payout-identities', [AdminPayoutIdentityController::class, 'index'])->name('payout-identities.index');
    Route::post('payout-identities/company', [AdminPayoutIdentityController::class, 'ensureCompany'])->name('payout-identities.company.ensure');
    Route::post('payout-identities/bank-account', [AdminPayoutIdentityController::class, 'setBankAccount'])->name('payout-identities.bank-account');
    Route::post('payout-identities/independent-driver', [AdminPayoutIdentityController::class, 'ensureIndependentDriver'])->name('payout-identities.independent-driver.ensure');
    Route::post('payout-identities/{payoutIdentity}/sync', [AdminPayoutIdentityController::class, 'sync'])->name('payout-identities.sync');
    Route::post('payout-identities/{payoutIdentity}/destination-change', [AdminPayoutIdentityController::class, 'requestDestinationChange'])->name('payout-identities.destination.request');
    Route::post('payout-identities/{payoutIdentity}/destination-change/apply', [AdminPayoutIdentityController::class, 'applyDestinationChange'])->name('payout-identities.destination.apply');
    Route::post('payout-identities/{payoutIdentity}/disable', [AdminPayoutIdentityController::class, 'disable'])->name('payout-identities.disable');

    Route::get('email-communicatie', [AdminTenantCustomerEmailController::class, 'index'])->name('customer-emails.index');
    Route::get('email-communicatie/{customerEmail}/voorbeeld', [AdminTenantCustomerEmailController::class, 'preview'])->name('customer-emails.preview');
    Route::get('email-communicatie/{customerEmail}', [AdminTenantCustomerEmailController::class, 'show'])->name('customer-emails.show');
    Route::post('email-communicatie/{customerEmail}/opnieuw-versturen', [AdminTenantCustomerEmailController::class, 'resend'])->name('customer-emails.resend');

    Route::get('settings', [AdminSettingsController::class, 'index'])->name('settings.index');
    Route::get('settings/bank-account', [AdminSettingsBankAccountController::class, 'edit'])->name('settings.bank-account');
    Route::post('settings/bank-account', [AdminSettingsBankAccountController::class, 'update'])->name('settings.bank-account.update');
    Route::post('settings/bank-account/send-code', [AdminSettingsBankAccountController::class, 'sendConfirmationCode'])->name('settings.bank-account.send-code');
    Route::post('settings/mail', [AdminSettingsController::class, 'updateMail'])->name('settings.mail.update');
    Route::post('settings/mail/test', [AdminSettingsController::class, 'testEmail'])->name('settings.mail.test');

    Route::resource('tenant-customer-invoices', AdminTenantCustomerInvoiceController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('tenant-customer-invoices/{invoice}/send-payment-link', [AdminTenantCustomerInvoiceController::class, 'sendWithPaymentLink'])
        ->name('tenant-customer-invoices.send-payment-link');
    Route::get('tenant-customer-invoices/{invoice}/pdf', [AdminTenantCustomerInvoiceController::class, 'downloadPdf'])
        ->name('tenant-customer-invoices.pdf');

    Route::get('payments/overzichten', [AdminFinancialOverviewController::class, 'index'])->name('payments.overzichten');
    Route::get('payments/overzichten/preview', [AdminFinancialOverviewController::class, 'preview'])->name('payments.overzichten.preview');
    Route::post('payments/overzichten/download', [AdminFinancialOverviewController::class, 'download'])->name('payments.overzichten.download');

    Route::get('handleiding', [AdminHandleidingController::class, 'index'])->name('handleiding.index');
    Route::get('handleiding/{slug}', [AdminHandleidingController::class, 'show'])
        ->name('handleiding.show')
        ->where('slug', '[a-z0-9\-]+');

    // Companies
    Route::get('companies/wizard', [AdminCompanyWizardController::class, 'start'])->name('companies.wizard.start');
    Route::post('companies/wizard/step-1', [AdminCompanyWizardController::class, 'storeStep1'])->name('companies.wizard.store-step1');
    Route::get('companies/{company}/wizard/step/{step}', [AdminCompanyWizardController::class, 'step'])
        ->whereNumber('step')
        ->name('companies.wizard.step');
    Route::post('companies/{company}/wizard/step/{step}', [AdminCompanyWizardController::class, 'submitStep'])
        ->whereNumber('step')
        ->name('companies.wizard.submit-step');

    Route::resource('companies', AdminCompanyController::class);
    Route::post('companies/{company}/toggle-status', [AdminCompanyController::class, 'toggleStatus'])->name('companies.toggle-status');
    Route::post('companies/{company}/toggle-main-location', [AdminCompanyController::class, 'toggleMainLocation'])->name('companies.toggle-main-location');
    Route::post('companies/{company}/upload-logo', [AdminCompanyController::class, 'uploadLogo'])->name('companies.upload-logo');

    Route::post('companies/{company}/domains', [AdminCompanyDomainController::class, 'store'])->name('companies.domains.store');
    Route::put('companies/{company}/domains/{domain}', [AdminCompanyDomainController::class, 'update'])->name('companies.domains.update');
    Route::delete('companies/{company}/domains/{domain}', [AdminCompanyDomainController::class, 'destroy'])->name('companies.domains.destroy');
    Route::post('companies/{company}/domains/{domain}/primary', [AdminCompanyDomainController::class, 'setPrimary'])->name('companies.domains.primary');

    Route::middleware('role:super-admin')->group(function () {
        Route::view('playground/metronic-demo1', 'admin.metronic-vue-demo1')->name('playground.metronic-demo1');
        Route::post('companies/{company}/send-welcome', [AdminCompanyController::class, 'sendWelcomeMail'])->name('companies.send-welcome');
        Route::put('companies/{company}/config-access', [AdminCompanyConfigAccessController::class, 'update'])->name('companies.config-access.update');
        Route::get('companies/{company}/website-bundle/export', [AdminTenantWebsiteBundleController::class, 'export'])->name('companies.website-bundle.export');
        Route::post('companies/{company}/website-bundle/import', [AdminTenantWebsiteBundleController::class, 'import'])->name('companies.website-bundle.import');
    });

    // Pipeline Templates
    Route::get('companies/{company}/pipeline-templates', [PipelineTemplateController::class, 'index'])->name('companies.pipeline-templates.index');
    Route::get('companies/{company}/pipeline-templates/{pipelineTemplate}/edit', [PipelineTemplateController::class, 'edit'])->name('companies.pipeline-templates.edit');
    Route::put('companies/{company}/pipeline-templates/{pipelineTemplate}', [PipelineTemplateController::class, 'update'])->name('companies.pipeline-templates.update');
    Route::post('companies/{company}/pipeline-templates/create-from-default', [PipelineTemplateController::class, 'createFromDefault'])->name('companies.pipeline-templates.create-from-default');

    // Stage Instances
    Route::post('stage-instances/initialize/{type}/{id}', [StageInstanceController::class, 'initialize'])->name('stage-instances.initialize');
    Route::get('stage-instances/{stageInstance}', [StageInstanceController::class, 'show'])->name('stage-instances.show');
    Route::put('stage-instances/{stageInstance}', [StageInstanceController::class, 'update'])->name('stage-instances.update');

    // Company Locations
    Route::get('companies/{company}/users/json', [AdminCompanyController::class, 'getUsersJson'])->name('companies.users.json');
    Route::get('companies/{company}/locations/json', [AdminCompanyLocationController::class, 'getLocationsJson'])->name('companies.locations.json');
    Route::get('companies/{company}/locations/create', [AdminCompanyLocationController::class, 'create'])->name('companies.locations.create');
    Route::post('companies/{company}/locations', [AdminCompanyLocationController::class, 'store'])->name('companies.locations.store');
    Route::get('companies/{company}/locations/{location}', [AdminCompanyLocationController::class, 'show'])->name('companies.locations.show');
    Route::get('companies/{company}/locations/{location}/edit', [AdminCompanyLocationController::class, 'edit'])->name('companies.locations.edit');
    Route::put('companies/{company}/locations/{location}', [AdminCompanyLocationController::class, 'update'])->name('companies.locations.update');
    Route::delete('companies/{company}/locations/{location}', [AdminCompanyLocationController::class, 'destroy'])->name('companies.locations.destroy');
    Route::post('companies/{company}/locations/{location}/set-main', [AdminCompanyLocationController::class, 'setMain'])->name('companies.locations.set-main');
    Route::post('companies/{company}/locations/{location}/toggle-status', [AdminCompanyLocationController::class, 'toggleStatus'])->name('companies.locations.toggle-status');

    // Users
    Route::delete('users/bulk', [AdminUserController::class, 'bulkDestroy'])->name('users.bulk-destroy');
    Route::resource('users', AdminUserController::class);
    Route::post('users/{user}/assign-role', [AdminUserController::class, 'assignRole'])->name('users.assign-role');
    Route::post('users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::post('users/{user}/force-logout', [AdminUserController::class, 'forceLogout'])->name('users.force-logout');
    Route::post('users/{user}/send-activation-link', [AdminUserController::class, 'sendActivationLink'])->name('users.send-activation-link');
    Route::post('users/{user}/send-phone-verification', [AdminUserController::class, 'sendPhoneVerification'])->name('users.send-phone-verification');
    Route::post('users/{user}/mark-email-verified', [AdminUserController::class, 'markEmailVerified'])->name('users.mark-email-verified');
    Route::post('users/{user}/mark-phone-verified', [AdminUserController::class, 'markPhoneVerified'])->name('users.mark-phone-verified');
    Route::get('users/{user}/photo', [AdminUserController::class, 'photo'])->name('users.photo');
    Route::match(['get', 'post'], 'api/job-titles', [AdminUserController::class, 'getJobTitles'])->name('api.job-titles');

    // Branches routes zijn verplaatst naar Skillmatching module (admin/skillmatching/branches)
    // Redirects voor backward compatibility - alleen GET routes redirecten
    Route::get('branches', function () {
        return redirect('/admin/skillmatching/branches');
    });
    Route::get('branches/create', function () {
        return redirect('/admin/skillmatching/branches/create');
    });
    Route::get('branches/functions/all', function () {
        return redirect('/admin/skillmatching/branches/functions/all');
    });
    Route::get('branches/{branch}', function ($branch) {
        // Probeer eerst slug, dan ID
        $branchModel = Branch::where('slug', $branch)->orWhere('id', $branch)->first();
        if ($branchModel) {
            // Genereer slug als die niet bestaat
            if (empty($branchModel->slug)) {
                $branchModel->slug = Str::slug($branchModel->name);
                $baseSlug = $branchModel->slug;
                $counter = 1;
                while (Branch::where('slug', $branchModel->slug)->where('id', '!=', $branchModel->id)->exists()) {
                    $branchModel->slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $branchModel->save();
            }

            return redirect('/admin/skillmatching/branches/'.$branchModel->slug);
        }
        abort(404);
    });
    Route::get('branches/{branch}/edit', function ($branch) {
        $branchModel = Branch::where('slug', $branch)->orWhere('id', $branch)->first();
        if ($branchModel) {
            if (empty($branchModel->slug)) {
                $branchModel->slug = Str::slug($branchModel->name);
                $baseSlug = $branchModel->slug;
                $counter = 1;
                while (Branch::where('slug', $branchModel->slug)->where('id', '!=', $branchModel->id)->exists()) {
                    $branchModel->slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $branchModel->save();
            }

            return redirect('/admin/skillmatching/branches/'.$branchModel->slug.'/edit');
        }
        abort(404);
    });
    Route::get('branches/{branch}/data', function ($branch) {
        $branchModel = Branch::where('slug', $branch)->orWhere('id', $branch)->first();
        if ($branchModel) {
            if (empty($branchModel->slug)) {
                $branchModel->slug = Str::slug($branchModel->name);
                $baseSlug = $branchModel->slug;
                $counter = 1;
                while (Branch::where('slug', $branchModel->slug)->where('id', '!=', $branchModel->id)->exists()) {
                    $branchModel->slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $branchModel->save();
            }

            return redirect('/admin/skillmatching/branches/'.$branchModel->slug.'/data');
        }
        abort(404);
    });
    Route::get('branches/{branch}/functions/{function}/skills', function ($branch, $function) {
        $branchModel = Branch::where('slug', $branch)->orWhere('id', $branch)->first();
        if ($branchModel) {
            if (empty($branchModel->slug)) {
                $branchModel->slug = Str::slug($branchModel->name);
                $baseSlug = $branchModel->slug;
                $counter = 1;
                while (Branch::where('slug', $branchModel->slug)->where('id', '!=', $branchModel->id)->exists()) {
                    $branchModel->slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $branchModel->save();
            }

            return redirect('/admin/skillmatching/branches/'.$branchModel->slug.'/functions/'.$function.'/skills');
        }
        abort(404);
    });

    // Vacancies - Moved to Skillmatching module

    // Chat routes
    Route::post('chat/start', [ChatController::class, 'startChat'])->name('chat.start');
    Route::get('chat/active', [ChatController::class, 'getActiveChats'])->name('chat.active');
    Route::get('chat/candidates', [ChatController::class, 'getCandidatesWithMatches'])->name('chat.candidates');
    Route::get('chat/unread-count', [ChatController::class, 'getUnreadCount'])->name('chat.unread-count');

    // Notification routes
    Route::get('notifications/unread-count', [AdminNotificationController::class, 'getUnreadCount'])->name('notifications.unread-count');
    Route::get('chat/{chat}/messages', [ChatController::class, 'getChatMessages'])->name('chat.messages');
    Route::post('chat/{chat}/message', [ChatController::class, 'sendChatMessage'])->name('chat.message.send');
    Route::post('chat/{chat}/end', [ChatController::class, 'endChat'])->name('chat.end');
    Route::delete('chat/{chat}', [ChatController::class, 'deleteChat'])->name('chat.delete');
    Route::get('chat/history', [ChatController::class, 'getChatHistory'])->name('chat.history');
    Route::post('chat/{chat}/typing', [ChatController::class, 'setChatTyping'])->name('chat.typing');
    Route::get('chat/{chat}/typing', [ChatController::class, 'getChatTyping'])->name('chat.typing.get');
    Route::post('chat/{chat}/presence', [ChatController::class, 'setChatPresence'])->name('chat.presence');
    Route::get('chat/{chat}/presence', [ChatController::class, 'getChatPresence'])->name('chat.presence.get');

    // Matches
    // Matches - Moved to Skillmatching module

    // Interviews
    // Interviews - Moved to Skillmatching module

    // Agenda
    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::get('agenda/events', [AgendaController::class, 'events'])->name('agenda.events');

    // Profile
    Route::get('profile', [AdminProfileController::class, 'index'])->name('profile');
    Route::post('profile/update', [AdminProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/password', [AdminProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('profile/photo', [AdminProfileController::class, 'uploadPhoto'])->name('profile.photo');
    Route::post('profile/cv', [AdminProfileController::class, 'uploadCV'])->name('profile.cv');
    Route::post('profile/cv/remove', [AdminProfileController::class, 'removeCV'])->name('profile.cv.remove');
    Route::post('profile/skills', [AdminProfileController::class, 'addSkill'])->name('profile.skills.add');
    Route::delete('profile/skills/{skillId}', [AdminProfileController::class, 'removeSkill'])->name('profile.skills.remove');
    Route::post('profile/experiences', [AdminProfileController::class, 'addExperience'])->name('profile.experiences.add');
    Route::get('profile/experiences/{experienceId}', [AdminProfileController::class, 'showExperience'])->name('profile.experiences.show');
    Route::put('profile/experiences/{experienceId}', [AdminProfileController::class, 'updateExperience'])->name('profile.experiences.update');
    Route::delete('profile/experiences/{experienceId}', [AdminProfileController::class, 'removeExperience'])->name('profile.experiences.remove');

    // Notifications
    // Specific routes must come BEFORE resource route to avoid route conflicts
    Route::get('notifications/list', [AdminNotificationController::class, 'getNotifications'])->name('notifications.list');
    Route::get('notifications/unread-count', [AdminNotificationController::class, 'getUnreadCount'])->name('notifications.unread-count');
    Route::post('notifications/mark-all-read', [AdminNotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::post('notifications/mark-selected-read', [AdminNotificationController::class, 'markSelectedAsRead'])->name('notifications.mark-selected-read');
    Route::post('notifications/archive-selected', [AdminNotificationController::class, 'archiveSelected'])->name('notifications.archive-selected');
    Route::post('notifications/{notification}/mark-read', [AdminNotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('notifications/{notification}/respond-interview', [AdminNotificationController::class, 'respondToInterview'])->name('notifications.respond-interview');
    Route::delete('notifications/bulk', [AdminNotificationController::class, 'bulkDestroy'])->name('notifications.bulk-destroy');
    Route::resource('notifications', AdminNotificationController::class);

    Route::get('incidents', [AdminIncidentController::class, 'index'])->name('incidents.index');
    Route::get('incidents/settings', [AdminIncidentSettingsController::class, 'edit'])->name('incidents.settings.edit');
    Route::put('incidents/settings', [AdminIncidentSettingsController::class, 'update'])->name('incidents.settings.update');
    Route::get('incidents/list', [AdminIncidentController::class, 'list'])->name('incidents.list');
    Route::post('incidents/archive', [AdminIncidentController::class, 'archive'])->name('incidents.archive');
    Route::post('incidents', [AdminIncidentController::class, 'store'])->name('incidents.store');
    Route::get('incidents/{incident}/screenshots/{index}', [AdminIncidentController::class, 'screenshot'])
        ->whereNumber('index')
        ->name('incidents.screenshot');
    Route::get('incidents/{incident}', [AdminIncidentController::class, 'show'])->name('incidents.show');
    Route::patch('incidents/{incident}', [AdminIncidentController::class, 'update'])->name('incidents.update');
    Route::post('incidents/{incident}/comments', [AdminIncidentController::class, 'storeComment'])->name('incidents.comments.store');
    Route::delete('incidents/{incident}/comments/{comment}', [AdminIncidentController::class, 'destroyComment'])->name('incidents.comments.destroy');

    // Email Templates — form-fields moet vóór de parent resource, anders matcht
    // GET /email-templates/form-fields op email-templates/{id} (show) met id "form-fields".
    Route::resource('email-templates/form-fields', AdminFormFieldController::class)
        ->parameters(['form-fields' => 'info_request_form_field'])
        ->except(['show'])
        ->names([
            'index' => 'email-templates.form-fields.index',
            'create' => 'email-templates.form-fields.create',
            'store' => 'email-templates.form-fields.store',
            'edit' => 'email-templates.form-fields.edit',
            'update' => 'email-templates.form-fields.update',
            'destroy' => 'email-templates.form-fields.destroy',
        ]);

    Route::resource('email-templates', AdminEmailTemplateController::class);
    Route::post('email-templates/{emailTemplate}/toggle-status', [AdminEmailTemplateController::class, 'toggleStatus'])->name('email-templates.toggle-status');
    Route::post('email-templates/{emailTemplate}/duplicate', [AdminEmailTemplateController::class, 'duplicate'])->name('email-templates.duplicate');
    Route::post('email-templates/{emailTemplate}/send-test', [AdminEmailTemplateController::class, 'sendTest'])->name('email-templates.send-test');

    Route::middleware('role:super-admin')->prefix('newsletters')->name('newsletters.')->group(function () {
        Route::get('/', [AdminNewsletterController::class, 'index'])->name('index');
        Route::get('create', [AdminNewsletterController::class, 'create'])->name('create');
        Route::post('/', [AdminNewsletterController::class, 'store'])->name('store');
        Route::post('generate', [AdminNewsletterController::class, 'generate'])->name('generate');
        Route::post('preview', [AdminNewsletterController::class, 'preview'])->name('preview');
        Route::get('prospects', [AdminNewsletterController::class, 'prospects'])->name('prospects');
        Route::post('prospects', [AdminNewsletterController::class, 'storeProspect'])->name('prospects.store');
        Route::post('prospects/discover', [AdminNewsletterController::class, 'discover'])->name('discover');
        Route::post('prospects/{prospect}/unsubscribe', [AdminNewsletterController::class, 'unsubscribeProspect'])->name('prospects.unsubscribe');
        Route::get('versturen', [AdminNewsletterController::class, 'sendForm'])->name('send');
        Route::post('versturen', [AdminNewsletterController::class, 'send'])->name('send.store');
        Route::get('{campaign}/edit', [AdminNewsletterController::class, 'edit'])->name('edit');
        Route::put('{campaign}', [AdminNewsletterController::class, 'update'])->name('update');
    });

    // Landelijke Taxi Partner Finder (onafhankelijk van boeking; voedt nieuwsbrieflijst)
    Route::middleware('role:super-admin')->prefix('taxi-partner-finder')->name('taxi-partner-finder.')->group(function () {
        Route::get('/', [AdminTaxiPartnerFinderController::class, 'index'])->name('index');
        Route::get('export', [AdminTaxiPartnerFinderController::class, 'exportCsv'])->name('export');
        Route::post('sync-knv', [AdminTaxiPartnerFinderController::class, 'syncKnv'])->name('sync-knv');
        Route::post('import-csv', [AdminTaxiPartnerFinderController::class, 'importCsv'])->name('import-csv');
        Route::post('prepare-invitations', [AdminTaxiPartnerFinderController::class, 'prepareInvitations'])->name('prepare-invitations');
        Route::get('{prospect}', [AdminTaxiPartnerFinderController::class, 'show'])->name('show');
        Route::put('{prospect}', [AdminTaxiPartnerFinderController::class, 'update'])->name('update');
        Route::post('{prospect}/push-newsletter', [AdminTaxiPartnerFinderController::class, 'pushNewsletter'])->name('push-newsletter');
        Route::post('{prospect}/opt-out', [AdminTaxiPartnerFinderController::class, 'optOut'])->name('opt-out');
    });

    // Candidates (Super Admin only)
    Route::middleware('role:super-admin')->group(function () {
        Route::resource('candidates', AdminCandidateController::class);
        Route::post('candidates/{candidate}/toggle-status', [AdminCandidateController::class, 'toggleStatus'])->name('candidates.toggle-status');
        Route::get('candidates/{candidate}/download-cv', [AdminCandidateController::class, 'downloadCV'])->name('candidates.download-cv');
        Route::get('candidates/{candidate}/photo', [AdminCandidateController::class, 'getCandidatePhoto'])->name('candidates.photo');
    });

    // Modules Management (Super Admin only)
    Route::middleware('role:super-admin')->group(function () {
        Route::get('modules', [AdminModuleController::class, 'index'])->name('modules.index');
        Route::get('modules/{module}/config', [AdminModuleController::class, 'config'])->name('modules.config');
        Route::post('modules/{module}/config', [AdminModuleController::class, 'saveConfig'])->name('modules.config.store');
        Route::post('modules/{module}/install', [AdminModuleController::class, 'install'])->name('modules.install');
        Route::post('modules/{module}/activate', [AdminModuleController::class, 'activate'])->name('modules.activate');
        Route::post('modules/{module}/deactivate', [AdminModuleController::class, 'deactivate'])->name('modules.deactivate');
        Route::post('modules/{module}/uninstall', [AdminModuleController::class, 'uninstall'])->name('modules.uninstall');
        Route::post('modules/database-reset', [AdminModuleController::class, 'databaseReset'])->name('modules.database-reset');
        Route::post('modules/{module}/database-dummydata', [AdminModuleController::class, 'databaseDummydata'])->name('modules.database-dummydata');
        Route::post('modules/{module}/run-migrations', [AdminModuleController::class, 'runModuleMigrations'])->name('modules.run-migrations');
    });

    // Roles & Permissions (Super Admin only)
    Route::middleware('role:super-admin')->group(function () {
        Route::resource('roles', AdminRoleController::class);
        Route::post('roles/{role}/toggle-status', [AdminRoleController::class, 'toggleStatus'])->name('roles.toggle-status');

        // Bulk permission routes must come BEFORE the resource route to avoid route conflicts
        Route::get('permissions/bulk/create', [AdminPermissionController::class, 'bulkCreate'])->name('permissions.bulk-create');
        Route::post('permissions/bulk/store', [AdminPermissionController::class, 'bulkStore'])->name('permissions.bulk-store');
        Route::get('permissions/bulk/edit', [AdminPermissionController::class, 'bulkEdit'])->name('permissions.bulk-edit');
        Route::post('permissions/bulk/update', [AdminPermissionController::class, 'bulkUpdate'])->name('permissions.bulk-update');
        Route::delete('permissions/bulk/delete', [AdminPermissionController::class, 'bulkDelete'])->name('permissions.bulk-delete');

        // Resource route for individual permissions (must come after bulk routes)
        Route::resource('permissions', AdminPermissionController::class);
        Route::post('permissions/{permission}/assign-to-role', [AdminPermissionController::class, 'assignToRole'])->name('permissions.assign-to-role');

        // Payment Providers (Super Admin only)
        Route::resource('payment-providers', AdminPaymentProviderController::class);
        Route::post('payment-providers/{paymentProvider}/toggle-status', [AdminPaymentProviderController::class, 'toggleStatus'])->name('payment-providers.toggle-status');
        Route::post('payment-providers/{paymentProvider}/test-connection', [AdminPaymentProviderController::class, 'testConnection'])->name('payment-providers.test-connection');

        // Payments (Super Admin only)
        Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/openstaand', [AdminPaymentController::class, 'openstaand'])->name('payments.openstaand');
        Route::get('payments/voldaan', [AdminPaymentController::class, 'voldaan'])->name('payments.voldaan');

        Route::prefix('nexa-suite-bookings')->name('nexa-suite-bookings.')->group(function () {
            Route::get('/', [AdminNexaSuiteMarketplaceController::class, 'index'])->name('index');
            Route::get('ritten', [AdminNexaSuiteMarketplaceController::class, 'rides'])->name('rides');
            Route::get('invoices', [AdminNexaSuiteMarketplaceController::class, 'invoices'])->name('invoices');
            Route::get('invoices/{invoice}/pdf', [AdminNexaSuiteMarketplaceController::class, 'downloadPdf'])->name('invoices.pdf');
            Route::get('invoices/{invoice}', [AdminNexaSuiteMarketplaceController::class, 'showInvoice'])->name('invoices.show');
            Route::post('invoices/{invoice}/send', [AdminNexaSuiteMarketplaceController::class, 'send'])->name('invoices.send');
            Route::post('invoices/{invoice}/mark-paid', [AdminNexaSuiteMarketplaceController::class, 'markPaid'])->name('invoices.mark-paid');
            Route::post('invoices/{invoice}/status', [AdminNexaSuiteMarketplaceController::class, 'updateStatus'])->name('invoices.status');
            Route::post('invoices/{invoice}/reminder', [AdminNexaSuiteMarketplaceController::class, 'sendReminder'])->name('invoices.reminder');
            Route::get('werkwijze', [AdminNexaSuiteMarketplaceController::class, 'procedure'])->name('procedure');
            Route::get('settings', [AdminNexaSuiteMarketplaceController::class, 'settings'])->name('settings');
            Route::put('settings', [AdminNexaSuiteMarketplaceController::class, 'updateSettings'])->name('settings.update');
            Route::post('settings/public-hosts', [AdminNexaSuiteMarketplaceController::class, 'storePublicHost'])->name('settings.public-hosts.store');
            Route::put('settings/public-hosts/{hostId}', [AdminNexaSuiteMarketplaceController::class, 'updatePublicHost'])->name('settings.public-hosts.update');
            Route::delete('settings/public-hosts/{hostId}', [AdminNexaSuiteMarketplaceController::class, 'destroyPublicHost'])->name('settings.public-hosts.destroy');
            Route::post('settings/public-hosts/{hostId}/payments', [AdminNexaSuiteMarketplaceController::class, 'usePublicHostForPayments'])->name('settings.public-hosts.payments');
            Route::post('settings/refresh-prices', [AdminNexaSuiteMarketplaceController::class, 'refreshFeePrices'])->name('settings.refresh-prices');
            Route::post('generate', [AdminNexaSuiteMarketplaceController::class, 'generate'])->name('generate');
            Route::post('run-now', [AdminNexaSuiteMarketplaceController::class, 'runNow'])->name('run-now');
            Route::post('run-dunning', [AdminNexaSuiteMarketplaceController::class, 'runDunning'])->name('run-dunning');
        });

        // Invoices (Super Admin only)
        // Settings routes moeten vóór resource route staan om route conflict te voorkomen
        Route::get('invoices/settings', [AdminInvoiceController::class, 'settings'])->name('invoices.settings');
        Route::post('invoices/settings', [AdminInvoiceController::class, 'updateSettings'])->name('invoices.settings.update');
        Route::get('invoices/matches-for-company', [AdminInvoiceController::class, 'getMatchesForCompany'])->name('invoices.matches-for-company');
        Route::resource('invoices', AdminInvoiceController::class);
        Route::post('invoices/{invoice}/send-reminder', [AdminInvoiceController::class, 'sendReminder'])->name('invoices.send-reminder');
        Route::get('invoices/{invoice}/pdf', [AdminInvoiceController::class, 'downloadPdf'])->name('invoices.pdf');
        Route::get('invoices/{invoice}/payment-links', [AdminInvoiceController::class, 'paymentLinks'])->name('invoices.payment-links');

        // SaaS platform facturatie (Nexa → tenants)
        Route::prefix('platform-billing')->name('platform-billing.')->group(function () {
            Route::get('settings', [AdminPlatformBillingSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [AdminPlatformBillingSettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/import-invoice-settings', [AdminPlatformBillingSettingsController::class, 'importFromInvoiceSettings'])->name('settings.import-invoice-settings');
            Route::delete('packages/bulk', [AdminPlatformBillingPackageController::class, 'bulkDestroy'])->name('packages.bulk-destroy');
            Route::resource('packages', AdminPlatformBillingPackageController::class);
            Route::post('packages/{package}/toggle-status', [AdminPlatformBillingPackageController::class, 'toggleStatus'])->name('packages.toggle-status');
            Route::resource('line-items', AdminPlatformBillingLineItemController::class)->except(['show']);
            Route::post('line-items/{line_item}/toggle-status', [AdminPlatformBillingLineItemController::class, 'toggleStatus'])->name('line-items.toggle-status');
            Route::get('tenants', [AdminCompanyBillingProfileController::class, 'index'])->name('tenants.index');
            Route::get('tenants/{company}/edit', [AdminCompanyBillingProfileController::class, 'edit'])->name('tenants.edit');
            Route::put('tenants/{company}', [AdminCompanyBillingProfileController::class, 'update'])->name('tenants.update');
            Route::post('tenants/{company}/invoice-preview', [AdminCompanyBillingProfileController::class, 'invoicePreview'])->name('tenants.invoice-preview');
            Route::post('tenants/{company}/mollie-request-preview', [AdminCompanyBillingProfileController::class, 'mollieRequestPreview'])->name('tenants.mollie-request-preview');
            Route::post('tenants/{company}/invoice-preview-pdf', [AdminCompanyBillingProfileController::class, 'invoicePreviewPdf'])->name('tenants.invoice-preview-pdf');
            Route::post('tenants/{company}/mandate', [AdminCompanyBillingProfileController::class, 'requestMandate'])->name('tenants.mandate');
            Route::post('tenants/{company}/emergency-terminate', [AdminCompanyBillingProfileController::class, 'emergencyTerminate'])->name('tenants.emergency-terminate');
            Route::get('mandates/return/{company}', fn () => redirect()->route('admin.platform-billing.tenants.index')->with('success', __('Mandaat-flow afgerond. Status wordt bijgewerkt na webhook.')))->name('mandates.return');
            Route::get('invoices', [AdminPlatformInvoiceController::class, 'index'])->name('invoices.index');
            Route::post('invoices/run-now', [AdminPlatformInvoiceController::class, 'runNow'])->name('invoices.run-now');
            Route::post('invoices/run-dunning', [AdminPlatformInvoiceController::class, 'runDunningNow'])->name('invoices.run-dunning');
            Route::post('invoices/{invoice}/send', [AdminPlatformInvoiceController::class, 'send'])->name('invoices.send');
            Route::get('invoices/{invoice}/pdf', [AdminPlatformInvoiceController::class, 'downloadPdf'])->name('invoices.pdf');
            Route::get('invoices/{invoice}/edit', [AdminPlatformInvoiceController::class, 'edit'])->name('invoices.edit');
            Route::put('invoices/{invoice}', [AdminPlatformInvoiceController::class, 'update'])->name('invoices.update');
            Route::get('invoices/{invoice}', [AdminPlatformInvoiceController::class, 'show'])->name('invoices.show');
        });

        // Job Configurations (Super Admin only)
        Route::delete('job-configurations/bulk/delete', [AdminJobConfigurationController::class, 'bulkDelete'])->name('job-configurations.bulk-delete');
        Route::resource('job-configurations', AdminJobConfigurationController::class);

        // Job Configuration Types (Super Admin only)
        Route::resource('job-configuration-types', AdminJobConfigurationTypeController::class);
        Route::post('job-configuration-types/{jobConfigurationType}/toggle-status', [AdminJobConfigurationTypeController::class, 'toggleStatus'])->name('job-configuration-types.toggle-status');
        Route::match(['get', 'post'], 'job-configuration-types/import', [AdminJobConfigurationTypeController::class, 'import'])->name('job-configuration-types.import');

        // Settings (Super Admin only; mail routes staan buiten deze groep)
        Route::post('settings/seo', [AdminSettingsController::class, 'updateSeo'])->name('settings.seo.update');
        Route::post('settings/seo/test', [AdminSettingsController::class, 'testSeoConnection'])->name('settings.seo.test');
        Route::post('settings/seo/submit-sitemap', [AdminSettingsController::class, 'submitSeoSitemap'])->name('settings.seo.submit-sitemap');
        Route::post('settings/maps', [AdminSettingsController::class, 'updateMaps'])->name('settings.maps.update');
        Route::post('settings/google-reviews', [AdminSettingsController::class, 'updateGoogleReviews'])->name('settings.google-reviews.update');
        Route::post('settings/mollie', [AdminSettingsController::class, 'updateMollie'])->name('settings.mollie.update');
        Route::post('settings/whatsapp', [AdminSettingsController::class, 'updateWhatsapp'])->name('settings.whatsapp.update');
        Route::post('settings/whatsapp/platform', [AdminSettingsController::class, 'updateWhatsappPlatform'])->name('settings.whatsapp.platform.update');
        Route::post('settings/whatsapp/platform/test', [AdminSettingsController::class, 'testWhatsappPlatform'])->name('settings.whatsapp.platform.test');
        Route::middleware('role:super-admin')->group(function () {
            Route::get('whatsapp-voorstel-test', [AdminWhatsAppPickupProposalMockController::class, 'index'])->name('whatsapp-pickup-proposal-mock.index');
            Route::get('whatsapp-voorstel-test/feed', [AdminWhatsAppPickupProposalMockController::class, 'feed'])->name('whatsapp-pickup-proposal-mock.feed');
            Route::post('whatsapp-voorstel-test/seed', [AdminWhatsAppPickupProposalMockController::class, 'seed'])->name('whatsapp-pickup-proposal-mock.seed');
            Route::post('whatsapp-voorstel-test/simulate', [AdminWhatsAppPickupProposalMockController::class, 'simulate'])->name('whatsapp-pickup-proposal-mock.simulate');
            Route::post('whatsapp-voorstel-test/delete', [AdminWhatsAppPickupProposalMockController::class, 'destroySelected'])->name('whatsapp-pickup-proposal-mock.destroy');
            Route::post('whatsapp-voorstel-test/clear', [AdminWhatsAppPickupProposalMockController::class, 'clear'])->name('whatsapp-pickup-proposal-mock.clear');
        });
        Route::post('settings/coming-soon', [AdminSettingsController::class, 'updateComingSoon'])->name('settings.coming-soon.update');
        Route::post('settings/tenant-sync', [AdminSettingsController::class, 'updateTenantSync'])->name('settings.tenant-sync.update');
        Route::post('settings/tenant-sync/target/create', [AdminSettingsController::class, 'createTenantSyncTarget'])->name('settings.tenant-sync.target.create');
        Route::post('settings/tenant-sync/target/activate', [AdminSettingsController::class, 'activateTenantSyncTarget'])->name('settings.tenant-sync.target.activate');
        Route::post('settings/tenant-sync/target/delete', [AdminSettingsController::class, 'deleteTenantSyncTarget'])->name('settings.tenant-sync.target.delete');
        Route::post('settings/tenant-sync/test', [AdminSettingsController::class, 'testTenantSync'])->name('settings.tenant-sync.test');
        Route::post('settings/tenant-sync/run', [AdminSettingsController::class, 'runTenantSync'])->name('settings.tenant-sync.run');
        Route::get('settings/tenant-storage-bundle/export', [AdminSettingsController::class, 'exportTenantStorageBundle'])->name('settings.tenant-storage-bundle.export');
        Route::post('settings/tenant-storage-bundle/import', [AdminSettingsController::class, 'importTenantStorageBundle'])->name('settings.tenant-storage-bundle.import');
        Route::get('settings/tenant-website-bundle/export', [AdminSettingsController::class, 'exportTenantWebsiteBundle'])->name('settings.tenant-website-bundle.export');
        Route::post('settings/tenant-website-bundle/import', [AdminSettingsController::class, 'importTenantWebsiteBundle'])->name('settings.tenant-website-bundle.import');
        Route::post('settings/database-backups', [AdminSettingsController::class, 'updateDatabaseBackupSettings'])->name('settings.database-backups.update');
        Route::post('settings/database-backups/run', [AdminSettingsController::class, 'runDatabaseBackupNow'])->name('settings.database-backups.run');
        Route::get('settings/database-backups/table', [AdminSettingsController::class, 'databaseBackupsTable'])->name('settings.database-backups.table');
        Route::post('settings/database-backups/bulk-delete', [AdminSettingsController::class, 'bulkDestroyDatabaseBackups'])->name('settings.database-backups.bulk-delete');
        Route::post('settings/database-backups/{databaseBackup}/restore', [AdminSettingsController::class, 'restoreDatabaseBackup'])->name('settings.database-backups.restore');
        Route::get('settings/database-backups/{databaseBackup}/download', [AdminSettingsController::class, 'downloadDatabaseBackup'])->name('settings.database-backups.download');
        Route::delete('settings/database-backups/{databaseBackup}', [AdminSettingsController::class, 'destroyDatabaseBackup'])->name('settings.database-backups.destroy');

        // General Settings (Super Admin only)
        Route::get('settings/frontend', [AdminSettingsController::class, 'frontendIndex'])->name('settings.frontend.index');
        Route::get('settings/frontend/preview', [AdminSettingsController::class, 'frontendComingSoonPreview'])->name('settings.frontend.preview');
        Route::get('settings/general', [AdminSettingsController::class, 'generalIndex'])->name('settings.general.index');
        Route::post('settings/general', [AdminSettingsController::class, 'generalUpdate'])->name('settings.general.update');
        Route::get('settings/upgrade', [AdminSystemUpgradeController::class, 'index'])->name('settings.upgrade.index');
        Route::post('settings/upgrade/vps-ip', [AdminSystemUpgradeController::class, 'updateCoolifyVpsIp'])->name('settings.upgrade.vps-ip.update');
        Route::get('settings/upgrade/preview', [AdminSystemUpgradeController::class, 'preview'])->name('settings.upgrade.preview');
        Route::post('settings/upgrade/run', [AdminSystemUpgradeController::class, 'run'])->name('settings.upgrade.run');
        Route::get('settings/upgrade/php-status', [AdminSystemUpgradeController::class, 'phpStatus'])->name('settings.upgrade.php-status');
        Route::post('settings/upgrade/php-run', [AdminSystemUpgradeController::class, 'phpRun'])->name('settings.upgrade.php-run');
        Route::post('settings/upgrade/php-finalize', [AdminSystemUpgradeController::class, 'phpFinalize'])->name('settings.upgrade.php-finalize');
        Route::get('settings/upgrade/laravel-status', [AdminSystemUpgradeController::class, 'laravelStatus'])->name('settings.upgrade.laravel-status');
        Route::post('settings/upgrade/laravel-run', [AdminSystemUpgradeController::class, 'laravelRun'])->name('settings.upgrade.laravel-run');
        Route::get('settings/upgrade/laravel-finalize', [AdminSystemUpgradeController::class, 'laravelFinalize'])->name('settings.upgrade.laravel-finalize');
        Route::get('settings/upgrade/docker-status', [AdminSystemUpgradeController::class, 'dockerStatus'])->name('settings.upgrade.docker-status');
        Route::post('settings/upgrade/docker-run', [AdminSystemUpgradeController::class, 'dockerRun'])->name('settings.upgrade.docker-run');
        Route::post('settings/upgrade/docker-exec', [AdminSystemUpgradeController::class, 'dockerExec'])->name('settings.upgrade.docker-exec');
        Route::get('settings/upgrade/postgres-status', [AdminSystemUpgradeController::class, 'postgresStatus'])->name('settings.upgrade.postgres-status');
        Route::post('settings/upgrade/postgres-run', [AdminSystemUpgradeController::class, 'postgresRun'])->name('settings.upgrade.postgres-run');
        Route::delete('settings/upgrade/history', [AdminSystemUpgradeController::class, 'destroyHistory'])->name('settings.upgrade.history.destroy');
        Route::post('settings/upload-logo', [AdminSettingsController::class, 'uploadLogo'])->name('settings.upload-logo');
        Route::post('settings/remove-logo-light', [AdminSettingsController::class, 'removeLogoLight'])->name('settings.remove-logo-light');
        Route::post('settings/remove-logo-dark', [AdminSettingsController::class, 'removeLogoDark'])->name('settings.remove-logo-dark');
        Route::post('settings/upload-favicon', [AdminSettingsController::class, 'uploadFavicon'])->name('settings.upload-favicon');
        Route::post('settings/upload-nexa-suite-avatar', [AdminSettingsController::class, 'uploadNexaSuiteAvatar'])->name('settings.upload-nexa-suite-avatar');
        Route::post('settings/remove-nexa-suite-avatar', [AdminSettingsController::class, 'removeNexaSuiteAvatar'])->name('settings.remove-nexa-suite-avatar');
        Route::get('settings/nexa-suite-avatar', [AdminSettingsController::class, 'getNexaSuiteAvatar'])->name('settings.nexa-suite-avatar');
        Route::post('settings/logo-size', [AdminSettingsController::class, 'updateLogoSize'])->name('settings.logo-size.update');
        Route::get('settings/logo', [AdminSettingsController::class, 'getLogo'])->name('settings.logo');
        Route::get('settings/logo-dark', [AdminSettingsController::class, 'getLogoDark'])->name('settings.logo-dark');
        Route::get('settings/favicon', [AdminSettingsController::class, 'getFavicon'])->name('settings.favicon');
        Route::post('settings/upload-success-image', [AdminSettingsController::class, 'uploadSuccessImage'])->name('settings.upload-success-image');
        Route::post('settings/remove-success-image', [AdminSettingsController::class, 'removeSuccessImage'])->name('settings.remove-success-image');
        Route::get('settings/success-image', [AdminSettingsController::class, 'getSuccessImage'])->name('settings.success-image');
        Route::post('settings/upload-coming-soon-image', [AdminSettingsController::class, 'uploadComingSoonImage'])->name('settings.upload-coming-soon-image');
        Route::post('settings/remove-coming-soon-image', [AdminSettingsController::class, 'removeComingSoonImage'])->name('settings.remove-coming-soon-image');
        Route::get('settings/coming-soon-image', [AdminSettingsController::class, 'getComingSoonImage'])->name('settings.coming-soon-image');
        Route::post('settings/vehicle-dummies/upload', [AdminSettingsController::class, 'uploadVehicleDummyImage'])->name('settings.vehicle-dummies.upload');
        Route::post('settings/vehicle-dummies/select', [AdminSettingsController::class, 'selectVehicleDummyImage'])->name('settings.vehicle-dummies.select');
        Route::post('settings/vehicle-dummies/remove', [AdminSettingsController::class, 'removeVehicleDummyImage'])->name('settings.vehicle-dummies.remove');
        Route::post('settings/vehicle-dummies/background', [AdminSettingsController::class, 'updateVehicleDummyBackground'])->name('settings.vehicle-dummies.background');

        // Welkom-pagina editor (Super Admin only)
        Route::get('welcome-page', [AdminWelcomePageController::class, 'edit'])->name('welcome-page.edit');

        Route::middleware('role:super-admin')->group(function () {
            Route::get('prijzen', [AdminNexaPricingController::class, 'edit'])->name('nexa-pricing.edit');
            Route::put('prijzen', [AdminNexaPricingController::class, 'update'])->name('nexa-pricing.update');
            Route::get('website-ai', [AdminWebsiteAiGeneratorController::class, 'create'])->name('website-ai.create');
            Route::post('website-ai', [AdminWebsiteAiGeneratorController::class, 'generate'])->name('website-ai.generate');

            Route::get('ai-images', [AdminAiImageGeneratorController::class, 'index'])->name('ai-images.index');
            Route::post('ai-images/generate', [AdminAiImageGeneratorController::class, 'generate'])->name('ai-images.generate');
            Route::delete('ai-images/{aiGeneratedImage}', [AdminAiImageGeneratorController::class, 'destroy'])->name('ai-images.destroy');

            Route::get('promo-videos', [AdminPromoVideoController::class, 'index'])->name('promo-videos.index');
            Route::post('promo-videos/preview', [AdminPromoVideoController::class, 'preview'])->name('promo-videos.preview');
            Route::post('promo-videos/render', [AdminPromoVideoController::class, 'render'])->name('promo-videos.render');
            Route::post('promo-videos/upload-logo', [AdminPromoVideoController::class, 'uploadLogo'])->name('promo-videos.upload-logo');
        });

        Route::get('frontend-themes', [AdminFrontendThemeController::class, 'index'])->name('frontend-themes.index');
        Route::get('frontend-themes/preview', [AdminFrontendThemeController::class, 'servePreview'])->name('frontend-themes.preview');
        Route::get('frontend-themes/staging', [AdminFrontendThemeController::class, 'staging'])->name('frontend-themes.staging');
        Route::post('frontend-themes/publish', [AdminFrontendThemeController::class, 'publish'])->name('frontend-themes.publish');
        Route::post('frontend-themes/unpublish', [AdminFrontendThemeController::class, 'unpublish'])->name('frontend-themes.unpublish');
        Route::get('frontend-themes/setup', [AdminFrontendThemeController::class, 'showSetup'])->name('frontend-themes.setup');
        Route::post('frontend-themes/company-theme', [AdminFrontendThemeController::class, 'updateCompanyTheme'])->name('frontend-themes.update-company-theme');
        Route::post('frontend-themes/module-theme', [AdminFrontendThemeController::class, 'updateModuleTheme'])->name('frontend-themes.update-module-theme');
        Route::post('frontend-themes/{frontend_theme}/set-active', [AdminFrontendThemeController::class, 'setActive'])->name('frontend-themes.set-active');
        Route::get('frontend-themes/{frontend_theme}/edit', [AdminFrontendThemeController::class, 'edit'])->name('frontend-themes.edit');
        Route::put('frontend-themes/{frontend_theme}', [AdminFrontendThemeController::class, 'update'])->name('frontend-themes.update');
        Route::get('frontend-components', [AdminFrontendComponentController::class, 'index'])->name('frontend-components.index');
        Route::post('frontend-components/toggle-disabled', [AdminFrontendComponentController::class, 'toggleDisabled'])->name('frontend-components.toggle-disabled');
        Route::get('frontend-components/{componentId}/demo', [AdminFrontendComponentController::class, 'demo'])->name('frontend-components.demo');

        // Postcode lookup (for address autocomplete)
        Route::post('postcode/lookup', [PostcodeController::class, 'lookup'])->name('postcode.lookup');
    });

    Route::get('website-pages/theme-blocks', [AdminWebsitePageController::class, 'themeBlocks'])->name('website-pages.theme-blocks');
    Route::get('website-pages/section-card-html', [AdminWebsitePageController::class, 'sectionCardHtml'])->name('website-pages.section-card-html');
    Route::get('website-pages/component-section-html', [AdminWebsitePageController::class, 'componentSectionCardHtml'])->name('website-pages.component-section-html');
    Route::get('website-pages/block-preview', [AdminWebsitePageController::class, 'blockPreview'])->name('website-pages.block-preview');
    Route::post('website-pages/upload-footer-logo', [AdminWebsitePageController::class, 'uploadFooterLogo'])->name('website-pages.upload-footer-logo');
    Route::post('website-pages/upload-hero-image', [AdminWebsitePageController::class, 'uploadHeroImage'])->name('website-pages.upload-hero-image');
    Route::post('website-pages/upload-wysiwyg-document', [AdminWebsitePageController::class, 'uploadWysiwygDocument'])->name('website-pages.upload-wysiwyg-document');
    Route::post('website-pages/generate-seo', [AdminWebsitePageController::class, 'generateSeoContent'])->name('website-pages.generate-seo');
    Route::post('website-pages/generate-section-image', [AdminWebsitePageController::class, 'generateSectionImage'])->name('website-pages.generate-section-image');
    Route::post('website-pages/generate-seo-all', [AdminWebsitePageController::class, 'generateSeoForAllPages'])->name('website-pages.generate-seo-all');
    Route::post('website-pages/set-listed-active', [AdminWebsitePageController::class, 'setListedPagesActive'])->name('website-pages.set-listed-active');
    Route::post('website-pages/logo-size', [AdminWebsitePageController::class, 'updateWebsiteLogoSize'])->name('website-pages.logo-size.update');
    Route::get('website-pages/{website_page}/preview', [AdminWebsitePageController::class, 'preview'])->name('website-pages.preview');
    Route::get('website-pages/{website_page}/builder-v2', [AdminWebsitePageController::class, 'editV2'])->name('website-pages.builder-v2.edit');
    Route::put('website-pages/{website_page}/builder-v2', [AdminWebsitePageController::class, 'updateV2'])->name('website-pages.builder-v2.update');
    Route::patch('website-pages/{website_page}/builder-v2/meta', [AdminWebsitePageController::class, 'updatePageMetaV2'])->name('website-pages.builder-v2.update-meta');
    Route::post('website-pages/{website_page}/reorder', [AdminWebsitePageController::class, 'reorder'])->name('website-pages.reorder');
    Route::post('website-pages/{website_page}/toggle-active', [AdminWebsitePageController::class, 'toggleActive'])->name('website-pages.toggle-active');
    Route::resource('website-pages', AdminWebsitePageController::class)->names('website-pages');
    Route::post('website-media/upload', [AdminWebsiteMediaController::class, 'upload'])->name('website-media.upload');
    Route::delete('website-media/{uuid}', [AdminWebsiteMediaController::class, 'destroy'])->name('website-media.destroy')->where('uuid', '[\w\-]+');
});

// Frontend home page
// Centraal domein (localhost, nexa.tosun.nl): altijd NEXA welkomstpagina.
// Tenant-domein (bedrijf.nl, demo.nexasuite.nl): bedrijfsspecifieke pagina via website-builder.
Route::get('/', function (Request $request) {
    $isTenant = app()->bound('resolved_tenant') && app('resolved_tenant') !== null;

    if (! $isTenant) {
        $central = app(WebsiteBuilderService::class)->getCentralMarketingWelcomePage();
        if ($central) {
            return app(WebsitePageController::class)->showCentralWelcome($central);
        }
        $w = AdminWelcomePageController::getWelcomeContent();

        return view('frontend.welcome', compact('w'));
    }

    $websiteBuilder = app(WebsiteBuilderService::class);
    $homePage = $websiteBuilder->getHomePage();
    if ($homePage) {
        return app(WebsitePageController::class)->showHome($request);
    }

    // Geen actieve homepage: neutrale Coming Soon (niet de Skillmatching-fallback).
    return app(ComingSoonController::class)->index();
})->name('home');

Route::get('/starten', [\App\Http\Controllers\Frontend\LegalPagesController::class, 'starten'])->name('starten');
Route::get('/starten/video', [\App\Http\Controllers\Frontend\LegalPagesController::class, 'startenVideo'])->name('starten.video');
Route::get('/demo/video', [\App\Http\Controllers\Frontend\LegalPagesController::class, 'starten'])->name('demo.video');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', RobotsTxtController::class)->name('robots');
Route::get('/llms.txt', \App\Http\Controllers\LlmsTxtController::class)->name('llms.txt');

// Interne marketing / sales preview (centraal host: localhost, nexasuite.nl)
// Let op: geen public/marketing/ map — die botst met php artisan serve / static files.
Route::get('/marketing', [MarketingPreviewController::class, 'index'])
    ->name('marketing.index');
Route::get('/marketing/{page}', [MarketingPreviewController::class, 'show'])
    ->where('page', 'strategie|taxi|contractvervoer|website|prijzen|website-copy')
    ->name('marketing.show');

// Preview van de 404-pagina (geen echte 404-status, zodat je de UI kunt beoordelen)
Route::get('/test-404', function () {
    return response()->view('errors.404', [], 200);
})->name('test-404');

// Website media: encrypted afbeeldingen (decrypt on serve, publiek voor frontend)
Route::get('website-media/{uuid}', [WebsiteMediaController::class, 'serve'])->name('website-media.serve')->where('uuid', '[\w\-]+');

// Vacature matching demo page
Route::get('/vacature-matching', [MatchController::class, 'demo'])->name('vacature-matching');

// Demo routes (demo1-demo10)
Route::get('/demo{demoNumber}', [DemoController::class, 'show'])->where('demoNumber', '[1-9]|10')->name('demo.show');
Route::get('/demo{demoNumber}/{path}', [DemoController::class, 'showSubpage'])->where('demoNumber', '[1-9]|10')->where('path', '.*')->name('demo.subpage');

/*
|--------------------------------------------------------------------------
| Frontend Routes
|--------------------------------------------------------------------------
*/

// Favorite routes
Route::middleware('auth')->group(function () {
    Route::post('/favorites/{vacancy}/toggle', [FavoriteController::class, 'toggle'])->name('favorites.toggle');
    Route::get('/favorites/{vacancy}/check', [FavoriteController::class, 'check'])->name('favorites.check');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    // Profile routes
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
    Route::post('/profile/update', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/photo', [ProfileController::class, 'uploadPhoto'])->name('profile.photo');

    // Debug route for upload limits
    Route::get('/debug-upload-limits', function () {
        return response()->json([
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'max_execution_time' => ini_get('max_execution_time'),
            'max_input_time' => ini_get('max_input_time'),
            'memory_limit' => ini_get('memory_limit'),
        ]);
    });
    Route::post('/profile/skills', [ProfileController::class, 'addSkill'])->name('profile.skills.add');
    Route::delete('/profile/skills/{skill}', [ProfileController::class, 'removeSkill'])->name('profile.skills.remove');
    Route::post('/profile/experiences', [ProfileController::class, 'addExperience'])->name('profile.experiences.add');
    Route::get('/profile/experiences/{experience}', [ProfileController::class, 'showExperience'])->name('profile.experiences.show');
    Route::put('/profile/experiences/{experience}', [ProfileController::class, 'updateExperience'])->name('profile.experiences.update');
    Route::delete('/profile/experiences/{experience}', [ProfileController::class, 'removeExperience'])->name('profile.experiences.remove');
});

// Email verification route (public, no auth required)
Route::get('/verify-email/{user}', [AdminUserController::class, 'verifyEmail'])->name('verify-email');
Route::get('/verify-phone/{user}', [AdminUserController::class, 'verifyPhone'])->name('verify-phone');

// Frontend login (kandidaten / portaal)
Route::get('/login', [FrontendAuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [FrontendAuthController::class, 'login'])->middleware('throttle:6,1')->name('login.post');
Route::post('/login/code', [FrontendAuthController::class, 'loginWithCode'])->middleware('throttle:12,1')->name('login.code');
Route::post('/login/code/aanvragen', [FrontendAuthController::class, 'requestLoginCode'])->middleware('throttle:6,1')->name('login.code.request');
Route::get('/wachtwoord-instellen', [FrontendAuthController::class, 'showSetPasswordForm'])->middleware('auth')->name('frontend.set-password');
Route::post('/wachtwoord-instellen', [FrontendAuthController::class, 'setPassword'])->middleware('auth')->name('frontend.set-password.post');
Route::get('/register', fn () => redirect()->route('home'))->name('register');
Route::post('/register', fn () => redirect()->route('home'))->name('register.post');
Route::post('/logout', [FrontendAuthController::class, 'logout'])->name('logout');
Route::get('/logout', [FrontendAuthController::class, 'logout'])->name('logout.get');

Route::post('/ai-chat/message', [AiChatController::class, 'sendMessage'])
    ->middleware('throttle:30,1')
    ->name('frontend.ai-chat.message');

Route::post('/info-request', [InfoRequestController::class, 'submit'])
    ->middleware('throttle:public-forms')
    ->name('frontend.send-info-request');

// Test routes voor error pagina's (alleen in development)
if (app()->environment('local', 'development')) {
    Route::get('/test-502', function () {
        return response()->view('errors.502', [], 502);
    });

    Route::get('/test-403', function () {
        return response()->view('errors.403', [], 403);
    });
}

// User dashboard routes
Route::middleware(['auth:web'])->group(function () {
    // Frontend chat routes
    Route::get('/chat/active', [App\Http\Controllers\Frontend\ChatController::class, 'getActiveChats'])->name('frontend.chat.active');
    Route::get('/chat/{chat}/messages', [App\Http\Controllers\Frontend\ChatController::class, 'getChatMessages'])->name('frontend.chat.messages');
    Route::post('/chat/{chat}/message', [App\Http\Controllers\Frontend\ChatController::class, 'sendChatMessage'])->name('frontend.chat.message.send');
    Route::post('/chat/{chat}/end', [App\Http\Controllers\Frontend\ChatController::class, 'endChat'])->name('frontend.chat.end');
    Route::delete('/chat/{chat}', [App\Http\Controllers\Frontend\ChatController::class, 'deleteChat'])->name('frontend.chat.delete');
    Route::get('/chat/unread-count', [App\Http\Controllers\Frontend\ChatController::class, 'getUnreadCount'])->name('frontend.chat.unread-count');
    Route::post('/chat/{chat}/presence', [App\Http\Controllers\Frontend\ChatController::class, 'setChatPresence'])->name('frontend.chat.presence');
    Route::get('/chat/{chat}/presence', [App\Http\Controllers\Frontend\ChatController::class, 'getChatPresence'])->name('frontend.chat.presence.get');
    Route::get('/notifications/unread-count', function () {
        $unreadCount = auth()->user()->notifications()->whereNull('read_at')->whereNull('archived_at')->count();

        // Get highest priority of unread notifications
        $highestPriority = Notification::where('user_id', auth()->id())
            ->whereNull('read_at')
            ->whereNull('archived_at')
            ->orderByRaw("CASE priority
                WHEN 'urgent' THEN 1
                WHEN 'high' THEN 2
                WHEN 'normal' THEN 3
                WHEN 'low' THEN 4
                ELSE 5
            END")
            ->value('priority');

        return response()->json([
            'unread_count' => $unreadCount,
            'highest_priority' => $highestPriority ?? 'normal',
        ]);
    })->name('frontend.notifications.unread-count');

    // Frontend notification routes
    // Specific routes must come first to avoid route conflicts
    Route::get('/notifications/list', [AdminNotificationController::class, 'getNotifications'])->name('frontend.notifications.list');
    Route::post('/notifications/mark-all-read', [AdminNotificationController::class, 'markAllAsRead'])->name('frontend.notifications.mark-all-read');
    Route::post('/notifications/mark-selected-read', [AdminNotificationController::class, 'markSelectedAsRead'])->name('frontend.notifications.mark-selected-read');
    Route::post('/notifications/archive-selected', [AdminNotificationController::class, 'archiveSelected'])->name('frontend.notifications.archive-selected');
    Route::post('/notifications/{notification}/mark-read', [AdminNotificationController::class, 'markAsRead'])->name('frontend.notifications.mark-read');
    Route::post('/notifications/{notification}/respond-interview', [AdminNotificationController::class, 'respondToInterview'])->name('frontend.notifications.respond-interview');

    // Nexa Skillmatching frontend-portaal (niet voor Nexa Taxi)
    Route::middleware(['skillmatching.portal'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/matches', [MatchController::class, 'index'])->name('matches');

        Route::get('/agenda', [App\Http\Controllers\Frontend\AgendaController::class, 'index'])->name('agenda');
        Route::get('/agenda/events', [App\Http\Controllers\Frontend\AgendaController::class, 'events'])->name('agenda.events');

        Route::get('/test-agenda', function () {
            return view('frontend.pages.agenda');
        });

        Route::get('/applications', [ApplicationController::class, 'index'])->name('applications');
        Route::get('/applications/{id}', [ApplicationController::class, 'show'])->name('applications.show');
        Route::get('/applications/{id}/status', [ApplicationController::class, 'status'])->name('applications.status');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');
        Route::post('/settings/email', [SettingsController::class, 'updateEmail'])->name('settings.email');
        Route::post('/settings/job-preferences', [SettingsController::class, 'updateJobPreferences'])->name('settings.job-preferences');
        Route::post('/settings/notifications', [SettingsController::class, 'updateNotificationPreferences'])->name('settings.notifications');
        Route::post('/settings/privacy', [SettingsController::class, 'updatePrivacyPreferences'])->name('settings.privacy');
        Route::post('/settings/export-data', [SettingsController::class, 'exportData'])->name('settings.export-data');
        Route::delete('/settings/delete-account', [SettingsController::class, 'deleteAccount'])->name('settings.delete-account');

        Route::post('/profile/cv', [ProfileController::class, 'uploadCV'])->name('profile.cv');
        Route::delete('/profile/cv', [ProfileController::class, 'removeCV'])->name('profile.cv.remove');
    });

});

// Nexa Taxi frontend-portaal (Mijn Taxi)
Route::middleware(['auth', 'taxi.portal', 'taxi.portal.password'])->group(function () {
    Route::get('/mijn-taxi', [TaxiPortalController::class, 'index'])->name('taxi.portal.dashboard');

    Route::prefix('mijn-taxi/api')->name('taxi.portal.api.')->group(function () {
        Route::post('ai-chat/message', [TaxiPortalAiChatController::class, 'sendMessage'])
            ->name('ai-chat.message');
        Route::get('dashboard', [TaxiPortalApiController::class, 'dashboard'])->name('dashboard');
        Route::get('rides', [TaxiPortalApiController::class, 'rides'])->name('rides');
        Route::get('rides/{ride}', [TaxiPortalApiController::class, 'showRide'])
            ->name('rides.show')
            ->whereNumber('ride');
        Route::post('rides/{ride}/confirm-completion', [TaxiPortalApiController::class, 'confirmRideCompletion'])
            ->name('rides.confirm_completion')
            ->whereNumber('ride');
        Route::post('rides/{ride}/report-problem', [TaxiPortalApiController::class, 'reportRideProblem'])
            ->name('rides.report_problem')
            ->whereNumber('ride');
        Route::get('invoices', [TaxiPortalApiController::class, 'invoices'])->name('invoices');
        Route::get('profile', [TaxiPortalApiController::class, 'profile'])->name('profile');
        Route::put('profile', [TaxiPortalApiController::class, 'updateProfile'])->name('profile.update');
        Route::put('profile/password', [TaxiPortalApiController::class, 'updatePassword'])->name('profile.password');
        Route::get('invoices/{invoice}/pdf', [TaxiPortalApiController::class, 'downloadInvoicePdf'])
            ->name('invoices.pdf')
            ->whereNumber('invoice');
    });
});

// Language switching
Route::post('/language/switch', function () {
    $language = request()->input('language');

    if (in_array($language, ['nl', 'en'])) {
        session(['locale' => $language]);
        app()->setLocale($language);
    }

    return response()->json(['success' => true, 'language' => $language]);
})->name('language.switch');

// About: canonieke slug (meestal /over-ons). Geen soft-redirect naar home — dat gaf GSC "pagina met omleiding".
Route::get('/about', function () {
    $builder = app(WebsiteBuilderService::class);
    $page = $builder->getAboutPage();
    if ($page === null) {
        abort(404);
    }

    $canonicalPath = $builder->publicPathsForWebsitePage($page)[0] ?? '/over-ons';
    if ($canonicalPath !== '/about') {
        return redirect()->to($canonicalPath, 301);
    }

    return app(WebsitePageController::class)->showAbout();
})->name('about');

Route::get('/help', function () {
    return view('frontend.pages.help');
})->name('help');

Route::get('/contact', function () {
    if (app(WebsiteBuilderService::class)->getContactPage()) {
        return app(WebsitePageController::class)->showContact();
    }

    return redirect()->route('home');
})->name('contact');
Route::post('/contact', fn () => redirect()->route('home'))->name('contact.submit');

Route::get('/nieuwsbrief/afmelden/{token}', [NewsletterUnsubscribeController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('newsletter.unsubscribe');
Route::post('/nieuwsbrief/afmelden/{token}', [NewsletterUnsubscribeController::class, 'store'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('newsletter.unsubscribe.one-click');

Route::get('/privacy', function () {
    return view('frontend.pages.privacy');
})->name('privacy');

Route::get('/voorwaarden', [\App\Http\Controllers\Frontend\LegalPagesController::class, 'terms'])->name('terms');
Route::redirect('/terms', '/voorwaarden', 301);
Route::get('/disclaimer', [\App\Http\Controllers\Frontend\LegalPagesController::class, 'disclaimer'])->name('disclaimer');

// Nexa Taxi website booking (JSON; CSRF via meta op frontend-pagina's)
Route::prefix('nexa-taxi/booking')->group(function () {
    Route::get('address-search', [NexaTaxiBookingController::class, 'addressSearch'])->name('nexataxi.booking.address-search');
    Route::get('nearby-taxis', [NexaTaxiBookingController::class, 'nearbyTaxis'])
        ->middleware('throttle:booking-nearby-taxis')
        ->name('nexataxi.booking.nearby-taxis');
    Route::post('quote', [NexaTaxiBookingController::class, 'quote'])->name('nexataxi.booking.quote');
    Route::get('pending', [NexaTaxiBookingController::class, 'pending'])->name('nexataxi.booking.pending');
    Route::post('submit', [NexaTaxiBookingController::class, 'submit'])->name('nexataxi.booking.submit');
    Route::get('betaling/terug', [TaxiBookingPaymentController::class, 'returnPage'])
        ->name('nexataxi.booking.payment.return');
    Route::get('annuleren/{ride}', [TaxiBookingCancelController::class, 'show'])
        ->whereNumber('ride')
        ->name('nexataxi.booking.cancel.show');
    Route::post('annuleren/{ride}', [TaxiBookingCancelController::class, 'confirm'])
        ->whereNumber('ride')
        ->middleware('throttle:10,1')
        ->name('nexataxi.booking.cancel.confirm');
});

// Website-builder: custom/module pagina's op slug (moet na vaste paden staan)
Route::get('/{slug}', [WebsitePageController::class, 'showBySlug'])->name('website.page')->where('slug', '[a-z0-9\-]+');

// Fallback route for storage files (MUST be last)
Route::fallback(function () {
    $path = request()->path();

    if (strpos($path, 'storage/') === 0) {
        $filePath = str_replace('storage/', '', $path);
        $file = storage_path('app/public/'.$filePath);

        if (file_exists($file) && is_file($file)) {
            $mimeType = mime_content_type($file);
            $content = file_get_contents($file);

            return response($content, 200, [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'public, max-age=31536000',
            ]);
        }
    }

    abort(404);
});
Route::get('/test-agenda-public', function () {
    return view('frontend.pages.agenda');
});
