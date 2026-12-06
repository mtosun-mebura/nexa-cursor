<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FrontendTheme;
use App\Models\GeneralSetting;
use App\Models\Module;
use App\Models\Vacancy;
use App\Models\WebsitePage;
use App\Services\CompanyEntitlementService;
use App\Services\FrontendComponentService;
use App\Services\GoogleReviewsService;
use App\Services\GoogleSeoSettingsService;
use App\Services\ModuleContextService;
use App\Services\ModuleDatabaseService;
use App\Services\ModuleManager;
use App\Services\NexaTaxiBookingPricingService;
use App\Services\TenantConfigAccessService;
use App\Services\WebsiteBuilderService;
use App\Services\WebsitePageSeoGeneratorService;
use App\Services\WebsiteStructuredDataService;
use App\Support\ModuleSchemaAvailability;
use App\Support\Tenancy\TenantFrontendUrl;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminWebsitePageController extends Controller
{
    public function __construct(
        protected ModuleManager $moduleManager,
        protected WebsiteBuilderService $websiteBuilder,
        protected ModuleDatabaseService $moduleDb,
        protected ModuleContextService $moduleContext
    ) {}

    /**
     * Lijst website-pagina's. Kernpagina's (geen module) uit hoofddatabase; plus alle module-pagina's
     * (per module-DB of in hoofddatabase bij single-DB). Worden op de site in het actieve thema getoond.
     */
    public function index(Request $request)
    {
        $this->ensureSuperAdmin();
        $activeModuleName = $this->getActiveModuleNameForFrontend();

        $tenantCompanyId = $this->resolveTenantCompanyIdForWebsitePagesList($request);
        $websitePagesTenantScopedActive = $tenantCompanyId !== null;
        $pages = $this->loadWebsitePagesForCurrentAdminContext($request);
        $activeTheme = $this->resolveDefaultThemeForWebsiteAdmin($request, null);
        $wizardBackUrl = $this->resolveTenantWizardReturnUrl($request);
        $wizardIndexQuery = $this->websitePagesIndexQuery($request);
        $websiteTenantContext = $this->buildWebsitePageCompanyContext($request, null);
        $websitePagesCompanyNames = $this->websitePagesCompanyNameMapForIndex($pages);

        $websiteDevPreviewUrl = $this->buildWebsiteDevPreviewUrl($request, null);
        $websitePagesManagingCentralSite = ! $websitePagesTenantScopedActive;
        $websiteLogoSize = $websitePagesTenantScopedActive && $tenantCompanyId !== null
            ? $this->websiteBuilder->resolveLogoSizePx($tenantCompanyId)
            : null;
        $websiteLogoPaddingLeft = $websitePagesTenantScopedActive && $tenantCompanyId !== null
            ? $this->websiteBuilder->resolveLogoPaddingLeftPx($tenantCompanyId)
            : null;
        $websiteLogoSizeChoices = $this->websiteBuilder->websiteLogoSizeChoices();
        $websiteLogoPaddingLeftChoices = $this->websiteBuilder->websiteLogoPaddingLeftChoices();

        return view('admin.website-pages.index', compact('pages', 'activeModuleName', 'activeTheme', 'wizardBackUrl', 'wizardIndexQuery', 'websiteTenantContext', 'websitePagesCompanyNames', 'websiteDevPreviewUrl', 'websitePagesTenantScopedActive', 'websitePagesManagingCentralSite', 'websiteLogoSize', 'websiteLogoPaddingLeft', 'websiteLogoSizeChoices', 'websiteLogoPaddingLeftChoices'));
    }

    public function reorder(Request $request, WebsitePage $website_page): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $data = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        $pages = $this->loadWebsitePagesForCurrentAdminContext($request);
        $currentIndex = $pages->search(fn ($page) => $this->websitePagesAreSameAdminRow($page, $website_page));
        if ($currentIndex === false) {
            abort(404);
        }

        $swapIndex = $data['direction'] === 'up' ? $currentIndex - 1 : $currentIndex + 1;
        if ($swapIndex < 0 || $swapIndex >= $pages->count()) {
            return redirect()
                ->route('admin.website-pages.index', $this->websitePagesIndexQuery($request));
        }

        $ordered = $pages->values()->all();
        [$ordered[$currentIndex], $ordered[$swapIndex]] = [$ordered[$swapIndex], $ordered[$currentIndex]];

        foreach (array_values($ordered) as $position => $page) {
            if (! $page instanceof WebsitePage) {
                continue;
            }
            $connection = $page->getConnectionName() ?: (string) config('database.default');
            $this->ensureWebsitePagesSortOrderColumn($connection);
            if (! $this->websitePagesTableHasColumn($connection, 'sort_order')) {
                continue;
            }
            if ((int) ($page->sort_order ?? 0) === $position) {
                continue;
            }
            $page->sort_order = $position;
            $page->save();
        }

        return redirect()
            ->route('admin.website-pages.index', $this->websitePagesIndexQuery($request))
            ->with('success', __('Volgorde bijgewerkt.'));
    }

    /**
     * Zet één website-pagina actief of inactief (zichtbaar op de live website).
     */
    public function toggleActive(Request $request, WebsitePage $website_page): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $pages = $this->loadWebsitePagesForCurrentAdminContext($request);
        $inList = $pages->contains(
            fn ($page) => $page instanceof WebsitePage && $this->websitePagesAreSameAdminRow($page, $website_page)
        );
        if (! $inList) {
            abort(404);
        }

        $isActive = $request->boolean('is_active');
        $this->persistWebsitePageActiveState($website_page, $isActive);

        return redirect()
            ->route('admin.website-pages.index', array_merge($this->websitePagesIndexQuery($request), ['saved' => 1]))
            ->with('success', $isActive
                ? __('Pagina is nu actief en zichtbaar op de website.')
                : __('Pagina is nu inactief (niet zichtbaar op de website).'));
    }

    /**
     * Zet alle pagina's in de huidige admin-lijst actief of inactief.
     */
    public function setListedPagesActive(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $indexQuery = $this->websitePagesIndexQuery($request);
        $pages = $this->loadWebsitePagesForCurrentAdminContext($request);
        if ($pages->isEmpty()) {
            return redirect()
                ->route('admin.website-pages.index', $indexQuery)
                ->with('error', __("Geen pagina's om te wijzigen."));
        }

        $isActive = $request->boolean('is_active');
        $updated = 0;
        foreach ($pages as $page) {
            if (! $page instanceof WebsitePage) {
                continue;
            }
            if ((bool) $page->is_active === $isActive) {
                continue;
            }
            $this->persistWebsitePageActiveState($page, $isActive);
            $updated++;
        }

        if ($updated === 0) {
            $msg = $isActive
                ? __("Alle pagina's op deze lijst waren al actief.")
                : __("Alle pagina's op deze lijst waren al inactief.");
        } elseif ($isActive) {
            $msg = $updated === 1
                ? __('1 pagina is nu actief en zichtbaar op de website.')
                : __(":count pagina's zijn nu actief en zichtbaar op de website.", ['count' => $updated]);
        } else {
            $msg = $updated === 1
                ? __('1 pagina is nu inactief (niet zichtbaar op de website).')
                : __(":count pagina's zijn nu inactief (niet zichtbaar op de website).", ['count' => $updated]);
        }

        return redirect()
            ->route('admin.website-pages.index', array_merge($indexQuery, ['saved' => 1]))
            ->with('success', $msg);
    }

    /**
     * Formaat van het tenantlogo op de website (hoogte + padding links; los van het NEXA Suite-logo).
     */
    public function updateWebsiteLogoSize(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();
        $tenantCompanyId = $this->resolveTenantCompanyIdForWebsitePagesList($request);
        $indexQuery = $this->websitePagesIndexQuery($request);
        if ($tenantCompanyId === null || $tenantCompanyId <= 0) {
            return redirect()
                ->route('admin.website-pages.index', $indexQuery)
                ->with('error', __('Kies eerst een tenant om de logo-instellingen in te stellen.'));
        }

        $allowedSizes = $this->websiteBuilder->websiteLogoSizeChoices();
        $allowedPadding = $this->websiteBuilder->websiteLogoPaddingLeftChoices();
        $data = $request->validate([
            'website_logo_size' => ['required', 'integer', Rule::in($allowedSizes)],
            'website_logo_padding_left' => ['required', 'integer', Rule::in($allowedPadding)],
        ], [
            'website_logo_size.required' => __('Kies een logogrootte.'),
            'website_logo_size.integer' => __('Logo grootte moet een getal zijn.'),
            'website_logo_size.in' => __('Kies een geldige logogrootte.'),
            'website_logo_padding_left.required' => __('Kies een padding links.'),
            'website_logo_padding_left.integer' => __('Padding links moet een getal zijn.'),
            'website_logo_padding_left.in' => __('Kies een geldige padding links.'),
        ]);

        GeneralSetting::set(
            WebsiteBuilderService::WEBSITE_LOGO_SIZE_KEY,
            (string) $data['website_logo_size'],
            $tenantCompanyId
        );
        GeneralSetting::set(
            WebsiteBuilderService::WEBSITE_LOGO_PADDING_LEFT_KEY,
            (string) $data['website_logo_padding_left'],
            $tenantCompanyId
        );

        return redirect()
            ->route('admin.website-pages.index', array_merge($indexQuery, ['saved' => 1]))
            ->with('success', __('Logo-instellingen voor de website opgeslagen.'));
    }

    private function persistWebsitePageActiveState(WebsitePage $page, bool $isActive): void
    {
        $page->is_active = $isActive;
        $page->save();
        $this->syncWebsitePageMirrorConnection($page, ['is_active' => $isActive]);
    }

    public function create(Request $request)
    {
        $this->ensureSuperAdmin();
        $installedModules = $this->moduleManager->getInstalledModules();
        $themes = FrontendTheme::orderBy('slug')->get();
        $themeFormContext = $this->websitePageThemeFormContext($request, null);
        $defaultTheme = $themeFormContext['defaultTheme'];
        $moduleThemes = $this->getModuleThemesForForm($installedModules);
        $env = app(\App\Services\EnvService::class);
        $googleMapsApiKey = $env->getGoogleMapsApiKey();
        $googleMapsMapId = $env->getGoogleMapsMapId();
        $emailTemplates = $this->getEmailTemplatesForWebsiteForm();
        $wizardBackUrl = $this->resolveTenantWizardReturnUrl($request);
        $wizardIndexQuery = $this->websitePagesIndexQuery($request);

        $defaultModuleName = $this->resolveDefaultModuleNameForWebsitePageCreate($request);
        $moduleNameForComponents = $this->moduleNameForWebsiteComponents($defaultModuleName, $request);
        $tenantThemeSlug = $this->tenantThemeSlugForWebsiteComponents($request, null);

        $websiteTenantContext = $this->buildWebsitePageCompanyContext($request, null);

        $connectionForSortSuggest = null;
        $moduleNameForSort = $this->resolveCanonicalModuleName($request->input('module_name') ?: $defaultModuleName);
        if ($moduleNameForSort !== null && $this->moduleDb->supportsModuleDatabases()) {
            $connectionForSortSuggest = $this->moduleDb->getModuleConnectionName($moduleNameForSort);
        }
        $companyIdForSortSuggest = $this->resolveWebsitePageCompanyIdForPersistence($request, null)
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request)
            ?? $this->resolveExplicitWizardCompanyId($request);
        $suggestedSortOrder = WebsitePage::nextSortOrderForTenant($connectionForSortSuggest, $companyIdForSortSuggest);

        $websiteDevPreviewUrl = $this->buildWebsiteDevPreviewUrl($request, null);
        $useVisualBuilderCreate = true;

        return view('admin.website-pages.create', array_merge(compact('installedModules', 'themes', 'defaultTheme', 'moduleThemes', 'googleMapsApiKey', 'googleMapsMapId', 'emailTemplates', 'wizardBackUrl', 'wizardIndexQuery', 'moduleNameForComponents', 'tenantThemeSlug', 'websiteTenantContext', 'suggestedSortOrder', 'websiteDevPreviewUrl', 'useVisualBuilderCreate', 'defaultModuleName'), $themeFormContext));
    }

    public function store(Request $request)
    {
        $this->ensureSuperAdmin();
        $this->hydrateWebsitePageWizardParamsFromSession($request);
        $moduleName = $this->resolveCanonicalModuleName($request->input('module_name'));
        $connection = null;
        if ($moduleName !== null && $this->moduleDb->supportsModuleDatabases()) {
            $connection = $this->moduleDb->getModuleConnectionName($moduleName);
        }
        $slugRule = $this->buildSlugUniqueRule(
            $connection,
            $moduleName,
            null,
            $this->resolveCompanyIdForWebsitePageSlugRule($request, null)
        );
        $companyIdRules = $this->websitePageCompanyIdValidationRules($request, null, $connection);
        $data = $request->validate(array_merge([
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9\-]+$/', $slugRule],
            'title' => 'required|string|max:255',
            'menu_title' => 'nullable|string|max:80',
            'content' => 'nullable|string',
            'meta_description' => 'nullable|string|max:500',
            'page_type' => 'required|in:home,about,contact,custom,module',
            'module_name' => 'nullable|string|max:255',
            'frontend_theme_id' => 'nullable|integer|exists:frontend_themes,id',
            'is_active' => 'boolean',
            'show_in_menu' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ], $companyIdRules), [
            'slug.unique' => __('Deze slug wordt al gebruikt voor dit bedrijf binnen deze module. Kies een andere slug.'),
            'company_id.required' => __('Kies een bedrijf waaraan deze pagina wordt gekoppeld.'),
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $table = (new WebsitePage)->getTable();
        $connForSchema = $connection ?? config('database.default');
        $this->ensureWebsitePagesSortOrderColumn($connForSchema);
        if ($connection !== null) {
            if (! $this->websitePagesTableHasColumn($connection, 'show_in_menu')) {
                unset($data['show_in_menu']);
            } else {
                $data['show_in_menu'] = $this->requestHasInput($request, 'show_in_menu')
                    ? $request->boolean('show_in_menu')
                    : true;
            }
            if (! $this->websitePagesTableHasColumn($connection, 'sort_order')) {
                unset($data['sort_order']);
            }
        } else {
            $data['show_in_menu'] = $this->requestHasInput($request, 'show_in_menu')
                ? $request->boolean('show_in_menu')
                : true;
        }
        $data['module_name'] = $moduleName;
        $connForCompany = $connection ?? config('database.default');
        $this->mergeCompanyIdIntoWebsitePageSaveData($data, $request, $connForCompany, null);
        $this->mergeMenuTitleIntoWebsitePageSaveData($data, $connForSchema, null);
        $activeTheme = $this->resolveThemeModelForWebsitePageSave($request, $data, $moduleName);
        $resolvedThemeId = $activeTheme ? (int) $activeTheme->id : null;
        $data['frontend_theme_id'] = $resolvedThemeId;
        $themeSlug = $activeTheme ? ($activeTheme->slug ?? 'modern') : 'modern';
        $input = $this->getHomeSectionsInput($request);
        if ($data['page_type'] === 'home') {
            $data['home_sections'] = $this->normalizeHomeSections($input, $themeSlug, false);
        } else {
            $data['home_sections'] = $this->normalizeHomeSections($input, $themeSlug, true);
        }
        $this->applyNextWebsitePageSortOrderOnCreate($data, $connection, $connForSchema);
        $this->persistGoogleReviewsSettingsFromHomeSectionsInput(
            $input,
            $this->resolveGoogleReviewsCompanyIdForSave($data, null, $request),
            $request
        );
        if ($connection !== null) {
            if ($this->websitePagesTableHasColumn($connection, 'frontend_theme_id')) {
                $data['frontend_theme_id'] = $resolvedThemeId;
            } else {
                $data['frontend_theme_id'] = null;
            }
            $page = WebsitePage::on($connection)->create($data);
            if ($resolvedThemeId !== null) {
                $mirrorSyncData = $data;
                $mirrorSyncData['frontend_theme_id'] = $resolvedThemeId;
                $this->syncWebsitePageMirrorConnection($page, $mirrorSyncData);
            }
        } else {
            $page = WebsitePage::create($data);
        }

        return $this->redirectToWebsitePageBuilderV2($request, $page)->with('success', __('Pagina aangemaakt. Bouw de pagina verder in de visuele editor.'));
    }

    private function redirectToWebsitePageBuilderV2(Request $request, WebsitePage $page): \Illuminate\Http\RedirectResponse
    {
        $url = route('admin.website-pages.builder-v2.edit', ['website_page' => $page->id]);
        if ($page->module_name) {
            $url .= '?module='.rawurlencode((string) $page->module_name);
        }
        $wizardQ = $this->websitePagesIndexQuery($request);
        if ($wizardQ !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($wizardQ);
        }

        return redirect($url);
    }

    /**
     * Redirect to edit form (resource has no dedicated show view).
     * Bij module-pagina: ?module= meegeven zodat binding uit module-DB laadt.
     */
    public function show(WebsitePage $website_page)
    {
        $url = route('admin.website-pages.builder-v2.edit', $website_page);
        if ($website_page->module_name) {
            $url .= '?module='.rawurlencode($website_page->module_name);
        }

        return redirect($url);
    }

    public function edit(Request $request, WebsitePage $website_page)
    {
        $this->ensureSuperAdmin();
        // Zorg dat bij een module-pagina altijd ?module= in de URL staat, zodat route binding de pagina uit de module-DB laadt (anders toont de select geen opgeslagen template_id).
        if ($website_page->module_name && trim((string) request()->query('module')) !== trim((string) $website_page->module_name)) {
            $url = route('admin.website-pages.edit', ['website_page' => $website_page->id]).'?module='.rawurlencode($website_page->module_name);
            $wizardQ = $this->websitePagesIndexQuery($request);
            if ($wizardQ !== []) {
                $url .= '&'.http_build_query($wizardQ);
            }

            return redirect($url);
        }
        $installedModules = $this->moduleManager->getInstalledModules();
        $themes = FrontendTheme::orderBy('slug')->get();
        $themeFormContext = $this->websitePageThemeFormContext($request, $website_page);
        $defaultTheme = $themeFormContext['defaultTheme'];
        $moduleThemes = $this->getModuleThemesForForm($installedModules);
        $env = app(\App\Services\EnvService::class);
        $googleMapsApiKey = $env->getGoogleMapsApiKey();
        $googleMapsMapId = $env->getGoogleMapsMapId();
        $homeSections = $website_page->getHomeSections();
        $includeTemplateIds = [];
        foreach ($homeSections['section_order'] ?? [] as $sectionKey) {
            $base = is_string($sectionKey) ? preg_replace('/_\d+$/', '', $sectionKey) : '';
            if ($base === 'email_template') {
                $tid = $homeSections[$sectionKey]['template_id'] ?? null;
                if ($tid !== null && $tid !== '') {
                    $includeTemplateIds[] = (int) $tid;
                }
            }
        }
        // Hoofdlijst altijd uit standaard-DB (waar templates staan). Bij module-pagina: opgeslagen template(s) uit module-DB toevoegen zodat ze geselecteerd kunnen worden.
        $includeFromConnection = null;
        $moduleName = $website_page->module_name;
        if ($moduleName && $this->moduleDb->supportsModuleDatabases()) {
            $connName = $this->moduleDb->getModuleConnectionName($moduleName);
            if (Config::has("database.connections.{$connName}")) {
                $includeFromConnection = $connName;
            }
        }
        $emailTemplates = $this->getEmailTemplatesForWebsiteForm(null, array_unique($includeTemplateIds), $includeFromConnection);
        $emailTemplateSelectedIds = [];
        $rawSections = $website_page->home_sections ?? [];
        foreach (($rawSections['section_order'] ?? $homeSections['section_order'] ?? []) as $sectionKey) {
            if (! is_string($sectionKey)) {
                continue;
            }
            $base = preg_replace('/_\d+$/', '', $sectionKey);
            if ($base === 'email_template') {
                $tid = $rawSections[$sectionKey]['template_id'] ?? $homeSections[$sectionKey]['template_id'] ?? null;
                $emailTemplateSelectedIds[$sectionKey] = $tid !== null && $tid !== '' ? (int) $tid : 0;
            }
        }

        $wizardBackUrl = $this->resolveTenantWizardReturnUrl($request);
        $wizardIndexQuery = $this->websitePagesIndexQuery($request);
        $moduleNameForComponents = $this->moduleNameForWebsiteComponents($website_page->module_name, $request);
        $websiteTenantContext = $this->buildWebsitePageCompanyContext($request, $website_page);

        $isCentralMarketingWelcome = WebsitePage::isCentralMarketingWelcomeSlug((string) $website_page->slug)
            && ($website_page->module_name === null || $website_page->module_name === '');

        $websiteDevPreviewUrl = $this->buildWebsiteDevPreviewUrl($request, $website_page);
        $collapseSectionsByDefault = (bool) preg_match(
            '/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile/i',
            (string) $request->userAgent()
        );

        return view('admin.website-pages.edit', array_merge([
            'page' => $website_page,
            'installedModules' => $installedModules,
            'themes' => $themes,
            'defaultTheme' => $defaultTheme,
            'moduleThemes' => $moduleThemes,
            'googleMapsApiKey' => $googleMapsApiKey,
            'googleMapsMapId' => $googleMapsMapId,
            'emailTemplates' => $emailTemplates,
            'emailTemplateSelectedIds' => $emailTemplateSelectedIds,
            'wizardBackUrl' => $wizardBackUrl,
            'wizardIndexQuery' => $wizardIndexQuery,
            'moduleNameForComponents' => $moduleNameForComponents,
            'tenantThemeSlug' => $this->tenantThemeSlugForWebsiteComponents($request, $website_page),
            'websiteTenantContext' => $websiteTenantContext,
            'isCentralMarketingWelcome' => $isCentralMarketingWelcome,
            'websiteDevPreviewUrl' => $websiteDevPreviewUrl,
            'collapseSectionsByDefault' => $collapseSectionsByDefault,
        ], $themeFormContext));
    }

    /**
     * Standaard modulenaam op "nieuwe pagina": old/query, anders de module van de actieve tenant.
     */
    private function resolveDefaultModuleNameForWebsitePageCreate(Request $request): ?string
    {
        $fromOld = old('module_name');
        if (is_string($fromOld) && trim($fromOld) !== '') {
            return $this->resolveCanonicalModuleName($fromOld);
        }
        $fromQuery = $request->query('module_name') ?? $request->query('module');
        if (is_string($fromQuery) && trim($fromQuery) !== '') {
            return $this->resolveCanonicalModuleName($fromQuery);
        }

        return $this->suggestedModuleNameForTenantWebsitePage($request);
    }

    /**
     * Eerste geïnstalleerde module die aan de tenant hangt (wizard-URL of sidebar).
     */
    private function suggestedModuleNameForTenantWebsitePage(Request $request): ?string
    {
        $companyId = $this->resolveExplicitWizardCompanyId($request)
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        if ($companyId === null) {
            return null;
        }
        $company = Company::query()->find($companyId);
        if ($company === null) {
            return null;
        }

        $linkedLower = $company->modules()
            ->where('modules.installed', true)
            ->where('modules.active', true)
            ->pluck('modules.name')
            ->filter()
            ->map(fn ($n) => strtolower((string) $n))
            ->values();
        if ($linkedLower->isEmpty()) {
            return null;
        }

        foreach ($this->moduleManager->getInstalledModules() as $module) {
            $name = is_object($module) ? $module->getName() : null;
            if (! is_string($name) || $name === '') {
                continue;
            }
            if ($linkedLower->contains(strtolower($name))) {
                return $name;
            }
        }

        $first = $linkedLower->first();

        return is_string($first) && $first !== '' ? $this->resolveCanonicalModuleName($first) : null;
    }

    /**
     * De modulenaam van de "actieve" frontend: de module die het actieve thema gebruikt,
     * anders de eerste actieve module. Null als er geen actieve module is.
     */
    private function getActiveModuleNameForFrontend(?Request $request = null): ?string
    {
        $activeTheme = $request
            ? $this->resolveDefaultThemeForWebsiteAdmin($request, null)
            : $this->websiteBuilder->getActiveTheme();
        if ($activeTheme) {
            $module = Module::where('installed', true)->where('active', true)
                ->where('frontend_theme_id', $activeTheme->id)
                ->first();
            if ($module) {
                return $module->name;
            }
        }
        $first = Module::where('installed', true)->where('active', true)->first();

        return $first ? $first->name : null;
    }

    /**
     * Modulenaam voor het filteren van website-builder componenten (sectie "Componenten").
     * Eerst de opgeslagen pagina-module; anders query/old; anders actieve frontend-module.
     */
    private function moduleNameForWebsiteComponents(?string $pageModuleName, Request $request): ?string
    {
        if ($pageModuleName !== null && trim((string) $pageModuleName) !== '') {
            return $this->resolveCanonicalModuleName($pageModuleName);
        }
        $fromOld = old('module_name');
        if ($fromOld !== null && trim((string) $fromOld) !== '') {
            return $this->resolveCanonicalModuleName($fromOld);
        }
        $q = $request->query('module_name') ?? $request->query('module');
        if ($q !== null && trim((string) $q) !== '') {
            return $this->resolveCanonicalModuleName((string) $q);
        }

        return $this->getActiveModuleNameForFrontend($request);
    }

    /**
     * Map: modulenaam (zoals getName()) => frontend_theme_id.
     * Gebruikt dezelfde case-insensitive lookup als getModuleThemesForForm, voor filter in index.
     */
    private function getModuleThemeIdsByModuleName(): \Illuminate\Support\Collection
    {
        $installedModules = $this->moduleManager->getInstalledModules();
        $ids = collect();
        foreach ($installedModules as $module) {
            $name = is_object($module) ? $module->getName() : ($module['name'] ?? null);
            if ($name === null || $name === '') {
                continue;
            }
            $name = (string) $name;
            $moduleModel = Module::where('installed', true)
                ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                ->first();
            if ($moduleModel !== null) {
                $ids->put(strtolower($name), $moduleModel->frontend_theme_id);
            }
        }

        return $ids;
    }

    /**
     * Map: modulenaam (zoals getName()) => Module model met theme.
     * Gebruikt case-insensitive lookup op modules.name zodat we dezelfde rij vinden als bij opslaan.
     */
    private function getModuleThemesForForm(array $installedModules): \Illuminate\Support\Collection
    {
        $moduleThemes = collect();
        foreach ($installedModules as $module) {
            $name = is_object($module) ? $module->getName() : ($module['name'] ?? null);
            if ($name === null || $name === '') {
                continue;
            }
            $name = (string) $name;
            $moduleModel = Module::where('installed', true)
                ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                ->with('theme')
                ->first();
            if ($moduleModel) {
                $moduleThemes->put($name, $moduleModel);
            }
        }

        return $moduleThemes;
    }

    /**
     * JSON: default_blocks voor het thema van de gekozen module (of actief thema bij geen module).
     * Gebruikt bij create/edit om de vaste blokken van het thema in te laden.
     */
    public function themeBlocks(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();
        $moduleName = $request->query('module_name');
        $theme = null;
        if ($moduleName) {
            $module = Module::where('name', $moduleName)->where('installed', true)->first();
            if ($module && $module->frontend_theme_id) {
                $theme = FrontendTheme::find($module->frontend_theme_id);
            }
        }
        if (! $theme) {
            $theme = $this->resolveDefaultThemeForWebsiteAdmin($request, null);
        }
        $blocks = $theme && $theme->default_blocks ? $theme->default_blocks : [];

        return response()->json(['blocks' => $blocks, 'theme_slug' => $theme ? $theme->slug : null]);
    }

    /**
     * Genereer SEO/GEO-teksten (Google + AI-zoekresultaten) voor pagina-informatie en optioneel hero-sectie.
     */
    public function generateSeoContent(Request $request, WebsitePageSeoGeneratorService $seoGenerator): JsonResponse
    {
        $this->ensureSuperAdmin();
        $valid = $request->validate([
            'title' => 'nullable|string|max:255',
            'page_type' => 'nullable|string|in:home,about,contact,custom,module',
            'module_name' => 'nullable|string|max:255',
            'slug' => 'nullable|string|max:255',
            'company_id' => 'nullable|integer',
            'include_sections' => 'nullable|boolean',
            'page_content' => 'nullable|string|max:20000',
            'home_sections' => 'nullable|array',
        ]);

        $moduleName = isset($valid['module_name']) && $valid['module_name'] !== ''
            ? $this->resolveCanonicalModuleName($valid['module_name'])
            : null;
        $branding = $this->websiteBuilder->getSiteBranding($moduleName);

        $companyId = $valid['company_id']
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        $companyName = null;
        if ($companyId !== null && is_numeric($companyId)) {
            $company = Company::find((int) $companyId);
            $companyName = $company?->name;
        }

        $moduleDisplayName = null;
        if ($moduleName) {
            foreach ($this->moduleManager->getInstalledModules() as $module) {
                if ($module->getName() === $moduleName) {
                    $moduleDisplayName = $module->getDisplayName();
                    break;
                }
            }
        }

        $result = $seoGenerator->generate([
            'title' => $valid['title'] ?? '',
            'page_type' => $valid['page_type'] ?? 'custom',
            'module_name' => $moduleName,
            'module_display_name' => $moduleDisplayName,
            'slug' => $valid['slug'] ?? '',
            'site_name' => $branding['site_name'] ?? config('app.name'),
            'site_description' => $branding['site_description'] ?? '',
            'company_name' => $companyName,
            'include_sections' => $request->boolean('include_sections', true),
            'page_content' => $valid['page_content'] ?? '',
            'home_sections' => is_array($valid['home_sections'] ?? null) ? $valid['home_sections'] : [],
        ]);

        return response()->json([
            'ok' => true,
            'data' => $result,
        ]);
    }

    /**
     * Genereer een sectie-afbeelding (bijv. tekstblok) via OpenAI en sla die op in de website-media.
     */
    public function generateSectionImage(Request $request, \App\Services\WebsiteAiGeneratorService $aiGenerator): JsonResponse
    {
        $this->ensureSuperAdmin();
        @set_time_limit(180);

        $valid = $request->validate([
            'prompt' => 'nullable|string|max:2000',
            'content' => 'nullable|string|max:4000',
            'page_title' => 'nullable|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'company_id' => 'nullable|integer',
        ]);

        $companyName = trim((string) ($valid['company_name'] ?? ''));
        $companyId = isset($valid['company_id']) && is_numeric($valid['company_id'])
            ? (int) $valid['company_id']
            : $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        if ($companyName === '' && $companyId) {
            $companyName = (string) (Company::query()->find($companyId)?->name ?? '');
        }
        if ($companyName === '') {
            $companyName = 'een Nederlands bedrijf';
        }

        $prompt = trim((string) ($valid['prompt'] ?? ''));
        if ($prompt === '') {
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($valid['content'] ?? ''))) ?? '');
            $plain = mb_substr($plain, 0, 400);
            $prompt = 'Photorealistic photograph for a professional Dutch company website text section about '.$companyName.'. ';
            $prompt .= $plain !== '' ? $plain.' ' : '';
            $prompt .= 'No text, no logos, no watermarks. Cinematic lighting, 35mm, natural colors.';
        }

        $url = $aiGenerator->generateAndStoreWebsiteImage(
            $prompt,
            \Illuminate\Support\Str::slug($companyName) ?: 'site',
            \Illuminate\Support\Str::slug((string) ($valid['page_title'] ?? 'section')) ?: 'section'
        );
        if ($url === null) {
            return response()->json([
                'ok' => false,
                'message' => __('Afbeelding genereren mislukt. Controleer of er een OpenAI-sleutel is ingesteld.'),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'url' => $url,
        ]);
    }

    /**
     * Genereer en sla SEO-titels, meta-omschrijvingen en hero-teksten op voor alle pagina's in de huidige admin-lijst.
     */
    public function generateSeoForAllPages(Request $request, WebsitePageSeoGeneratorService $seoGenerator): RedirectResponse
    {
        $this->ensureSuperAdmin();
        @set_time_limit(600);

        $indexQuery = $this->websitePagesIndexQuery($request);
        $pages = $this->loadWebsitePagesForCurrentAdminContext($request);
        if ($pages->isEmpty()) {
            return redirect()
                ->route('admin.website-pages.index', $indexQuery)
                ->with('error', __("Geen pagina's om SEO-teksten voor te genereren."));
        }

        $updated = 0;
        $failed = [];
        foreach ($pages as $page) {
            if (! $page instanceof WebsitePage) {
                continue;
            }
            try {
                if ($this->applyGeneratedSeoToWebsitePage($page, $seoGenerator)) {
                    $updated++;
                }
            } catch (\Throwable $e) {
                $label = trim((string) ($page->title ?: $page->slug));
                $failed[] = $label !== '' ? $label : '#'.$page->id;
                \Log::warning('Bulk SEO generate failed', [
                    'page_id' => $page->id,
                    'slug' => $page->slug,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $msg = $updated === 1
            ? __('SEO-teksten gegenereerd voor 1 pagina.')
            : __("SEO-teksten gegenereerd voor :count pagina's.", ['count' => $updated]);
        if ($failed !== []) {
            $msg .= ' '.__('Mislukt: :pages.', ['pages' => implode(', ', $failed)]);
        }

        return redirect()
            ->route('admin.website-pages.index', array_merge($indexQuery, ['saved' => 1]))
            ->with('success', $msg);
    }

    private function applyGeneratedSeoToWebsitePage(
        WebsitePage $page,
        WebsitePageSeoGeneratorService $seoGenerator
    ): bool {
        $homeSections = is_array($page->home_sections) ? $page->home_sections : [];
        $pageContent = trim(
            $seoGenerator->extractTextFromHomeSections($homeSections)
            ."\n\n"
            .$seoGenerator->normalizePageContent(['page_content' => (string) ($page->content ?? '')])
        );

        $moduleName = $page->module_name
            ? $this->resolveCanonicalModuleName($page->module_name)
            : null;
        $branding = $this->websiteBuilder->getSiteBrandingForWebsitePage($page);
        $companyId = $page->company_id;
        $companyName = null;
        if ($companyId !== null && $companyId !== '' && is_numeric($companyId)) {
            $companyName = Company::query()->find((int) $companyId)?->name;
        }

        $moduleDisplayName = null;
        if ($moduleName) {
            foreach ($this->moduleManager->getInstalledModules() as $module) {
                if ($module->getName() === $moduleName) {
                    $moduleDisplayName = $module->getDisplayName();
                    break;
                }
            }
        }

        $result = $seoGenerator->generate([
            'title' => (string) ($page->title ?? ''),
            'page_type' => (string) ($page->page_type ?? 'custom'),
            'module_name' => $moduleName,
            'module_display_name' => $moduleDisplayName,
            'slug' => (string) ($page->slug ?? ''),
            'site_name' => $branding['site_name'] ?? config('app.name'),
            'site_description' => $branding['site_description'] ?? '',
            'company_name' => $companyName,
            'include_sections' => true,
            'page_content' => $pageContent,
            'home_sections' => $homeSections,
        ]);

        $title = trim((string) ($result['title'] ?? ''));
        $meta = trim((string) ($result['meta_description'] ?? ''));
        if ($title === '' && $meta === '') {
            return false;
        }

        $data = [];
        if ($title !== '') {
            $data['title'] = $title;
        }
        if ($meta !== '') {
            $data['meta_description'] = $meta;
        }

        $conn = $page->getConnectionName() ?: (string) config('database.default');
        if ($this->websitePagesTableHasColumn($conn, 'menu_title')
            && trim((string) ($page->menu_title ?? '')) === '') {
            $data['menu_title'] = $page->publicNavLabel();
        }

        $hero = is_array($result['sections']['hero'] ?? null) ? $result['sections']['hero'] : [];
        $updatedSections = $hero !== []
            ? $seoGenerator->applyHeroToHomeSections($homeSections, $hero)
            : null;
        if (is_array($updatedSections)) {
            $data['home_sections'] = $updatedSections;
        }

        if ($data === []) {
            return false;
        }

        $page->fill($data);
        $page->save();

        return true;
    }

    /**
     * HTML voor één sectiekaart (hero, stats, why_nexa, features, cta).
     * Gebruikt wanneer een sectie is verwijderd en opnieuw toegevoegd moet kunnen worden.
     */
    public function sectionCardHtml(Request $request)
    {
        $this->ensureSuperAdmin();
        $valid = $request->validate([
            'type' => 'required|string|in:hero,stats,why_nexa,features,cta,carousel,cards_ronde_hoeken,featured_services,email_template,text_block',
            'theme' => 'nullable|string|max:64',
        ]);
        $type = $valid['type'];
        $theme = $request->input('theme', 'modern');
        $defaults = WebsitePage::defaultHomeSectionsForTheme($theme);
        $sections = [
            'section_order' => [$type],
            'visibility' => $defaults['visibility'] ?? [],
            'hero' => $defaults['hero'] ?? [],
            'stats' => $defaults['stats'] ?? ['items' => [['value' => '', 'label' => ''], ['value' => '', 'label' => ''], ['value' => '', 'label' => ''], ['value' => '', 'label' => '']], 'background' => '', 'background_image' => ''],
            'why_nexa' => $defaults['why_nexa'] ?? [],
            'features' => $defaults['features'] ?? [],
            'cta' => $defaults['cta'] ?? [],
            'carousel' => $defaults['carousel'] ?? ['items' => []],
            'cards_ronde_hoeken' => $defaults['cards_ronde_hoeken'] ?? ['cards_per_row' => 4, 'items' => [['image_url' => '', 'text' => '', 'font_size' => 14, 'font_style' => 'normal', 'card_size' => 'normal', 'text_align' => 'left', 'image_padding' => 2, 'image_bg_color' => '', 'text_color' => '']]],
            'featured_services' => $defaults['featured_services'] ?? ['title' => 'Diensten', 'subtitle' => 'Onze diensten in het kort.', 'title_font_size_px' => 24, 'subtitle_font_size_px' => 18, 'item_title_font_size_px' => 18, 'item_description_font_size_px' => 14, 'blocks_per_row' => 3, 'blocks_row_width_percent' => 100, 'block_size' => 'medium', 'block_align' => 'center', 'icon_size' => 'medium', 'icon_align' => 'center', 'card_bg_color' => '', 'animation_speed' => 'slow', 'items' => [['icon' => 'briefcase', 'title' => '', 'description' => ''], ['icon' => 'cog-6-tooth', 'title' => '', 'description' => ''], ['icon' => 'user-group', 'title' => '', 'description' => '']]],
            'email_template' => $defaults['email_template'] ?? ['title' => 'Informatie aanvragen', 'template_id' => null],
            'text_block' => $defaults['text_block'] ?? ['content' => '', 'alignment' => 'left', 'side_component_key' => '', 'side_template_id' => null, 'image_url' => '', 'width_percent' => 100],
            'footer' => $defaults['footer'] ?? [],
            'copyright' => $defaults['copyright'] ?? '',
        ];
        $emailTemplates = $this->getEmailTemplatesForWebsiteForm();
        $html = view('admin.website-pages.partials.home-sections', [
            'homeSections' => $sections,
            'themeSlug' => $theme,
            'isNonHomePage' => false,
            'sectionCardOnly' => true,
            'emailTemplates' => $emailTemplates,
        ])->render();

        // Eerste .home-section-card extraheren (bij sectionCardOnly rendert de partial precies één kaart)
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="section-card-wrapper">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $sortable = $xpath->query("//*[@id='home-sections-sortable']")->item(0);
        $card = null;
        if ($sortable) {
            foreach ($sortable->childNodes as $child) {
                if ($child->nodeType !== \XML_ELEMENT_NODE) {
                    continue;
                }
                $class = $child->getAttribute('class') ?? '';
                if (str_contains($class, 'home-section-card') && str_contains($class, 'kt-card')) {
                    $card = $child;
                    break;
                }
            }
        }
        $cardHtml = $card ? $dom->saveHTML($card) : '';

        return response($cardHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * HTML voor één frontend-componentkaart (component:taxi.boekingsmodule, enz.).
     * Gebruikt bij "Sectie toevoegen" wanneer er nog geen kaart van dat type op de pagina staat.
     */
    public function componentSectionCardHtml(Request $request)
    {
        $this->ensureSuperAdmin();
        $raw = trim((string) $request->query('component', ''));
        if ($raw === '') {
            abort(400);
        }
        if (str_starts_with(strtolower($raw), 'component:')) {
            $raw = (string) preg_replace('/^component:+/i', '', $raw);
        }
        $componentService = app(FrontendComponentService::class);
        $comp = $componentService->getById($raw);
        if (! $comp) {
            abort(404);
        }
        $canonicalId = trim((string) ($comp->id ?? $raw));
        $sectionKey = 'component:'.$canonicalId;

        $theme = $request->input('theme', 'modern');
        $emailTemplates = $this->getEmailTemplatesForWebsiteForm();

        $moduleName = $request->query('module_name');
        $moduleNameForUploads = null;
        if (is_string($moduleName) && trim($moduleName) !== '') {
            $moduleNameForUploads = trim($moduleName);
        }

        $companyIdRaw = $request->query('company_id');
        $websitePageCompanyId = ($companyIdRaw !== null && $companyIdRaw !== '' && is_numeric($companyIdRaw))
            ? (int) $companyIdRaw
            : null;

        $homeSections = [
            'section_order' => [$sectionKey],
            $sectionKey => [],
            'visibility' => [],
            'admin_collapsed' => WebsitePage::defaultAdminCollapsedKeys([$sectionKey]),
        ];

        $html = view('admin.website-pages.partials.home-sections', [
            'homeSections' => $homeSections,
            'themeSlug' => $theme,
            'isNonHomePage' => false,
            'sectionCardOnly' => true,
            'emailTemplates' => $emailTemplates,
            'moduleNameForUploads' => $moduleNameForUploads,
            'websitePageCompanyId' => $websitePageCompanyId,
        ])->render();

        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="section-card-wrapper">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $sortable = $xpath->query("//*[@id='home-sections-sortable']")->item(0);
        $card = null;
        if ($sortable) {
            foreach ($sortable->childNodes as $child) {
                if ($child->nodeType !== \XML_ELEMENT_NODE) {
                    continue;
                }
                $class = $child->getAttribute('class') ?? '';
                if (str_contains($class, 'home-section-card') && str_contains($class, 'kt-card')) {
                    $card = $child;
                    break;
                }
            }
        }
        $cardHtml = $card ? $dom->saveHTML($card) : '';

        return response($cardHtml, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Live frontend-voorbeeld van één sectie of component (builder palette preview popup).
     */
    public function blockPreview(Request $request): View
    {
        $this->ensureSuperAdmin();
        $valid = $request->validate([
            'kind' => 'required|string|in:section,component',
            'type' => 'nullable|string|max:64',
            'component' => 'nullable|string|max:120',
            'theme' => 'nullable|string|max:64',
            'dark' => 'nullable|boolean',
        ]);

        $previewDark = $request->boolean('dark');
        $themeSlug = trim((string) ($valid['theme'] ?? 'modern')) ?: 'modern';
        $theme = FrontendTheme::query()->where('slug', $themeSlug)->where('is_active', true)->first()
            ?? $this->websiteBuilder->getActiveTheme();
        $themeSlug = $theme?->slug ?? $themeSlug;
        $previewCompanyId = (int) ($request->query('tenant_company') ?: session('selected_tenant') ?: 0);
        $previewCompany = $previewCompanyId > 0 ? Company::query()->find($previewCompanyId) : null;
        $themeSettings = $theme ? $theme->getSettings($previewCompany) : [];

        $defaults = WebsitePage::defaultHomeSectionsForTheme($themeSlug);
        $label = 'Voorbeeld';
        $sectionKey = '';

        if (($valid['kind'] ?? '') === 'section') {
            $type = trim((string) ($valid['type'] ?? ''));
            $allowed = ['hero', 'stats', 'why_nexa', 'features', 'cta', 'carousel', 'cards_ronde_hoeken', 'featured_services', 'email_template', 'text_block'];
            if (! in_array($type, $allowed, true)) {
                abort(404);
            }
            $sectionKey = $type;
            $sectionData = $this->sampleSectionDataForBlockPreview(
                $type,
                is_array($defaults[$type] ?? null) ? $defaults[$type] : []
            );
            $homeSections = array_merge($defaults, [
                'section_order' => [$sectionKey],
                $sectionKey => $sectionData,
                'visibility' => array_merge(
                    is_array($defaults['visibility'] ?? null) ? $defaults['visibility'] : [],
                    [$sectionKey => true]
                ),
            ]);
            $catalog = collect(WebsitePage::getAvailableHomeSectionTypesForTheme($themeSlug));
            $label = (string) ($catalog->firstWhere('type', $type)['label'] ?? $type);
        } else {
            $raw = trim((string) ($valid['component'] ?? ''));
            if ($raw === '') {
                abort(400);
            }
            if (str_starts_with(strtolower($raw), 'component:')) {
                $raw = (string) preg_replace('/^component:+/i', '', $raw);
            }
            $componentService = app(FrontendComponentService::class);
            $comp = $componentService->getById($raw);
            if (! $comp) {
                abort(404);
            }
            $canonicalId = trim((string) ($comp->id ?? $raw));
            $label = (string) ($comp->name ?? $canonicalId);

            // E-mailformuliercomponent: render via de werkende email_template-sectie.
            if ($canonicalId === 'website.email_template_section') {
                $sectionKey = 'email_template';
                $sectionData = $this->sampleSectionDataForBlockPreview('email_template', is_array($defaults['email_template'] ?? null) ? $defaults['email_template'] : []);
            } else {
                $sectionKey = 'component:'.$canonicalId;
                $sectionData = $this->sampleComponentDataForBlockPreview($canonicalId, $sectionKey);
            }

            $homeSections = array_merge($defaults, [
                'section_order' => [$sectionKey],
                $sectionKey => $sectionData,
                'visibility' => array_merge(
                    is_array($defaults['visibility'] ?? null) ? $defaults['visibility'] : [],
                    [$sectionKey => true]
                ),
            ]);
        }

        $emailTemplateBySectionKey = WebsitePage::emailTemplatesBySectionKeyForHomeSections($homeSections);
        $env = app(\App\Services\EnvService::class);
        $googleMapsApiKey = trim((string) ($env->getGoogleMapsApiKey() ?? ''));
        $googleMapsMapId = $env->getGoogleMapsMapId() ?? '';

        $previewReviewsCompanyId = GoogleReviewsService::resolveCompanyIdForWebsitePage(null);
        $googleReviews = app(GoogleReviewsService::class)->getReviews($previewReviewsCompanyId);
        $reviewList = is_array($googleReviews['reviews'] ?? null) ? $googleReviews['reviews'] : [];
        if ($reviewList === []) {
            $googleReviews = $this->sampleGoogleReviewsForBlockPreview();
        }

        $jobs = $this->sampleJobsForBlockPreview();

        return view('admin.website-pages.block-preview', [
            'previewLabel' => $label,
            'previewDark' => $previewDark,
            'sectionKey' => $sectionKey,
            'themeSlug' => $themeSlug,
            'themeSettings' => $themeSettings,
            'homeSections' => $homeSections,
            'emailTemplateBySectionKey' => $emailTemplateBySectionKey,
            'jobs' => $jobs,
            'googleReviews' => $googleReviews,
            'googleMapsApiKey' => $googleMapsApiKey,
            'googleMapsMapId' => $googleMapsMapId,
            'page' => null,
            'branding' => ['site_name' => config('app.name'), 'site_description' => ''],
            'loadAtomV2Styles' => $themeSlug === 'atom-v2',
            'errors' => session('errors') ?: new \Illuminate\Support\ViewErrorBag(new \Illuminate\Support\MessageBag),
        ]);
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function sampleSectionDataForBlockPreview(string $type, array $base = []): array
    {
        $img = fn (string $file): string => '/assets/marketing/images/'.$file;

        return match ($type) {
            'hero' => array_merge($base, [
                'title' => 'Mis je ritten aan de telefoon? Laat klanten zelf boeken.',
                'title_highlight' => 'zelf boeken',
                'subtitle' => 'Online boeking, chauffeur-app en contractvervoer in één platform.',
                'cta_primary_text' => 'Neem contact op',
                'cta_primary_url' => '/contact',
                'cta_secondary_text' => 'Bekijk Nexa Taxi',
                'cta_secondary_url' => '/taxi',
                'background_image_url' => $img('hero-nexa-platform.png'),
                'overlay' => true,
            ]),
            'cta' => array_merge($base, [
                'title' => 'Klaar voor meer online boekingen?',
                'subtitle' => 'Plan een korte demo. We laten website, dispatch en chauffeur-app zien.',
                'cta_primary_text' => 'Neem contact op',
                'cta_primary_url' => '/contact',
                'cta_secondary_text' => 'Bekijk prijzen',
                'cta_secondary_url' => '/prijzen',
                'background_image_url' => $img('hero-nexa-platform.png'),
            ]),
            'carousel' => [
                'interval_seconds' => 3,
                'max_height_percent' => 48,
                'items' => [
                    [
                        'image_url' => $img('feature-taxi-booking.png'),
                        'alt' => 'Online taxi boeking',
                        'title' => 'Online taxi boeking',
                        'caption_position' => 'bottom',
                        'caption_animation' => 'rise',
                    ],
                    [
                        'image_url' => $img('feature-chauffeur-app.png'),
                        'alt' => 'Chauffeur-app',
                        'title' => 'Chauffeur-app',
                        'caption_position' => 'bottom',
                        'caption_animation' => 'fade',
                    ],
                    [
                        'image_url' => $img('feature-contract-portal.png'),
                        'alt' => 'Contractportaal',
                        'title' => 'Contractportaal',
                        'caption_position' => 'bottom',
                        'caption_animation' => 'slide_left',
                    ],
                ],
            ],
            'cards_ronde_hoeken' => [
                'cards_per_row' => 3,
                'items' => [
                    [
                        'image_url' => $img('feature-taxi-booking.png'),
                        'text' => '<p><strong>Online boeking</strong><br>Tarieven en ritten op je eigen site.</p>',
                        'font_size' => 15,
                        'font_style' => 'normal',
                        'card_size' => 'normal',
                        'text_align' => 'left',
                        'image_padding' => 2,
                        'image_bg_color' => '',
                        'text_color' => '',
                    ],
                    [
                        'image_url' => $img('feature-chauffeur-app.png'),
                        'text' => '<p><strong>Chauffeur-app</strong><br>Dispatch zonder WhatsApp-chaos.</p>',
                        'font_size' => 15,
                        'font_style' => 'normal',
                        'card_size' => 'normal',
                        'text_align' => 'left',
                        'image_padding' => 2,
                        'image_bg_color' => '',
                        'text_color' => '',
                    ],
                    [
                        'image_url' => $img('feature-website-builder.png'),
                        'text' => '<p><strong>Website builder</strong><br>White-label pagina’s in minuten.</p>',
                        'font_size' => 15,
                        'font_style' => 'normal',
                        'card_size' => 'normal',
                        'text_align' => 'left',
                        'image_padding' => 2,
                        'image_bg_color' => '',
                        'text_color' => '',
                    ],
                ],
            ],
            'featured_services' => array_merge($base, [
                'title' => 'Wat Nexa vandaag kan',
                'subtitle' => 'Drie bouwstenen die taxiondernemers direct herkennen.',
                'animation_speed' => 'slow',
                'items' => [
                    ['icon' => 'truck', 'title' => 'Online boeking', 'description' => 'Klanten boeken zelf; jij mist minder telefoonritten.'],
                    ['icon' => 'device-phone-mobile', 'title' => 'Chauffeur-app', 'description' => 'Inbox, accept/decline en statusupdates in één PWA.'],
                    ['icon' => 'user-group', 'title' => 'Contractvervoer', 'description' => 'Schoolroutes, afmeldingen en maandfacturatie.'],
                ],
            ]),
            'email_template' => [
                'title' => 'Plan een gesprek',
                'template_id' => app(\App\Services\NexaContactAanvraagEmailTemplateService::class)->ensureExists()->id,
            ],
            'text_block' => array_merge($base, [
                'content' => '<h2>Voorbeeld tekstblok</h2><p>Hier komt je eigen content: uitleg, USP’s of een korte intro. Rechts of links kun je later een afbeelding of formulier koppelen.</p><ul><li>White-label per klant</li><li>Website + boeking + chauffeur-app</li><li>Optioneel contractvervoer</li></ul>',
                'alignment' => 'left',
                'image_url' => $img('feature-website-builder.png'),
                'width_percent' => 100,
            ]),
            'stats' => array_merge($base !== [] ? $base : [], [
                'items' => [
                    ['value' => '100+', 'label' => 'Tevreden klanten', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'],
                    ['value' => '10+', 'label' => 'Jaar ervaring', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'],
                    ['value' => '24/7', 'label' => 'Bereikbaar', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'],
                    ['value' => '98%', 'label' => 'Aanbevolen', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'],
                ],
            ]),
            'why_nexa' => array_merge($base, [
                'title' => 'Waarom ondernemers voor NEXA kiezen',
                'subtitle' => 'Minder telefoonchaos, meer boekingen — white-label en klaar om te groeien.',
            ]),
            'features' => array_merge($base, [
                'section_title' => 'Wat de SaaS vandaag kan',
                'items' => [
                    [
                        'title' => 'Nexa Taxi',
                        'description' => 'Website-boeking, tarieven, ritten, chauffeur-dispatch en klantportaal.',
                        'icon' => 'truck',
                        'icon_size' => 'medium',
                        'icon_align' => 'center',
                    ],
                    [
                        'title' => 'Contractvervoer',
                        'description' => 'Schoolroutes, ouderportaal en afmeldingen zonder Excel.',
                        'icon' => 'user-group',
                        'icon_size' => 'medium',
                        'icon_align' => 'center',
                    ],
                    [
                        'title' => 'Website builder',
                        'description' => 'Pagina’s, hero’s en componenten — live in jouw merkkleuren.',
                        'icon' => 'color-swatch',
                        'icon_size' => 'medium',
                        'icon_align' => 'center',
                    ],
                ],
            ]),
            default => $base,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleComponentDataForBlockPreview(string $canonicalId, string $sectionKey): array
    {
        $img = fn (string $file): string => '/assets/marketing/images/'.$file;

        if ($canonicalId === 'website.comparison_table') {
            return app(\App\Services\CentralWelcomePageService::class)->comparisonTableSample();
        }
        if ($canonicalId === 'website.pricing_packages' || $sectionKey === \App\Services\NexaPricingService::PACKAGES_SECTION_KEY) {
            return app(\App\Services\NexaPricingService::class)->sectionPayload();
        }
        if ($canonicalId === 'website.screenshot_gallery') {
            return [
                'title' => 'Feature-visuals',
                'subtitle' => 'Boeking, chauffeur-app en contractportaal — zoals klanten het zien.',
                'layout' => 'grid',
                'items' => [
                    ['image_url' => $img('feature-taxi-booking.png'), 'caption' => 'Online taxi boeking', 'alt' => 'Online taxi boeking', 'crop' => 'none', 'url' => '/taxi'],
                    ['image_url' => $img('feature-chauffeur-app.png'), 'caption' => 'Chauffeur-app', 'alt' => 'Chauffeur-app', 'crop' => 'phone'],
                    ['image_url' => $img('feature-contract-portal.png'), 'caption' => 'Contractportaal', 'alt' => 'Contractportaal', 'crop' => 'portal'],
                ],
            ];
        }
        if ($canonicalId === 'website.nexa_modules_overview') {
            return [
                'eyebrow' => 'Onze modules',
                'title' => 'Taxi eerst — de rest groeit mee',
                'subtitle' => 'Elke module werkt standalone of in combinatie.',
                'width_percent' => 100,
                'items' => [
                    [
                        'name' => 'NEXA Taxi',
                        'description' => 'Online boeking, ritten, chauffeur-app, tarieven en facturatie.',
                        'features' => ['Website-boekingsmodule', 'Chauffeur-app', 'Klantportaal'],
                        'badge' => 'Beschikbaar',
                        'badge_variant' => 'available',
                        'icon' => 'truck',
                        'url' => '/taxi',
                    ],
                    [
                        'name' => 'Contractvervoer',
                        'description' => 'Schoolroutes, planning en ouderportaal.',
                        'features' => ['Vaste routes', 'Afmeldingen', 'Maandfacturatie'],
                        'badge' => 'Beschikbaar',
                        'badge_variant' => 'available',
                        'icon' => 'user-group',
                        'url' => '/contractvervoer',
                    ],
                    [
                        'name' => 'NEXA Garage',
                        'description' => 'Werkplaatsbeheer voor garages en autobedrijven.',
                        'features' => ['Werkorders', 'Voertuighistorie', 'Onderdelen'],
                        'badge' => 'Binnenkort',
                        'badge_variant' => 'soon',
                        'icon' => 'cog-6-tooth',
                        'url' => '',
                    ],
                ],
            ];
        }
        if (in_array($canonicalId, ['website.google_reviews', 'nexa.google_reviews'], true)) {
            return [
                'section_title' => 'Wat anderen zeggen',
                'section_background' => '',
            ];
        }
        if (in_array($canonicalId, ['taxi.boekingsmodule', 'taxi.boekingsmodule_v2', 'taxi.algemene_boekingsmodule', 'taxiroyaal.boekingsmodule'], true)) {
            $config = app(NexaTaxiBookingPricingService::class)->getDefaultSectionConfig();
            $config['style'] = is_array($config['style'] ?? null) ? $config['style'] : [];
            $config['style']['border_radius'] = 16;

            return $config;
        }
        if ($canonicalId === 'taxi.tarieven' || $canonicalId === 'taxiroyaal.tarieven') {
            return $this->normalizeNexaTaxiTarievenSection([]);
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleGoogleReviewsForBlockPreview(): array
    {
        return [
            'place_name' => 'NEXA Taxi',
            'rating' => 4.8,
            'user_rating_count' => 126,
            'section_title' => 'Wat anderen zeggen',
            'write_review_url' => '',
            'reviews' => [
                [
                    'author_name' => 'Lisa de Vries',
                    'rating' => 5,
                    'text' => 'Super makkelijk online geboekt. Chauffeur was op tijd en de app werkte feilloos.',
                    'time' => '2 weken geleden',
                    'profile_photo_url' => '',
                ],
                [
                    'author_name' => 'Mark Jansen',
                    'rating' => 5,
                    'text' => 'Eindelijk geen WhatsApp-gedoe meer met chauffeurs. Dispatch is overzichtelijk.',
                    'time' => 'een maand geleden',
                    'profile_photo_url' => '',
                ],
                [
                    'author_name' => 'Sara Bakker',
                    'rating' => 4,
                    'text' => 'Contractvervoer voor schoolritten is duidelijk. Ouders melden zelf af via het portaal.',
                    'time' => '2 maanden geleden',
                    'profile_photo_url' => '',
                ],
            ],
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function sampleJobsForBlockPreview(): Collection
    {
        $make = static function (string $title, string $company, string $location, string $description, int $min, int $max, int $id): object {
            return new class($title, $company, $location, $description, $min, $max, $id)
            {
                public string $title;

                public string $description;

                public string $location;

                public int $salary_min;

                public int $salary_max;

                public object $company;

                private int $id;

                public function __construct(string $title, string $company, string $location, string $description, int $min, int $max, int $id)
                {
                    $this->title = $title;
                    $this->description = $description;
                    $this->location = $location;
                    $this->salary_min = $min;
                    $this->salary_max = $max;
                    $this->company = (object) ['name' => $company];
                    $this->id = $id;
                }

                public function getRouteKey(): int
                {
                    return $this->id;
                }
            };
        };

        return collect([
            $make('Taxichauffeur (fulltime)', 'Nexa Taxi Amsterdam', 'Amsterdam', 'Rijden met moderne app-dispatch. Dag- en avonddiensten mogelijk.', 2800, 3400, 1),
            $make('Planner contractvervoer', 'Nexa Mobility', 'Utrecht', 'Plan schoolroutes en beheer afmeldingen in het contractportaal.', 3200, 3900, 2),
            $make('Klantenservice taxi', 'Stadstaxi Demo', 'Rotterdam', 'Beantwoord boekingen en help klanten met hun ritten in het portaal.', 2500, 3000, 3),
        ]);
    }

    /**
     * Preview van de pagina met het thema van de module / standaardthema (zoals op de website).
     */
    public function preview(WebsitePage $website_page): View
    {
        $this->ensureSuperAdmin();
        $theme = $this->websiteBuilder->getThemeForPage($website_page);
        $menuPages = $this->websiteBuilder->getActiveMenuPagesForWebsitePage($website_page);
        $branding = $this->websiteBuilder->getSiteBrandingForWebsitePage($website_page);
        $themeSlug = $theme ? $theme->slug : 'modern';
        $themeSettings = $theme ? $theme->getSettings($website_page->company) : [];

        $jobs = collect();
        $isHomePage = $website_page->page_type === 'home' || $website_page->slug === 'home';
        $moduleName = $website_page->module_name ?? null;
        $isSkillmatchingModule = $moduleName !== null && strtolower((string) $moduleName) === 'skillmatching';
        if ($isHomePage && $isSkillmatchingModule) {
            $rotationKey = floor(now()->timestamp / (2 * 3600));
            $jobs = Cache::remember("home_jobs_rotation_{$rotationKey}", 7200, function () {
                if (! ModuleSchemaAvailability::vacanciesTableExists()) {
                    return collect();
                }

                return Vacancy::with(['company', 'category'])
                    ->where('is_active', true)
                    ->where(function ($q) {
                        $q->where(function ($subQ) {
                            $subQ->where('published_at', '<=', now())
                                ->orWhereNull('published_at')
                                ->orWhereNull('publication_date');
                        });
                    })
                    ->orderBy('published_at', 'desc')
                    ->limit(6)
                    ->get();
            });
        }

        $themeHasHomeSections = \App\Models\FrontendTheme::usesHomeSections($themeSlug);
        $useThemeHomeLayout = $themeHasHomeSections && ($website_page->page_type === 'home' || $website_page->slug === 'home' || ! empty($website_page->home_sections));
        // Altijd homeSections doorgeven wanneer de pagina home_sections heeft, zodat footer/visibility op preview werken
        $homeSections = ! empty($website_page->home_sections) ? $website_page->getHomeSections() : [];
        if ($homeSections !== []) {
            $homeSections = $this->websiteBuilder->applyInheritedHomeFooter($homeSections, $website_page);
        }
        // E-mailtemplate per sectie (zelfde logica als frontend WebsitePageController: module-DB bij module-pagina)
        $templateConnection = null;
        $moduleName = $website_page->module_name;
        if ($moduleName && $this->moduleDb->supportsModuleDatabases()) {
            $connName = $this->moduleDb->getModuleConnectionName($moduleName);
            if (Config::has("database.connections.{$connName}")) {
                $templateConnection = $connName;
            }
        }
        $emailTemplateBySectionKey = WebsitePage::emailTemplatesBySectionKeyForHomeSections($homeSections, $templateConnection);
        // Atom v2: laad thema-styles op alle paginatypes (preview) voor dezelfde weergave als home
        $loadAtomV2Styles = ($themeSlug === 'atom-v2');
        // Footer-kaart: Maps API-key/map-id en WhatsApp-widget per tenant uit de instellingen (zelfde bron als frontend)
        $env = app(\App\Services\EnvService::class);
        $googleMapsApiKey = $this->websiteBuilder->resolveGoogleMapsApiKeyForPage($website_page);
        if ($googleMapsApiKey === '') {
            $googleMapsApiKey = trim((string) ($env->getGoogleMapsApiKey() ?? ''));
        }
        $googleMapsMapId = $this->websiteBuilder->resolveGoogleMapsMapIdForPage($website_page);
        if ($googleMapsMapId === '') {
            $googleMapsMapId = $env->getGoogleMapsMapId() ?? '';
        }
        $whatsappWidget = $this->websiteBuilder->resolveWhatsappWidgetForPage($website_page);

        $previewEditUrl = route('admin.website-pages.edit', $website_page);
        if ($website_page->module_name) {
            $previewEditUrl .= '?module='.rawurlencode($website_page->module_name);
        }
        $previewReviewsCompanyId = GoogleReviewsService::resolveCompanyIdForWebsitePage($website_page);
        $googleReviews = $useThemeHomeLayout
            ? app(GoogleReviewsService::class)->getReviews($previewReviewsCompanyId)
            : [];

        $structuredDataGraph = app(WebsiteStructuredDataService::class)->buildForRenderedPage(
            $website_page,
            $branding,
            is_array($homeSections) && $homeSections !== [] ? $homeSections : null,
        );

        $seoCompanyId = $website_page->company_id ? (int) $website_page->company_id : \App\Models\GeneralSetting::resolveScopeCompanyId();
        $seoTracking = app(GoogleSeoSettingsService::class)->trackingConfigForCompany($seoCompanyId);

        return view('frontend.website.page', [
            'page' => $website_page,
            'theme' => $theme,
            'themeSlug' => $themeSlug,
            'themeSettings' => $themeSettings,
            'menuPages' => $menuPages,
            'branding' => $branding,
            'showContactForm' => $website_page->page_type === 'contact',
            'isPreview' => true,
            'previewPageInactive' => ! $website_page->is_active,
            'previewEditUrl' => $previewEditUrl,
            'jobs' => $jobs,
            'useModernHomeLayout' => $useThemeHomeLayout,
            'homeSections' => $homeSections,
            'emailTemplateBySectionKey' => $emailTemplateBySectionKey,
            'loadAtomV2Styles' => $loadAtomV2Styles,
            'googleMapsApiKey' => $googleMapsApiKey,
            'googleMapsMapId' => $googleMapsMapId,
            'googleReviews' => $googleReviews,
            'whatsappWidget' => $whatsappWidget,
            'structuredDataGraph' => $structuredDataGraph,
            'seoTracking' => $seoTracking,
        ]);
    }

    public function update(Request $request, WebsitePage $website_page)
    {
        $this->ensureSuperAdmin();
        $this->hydrateWebsitePageWizardParamsFromSession($request);
        $moduleName = $this->resolveCanonicalModuleName($request->input('module_name'));
        // Zelfde DB als route-binding (module-DB vs hoofddatabase). Request-module_name kan afwijken;
        // dan gold hasColumn/validatie voor de verkeerde connection en werd company_id niet opgeslagen.
        $usesModuleDatabase = $this->websitePageUsesSeparateModuleDatabase($website_page, $moduleName);
        $connection = $usesModuleDatabase ? $website_page->getConnectionName() : null;
        $slugRule = $this->buildSlugUniqueRule(
            $connection,
            $moduleName,
            (int) $website_page->id,
            $this->resolveCompanyIdForWebsitePageSlugRule($request, $website_page)
        );
        $companyIdRules = $this->websitePageCompanyIdValidationRules($request, $website_page, $connection);
        $data = $request->validate(array_merge([
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9\-]+$/',
                $slugRule,
            ],
            'title' => 'required|string|max:255',
            'menu_title' => 'nullable|string|max:80',
            'content' => 'nullable|string',
            'meta_description' => 'nullable|string|max:500',
            'page_type' => 'required|in:home,about,contact,custom,module',
            'module_name' => 'nullable|string|max:255',
            'frontend_theme_id' => 'nullable|integer|exists:frontend_themes,id',
            'is_active' => 'boolean',
            'show_in_menu' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ], $companyIdRules), [
            'slug.unique' => __('Deze slug wordt al gebruikt voor dit bedrijf binnen deze module. Kies een andere slug.'),
            'company_id.required' => __('Kies een bedrijf waaraan deze pagina wordt gekoppeld.'),
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $table = $website_page->getTable();
        // Altijd het connection van het opgeloste model (route binding), niet afgeleid van module_name in de request.
        $connForSchema = $website_page->getConnection()->getName();
        // show_in_menu: requestHasInput i.p.v. has() — "0" moet meetellen.
        $showInMenuValue = $this->requestHasInput($request, 'show_in_menu')
            ? $request->boolean('show_in_menu')
            : (bool) $website_page->getAttribute('show_in_menu');
        if (! $this->websitePagesTableHasColumn($connForSchema, 'show_in_menu')) {
            unset($data['show_in_menu']);
        } else {
            $data['show_in_menu'] = $showInMenuValue;
        }
        $this->ensureWebsitePagesSortOrderColumn($connForSchema);
        if (! $this->websitePagesTableHasColumn($connForSchema, 'sort_order')) {
            unset($data['sort_order']);
        } else {
            $data['sort_order'] = $this->resolveWebsitePageSortOrderForSave($request, $website_page);
        }
        $data['module_name'] = $moduleName;
        if (WebsitePage::isCentralMarketingWelcomeSlug((string) $website_page->slug)
            && ($website_page->module_name === null || $website_page->module_name === '')) {
            $data['slug'] = WebsitePage::CENTRAL_WELCOME_SLUG;
            $data['module_name'] = null;
            $data['page_type'] = 'custom';
            if (\Illuminate\Support\Facades\Schema::connection($connForSchema)->hasColumn($table, 'company_id')) {
                $data['company_id'] = null;
            }
        }
        $this->mergeCompanyIdIntoWebsitePageSaveData($data, $request, $connForSchema, $website_page);
        $this->mergeMenuTitleIntoWebsitePageSaveData($data, $connForSchema, $website_page);
        $activeTheme = $this->resolveThemeModelForWebsitePageSave($request, $data, $moduleName);
        $resolvedThemeId = $activeTheme ? (int) $activeTheme->id : null;
        if ($this->websitePagesTableHasColumn($connForSchema, 'frontend_theme_id')) {
            $data['frontend_theme_id'] = $resolvedThemeId;
        } else {
            unset($data['frontend_theme_id']);
        }
        $themeSlug = $activeTheme ? ($activeTheme->slug ?? 'modern') : 'modern';
        // home_sections niet meenemen in validate() om BadRequestException te voorkomen (ParameterBag verwacht array;
        // bij PUT kan de structuur anders zijn). We halen het veilig op en normaliseren zelf.
        $input = $this->getHomeSectionsInput($request);
        if (! is_array($input)) {
            $input = [];
        }
        if (config('app.debug')) {
            \Illuminate\Support\Facades\Log::debug('WebsitePage update: home_sections keys', [
                'keys' => array_keys($input),
                'has_cards' => isset($input['cards_ronde_hoeken']),
                'cards_items' => isset($input['cards_ronde_hoeken']['items']) ? count($input['cards_ronde_hoeken']['items']) : 0,
            ]);
        }
        // Als de request helemaal geen home_sections bevat (bijv. request bag leeg), bestaande niet overschrijven
        if (empty($input) && ! empty($website_page->home_sections)) {
            $input = $website_page->getHomeSections();
        }
        // Altijd _section_order uit de request laten voorgaan (staat bovenaan form, wordt door JS bijgewerkt bij verwijderen/sorteren).
        // Zo blijft een verwijderde sectie ook weg als home_sections door max_input_vars werd afgekapt of leeg was.
        $fallbackOrder = $request->input('_section_order');
        if ((! is_string($fallbackOrder) || trim($fallbackOrder) === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsed);
            $fallbackOrder = $parsed['_section_order'] ?? null;
        }
        if (is_string($fallbackOrder) && trim($fallbackOrder) !== '') {
            $input['section_order'] = trim($fallbackOrder);
        }
        $orderInput = $input['section_order'] ?? null;
        $orderIsEmpty = $orderInput === null || $orderInput === ''
            || (is_array($orderInput) && empty(array_filter($orderInput)))
            || (is_string($orderInput) && trim((string) $orderInput) === '');
        if ($orderIsEmpty && $website_page->page_type === 'home') {
            $existing = $website_page->getHomeSections();
            $input['section_order'] = $existing['section_order'] ?? WebsitePage::defaultHomeSectionsForTheme($themeSlug)['section_order'];
        }
        if ($orderIsEmpty && $website_page->page_type !== 'home') {
            $existing = $website_page->getHomeSections();
            $input['section_order'] = $existing['section_order'] ?? WebsitePage::defaultPageSectionsForNonHome($themeSlug)['section_order'];
        }
        // Tekstblok-content kan ontbreken in de request (bijv. max_input_vars of async WYSIWYG-sync): neem bestaande content over
        $rawStoredHomeSections = is_array($website_page->home_sections) ? $website_page->home_sections : [];
        $existingSections = $website_page->getHomeSections();
        $orderForMerge = $input['section_order'] ?? [];
        if (is_string($orderForMerge) && $orderForMerge !== '') {
            $orderForMerge = array_values(array_filter(array_map('trim', explode(',', $orderForMerge))));
        }
        if (is_array($orderForMerge)) {
            foreach ($orderForMerge as $sk) {
                if (self::homeSectionBaseType($sk) !== 'text_block') {
                    continue;
                }
                $incomingContent = $input[$sk]['content'] ?? null;
                $incomingContent = is_string($incomingContent) ? $incomingContent : '';
                $existingContent = $existingSections[$sk]['content'] ?? null;
                $existingContent = is_string($existingContent) ? $existingContent : '';
                if ($existingContent !== '' && $incomingContent === '') {
                    if (! isset($input[$sk]) || ! is_array($input[$sk])) {
                        $input[$sk] = [];
                    }
                    $input[$sk]['content'] = $existingContent;
                }
            }
        }
        $input = $this->mergePreservedFooterIntoHomeSectionsInput($input, $rawStoredHomeSections, $request);
        $removedSectionKeys = $this->parseRemovedSectionKeysFromInput($input, $request);
        $existingOrderRaw = $existingSections['section_order'] ?? [];
        if (is_string($existingOrderRaw) && $existingOrderRaw !== '') {
            $existingSectionOrder = array_values(array_filter(array_map('trim', explode(',', $existingOrderRaw))));
        } elseif (is_array($existingOrderRaw)) {
            $existingSectionOrder = array_values(array_filter($existingOrderRaw, fn ($k) => is_string($k) && $k !== ''));
        } else {
            $existingSectionOrder = [];
        }
        $existingSectionOrder = array_map(
            static fn ($k) => FrontendComponentService::normalizeComponentSectionKey($k),
            $existingSectionOrder
        );
        try {
            if ($data['page_type'] === 'home') {
                $data['home_sections'] = $this->normalizeHomeSections($input, $themeSlug, false, $existingSectionOrder, $removedSectionKeys, $rawStoredHomeSections);
            } else {
                $data['home_sections'] = $this->normalizeHomeSections($input, $themeSlug, true, $existingSectionOrder, $removedSectionKeys, $rawStoredHomeSections);
            }
            $reviewsCompanyId = $this->resolveGoogleReviewsCompanyIdForSave(
                $data,
                $website_page,
                $request
            );
            $this->persistGoogleReviewsSettingsFromHomeSectionsInput($input, $reviewsCompanyId, $request);
            $website_page->update($data);
            $mirrorSyncData = $data;
            if ($resolvedThemeId !== null) {
                $mirrorSyncData['frontend_theme_id'] = $resolvedThemeId;
            }
            $this->syncWebsitePageMirrorConnection($website_page->fresh(), $mirrorSyncData);
        } catch (\Throwable $e) {
            \Log::error('Website page update failed', [
                'page_id' => $website_page->id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->back()
                ->withInput()
                ->withErrors(['home_sections' => __('Opslaan mislukt: :error', ['error' => $e->getMessage()])]);
        }
        $editUrl = route('admin.website-pages.edit', $website_page);
        $separator = '?';
        if ($website_page->module_name) {
            $editUrl .= '?module='.rawurlencode($website_page->module_name);
            $separator = '&';
        }
        $editUrl .= $separator.'saved=1';
        $wizardQ = $this->websitePagesIndexQuery($request);
        if ($wizardQ !== []) {
            $editUrl .= '&'.http_build_query($wizardQ);
        }

        return redirect($editUrl)->with('success', __('Pagina bijgewerkt.'));
    }

    /**
     * Of een input-key expliciet in de request zit (ook waarde "0").
     * Laravel's Request::has() kan "0" als afwezig behandelen; query/request-bag has() gebruikt array_key_exists.
     */
    private function requestHasInput(Request $request, string $key): bool
    {
        if ($request->query->has($key) || $request->request->has($key)) {
            return true;
        }

        // Fallback: merged input (zeldzaam edge-case waarbij de waarde niet in query/request-bag zit)
        return array_key_exists($key, $request->all());
    }

    /**
     * Nieuwe pagina: volgend volgnummer per tenant (company_id) binnen de juiste connection.
     */
    private function applyNextWebsitePageSortOrderOnCreate(array &$data, ?string $moduleConnection, string $connForSchema): void
    {
        if (! $this->websitePagesTableHasColumn($connForSchema, 'sort_order')) {
            unset($data['sort_order']);

            return;
        }
        $companyId = isset($data['company_id']) && $data['company_id'] !== null && $data['company_id'] !== ''
            ? (int) $data['company_id']
            : null;
        $data['sort_order'] = WebsitePage::nextSortOrderForTenant($moduleConnection, $companyId);
    }

    /**
     * Menu-/pagina-volgorde: sort_order of vroege hidden _sort_order (max_input_vars op grote formulieren).
     */
    private function resolveWebsitePageSortOrderForSave(Request $request, ?WebsitePage $existing): int
    {
        foreach (['sort_order', '_sort_order'] as $key) {
            if ($this->requestHasInput($request, $key)) {
                $raw = $request->input($key);
                if ($raw !== null && $raw !== '' && is_numeric($raw)) {
                    return max(0, (int) $raw);
                }
            }
            $fromBody = $this->parseScalarFromRequestBody($request, $key);
            if ($fromBody !== null && $fromBody !== '' && is_numeric($fromBody)) {
                return max(0, (int) $fromBody);
            }
        }

        return (int) ($existing?->getAttribute('sort_order') ?? 0);
    }

    private function parseScalarFromRequestBody(Request $request, string $key): ?string
    {
        if ($request->getContent() === '') {
            return null;
        }
        parse_str($request->getContent(), $parsed);
        if (! array_key_exists($key, $parsed)) {
            return null;
        }
        $value = $parsed[$key];

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * PostgreSQL module-schema's (search_path): Laravel Schema::hasColumn kan false zijn terwijl de kolom wél bestaat.
     */
    private function websitePagesTableHasColumn(string $connection, string $column): bool
    {
        $table = (new WebsitePage)->getTable();
        if (Schema::connection($connection)->hasColumn($table, $column)) {
            return true;
        }
        $driver = Schema::connection($connection)->getConnection()->getDriverName();
        if ($driver !== 'pgsql') {
            return false;
        }
        try {
            $row = DB::connection($connection)->selectOne(
                'SELECT 1 AS x FROM information_schema.columns WHERE table_schema = ANY (current_schemas(true)) AND table_name = ? AND column_name = ? LIMIT 1',
                [$table, $column]
            );

            return $row !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function mergeMenuTitleIntoWebsitePageSaveData(array &$data, string $connection, ?WebsitePage $existing): void
    {
        if (! $this->ensureWebsitePagesMenuTitleColumn($connection)) {
            unset($data['menu_title']);

            return;
        }

        $title = trim((string) ($data['title'] ?? $existing?->title ?? ''));
        $slug = (string) ($data['slug'] ?? $existing?->slug ?? '');
        $pageType = (string) ($data['page_type'] ?? $existing?->page_type ?? 'custom');
        $menu = trim((string) ($data['menu_title'] ?? $data['menuTitle'] ?? ''));
        if ($menu === '') {
            $menu = WebsitePage::defaultMenuTitleFromPage($title, $pageType, $slug);
        }
        $data['menu_title'] = $menu;
        unset($data['menuTitle']);
    }

    /**
     * Module-DB's kunnen website_pages zonder menu_title hebben; voeg kolom toe indien nodig.
     */
    private function ensureWebsitePagesMenuTitleColumn(string $connection): bool
    {
        if ($this->websitePagesTableHasColumn($connection, 'menu_title')) {
            return true;
        }
        $table = (new WebsitePage)->getTable();
        try {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint) {
                $blueprint->string('menu_title', 80)->nullable();
            });

            return true;
        } catch (\Throwable $e) {
            if ($this->websitePagesTableHasColumn($connection, 'menu_title')) {
                return true;
            }
            \Illuminate\Support\Facades\Log::warning('website_pages.menu_title column could not be added', [
                'connection' => $connection,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Module-DB's kunnen website_pages zonder sort_order hebben; voeg kolom toe indien nodig.
     */
    private function ensureWebsitePagesSortOrderColumn(string $connection): void
    {
        if ($this->websitePagesTableHasColumn($connection, 'sort_order')) {
            return;
        }
        $table = (new WebsitePage)->getTable();
        try {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedInteger('sort_order')->default(0);
            });
        } catch (\Throwable $e) {
            if ($this->websitePagesTableHasColumn($connection, 'sort_order')) {
                return;
            }
            \Illuminate\Support\Facades\Log::warning('website_pages.sort_order column could not be added', [
                'connection' => $connection,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Haal home_sections uit de request zonder ParameterBag::all($key) aan te roepen
     * (die gooit BadRequestException als de waarde geen array is).
     * Ondersteunt POST (form) en fallback parse van body bij lege request bag.
     */
    private function getHomeSectionsInput(Request $request): array
    {
        // Laravel's input() parsed ook PUT/PATCH body (method spoofing + FormData/multipart)
        $raw = $request->input('home_sections');
        if (is_array($raw)) {
            $input = $raw;
        } else {
            try {
                $params = $request->request->all();
                $raw = $params['home_sections'] ?? null;
            } catch (\Throwable $e) {
                $raw = null;
            }
            $input = is_array($raw) ? $raw : [];
            if ($input === [] && $request->getContent() !== '') {
                parse_str($request->getContent(), $parsed);
                $raw = $parsed['home_sections'] ?? null;
                $input = is_array($raw) ? $raw : [];
            }
        }
        // Visibility footer: fallback-JSON bovenaan formulier is leidend (voorkomt verlies door max_input_vars)
        $visibilityFooterFallback = $request->input('_visibility_footer_fallback');
        if ((! is_string($visibilityFooterFallback) || $visibilityFooterFallback === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsedVisibility);
            $fromBody = $parsedVisibility['_visibility_footer_fallback'] ?? null;
            if (is_string($fromBody) && $fromBody !== '') {
                $visibilityFooterFallback = $fromBody;
            }
        }
        if (is_string($visibilityFooterFallback) && $visibilityFooterFallback !== '') {
            $decoded = json_decode($visibilityFooterFallback, true);
            if (is_array($decoded)) {
                if (! isset($input['visibility']) || ! is_array($input['visibility'])) {
                    $input['visibility'] = [];
                }
                foreach ($decoded as $key => $value) {
                    if (is_string($key) && str_starts_with($key, 'footer_')) {
                        $input['visibility'][$key] = $value;
                    }
                }
            }
        }
        // Section order: fallback bovenaan formulier is leidend (JS + max_input_vars)
        $orderFromFallback = $request->input('_section_order');
        if ((! is_string($orderFromFallback) || trim($orderFromFallback) === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsedOrder);
            $fromBody = $parsedOrder['_section_order'] ?? null;
            if (is_string($fromBody) && trim($fromBody) !== '') {
                $orderFromFallback = $fromBody;
            }
        }
        if (is_string($orderFromFallback) && trim($orderFromFallback) !== '') {
            $input['section_order'] = trim($orderFromFallback);
        }
        $removedFromFallback = $request->input('_removed_section_keys');
        if ((! is_string($removedFromFallback) || $removedFromFallback === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsedRemoved);
            $fromBodyRemoved = $parsedRemoved['_removed_section_keys'] ?? null;
            if (is_string($fromBodyRemoved) && $fromBodyRemoved !== '') {
                $removedFromFallback = $fromBodyRemoved;
            }
        }
        if (is_string($removedFromFallback) && trim($removedFromFallback) !== '') {
            $input['removed_section_keys'] = trim($removedFromFallback);
        }
        // email_template template_id kan ontbreken (custom select/JS of max_input_vars): vul aan uit fallback-velden
        $sectionOrder = $input['section_order'] ?? [];
        if (is_string($sectionOrder) && $sectionOrder !== '') {
            $sectionOrder = array_values(array_filter(array_map('trim', explode(',', $sectionOrder))));
        }
        if (is_array($sectionOrder)) {
            foreach ($sectionOrder as $sk) {
                if (! is_string($sk)) {
                    continue;
                }
                $base = self::homeSectionBaseType($sk);
                if ($base !== 'email_template') {
                    continue;
                }
                $tid = $request->input('_email_template_tid_'.$sk);
                if ($tid !== null && $tid !== '' && is_numeric($tid)) {
                    if (! isset($input[$sk]) || ! is_array($input[$sk])) {
                        $input[$sk] = [];
                    }
                    // Altijd fallback gebruiken wanneer aanwezig (select-waarde kan bij grote forms ontbreken)
                    $input[$sk]['template_id'] = (int) $tid;
                }
            }
        }

        $this->mergeGoogleReviewsFallbackIntoHomeSectionsInput($input, $request);
        $this->mergeFooterConfigFallbackIntoHomeSectionsInput($input, $request);

        return $input;
    }

    /**
     * Voorkomt dat footer (tagline, kaart, links) terugvalt naar thema-defaults wanneer velden ontbreken
     * in de POST (max_input_vars) of een andere pagina wordt opgeslagen.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $existingSections
     * @return array<string, mixed>
     */
    private function mergePreservedFooterIntoHomeSectionsInput(array $input, array $existingSections, Request $request): array
    {
        $storedFooter = is_array($existingSections['footer'] ?? null) ? $existingSections['footer'] : [];
        if ($storedFooter === []) {
            return $input;
        }

        $footerInput = $input['footer'] ?? [];
        if (! is_array($footerInput)) {
            $footerInput = [];
        }

        $merged = array_merge($storedFooter, $footerInput);

        $storedTagline = trim((string) ($storedFooter['tagline'] ?? ''));
        if (array_key_exists('tagline', $footerInput)) {
            $incomingTagline = trim((string) $footerInput['tagline']);
            if ($incomingTagline === '' && $storedTagline !== '') {
                $merged['tagline'] = $storedFooter['tagline'];
            }
        }

        foreach (['quick_links', 'support_links'] as $linksKey) {
            $incomingLinks = $footerInput[$linksKey] ?? null;
            $storedLinks = $storedFooter[$linksKey] ?? null;
            if (! is_array($incomingLinks) || $incomingLinks === []) {
                if (is_array($storedLinks) && $storedLinks !== []) {
                    $merged[$linksKey] = $storedLinks;
                }
            }
        }

        foreach (['map_postcode', 'map_huisnummer', 'map_street', 'map_city', 'map_lat', 'map_lng', 'map_size', 'map_zoom', 'map_position'] as $mapKey) {
            if (! array_key_exists($mapKey, $footerInput) && array_key_exists($mapKey, $storedFooter)) {
                $merged[$mapKey] = $storedFooter[$mapKey];
            }
        }
        foreach (['map_city_only', 'map_show_address_balloon'] as $boolKey) {
            if (! array_key_exists($boolKey, $footerInput) && array_key_exists($boolKey, $storedFooter)) {
                $merged[$boolKey] = $storedFooter[$boolKey];
            }
        }

        if (! array_key_exists('copyright', $input) || trim((string) ($input['copyright'] ?? '')) === '') {
            $storedCopyright = $existingSections['copyright'] ?? null;
            if (is_string($storedCopyright) && trim($storedCopyright) !== '') {
                $input['copyright'] = $storedCopyright;
            }
        }

        $input['footer'] = $merged;

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function mergeFooterConfigFallbackIntoHomeSectionsInput(array &$input, Request $request): void
    {
        $raw = $request->input('_footer_config_fallback');
        if ((! is_string($raw) || $raw === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsed);
            $raw = $parsed['_footer_config_fallback'] ?? null;
        }
        if (! is_string($raw) || $raw === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return;
        }
        if (! isset($input['footer']) || ! is_array($input['footer'])) {
            $input['footer'] = [];
        }
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            if ($key === 'inherit_from_home') {
                $input['footer'][$key] = ! empty($value) && $value !== '0' && $value !== 0;

                continue;
            }
            $input['footer'][$key] = $value;
        }
    }

    /**
     * @param  array<string, mixed>  $saveData
     */
    private function resolveGoogleReviewsCompanyIdForSave(
        array $saveData,
        ?WebsitePage $existingPage,
        Request $request
    ): ?int {
        if (isset($saveData['company_id']) && $saveData['company_id'] !== null && is_numeric($saveData['company_id'])) {
            return (int) $saveData['company_id'];
        }
        if ($existingPage !== null && $existingPage->company_id !== null && $existingPage->company_id !== '') {
            return (int) $existingPage->company_id;
        }
        $fromRequest = $request->input('company_id');
        if ($fromRequest !== null && $fromRequest !== '' && is_numeric($fromRequest)) {
            return (int) $fromRequest;
        }

        return \App\Models\GeneralSetting::resolveScopeCompanyId();
    }

    /**
     * Google Reviews-instellingen uit website-paginaformulier (per gekoppeld bedrijf).
     */
    private function persistGoogleReviewsSettingsFromHomeSectionsInput(array $input, ?int $companyId, Request $request): void
    {
        $companyId = $companyId !== null && $companyId > 0
            ? $companyId
            : $this->resolveGoogleReviewsCompanyIdForSave([], null, $request);
        if ($companyId === null || $companyId < 1) {
            return;
        }

        $fields = $this->extractGoogleReviewsFieldsFromHomeSectionsInput($input, $request);
        if ($fields === null || $fields === []) {
            return;
        }

        if (! $this->homeSectionsInputHasGoogleReviewsComponent($input)) {
            return;
        }

        app(GoogleReviewsService::class)->persistSettingsForCompany($companyId, $fields);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function homeSectionsInputHasGoogleReviewsComponent(array $input): bool
    {
        $order = $input['section_order'] ?? [];
        if (is_string($order) && $order !== '') {
            $order = array_values(array_filter(array_map('trim', explode(',', $order))));
        }
        if (! is_array($order)) {
            $order = [];
        }
        $normalizedOrder = array_map(
            static fn ($k) => is_string($k) ? FrontendComponentService::normalizeComponentSectionKey($k) : $k,
            $order
        );
        $componentKeys = array_map(
            static fn ($k) => FrontendComponentService::normalizeComponentSectionKey($k),
            GoogleReviewsService::COMPONENT_SECTION_KEYS
        );
        if (array_intersect($componentKeys, $normalizedOrder) !== []) {
            return true;
        }

        foreach (GoogleReviewsService::COMPONENT_SECTION_KEYS as $sectionKey) {
            if (isset($input[$sectionKey]) && is_array($input[$sectionKey])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|null
     */
    private function extractGoogleReviewsFieldsFromHomeSectionsInput(array $input, Request $request): ?array
    {
        $raw = null;
        foreach (GoogleReviewsService::COMPONENT_SECTION_KEYS as $sectionKey) {
            $canonical = FrontendComponentService::normalizeComponentSectionKey($sectionKey);
            if (isset($input[$canonical]) && is_array($input[$canonical])) {
                $raw = $input[$canonical];
                break;
            }
            if (isset($input[$sectionKey]) && is_array($input[$sectionKey])) {
                $raw = $input[$sectionKey];
                break;
            }
        }

        if ($raw === null) {
            $homeSections = $request->input('home_sections');
            if (is_array($homeSections)) {
                foreach (GoogleReviewsService::COMPONENT_SECTION_KEYS as $sectionKey) {
                    $canonical = FrontendComponentService::normalizeComponentSectionKey($sectionKey);
                    if (isset($homeSections[$canonical]) && is_array($homeSections[$canonical])) {
                        $raw = $homeSections[$canonical];
                        break;
                    }
                    if (isset($homeSections[$sectionKey]) && is_array($homeSections[$sectionKey])) {
                        $raw = $homeSections[$sectionKey];
                        break;
                    }
                }
            }
        }

        if ($raw === null) {
            return $this->googleReviewsFieldsFromRequestFallbacks($request);
        }

        $out = [
            'place_id' => trim((string) ($raw['place_id'] ?? '')),
            'business_name' => trim((string) ($raw['business_name'] ?? '')),
            'count' => $raw['count'] ?? null,
            'cache_hours' => $raw['cache_hours'] ?? null,
            'min_stars' => $raw['min_stars'] ?? null,
        ];
        if (array_key_exists('section_title', $raw)) {
            $out['section_title'] = trim((string) $raw['section_title']);
        }
        if (array_key_exists('section_background', $raw)) {
            $out['section_background'] = GoogleReviewsService::normalizeHexColor((string) ($raw['section_background'] ?? ''));
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function googleReviewsComponentDefaultsForBuilder(WebsitePage $websitePage): array
    {
        $companyId = isset($websitePage->company_id) && $websitePage->company_id !== null && $websitePage->company_id !== ''
            ? (int) $websitePage->company_id
            : \App\Models\GeneralSetting::resolveScopeCompanyId();
        $defaults = app(GoogleReviewsService::class)->getDefaultSectionConfig($companyId);
        $mapped = [];
        foreach (GoogleReviewsService::COMPONENT_SECTION_KEYS as $sectionKey) {
            $mapped[$sectionKey] = $defaults;
        }

        return $mapped;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function googleReviewsFieldsFromRequestFallbacks(Request $request): ?array
    {
        $placeId = $this->requestScalar($request, '_google_reviews_place_id');
        $businessName = $this->requestScalar($request, '_google_reviews_business_name');
        $hasSectionTitle = $request->has('_google_reviews_section_title');
        $hasSectionBackground = $request->has('_google_reviews_section_background');

        if ($placeId === '' && $businessName === '' && ! $hasSectionTitle && ! $hasSectionBackground) {
            return null;
        }

        $out = [];
        if ($placeId !== '') {
            $out['place_id'] = $placeId;
        }
        if ($businessName !== '') {
            $out['business_name'] = $businessName;
        }
        if ($hasSectionTitle) {
            $out['section_title'] = trim((string) $request->input('_google_reviews_section_title', ''));
        }
        if ($hasSectionBackground) {
            $out['section_background'] = GoogleReviewsService::normalizeHexColor((string) $request->input('_google_reviews_section_background', ''));
        }
        $count = $request->input('_google_reviews_count');
        if ($count !== null && $count !== '') {
            $out['count'] = $count;
        }
        $cacheHours = $request->input('_google_reviews_cache_hours');
        if ($cacheHours !== null && $cacheHours !== '') {
            $out['cache_hours'] = $cacheHours;
        }
        $minStars = $request->input('_google_reviews_min_stars');
        if ($minStars !== null && $minStars !== '') {
            $out['min_stars'] = $minStars;
        }

        return $out === [] ? null : $out;
    }

    private function requestScalar(Request $request, string $key): string
    {
        $value = $request->input($key);
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        if ($request->getContent() !== '') {
            parse_str($request->getContent(), $parsed);
            $fromBody = $parsed[$key] ?? null;
            if (is_string($fromBody) && trim($fromBody) !== '') {
                return trim($fromBody);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function mergeGoogleReviewsFallbackIntoHomeSectionsInput(array &$input, Request $request): void
    {
        $fallbackFields = $this->googleReviewsFieldsFromRequestFallbacks($request);
        if ($fallbackFields === null) {
            return;
        }

        $sectionKey = GoogleReviewsService::COMPONENT_SECTION_KEY;
        if (! isset($input[$sectionKey]) || ! is_array($input[$sectionKey])) {
            $input[$sectionKey] = [];
        }
        foreach (['place_id', 'business_name', 'count', 'cache_hours', 'min_stars', 'section_title', 'section_background'] as $field) {
            $fallback = $fallbackFields[$field] ?? null;
            if ($fallback === null || $fallback === '') {
                continue;
            }
            if (! array_key_exists($field, $input[$sectionKey]) || trim((string) ($input[$sectionKey][$field] ?? '')) === '') {
                $input[$sectionKey][$field] = $fallback;
            }
        }
    }

    private const HOME_SECTION_BASE_TYPES = ['hero', 'stats', 'why_nexa', 'features', 'cta', 'carousel', 'cards_ronde_hoeken', 'featured_services', 'email_template', 'text_block'];

    /**
     * Actieve e-mailtemplates voor website-formulieren (bijv. sectie email_template).
     * Hoofdlijst uit standaard-DB (tenant-filter). Optioneel: templates uit $includeTemplateIds uit $includeFromConnection (module-DB) toevoegen zodat opgeslagen keuze zichtbaar blijft.
     *
     * @param  array<int>  $includeTemplateIds  Ids die altijd in de lijst moeten (bijv. reeds gekozen op pagina)
     * @param  string|null  $includeFromConnection  Bij module-pagina: connection waarop includeTemplateIds opgehaald worden (module-DB)
     */
    private function getEmailTemplatesForWebsiteForm(?string $connection = null, array $includeTemplateIds = [], ?string $includeFromConnection = null): \Illuminate\Support\Collection
    {
        $tenantId = auth()->user()->hasRole('super-admin')
            ? session('selected_tenant')
            : auth()->user()->company_id;

        $query = $connection
            ? \App\Models\EmailTemplate::on($connection)->where('is_active', true)
            : \App\Models\EmailTemplate::where('is_active', true);
        if ($tenantId !== null && $tenantId !== '') {
            $query->where(function ($q) use ($tenantId) {
                $q->whereNull('company_id')->orWhere('company_id', (int) $tenantId);
            });
        }
        $templates = $query->orderBy('name')->get(['id', 'name', 'type']);
        $includeTemplateIds = array_filter(array_map('intval', $includeTemplateIds));
        if ($includeTemplateIds !== []) {
            $existingIds = $templates->pluck('id')->all();
            $missingIds = array_diff($includeTemplateIds, $existingIds);
            if ($missingIds !== []) {
                $extraConn = $includeFromConnection ?? $connection;
                $extraQuery = $extraConn
                    ? \App\Models\EmailTemplate::on($extraConn)->where('is_active', true)->whereIn('id', $missingIds)
                    : \App\Models\EmailTemplate::where('is_active', true)->whereIn('id', $missingIds);
                $extra = $extraQuery->get(['id', 'name', 'type']);
                $templates = $templates->merge($extra)->sortBy('name')->values();
                $missingIds = array_diff($includeTemplateIds, $templates->pluck('id')->all());
                if ($missingIds !== []) {
                    $defaultExtra = \App\Models\EmailTemplate::where('is_active', true)->whereIn('id', $missingIds)->get(['id', 'name', 'type']);
                    $templates = $templates->merge($defaultExtra)->sortBy('name')->values();
                }
            }
        }

        return $templates;
    }

    private static function homeSectionBaseType(string $sectionKey): ?string
    {
        if (in_array($sectionKey, self::HOME_SECTION_BASE_TYPES, true)) {
            return $sectionKey;
        }
        $base = preg_replace('/_\d+$/', '', $sectionKey);

        return in_array($base, self::HOME_SECTION_BASE_TYPES, true) ? $base : null;
    }

    private static function homeSectionOrderValid(string $key): bool
    {
        $key = FrontendComponentService::normalizeComponentSectionKey($key);
        if (FrontendComponentService::isComponentKey($key)) {
            return app(FrontendComponentService::class)->isPersistableComponentSectionKey($key);
        }

        return self::homeSectionBaseType($key) !== null;
    }

    /**
     * JSON `false` en form-waarden "0" moeten verborgen blijven; !empty() is hiervoor te grof als keys met punten
     * per ongeluk tot een nested array worden (dan zou !empty([false]) true zijn).
     */
    private static function homeSectionVisibilityEnabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 0 || $value === 0.0 || $value === '0' || $value === 'false' || $value === 'off') {
            return false;
        }
        if ($value === 1 || $value === 1.0 || $value === '1' || $value === 'true' || $value === 'on') {
            return true;
        }

        return $value !== null && $value !== '';
    }

    /**
     * Zet per ongeluk geneste visibility-keys (component:website + nexa_modules_overview) terug naar één dotted key.
     *
     * @param  array<string|int, mixed>  $input
     * @return array<string, mixed>
     */
    private static function flattenHomeSectionVisibilityMap(array $input, string $prefix = ''): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            if (! is_string($key) && ! is_int($key)) {
                continue;
            }
            $segment = (string) $key;
            if ($segment === '') {
                continue;
            }
            $full = $prefix === '' ? $segment : $prefix.'.'.$segment;
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                foreach (self::flattenHomeSectionVisibilityMap($value, $full) as $nestedKey => $nestedValue) {
                    $out[$nestedKey] = $nestedValue;
                }

                continue;
            }
            $out[$full] = $value;
        }

        return $out;
    }

    /** @return list<string> */
    private function parseRemovedSectionKeysList(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } elseif (is_string($raw) && $raw !== '') {
            $parts = array_map('trim', explode(',', $raw));
        } else {
            $parts = [];
        }

        $keys = [];
        foreach ($parts as $part) {
            if (! is_string($part) || trim($part) === '') {
                continue;
            }
            $keys[] = FrontendComponentService::normalizeComponentSectionKey(trim($part));
        }

        return array_values(array_unique($keys));
    }

    /** @return list<string> */
    private function parseRemovedSectionKeysFromInput(array $input, Request $request): array
    {
        $fromInput = $this->parseRemovedSectionKeysList($input['removed_section_keys'] ?? '');
        if ($fromInput !== []) {
            return $fromInput;
        }

        return $this->parseRemovedSectionKeysList($request->input('_removed_section_keys', ''));
    }

    /**
     * Herstel componenten die per ongeluk uit de request-volgorde vielen, tenzij de gebruiker ze verwijderde.
     *
     * @param  list<string>  $incomingOrder
     * @param  list<string>  $existingOrder
     * @param  list<string>  $removedKeys
     * @return list<string>
     */
    private function mergePreservedComponentSectionOrder(array $incomingOrder, array $existingOrder, array $removedKeys): array
    {
        if ($existingOrder === []) {
            return $incomingOrder;
        }
        $removedSet = array_fill_keys($removedKeys, true);
        $incomingSet = array_fill_keys($incomingOrder, true);
        $merged = $incomingOrder;
        foreach ($existingOrder as $key) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            $key = FrontendComponentService::normalizeComponentSectionKey($key);
            if (! FrontendComponentService::isComponentKey($key) || ! self::homeSectionOrderValid($key)) {
                continue;
            }
            if (isset($incomingSet[$key]) || isset($removedSet[$key])) {
                continue;
            }
            $merged[] = $key;
            $incomingSet[$key] = true;
        }

        return array_values(array_unique($merged, SORT_REGULAR));
    }

    /** Normaliseer items voor component:taxi.tarieven (rate_type, title, image, card-opties per card). */
    private function normalizeNexaTaxiTarievenSection(array $raw): array
    {
        $items = $raw['items'] ?? [];
        if (! is_array($items)) {
            $items = [];
        }
        $cardSizes = ['small', 'normal', 'large', 'max', 'total_width'];
        $fontStyles = ['normal', 'bold', 'italic'];
        $textAligns = ['left', 'center', 'right'];
        $fontFamilies = ['', 'sans-serif', 'serif', 'monospace', 'Inter', 'Georgia'];
        $fontSizes = array_merge([''], array_map(fn ($px) => $px.'px', range(10, 40, 2)));
        $sectionTitle = isset($raw['title']) ? trim((string) $raw['title']) : 'Onze tarieven';
        if ($sectionTitle === '') {
            $sectionTitle = 'Onze tarieven';
        }
        $sectionTitleFontSize = isset($raw['title_font_size']) ? trim((string) $raw['title_font_size']) : '';
        $sectionTitleFontSize = in_array($sectionTitleFontSize, $fontSizes, true) ? $sectionTitleFontSize : '';
        $sectionTitleFontStyle = isset($raw['title_font_style']) && in_array($raw['title_font_style'], $fontStyles, true)
            ? $raw['title_font_style'] : 'normal';
        $sectionTitleAlign = isset($raw['title_align']) && in_array($raw['title_align'], $textAligns, true)
            ? $raw['title_align'] : 'left';
        $out = [];
        foreach (array_values($items) as $row) {
            $rateType = isset($row['rate_type']) && in_array($row['rate_type'], ['1-4', '5-8', 'overige_kosten'], true) ? $row['rate_type'] : '1-4';
            $cleaning = null;
            if (isset($row['cleaning_costs']) && $row['cleaning_costs'] !== '' && is_numeric($row['cleaning_costs'])) {
                $v = (float) $row['cleaning_costs'];
                $cleaning = $v >= 0 ? $v : null;
            }
            $vehicleId = isset($row['vehicle_id']) && $row['vehicle_id'] !== '' && is_numeric($row['vehicle_id'])
                ? (int) $row['vehicle_id'] : null;
            $imageUrl = isset($row['image_url']) && trim((string) $row['image_url']) !== '' ? trim((string) $row['image_url']) : null;
            if ($vehicleId !== null) {
                $imageUrl = null;
            }
            $cardSize = isset($row['card_size']) && in_array($row['card_size'], $cardSizes, true) ? $row['card_size'] : 'normal';
            $fontStyle = isset($row['font_style']) && in_array($row['font_style'], $fontStyles, true) ? $row['font_style'] : 'normal';
            $textAlign = isset($row['text_align']) && in_array($row['text_align'], $textAligns, true) ? $row['text_align'] : 'left';
            $titleFontFamily = isset($row['title_font_family']) ? trim((string) $row['title_font_family']) : '';
            $titleFontFamily = in_array($titleFontFamily, $fontFamilies, true) ? $titleFontFamily : '';
            $titleFontSize = isset($row['title_font_size']) ? trim((string) $row['title_font_size']) : '';
            $titleFontSize = in_array($titleFontSize, $fontSizes, true) ? $titleFontSize : '';
            $titleFontStyle = isset($row['title_font_style']) && in_array($row['title_font_style'], $fontStyles, true)
                ? $row['title_font_style'] : $fontStyle;
            $titleAlign = isset($row['title_align']) && in_array($row['title_align'], $textAligns, true)
                ? $row['title_align'] : $textAlign;
            $labelFontSize = isset($row['label_font_size']) ? trim((string) $row['label_font_size']) : '';
            $labelFontSize = in_array($labelFontSize, $fontSizes, true) ? $labelFontSize : '';
            $valueFontSize = isset($row['value_font_size']) ? trim((string) $row['value_font_size']) : '';
            $valueFontSize = in_array($valueFontSize, $fontSizes, true) ? $valueFontSize : '';
            $imagePadding = isset($row['image_padding']) ? max(0, min(30, (int) $row['image_padding'])) : 2;
            $imagePadding = (int) (round($imagePadding / 2) * 2);
            $out[] = [
                'rate_type' => $rateType,
                'title' => isset($row['title']) ? trim((string) $row['title']) : '',
                'cleaning_costs' => $cleaning,
                'vehicle_id' => $vehicleId,
                'image_url' => $imageUrl,
                'card_size' => $cardSize,
                'font_style' => $fontStyle,
                'title_font_family' => $titleFontFamily,
                'title_font_size' => $titleFontSize,
                'title_font_style' => $titleFontStyle,
                'title_align' => $titleAlign,
                'label_font_size' => $labelFontSize,
                'value_font_size' => $valueFontSize,
                'text_align' => $textAlign,
                'image_padding' => $imagePadding,
                'image_bg_color' => isset($row['image_bg_color']) ? trim((string) $row['image_bg_color']) : '',
                'text_color' => isset($row['text_color']) ? trim((string) $row['text_color']) : '',
            ];
        }
        if (empty($out)) {
            $out = [
                ['rate_type' => '1-4', 'title' => 't/m 4 personen', 'cleaning_costs' => null, 'vehicle_id' => null, 'image_url' => null, 'card_size' => 'normal', 'font_style' => 'normal', 'title_font_family' => '', 'title_font_size' => '', 'title_font_style' => 'normal', 'title_align' => 'left', 'label_font_size' => '', 'value_font_size' => '', 'text_align' => 'left', 'image_padding' => 2, 'image_bg_color' => '', 'text_color' => ''],
                ['rate_type' => '5-8', 'title' => '5 t/m 8 personen', 'cleaning_costs' => null, 'vehicle_id' => null, 'image_url' => null, 'card_size' => 'normal', 'font_style' => 'normal', 'title_font_family' => '', 'title_font_size' => '', 'title_font_style' => 'normal', 'title_align' => 'left', 'label_font_size' => '', 'value_font_size' => '', 'text_align' => 'left', 'image_padding' => 2, 'image_bg_color' => '', 'text_color' => ''],
            ];
        }
        $priceAnimation = true;
        if (array_key_exists('price_animation', $raw)) {
            $priceAnimation = filter_var($raw['price_animation'], FILTER_VALIDATE_BOOLEAN);
        }
        $imageFadeDuration = 1200;
        if (array_key_exists('image_fade_duration', $raw) && is_numeric($raw['image_fade_duration'])) {
            $imageFadeDuration = max(300, min(5000, (int) $raw['image_fade_duration']));
        }

        return [
            'title' => $sectionTitle,
            'title_font_size' => $sectionTitleFontSize,
            'title_font_style' => $sectionTitleFontStyle,
            'title_align' => $sectionTitleAlign,
            'price_animation' => $priceAnimation,
            'image_fade_duration' => $imageFadeDuration,
            'items' => $out,
        ];
    }

    private function normalizeNexaTaxiBoekingsmoduleSection(array $raw): array
    {
        return app(NexaTaxiBookingPricingService::class)->mergeSectionConfig($raw);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizePricingPackagesSection(array $raw): array
    {
        $raw['width_percent'] = max(30, min(100, (int) ($raw['width_percent'] ?? 100)));

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeLandwindFaqSection(array $raw): array
    {
        $raw['eyebrow'] = FrontendComponentService::plainTextFromHtml($raw['eyebrow'] ?? '');
        $raw['title'] = FrontendComponentService::plainTextFromHtml($raw['title'] ?? '');
        $raw['subtitle'] = FrontendComponentService::plainTextFromHtml($raw['subtitle'] ?? '');
        $raw['width_percent'] = max(30, min(100, (int) ($raw['width_percent'] ?? 60)));

        $items = isset($raw['items']) && is_array($raw['items']) ? array_values($raw['items']) : [];
        $normalizedItems = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $question = FrontendComponentService::plainTextFromHtml($item['question'] ?? '');
            $answer = FrontendComponentService::plainTextFromHtml($item['answer'] ?? '');
            if ($question === '' && $answer === '') {
                continue;
            }
            $normalizedItems[] = [
                'question' => $question,
                'answer' => $answer,
            ];
        }
        $raw['items'] = $normalizedItems;

        return $raw;
    }

    private function normalizeNexaModulesOverviewSection(array $raw): array
    {
        $toPlainTextLines = static function ($value): array {
            $text = trim((string) $value);
            if ($text === '') {
                return [];
            }
            $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
            $text = preg_replace('/<\/p>/i', "\n", $text);
            $text = preg_replace('/<\/div>/i', "\n", $text);
            $text = strip_tags((string) $text);
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = preg_replace("/\r\n|\r/u", "\n", $text);

            return array_values(array_filter(array_map('trim', explode("\n", (string) $text)), fn ($v) => $v !== ''));
        };

        $allowedHeroiconKeys = array_keys(config('heroicons.icons', []));
        $resolveNexaModuleIconKey = static function (?string $rawIcon) use ($allowedHeroiconKeys): string {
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
            if ($icon !== '' && in_array($icon, $allowedHeroiconKeys, true)) {
                return $icon;
            }

            return 'user-group';
        };

        $items = isset($raw['items']) && is_array($raw['items']) ? array_values($raw['items']) : [];
        $normalizedItems = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $features = [];
            if (isset($item['features']) && is_array($item['features'])) {
                foreach (array_values($item['features']) as $featureRow) {
                    if (! is_array($featureRow)) {
                        continue;
                    }
                    $featureText = trim((string) ($featureRow['text'] ?? ''));
                    if ($featureText !== '') {
                        $features[] = $featureText;
                    }
                }
            }
            if (empty($features)) {
                // Backward compatibility for older form structure.
                $features = $toPlainTextLines($item['features_text'] ?? '');
            }
            $description = trim(strip_tags((string) ($item['description'] ?? '')));
            $normalizedItems[] = [
                'name' => trim((string) ($item['name'] ?? '')),
                'description' => $description,
                'features' => $features,
                'badge' => trim((string) ($item['badge'] ?? '')),
                'badge_variant' => in_array(($item['badge_variant'] ?? ''), ['available', 'soon'], true) ? $item['badge_variant'] : 'available',
                'icon' => $resolveNexaModuleIconKey(isset($item['icon']) ? (string) $item['icon'] : null),
                'url' => trim((string) ($item['url'] ?? '')),
            ];
        }

        $normalized = array_filter([
            'eyebrow' => trim((string) ($raw['eyebrow'] ?? '')),
            'title' => trim((string) ($raw['title'] ?? '')),
            'subtitle' => trim((string) ($raw['subtitle'] ?? '')),
            'items' => array_values($normalizedItems),
        ], fn ($value) => $value !== '' && $value !== [] && $value !== null);
        $normalized['width_percent'] = max(30, min(100, (int) ($raw['width_percent'] ?? 100)));

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $footerInput
     * @param  array<string, mixed>  $defaultFooter
     * @param  array<string, mixed>  $storedFooter  Ruwe opgeslagen footer (zonder thema-defaults eroverheen).
     * @return array<string, mixed>
     */
    private function normalizeFooterSection(array $footerInput, array $defaultFooter, array $storedFooter): array
    {
        $footer = array_merge($defaultFooter, $storedFooter);

        $quickLinks = [];
        if (array_key_exists('quick_links', $footerInput) && is_array($footerInput['quick_links'])) {
            foreach (array_values($footerInput['quick_links']) as $row) {
                if (is_array($row) && trim((string) ($row['label'] ?? '')) !== '') {
                    $quickLinks[] = [
                        'label' => trim((string) ($row['label'] ?? '')),
                        'url' => trim((string) ($row['url'] ?? '')),
                    ];
                }
            }
            $footer['quick_links'] = $quickLinks;
        }

        $supportLinks = [];
        if (array_key_exists('support_links', $footerInput) && is_array($footerInput['support_links'])) {
            foreach (array_values($footerInput['support_links']) as $row) {
                if (is_array($row) && trim((string) ($row['label'] ?? '')) !== '') {
                    $supportLinks[] = [
                        'label' => trim((string) ($row['label'] ?? '')),
                        'url' => trim((string) ($row['url'] ?? '')),
                    ];
                }
            }
            $footer['support_links'] = $supportLinks;
        }

        foreach (['tagline', 'logo_url', 'logo_alt', 'quick_links_title', 'support_links_title'] as $scalarKey) {
            if (array_key_exists($scalarKey, $footerInput)) {
                $footer[$scalarKey] = trim((string) $footerInput[$scalarKey]);
            }
        }

        if (array_key_exists('logo_height', $footerInput)) {
            $logoHeight = (int) $footerInput['logo_height'];
            $footer['logo_height'] = ($logoHeight >= 12 && $logoHeight <= 30) ? $logoHeight : 16;
        }

        foreach (['map_postcode', 'map_huisnummer', 'map_street', 'map_city'] as $mapKey) {
            if (array_key_exists($mapKey, $footerInput)) {
                $footer[$mapKey] = trim((string) $footerInput[$mapKey]);
            }
        }

        if (array_key_exists('map_city_only', $footerInput)) {
            $footer['map_city_only'] = ! empty($footerInput['map_city_only']);
        }
        if (array_key_exists('map_lat', $footerInput)) {
            $footer['map_lat'] = $footerInput['map_lat'] !== '' && is_numeric($footerInput['map_lat'])
                ? (float) $footerInput['map_lat'] : null;
        }
        if (array_key_exists('map_lng', $footerInput)) {
            $footer['map_lng'] = $footerInput['map_lng'] !== '' && is_numeric($footerInput['map_lng'])
                ? (float) $footerInput['map_lng'] : null;
        }
        if (! empty($footer['map_city_only'])) {
            $footer['map_postcode'] = '';
            $footer['map_huisnummer'] = '';
            $footer['map_street'] = '';
            $footer['map_lat'] = null;
            $footer['map_lng'] = null;
        }

        if (array_key_exists('map_size', $footerInput) && in_array($footerInput['map_size'], ['small', 'normal', 'large'], true)) {
            $footer['map_size'] = $footerInput['map_size'];
        }
        if (array_key_exists('map_position', $footerInput) && in_array($footerInput['map_position'], ['left', 'right', 'bottom'], true)) {
            $footer['map_position'] = $footerInput['map_position'];
        }
        if (array_key_exists('map_zoom', $footerInput) && is_numeric($footerInput['map_zoom'])) {
            $mapZoom = (int) $footerInput['map_zoom'];
            $footer['map_zoom'] = $mapZoom >= 1 && $mapZoom <= 20 ? $mapZoom : 17;
        }
        if (array_key_exists('map_show_address_balloon', $footerInput)) {
            $footer['map_show_address_balloon'] = ! empty($footerInput['map_show_address_balloon']);
        }

        foreach (['logo_align', 'quick_links_align', 'support_links_align'] as $alignKey) {
            if (array_key_exists($alignKey, $footerInput) && in_array($footerInput[$alignKey], ['left', 'center', 'right'], true)) {
                $footer[$alignKey] = $footerInput[$alignKey];
            }
        }

        foreach (['social_facebook', 'social_instagram', 'social_x', 'social_linkedin', 'social_youtube', 'social_tiktok'] as $socialKey) {
            if (array_key_exists($socialKey, $footerInput)) {
                $footer[$socialKey] = trim((string) $footerInput[$socialKey]);
            }
        }

        if (array_key_exists('inherit_from_home', $footerInput)) {
            $footer['inherit_from_home'] = ! empty($footerInput['inherit_from_home']);
        }

        return $footer;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $existingStoredSections
     */
    private function normalizeCopyrightFromInput(array $input, array $defaults, array $existingStoredSections): string
    {
        if (array_key_exists('copyright', $input) && is_string($input['copyright'])) {
            return trim($input['copyright']);
        }
        $stored = $existingStoredSections['copyright'] ?? null;
        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        return (string) ($defaults['copyright'] ?? '');
    }

    /**
     * Normaliseer home_sections uit request; ondersteunt dynamische sectie-keys (hero_2, features_2, etc.).
     * Bij themeSlug wordt defaultHomeSectionsForTheme (of bij forNonHome: defaultPageSectionsForNonHome) gebruikt.
     */
    private function normalizeHomeSections(
        array $input,
        ?string $themeSlug = null,
        bool $forNonHome = false,
        array $existingSectionOrder = [],
        array $removedSectionKeys = [],
        array $existingStoredSections = []
    ): array {
        if ($forNonHome && $themeSlug) {
            $defaults = WebsitePage::defaultPageSectionsForNonHome($themeSlug);
        } else {
            $defaults = $themeSlug ? WebsitePage::defaultHomeSectionsForTheme($themeSlug) : WebsitePage::defaultHomeSections();
        }

        $sectionOrder = $defaults['section_order'];
        $orderInput = $input['section_order'] ?? null;
        if (is_array($orderInput)) {
            $sectionOrder = array_values(array_filter($orderInput, fn ($k) => is_string($k) && self::homeSectionOrderValid($k)));
        } elseif (is_string($orderInput) && $orderInput !== '') {
            $sectionOrder = array_values(array_filter(array_map('trim', explode(',', $orderInput)), fn ($k) => self::homeSectionOrderValid($k)));
        }
        $sectionOrder = array_map(
            static fn ($k) => is_string($k) ? FrontendComponentService::normalizeComponentSectionKey($k) : $k,
            $sectionOrder
        );
        // Gebruik alleen de door de gebruiker opgegeven volgorde; niet mergen met defaults, zodat verwijderde secties weg blijven.
        $sectionOrder = array_values(array_unique($sectionOrder, SORT_REGULAR));
        $sectionOrder = $this->mergePreservedComponentSectionOrder($sectionOrder, $existingSectionOrder, $removedSectionKeys);
        $removedComponents = array_fill_keys(FrontendComponentService::removedComponentSectionKeys(), true);
        $sectionOrder = array_values(array_filter(
            $sectionOrder,
            static fn ($k) => ! isset($removedComponents[$k])
        ));

        $sections = [];
        foreach ($sectionOrder as $sectionKey) {
            if (FrontendComponentService::isComponentKey($sectionKey)) {
                if ($sectionKey === 'component:taxi.tarieven') {
                    $sections[$sectionKey] = $this->normalizeNexaTaxiTarievenSection(
                        $input[$sectionKey] ?? $input['component:taxiroyaal.tarieven'] ?? []
                    );
                } elseif (in_array($sectionKey, ['component:taxi.boekingsmodule', 'component:taxi.boekingsmodule_v2', 'component:taxi.algemene_boekingsmodule'], true)) {
                    $sections[$sectionKey] = $this->normalizeNexaTaxiBoekingsmoduleSection(
                        $input[$sectionKey] ?? ($sectionKey === 'component:taxi.boekingsmodule' ? ($input['component:taxiroyaal.boekingsmodule'] ?? []) : [])
                    );
                } elseif ($sectionKey === 'component:website.nexa_modules_overview') {
                    $sections[$sectionKey] = $this->normalizeNexaModulesOverviewSection(
                        $input[$sectionKey] ?? []
                    );
                } elseif ($sectionKey === 'component:website.pricing_packages') {
                    $sections[$sectionKey] = $this->normalizePricingPackagesSection(
                        $input[$sectionKey] ?? []
                    );
                } elseif ($sectionKey === 'component:landwind.faq') {
                    $sections[$sectionKey] = $this->normalizeLandwindFaqSection(
                        $input[$sectionKey] ?? []
                    );
                } else {
                    $sections[$sectionKey] = is_array($input[$sectionKey] ?? null) ? $input[$sectionKey] : [];
                }

                continue;
            }
            $baseType = self::homeSectionBaseType($sectionKey);
            if ($baseType === null) {
                continue;
            }
            $sections[$sectionKey] = $this->normalizeOneHomeSection($input, $sectionKey, $baseType, $defaults);
        }

        $storedFooter = is_array($existingStoredSections['footer'] ?? null) ? $existingStoredSections['footer'] : [];
        $footer = $this->normalizeFooterSection(
            is_array($input['footer'] ?? null) ? $input['footer'] : [],
            $defaults['footer'] ?? [],
            $storedFooter
        );

        $visibilityInput = $input['visibility'] ?? [];
        if (! is_array($visibilityInput)) {
            $visibilityInput = [];
        }
        $visibilityInput = self::flattenHomeSectionVisibilityMap($visibilityInput);
        $visibility = is_array($defaults['visibility'] ?? null) ? $defaults['visibility'] : [];
        foreach ($visibilityInput as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            $normalized = FrontendComponentService::isComponentKey($key)
                ? FrontendComponentService::normalizeComponentSectionKey($key)
                : $key;
            $visibility[$normalized] = self::homeSectionVisibilityEnabled($value);
        }
        foreach ($sectionOrder as $sk) {
            if (! is_string($sk) || $sk === '') {
                continue;
            }
            if (array_key_exists($sk, $visibilityInput)) {
                $visibility[$sk] = self::homeSectionVisibilityEnabled($visibilityInput[$sk]);
            }
        }

        $adminCollapsed = $input['admin_collapsed'] ?? [];
        if (is_string($adminCollapsed) && $adminCollapsed !== '') {
            $adminCollapsed = array_values(array_filter(array_map('trim', explode(',', $adminCollapsed))));
        } elseif (is_array($adminCollapsed)) {
            $adminCollapsed = array_values(array_filter($adminCollapsed, fn ($k) => is_string($k) && $k !== ''));
        } else {
            $adminCollapsed = [];
        }
        if ($adminCollapsed === [] && $orderInput === null && ! is_array($input['admin_collapsed'] ?? null)) {
            $adminCollapsed = WebsitePage::defaultAdminCollapsedKeys($sectionOrder);
        }

        $removed = array_values(array_unique(array_merge(
            $this->parseRemovedSectionKeysList($existingStoredSections['removed_section_keys'] ?? ''),
            $removedSectionKeys
        )));
        $removed = array_values(array_filter(
            $removed,
            static fn ($k) => is_string($k) && $k !== '' && ! in_array($k, $sectionOrder, true)
        ));

        return array_merge($sections, [
            'footer' => $footer,
            'copyright' => $this->normalizeCopyrightFromInput($input, $defaults, $existingStoredSections),
            'section_order' => $sectionOrder,
            'visibility' => $visibility,
            'admin_collapsed' => $adminCollapsed,
            'removed_section_keys' => implode(',', $removed),
        ]);
    }

    private function normalizeOneHomeSection(array $input, string $sectionKey, string $baseType, array $defaults): array
    {
        $raw = $input[$sectionKey] ?? [];
        if (! is_array($raw)) {
            $raw = [];
        }
        switch ($baseType) {
            case 'hero':
                $data = array_merge($defaults['hero'], $raw);
                $data = $this->sanitizeButtonColors($data);
                $data['overlay'] = ! empty($raw['overlay']);
                $highlightColor = isset($data['title_highlight_color']) ? trim((string) $data['title_highlight_color']) : '';
                $data['title_highlight_color'] = ($highlightColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $highlightColor))
                    ? $highlightColor
                    : '';
                $data = $this->normalizeSubtitleColor($data);
                $data = $this->normalizeTextBgFields($data);
                $allowedHeroFontPx = range(12, 50, 2);
                $titleFontPx = isset($raw['title_font_size_px']) && $raw['title_font_size_px'] !== ''
                    ? (int) $raw['title_font_size_px']
                    : (int) ($defaults['hero']['title_font_size_px'] ?? 44);
                if (! in_array($titleFontPx, $allowedHeroFontPx, true)) {
                    $titleFontPx = (int) (round(max(12, min(50, $titleFontPx)) / 2) * 2);
                }
                $subtitleFontPx = isset($raw['subtitle_font_size_px']) && $raw['subtitle_font_size_px'] !== ''
                    ? (int) $raw['subtitle_font_size_px']
                    : (int) ($defaults['hero']['subtitle_font_size_px'] ?? 22);
                if (! in_array($subtitleFontPx, $allowedHeroFontPx, true)) {
                    $subtitleFontPx = (int) (round(max(12, min(50, $subtitleFontPx)) / 2) * 2);
                }
                $data['title_font_size_px'] = $titleFontPx;
                $data['subtitle_font_size_px'] = $subtitleFontPx;
                // Behoud hero-afbeeldingen (atom-v2) ook als leeg, zodat "geen custom" = thema-default
                $keepEmptyKeys = ['overlay', 'background_image_url', 'background_image_url_dark', 'author_image_url', 'title_highlight_color', 'subtitle_color', 'text_bg_color'];

                return array_filter($data, fn ($v, $k) => in_array($k, $keepEmptyKeys, true) ? true : $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH);
            case 'stats':
                $stats = [];
                if (! empty($raw) && is_array($raw)) {
                    foreach ([0, 1, 2, 3] as $i) {
                        $row = $raw[$i] ?? null;
                        if (is_array($row)) {
                            $vc = isset($row['value_color']) && is_string($row['value_color']) ? trim($row['value_color']) : '';
                            $vc = $vc !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $vc) ? $vc : '';
                            $vsRaw = $row['value_size'] ?? '22';
                            $vs = in_array($vsRaw, ['small', 'medium', 'large'], true) ? $vsRaw : (in_array((int) $vsRaw, range(10, 30, 2), true) ? (string) (int) $vsRaw : '22');
                            $lsRaw = $row['label_size'] ?? '16';
                            $ls = in_array($lsRaw, ['small', 'medium', 'large'], true) ? $lsRaw : (in_array((int) $lsRaw, range(10, 30, 2), true) ? (string) (int) $lsRaw : '16');
                            $stats[] = [
                                'value' => trim((string) ($row['value'] ?? '')),
                                'label' => trim((string) ($row['label'] ?? '')),
                                'value_color' => $vc,
                                'value_size' => $vs,
                                'label_size' => $ls,
                            ];
                        } else {
                            $defItems = $defaults['stats']['items'] ?? $defaults['stats'];
                            $di = is_array($defItems) && isset($defItems[$i]) && is_array($defItems[$i]) ? $defItems[$i] : null;
                            $stats[] = $di ? ['value' => $di['value'] ?? '', 'label' => $di['label'] ?? '', 'value_color' => $di['value_color'] ?? '', 'value_size' => $di['value_size'] ?? '22', 'label_size' => $di['label_size'] ?? '16'] : ['value' => '', 'label' => '', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'];
                        }
                    }
                }
                $defStats = $defaults['stats']['items'] ?? $defaults['stats'];
                if (! is_array($defStats)) {
                    $defStats = [];
                }
                while (count($stats) < 4) {
                    $di = $defStats[count($stats)] ?? null;
                    $stats[] = is_array($di) ? ['value' => $di['value'] ?? '', 'label' => $di['label'] ?? '', 'value_color' => $di['value_color'] ?? '', 'value_size' => $di['value_size'] ?? '22', 'label_size' => $di['label_size'] ?? '16'] : ['value' => '', 'label' => '', 'value_color' => '', 'value_size' => '22', 'label_size' => '16'];
                }
                $bg = isset($raw['background']) && is_string($raw['background']) ? trim($raw['background']) : '';
                $bg = $bg !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $bg) ? $bg : '';
                $bgImage = isset($raw['background_image']) && is_string($raw['background_image']) ? trim($raw['background_image']) : '';

                return [
                    'items' => array_values($stats),
                    'background' => $bg,
                    'background_image' => $bgImage,
                ];
            case 'why_nexa':
                $data = $this->normalizeSubtitleColor(array_merge($defaults['why_nexa'], $raw));
                $bg = isset($raw['background']) && is_string($raw['background']) ? trim($raw['background']) : '';
                $data['background'] = ($bg !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $bg)) ? $bg : '';
                $data['background_image'] = isset($raw['background_image']) && is_string($raw['background_image'])
                    ? trim($raw['background_image']) : '';
                $data['background_image_dark'] = isset($raw['background_image_dark']) && is_string($raw['background_image_dark'])
                    ? trim($raw['background_image_dark']) : '';
                $titleColor = isset($raw['title_color']) && is_string($raw['title_color']) ? trim($raw['title_color']) : '';
                $data['title_color'] = ($titleColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $titleColor))
                    ? $titleColor : '';
                $keepEmptyWhy = ['subtitle_color', 'title_color', 'background', 'background_image', 'background_image_dark'];

                return array_filter($data, fn ($v, $k) => in_array($k, $keepEmptyWhy, true) ? true : $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH);
            case 'features':
                $items = [];
                if (! empty($raw['items']) && is_array($raw['items'])) {
                    foreach (array_values($raw['items']) as $i => $row) {
                        if (is_array($row)) {
                            $items[] = [
                                'title' => $row['title'] ?? '',
                                'description' => $row['description'] ?? '',
                                'icon' => $row['icon'] ?? ($i === 0 ? 'light-bulb' : 'bolt'),
                                'icon_size' => in_array($row['icon_size'] ?? '', ['small', 'medium', 'large'], true) ? $row['icon_size'] : 'medium',
                                'icon_align' => in_array($row['icon_align'] ?? '', ['left', 'center', 'right'], true) ? $row['icon_align'] : 'center',
                            ];
                        }
                    }
                }
                $defItems = $defaults['features']['items'] ?? [];
                $out = [
                    'section_title' => $raw['section_title'] ?? ($defaults['features']['section_title'] ?? 'Wat Wij Bieden'),
                    'items' => $items ?: $defItems,
                ];
                if (array_key_exists('illustration_url', $raw)) {
                    $out['illustration_url'] = trim((string) $raw['illustration_url']);
                }

                return $out;
            case 'cta':
                $data = array_merge($defaults['cta'], $raw);
                $data = $this->sanitizeButtonColors($data);
                $data = $this->normalizeSubtitleColor($data);
                // Behoud background_image_url ook als leeg (Atom-v2 CTA achtergrond)
                $keepEmptyCta = ['background_image_url', 'subtitle_color'];

                return array_filter($data, fn ($v, $k) => in_array($k, $keepEmptyCta, true) ? true : $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH);
            case 'carousel':
                $items = [];
                if (! empty($raw['items']) && is_array($raw['items'])) {
                    foreach (array_values($raw['items']) as $row) {
                        if (is_array($row) && $this->carouselSlideRowShouldPersist($row)) {
                            $items[] = $this->normalizeCarouselSlideItem($row);
                        }
                    }
                }

                $intervalSeconds = isset($raw['interval_seconds']) ? (int) $raw['interval_seconds'] : 5;
                $intervalSeconds = max(0, min(120, $intervalSeconds));
                $maxHeightPercent = isset($raw['max_height_percent']) && $raw['max_height_percent'] !== ''
                    ? (int) $raw['max_height_percent']
                    : 0;
                $maxHeightPercent = max(0, min(100, $maxHeightPercent));

                return [
                    'items' => $items,
                    'interval_seconds' => $intervalSeconds,
                    'max_height_percent' => $maxHeightPercent,
                ];
            case 'cards_ronde_hoeken':
                $items = [];
                if (! empty($raw['items']) && is_array($raw['items'])) {
                    foreach (array_values($raw['items']) as $row) {
                        if (is_array($row)) {
                            $fontSize = isset($row['font_size']) ? (int) $row['font_size'] : 14;
                            $fontSize = max(10, min(24, $fontSize));
                            $fontStyle = isset($row['font_style']) && in_array($row['font_style'], ['normal', 'bold', 'italic'], true) ? $row['font_style'] : 'normal';
                            $cardSize = isset($row['card_size']) && in_array($row['card_size'], ['small', 'normal', 'large', 'xlarge', 'max', 'total_width'], true) ? $row['card_size'] : 'normal';
                            $textAlign = isset($row['text_align']) && in_array($row['text_align'], ['left', 'center', 'right'], true) ? $row['text_align'] : 'left';
                            $imagePadding = isset($row['image_padding']) ? max(0, min(30, (int) $row['image_padding'])) : 2;
                            $imagePadding = (int) (round($imagePadding / 2) * 2);
                            $imageBgColor = isset($row['image_bg_color']) ? trim((string) $row['image_bg_color']) : '';
                            if ($imageBgColor !== '' && ! preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $imageBgColor)) {
                                $imageBgColor = '';
                            }
                            $textColor = isset($row['text_color']) ? trim((string) $row['text_color']) : '';
                            if ($textColor !== '' && ! preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $textColor)) {
                                $textColor = '';
                            }
                            $items[] = [
                                'image_url' => isset($row['image_url']) ? trim((string) $row['image_url']) : '',
                                'text' => isset($row['text']) ? trim((string) $row['text']) : '',
                                'font_size' => $fontSize,
                                'font_style' => $fontStyle,
                                'card_size' => $cardSize,
                                'text_align' => $textAlign,
                                'image_padding' => $imagePadding,
                                'image_bg_color' => $imageBgColor,
                                'text_color' => $textColor,
                            ];
                        }
                    }
                }
                $defItems = $defaults['cards_ronde_hoeken']['items'] ?? [['image_url' => '', 'text' => '', 'font_size' => 14, 'font_style' => 'normal', 'card_size' => 'normal', 'text_align' => 'left', 'image_padding' => 2, 'image_bg_color' => '', 'text_color' => '']];
                $cardsPerRow = isset($raw['cards_per_row']) ? (int) $raw['cards_per_row'] : ($defaults['cards_ronde_hoeken']['cards_per_row'] ?? 4);
                $cardsPerRow = in_array($cardsPerRow, [1, 2, 3, 4, 5, 6], true) ? $cardsPerRow : 4;

                return ['cards_per_row' => $cardsPerRow, 'items' => $items ?: $defItems];
            case 'featured_services':
                $items = [];
                if (! empty($raw['items']) && is_array($raw['items'])) {
                    foreach (array_values($raw['items']) as $row) {
                        if (is_array($row)) {
                            $iconColor = isset($row['icon_color']) && is_string($row['icon_color']) ? trim($row['icon_color']) : '';
                            $iconColor = $iconColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $iconColor) ? $iconColor : '';
                            $items[] = [
                                'icon' => trim((string) ($row['icon'] ?? 'light-bulb')),
                                'icon_color' => $iconColor,
                                'title' => trim((string) ($row['title'] ?? '')),
                                'description' => trim((string) ($row['description'] ?? '')),
                            ];
                        }
                    }
                }
                $defItems = $defaults['featured_services']['items'] ?? [['icon' => 'light-bulb', 'title' => '', 'description' => '']];
                $blocksPerRow = isset($raw['blocks_per_row']) ? (int) $raw['blocks_per_row'] : ($defaults['featured_services']['blocks_per_row'] ?? 3);
                $blocksPerRow = in_array($blocksPerRow, [2, 3, 4], true) ? $blocksPerRow : 3;
                $blocksRowWidthPct = isset($raw['blocks_row_width_percent']) && $raw['blocks_row_width_percent'] !== '' ? (int) $raw['blocks_row_width_percent'] : (int) ($defaults['featured_services']['blocks_row_width_percent'] ?? 100);
                $blocksRowWidthPct = max(1, min(100, $blocksRowWidthPct));
                $blockSize = isset($raw['block_size']) && in_array($raw['block_size'], ['small', 'medium', 'large', 'full'], true) ? $raw['block_size'] : ($defaults['featured_services']['block_size'] ?? 'medium');
                $blockAlign = isset($raw['block_align']) && in_array($raw['block_align'], ['left', 'center', 'right'], true) ? $raw['block_align'] : ($defaults['featured_services']['block_align'] ?? 'center');
                $iconSize = isset($raw['icon_size']) && in_array($raw['icon_size'], ['small', 'medium', 'large'], true) ? $raw['icon_size'] : ($defaults['featured_services']['icon_size'] ?? 'medium');
                $iconAlign = isset($raw['icon_align']) && in_array($raw['icon_align'], ['top', 'center', 'bottom'], true) ? $raw['icon_align'] : ($defaults['featured_services']['icon_align'] ?? 'center');
                $cardBgColor = isset($raw['card_bg_color']) && is_string($raw['card_bg_color']) ? trim($raw['card_bg_color']) : ($defaults['featured_services']['card_bg_color'] ?? '');
                $cardBgColor = $cardBgColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $cardBgColor) ? $cardBgColor : '';
                $animationSpeed = isset($raw['animation_speed']) && in_array($raw['animation_speed'], ['fast', 'normal', 'slow', 'slower'], true) ? $raw['animation_speed'] : ($defaults['featured_services']['animation_speed'] ?? 'slow');
                $allowedFsPx = range(10, 40, 2);
                $titleFontPx = isset($raw['title_font_size_px']) && $raw['title_font_size_px'] !== '' ? (int) $raw['title_font_size_px'] : (int) ($defaults['featured_services']['title_font_size_px'] ?? 24);
                $titleFontPx = in_array($titleFontPx, $allowedFsPx, true) ? $titleFontPx : 24;
                $subtitleFontPx = isset($raw['subtitle_font_size_px']) && $raw['subtitle_font_size_px'] !== '' ? (int) $raw['subtitle_font_size_px'] : (int) ($defaults['featured_services']['subtitle_font_size_px'] ?? 18);
                $subtitleFontPx = in_array($subtitleFontPx, $allowedFsPx, true) ? $subtitleFontPx : 18;
                $itemTitleFontPx = isset($raw['item_title_font_size_px']) && $raw['item_title_font_size_px'] !== '' ? (int) $raw['item_title_font_size_px'] : (int) ($defaults['featured_services']['item_title_font_size_px'] ?? 18);
                $itemTitleFontPx = in_array($itemTitleFontPx, $allowedFsPx, true) ? $itemTitleFontPx : 18;
                $itemDescFontPx = isset($raw['item_description_font_size_px']) && $raw['item_description_font_size_px'] !== '' ? (int) $raw['item_description_font_size_px'] : (int) ($defaults['featured_services']['item_description_font_size_px'] ?? 14);
                $itemDescFontPx = in_array($itemDescFontPx, $allowedFsPx, true) ? $itemDescFontPx : 14;

                return [
                    'title' => trim((string) ($raw['title'] ?? ($defaults['featured_services']['title'] ?? 'Diensten'))),
                    'subtitle' => trim((string) ($raw['subtitle'] ?? ($defaults['featured_services']['subtitle'] ?? ''))),
                    'title_font_size_px' => $titleFontPx,
                    'subtitle_font_size_px' => $subtitleFontPx,
                    'item_title_font_size_px' => $itemTitleFontPx,
                    'item_description_font_size_px' => $itemDescFontPx,
                    'blocks_per_row' => $blocksPerRow,
                    'blocks_row_width_percent' => $blocksRowWidthPct,
                    'block_size' => $blockSize,
                    'block_align' => $blockAlign,
                    'icon_size' => $iconSize,
                    'icon_align' => $iconAlign,
                    'card_bg_color' => $cardBgColor,
                    'animation_speed' => $animationSpeed,
                    'items' => $items ?: $defItems,
                ];
            case 'email_template':
                $templateId = isset($raw['template_id']) && $raw['template_id'] !== '' && is_numeric($raw['template_id'])
                    ? (int) $raw['template_id']
                    : null;

                return [
                    'title' => trim((string) ($raw['title'] ?? ($defaults['email_template']['title'] ?? 'Informatie aanvragen'))),
                    'template_id' => $templateId,
                ];
            case 'text_block':
                $alignment = isset($raw['alignment']) && in_array($raw['alignment'], ['left', 'center', 'right', 'full'], true)
                    ? $raw['alignment']
                    : ($defaults['text_block']['alignment'] ?? 'left');
                $sideKey = isset($raw['side_component_key']) && is_string($raw['side_component_key']) ? trim($raw['side_component_key']) : '';
                $sideTemplateId = isset($raw['side_template_id']) && $raw['side_template_id'] !== '' && is_numeric($raw['side_template_id'])
                    ? (int) $raw['side_template_id']
                    : null;
                if ($sideKey === '') {
                    $sideTemplateId = null;
                }
                $content = array_key_exists('content', $raw)
                    ? (is_string($raw['content']) ? $raw['content'] : '')
                    : (string) ($defaults['text_block']['content'] ?? '');
                $imageUrl = array_key_exists('image_url', $raw) && is_string($raw['image_url']) ? trim($raw['image_url']) : '';
                $widthPercent = isset($raw['width_percent']) && is_numeric($raw['width_percent'])
                    ? (int) $raw['width_percent']
                    : (int) ($defaults['text_block']['width_percent'] ?? 100);
                $widthPercent = max(30, min(100, $widthPercent));

                return [
                    'content' => $content,
                    'alignment' => $alignment,
                    'side_component_key' => $sideKey,
                    'side_template_id' => $sideTemplateId,
                    'image_url' => $imageUrl,
                    'width_percent' => $widthPercent,
                ];
            default:
                return [];
        }
    }

    /**
     * Sanitize hex color fields for hero/cta button colors (cta_primary_bg, cta_primary_color, etc.).
     */
    private function sanitizeButtonColors(array $data): array
    {
        $colorKeys = ['cta_primary_bg', 'cta_primary_border', 'cta_primary_text_color', 'cta_secondary_bg', 'cta_secondary_border', 'cta_secondary_text_color'];
        foreach ($colorKeys as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $v = trim($data[$key]);
                $v = preg_match('/^#?[0-9a-fA-F]{3,6}$/', $v) ? (str_starts_with($v, '#') ? $v : '#'.$v) : '';
                if (strlen($v) === 4) {
                    $v = '#'.$v[1].$v[1].$v[2].$v[2].$v[3].$v[3];
                }
                $data[$key] = $v;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function carouselSlideRowShouldPersist(array $row): bool
    {
        if (trim((string) ($row['uuid'] ?? '')) !== '') {
            return true;
        }

        return trim((string) ($row['alt'] ?? '')) !== '';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{uuid: string, alt: string, text_color: string, text_bg_color: string, text_bg_opacity: ?int, text_bg_width_percent: int, text_size_px: int, text_position: string, text_animation: string, text_animation_duration_ms: int, text_animation_stagger_ms: int}
     */
    private function normalizeCarouselSlideItem(array $row): array
    {
        $textColor = isset($row['text_color']) ? trim((string) $row['text_color']) : '';
        $textColor = ($textColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $textColor))
            ? $textColor
            : '';

        $textBgColor = isset($row['text_bg_color']) ? trim((string) $row['text_bg_color']) : '';
        $textBgColor = ($textBgColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $textBgColor))
            ? $textBgColor
            : '';

        $textBgOpacity = null;
        if (isset($row['text_bg_opacity']) && $row['text_bg_opacity'] !== '' && $row['text_bg_opacity'] !== null) {
            $textBgOpacity = max(0, min(100, (int) $row['text_bg_opacity']));
        }

        $textBgWidthPct = isset($row['text_bg_width_percent']) && $row['text_bg_width_percent'] !== ''
            ? (int) $row['text_bg_width_percent']
            : 70;
        $textBgWidthPct = max(30, min(100, $textBgWidthPct));

        $textSizePx = isset($row['text_size_px']) ? (int) $row['text_size_px'] : 24;
        $textSizePx = max(12, min(50, $textSizePx));
        $textSizePx = (int) (round($textSizePx / 2) * 2);

        $textPosition = isset($row['text_position']) ? trim((string) $row['text_position']) : 'bottom';
        if (! in_array($textPosition, ['top', 'center', 'bottom'], true)) {
            $textPosition = 'bottom';
        }

        $textAnimation = isset($row['text_animation']) ? trim((string) $row['text_animation']) : 'rise';
        if (! in_array($textAnimation, ['rise', 'fade', 'slide_left', 'zoom', 'blur'], true)) {
            $textAnimation = 'rise';
        }

        $textAnimationDurationMs = isset($row['text_animation_duration_ms']) ? (int) $row['text_animation_duration_ms'] : 550;
        $textAnimationDurationMs = max(200, min(5000, $textAnimationDurationMs));

        $textAnimationStaggerMs = isset($row['text_animation_stagger_ms']) ? (int) $row['text_animation_stagger_ms'] : 90;
        $textAnimationStaggerMs = max(0, min(1000, $textAnimationStaggerMs));

        return [
            'uuid' => isset($row['uuid']) ? trim((string) $row['uuid']) : '',
            'alt' => isset($row['alt']) ? trim((string) $row['alt']) : '',
            'text_color' => $textColor,
            'text_bg_color' => $textBgColor,
            'text_bg_opacity' => $textBgOpacity,
            'text_bg_width_percent' => $textBgWidthPct,
            'text_size_px' => $textSizePx,
            'text_position' => $textPosition,
            'text_animation' => $textAnimation,
            'text_animation_duration_ms' => $textAnimationDurationMs,
            'text_animation_stagger_ms' => $textAnimationStaggerMs,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeSubtitleColor(array $data): array
    {
        $color = isset($data['subtitle_color']) ? trim((string) $data['subtitle_color']) : '';
        $data['subtitle_color'] = ($color !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $color))
            ? $color
            : '';

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeTextBgFields(array $data): array
    {
        $textBgColor = isset($data['text_bg_color']) ? trim((string) $data['text_bg_color']) : '';
        $data['text_bg_color'] = ($textBgColor !== '' && preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $textBgColor))
            ? $textBgColor
            : '';

        $textBgOpacity = null;
        if (isset($data['text_bg_opacity']) && $data['text_bg_opacity'] !== '' && $data['text_bg_opacity'] !== null) {
            $textBgOpacity = max(0, min(100, (int) $data['text_bg_opacity']));
        }
        $data['text_bg_opacity'] = $textBgOpacity;

        $textBgWidthPct = isset($data['text_bg_width_percent']) && $data['text_bg_width_percent'] !== ''
            ? (int) $data['text_bg_width_percent']
            : 70;
        $data['text_bg_width_percent'] = max(30, min(100, $textBgWidthPct));

        return $data;
    }

    /**
     * Upload footer logo via AJAX (voor home-secties footer).
     */
    public function uploadFooterLogo(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();
        $request->validate([
            'logo' => 'required|file|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ], [
            'logo.required' => __('Selecteer een logo bestand.'),
            'logo.mimes' => __('Alleen JPEG, PNG, JPG, GIF en SVG zijn toegestaan.'),
            'logo.max' => __('Het bestand mag maximaal 2MB groot zijn.'),
        ]);

        $logoFile = $request->file('logo');
        $moduleName = $this->moduleContext->getModuleNameFromRequest($request);
        $prefix = $moduleName ? $this->moduleContext->getUploadPathPrefix($moduleName) : '';
        $dir = $prefix.'website';
        if (! Storage::disk('public')->exists($dir)) {
            Storage::disk('public')->makeDirectory($dir);
        }
        $path = $logoFile->store($dir, 'public');
        // Publieke URL (werkt ook voor niet-ingelogde bezoekers)
        $url = $this->websiteBuilder->publicFileUrl(ltrim($path, '/'));

        return response()->json([
            'success' => true,
            'logo_url' => $url,
        ]);
    }

    /**
     * Upload hero-afbeelding (achtergrond of ronde foto) via AJAX voor atom-v2 hero-banner.
     */
    public function uploadHeroImage(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();
        // Accept both 'image' and 'file' for compatibility (e.g. WYSIWYG vs home-sections)
        $file = $request->file('image') ?? $request->file('file');
        if (! $file) {
            return response()->json([
                'message' => __('Geen bestand ontvangen. Selecteer een afbeelding (max. 5MB) of video (max. 15MB).'),
                'errors' => ['image' => [__('Selecteer een afbeelding.')]],
            ], 422);
        }
        if (! $file->isValid()) {
            $err = $file->getError();
            if ($err === \UPLOAD_ERR_INI_SIZE || $err === \UPLOAD_ERR_FORM_SIZE) {
                $uploadMax = ini_get('upload_max_filesize');
                $postMax = ini_get('post_max_size');
                $msg = __('Het bestand wordt door de server geweigerd (te groot). Serverlimiet: upload_max_filesize=:upload, post_max_size=:post. Stel in php.ini beide in op minimaal 6M en herstart de webserver.', ['upload' => $uploadMax, 'post' => $postMax]);
            } else {
                $msg = __('Upload mislukt. Probeer een kleiner bestand of controleer de serverinstellingen.');
            }

            return response()->json([
                'message' => $msg,
                'errors' => ['image' => [$msg]],
            ], 422);
        }
        $validator = \Illuminate\Support\Facades\Validator::make(
            ['previous_url' => $request->input('previous_url')],
            ['previous_url' => 'nullable|string|max:500']
        );
        if ($validator->fails()) {
            return response()->json(['message' => __('Validatie mislukt.'), 'errors' => $validator->errors()], 422);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $allowedImageExt = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
        $allowedVideoExt = ['mp4', 'webm', 'ogg'];
        $isVideo = in_array($ext, $allowedVideoExt, true);
        if (! in_array($ext, $allowedImageExt, true) && ! $isVideo) {
            return response()->json([
                'message' => __('Alleen JPEG, PNG, JPG, GIF, WebP, MP4, WebM en OGG zijn toegestaan.'),
                'errors' => ['image' => [__('Alleen JPEG, PNG, JPG, GIF, WebP, MP4, WebM en OGG zijn toegestaan.')]],
            ], 422);
        }
        $maxKb = $isVideo ? 15360 : 5120;
        if ($file->getSize() > $maxKb * 1024) {
            $limitLabel = $isVideo ? '15MB' : '5MB';

            return response()->json([
                'message' => __('Het bestand mag maximaal :limit groot zijn.', ['limit' => $limitLabel]),
                'errors' => ['image' => [__('Het bestand mag maximaal :limit groot zijn.', ['limit' => $limitLabel])]],
            ], 422);
        }

        $moduleName = $this->moduleContext->getModuleNameFromRequest($request);
        $prefix = $moduleName ? $this->moduleContext->getUploadPathPrefix($moduleName) : '';
        $dir = $prefix.'website/hero';
        if (! Storage::disk('public')->exists($dir)) {
            Storage::disk('public')->makeDirectory($dir);
        }
        $previousUrl = $request->input('previous_url');
        if (is_string($previousUrl) && $previousUrl !== '') {
            $pathFromUrl = preg_replace('#^/storage/#', '', $previousUrl);
            if (! str_contains($pathFromUrl, '..') && (str_starts_with($pathFromUrl, 'website/hero/') || str_starts_with($pathFromUrl, 'modules/'))) {
                Storage::disk('public')->delete($pathFromUrl);
            }
        }
        $path = $file->store($dir, 'public');
        $url = '/storage/'.ltrim($path, '/');

        return response()->json([
            'success' => true,
            'url' => $url,
        ]);
    }

    /**
     * Upload document voor WYSIWYG (PDF, DOC, etc.); retourneert publieke URL.
     */
    public function uploadWysiwygDocument(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();
        $request->validate([
            'document' => 'required|file|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv|max:10240',
        ], [
            'document.required' => __('Selecteer een document.'),
            'document.mimes' => __('Toegestaan: PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, TXT, CSV.'),
            'document.max' => __('Maximaal 10MB.'),
        ]);

        $file = $request->file('document');
        $moduleName = $this->moduleContext->getModuleNameFromRequest($request);
        $prefix = $moduleName ? $this->moduleContext->getUploadPathPrefix($moduleName) : '';
        $dir = $prefix.'website/documents';
        if (! Storage::disk('public')->exists($dir)) {
            Storage::disk('public')->makeDirectory($dir);
        }
        $path = $file->store($dir, 'public');
        $url = '/storage/'.ltrim($path, '/');

        return response()->json([
            'success' => true,
            'url' => $url,
            'filename' => $file->getClientOriginalName(),
        ]);
    }

    public function destroy(Request $request, WebsitePage $website_page)
    {
        $this->ensureSuperAdmin();
        $website_page->delete();

        return redirect()->route('admin.website-pages.index', $this->websitePagesIndexQuery($request))->with('success', __('Pagina verwijderd.'));
    }

    /**
     * Uniekheidsregel voor slug: per module én (indien kolom bestaat) per company_id.
     * Bij module-connection gebruiken we een closure i.p.v. Rule::unique(connection.table)
     * om te voorkomen dat Laravel een niet-bestaande connection()-methode op de Unique-rule aanroept.
     *
     * @param  string|null  $connection  Database connection (bijv. module_taxi) of null voor default
     * @param  int|null  $ignoreId  Bij update: id van de huidige pagina om te negeren
     * @param  int|null  $scopeCompanyId  Alleen botsen met rijen voor dit bedrijf; null = alleen rijen zonder company_id (globaal)
     * @return \Closure|Rule
     */
    private function buildSlugUniqueRule(?string $connection, ?string $moduleName, ?int $ignoreId = null, ?int $scopeCompanyId = null)
    {
        if ($connection !== null) {
            return function (string $attribute, mixed $value, \Closure $fail) use ($connection, $moduleName, $ignoreId, $scopeCompanyId): void {
                $table = 'website_pages';
                $query = DB::connection($connection)->table($table)->where('slug', $value);
                if ($moduleName === null) {
                    $query->whereNull('module_name');
                } else {
                    $query->where('module_name', $moduleName);
                }
                if ($this->websitePagesTableHasColumn($connection, 'company_id')) {
                    if ($scopeCompanyId !== null) {
                        $query->where('company_id', $scopeCompanyId);
                    } else {
                        $query->whereNull('company_id');
                    }
                }
                if ($ignoreId !== null) {
                    $query->where('id', '!=', $ignoreId);
                }
                if ($query->exists()) {
                    $fail(__('Deze slug wordt al gebruikt voor dit bedrijf binnen deze module. Kies een andere slug.'));
                }
            };
        }
        $table = 'website_pages';
        $hasCompanyId = Schema::hasColumn($table, 'company_id');
        $rule = Rule::unique($table, 'slug')
            ->where(function ($q) use ($moduleName, $scopeCompanyId, $hasCompanyId) {
                if ($moduleName === null) {
                    $q->whereNull('module_name');
                } else {
                    $q->where('module_name', $moduleName);
                }
                if ($hasCompanyId) {
                    if ($scopeCompanyId !== null) {
                        $q->where('company_id', $scopeCompanyId);
                    } else {
                        $q->whereNull('company_id');
                    }
                }
            });
        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        return $rule;
    }

    /**
     * company_id waarmee slug-uniekheid moet worden afgebakend (zelfde bron als bij opslaan), of null voor globale pagina's.
     */
    private function resolveCompanyIdForWebsitePageSlugRule(Request $request, ?WebsitePage $existing): ?int
    {
        if ($existing !== null) {
            $cid = $existing->getAttribute('company_id');
            if ($cid !== null && $cid !== '') {
                return (int) $cid;
            }
        }
        $wiz = $this->resolveExplicitWizardCompanyId($request);
        if ($wiz !== null) {
            return $wiz;
        }
        $raw = $request->input('company_id');
        if ($raw !== null && $raw !== '' && is_numeric($raw)) {
            $id = (int) $raw;

            return Company::whereKey($id)->exists() ? $id : null;
        }
        $implicit = $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        if ($implicit !== null) {
            return $implicit;
        }

        return null;
    }

    /**
     * Genormaliseerde module_name voor validatie (null bij leeg).
     * Gebruikt voor slug-uniekheid per module.
     */
    private function normalizeModuleNameForValidation(mixed $value): ?string
    {
        if ($value === null || ! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Resolve form module_name naar de canonieke naam uit de modules-tabel.
     * Zorgt dat opslaan en frontend (getBrandingModule()->name) dezelfde connection/naam gebruiken.
     */
    private function resolveCanonicalModuleName(mixed $value): ?string
    {
        $trimmed = $this->normalizeModuleNameForValidation($value);
        if ($trimmed === null) {
            return null;
        }
        $module = Module::where('installed', true)->whereRaw('LOWER(name) = ?', [strtolower($trimmed)])->first();

        return $module ? $module->name : $trimmed;
    }

    /**
     * Bepaal frontend_theme_id uit het request.
     * Als de gebruiker expliciet een thema heeft gekozen (frontend_theme_id), wordt die gebruikt.
     * Anders: bij een module het thema van die module, bij kernpagina's null.
     * Gebruikt voor slug-uniekheid per thema.
     */
    private function resolveFrontendThemeIdFromRequest(Request $request): ?int
    {
        $selected = $this->resolveSelectedFrontendThemeFromRequest($request);
        if ($selected !== null) {
            return (int) $selected->id;
        }

        $companyId = $this->resolveWebsitePageCompanyIdForPersistence($request, null)
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request)
            ?? $this->resolveExplicitWizardCompanyId($request)
            ?? $this->resolveWizardCompanyIdFromOnboardingSession();
        $companyTheme = $this->websiteBuilder->getThemeForCompany($companyId);
        if ($companyTheme) {
            return (int) $companyTheme->id;
        }

        $moduleName = $request->input('module_name');
        if (empty($moduleName) || ! is_string($moduleName)) {
            return null;
        }
        $module = Module::where('installed', true)->whereRaw('LOWER(name) = ?', [strtolower(trim($moduleName))])->first();
        if ($module && $module->frontend_theme_id) {
            return (int) $module->frontend_theme_id;
        }
        $active = $this->websiteBuilder->getActiveTheme($companyId);

        return $active ? (int) $active->id : null;
    }

    private function tenantThemeSlugForWebsiteComponents(Request $request, ?WebsitePage $page = null): ?string
    {
        $companyId = $this->resolveCompanyIdForWebsiteThemeAdmin($request, $page);
        $theme = $this->websiteBuilder->getThemeForCompany($companyId);
        $slug = strtolower(trim((string) ($theme?->slug ?? '')));

        return $slug !== '' ? $slug : null;
    }

    private function resolveCompanyIdForWebsiteThemeAdmin(Request $request, ?WebsitePage $page): ?int
    {
        if ($page !== null) {
            $stored = $page->getAttribute('company_id');
            if ($stored !== null && $stored !== '') {
                return (int) $stored;
            }
        }

        return $this->resolveWebsitePageCompanyIdForPersistence($request, $page)
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request)
            ?? $this->resolveExplicitWizardCompanyId($request);
    }

    private function resolveDefaultThemeForWebsiteAdmin(Request $request, ?WebsitePage $page): ?FrontendTheme
    {
        $companyId = $this->resolveCompanyIdForWebsiteThemeAdmin($request, $page);
        $companyTheme = $this->websiteBuilder->getThemeForCompany($companyId);
        if ($companyTheme) {
            return $companyTheme;
        }

        return $this->websiteBuilder->getActiveTheme($companyId);
    }

    /**
     * @return array{
     *     selectableThemes: \Illuminate\Database\Eloquent\Collection<int, FrontendTheme>,
     *     defaultTheme: FrontendTheme|null,
     *     companyThemeLocked: bool,
     *     selectedThemeId: int|string|null
     * }
     */
    private function websitePageThemeFormContext(Request $request, ?WebsitePage $page): array
    {
        $companyId = $this->resolveCompanyIdForWebsiteThemeAdmin($request, $page);
        $companyTheme = $this->websiteBuilder->getThemeForCompany($companyId);
        $defaultTheme = $this->resolveDefaultThemeForWebsiteAdmin($request, $page);
        $pageThemeId = $page?->frontend_theme_id;
        if (($pageThemeId === null || $pageThemeId === '') && $page !== null) {
            $resolvedPageTheme = $this->websiteBuilder->getThemeForPage($page);
            $pageThemeId = $resolvedPageTheme?->id;
        }
        $selectedThemeId = old('frontend_theme_id', $pageThemeId ?? $defaultTheme?->id);

        return [
            'selectableThemes' => FrontendTheme::getAllActive(),
            'defaultTheme' => $defaultTheme,
            'companyThemeLocked' => false,
            'companyTheme' => $companyTheme,
            'selectedThemeId' => $selectedThemeId,
        ];
    }

    private function resolveSelectedFrontendThemeFromRequest(Request $request, array $data = []): ?FrontendTheme
    {
        $themeId = $request->input('frontend_theme_id');
        if (($themeId === null || $themeId === '') && array_key_exists('frontend_theme_id', $data)) {
            $themeId = $data['frontend_theme_id'];
        }
        if (($themeId === null || $themeId === '') && $request->getContent() !== '') {
            parse_str($request->getContent(), $parsed);
            $themeId = $parsed['frontend_theme_id'] ?? null;
        }
        if ($themeId === null || $themeId === '') {
            return null;
        }

        $theme = FrontendTheme::find((int) $themeId);

        return ($theme && $theme->is_active) ? $theme : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * Spiegel is_active/show_in_menu/frontend_theme_id naar de andere connection (pgsql ↔ module_*).
     *
     * @param  array<string, mixed>  $data
     */
    private function syncWebsitePageMirrorConnection(WebsitePage $page, array $data): void
    {
        $moduleName = $page->module_name;
        if ($moduleName === null || trim((string) $moduleName) === '' || ! $this->moduleDb->supportsModuleDatabases()) {
            return;
        }

        $moduleConn = $this->moduleDb->getModuleConnectionName(trim((string) $moduleName));
        if (! Config::has("database.connections.{$moduleConn}")) {
            return;
        }

        $defaultConn = (string) config('database.default');
        $sourceConn = $page->getConnectionName();
        $targetConn = $sourceConn === $moduleConn ? $defaultConn : $moduleConn;
        if ($targetConn === $sourceConn || ! Config::has("database.connections.{$targetConn}")) {
            return;
        }

        $sync = array_filter([
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : null,
            'show_in_menu' => array_key_exists('show_in_menu', $data) ? (bool) $data['show_in_menu'] : null,
            'frontend_theme_id' => array_key_exists('frontend_theme_id', $data) ? $data['frontend_theme_id'] : null,
        ], fn ($v) => $v !== null);

        if ($sync === []) {
            return;
        }

        $mirror = WebsitePage::on($targetConn)
            ->where('slug', $page->slug)
            ->whereRaw('LOWER(module_name) = ?', [strtolower(trim((string) $moduleName))]);
        if ($page->company_id !== null && $page->company_id !== '') {
            $mirror->where('company_id', (int) $page->company_id);
        } else {
            $mirror->whereNull('company_id');
        }
        $mirror->update($sync);
    }

    /**
     * Alleen echte module-databases (nexa_taxi, …), niet de standaard connection-naam (pgsql/mysql).
     */
    private function websitePageUsesSeparateModuleDatabase(WebsitePage $page, ?string $moduleName): bool
    {
        if ($moduleName === null || trim($moduleName) === '' || ! $this->moduleDb->supportsModuleDatabases()) {
            return false;
        }

        $moduleConn = $this->moduleDb->getModuleConnectionName(trim($moduleName));
        if (! Config::has("database.connections.{$moduleConn}")) {
            return false;
        }

        return $page->getConnectionName() === $moduleConn;
    }

    private function resolveThemeModelForWebsitePageSave(Request $request, array $data, ?string $moduleName): ?FrontendTheme
    {
        $selectedTheme = $this->resolveSelectedFrontendThemeFromRequest($request, $data);
        if ($selectedTheme !== null) {
            return $selectedTheme;
        }

        $companyId = isset($data['company_id']) && $data['company_id'] !== null && $data['company_id'] !== ''
            ? (int) $data['company_id']
            : null;
        $companyTheme = $this->websiteBuilder->getThemeForCompany($companyId);
        if ($companyTheme) {
            return $companyTheme;
        }

        if ($moduleName !== null && trim($moduleName) !== '') {
            $module = Module::where('installed', true)->whereRaw('LOWER(name) = ?', [strtolower(trim($moduleName))])->first();
            if ($module?->frontend_theme_id) {
                $moduleTheme = FrontendTheme::find((int) $module->frontend_theme_id);
                if ($moduleTheme?->is_active) {
                    return $moduleTheme;
                }
            }
        }

        return $this->websiteBuilder->getActiveTheme($companyId);
    }

    /**
     * Visuele page builder v2 (Vue): lege pagina-canvas met sleepbare blokken.
     * Klassieke editor (v1) blijft ongewijzigd beschikbaar.
     */
    public function editV2(Request $request, WebsitePage $website_page): View|\Illuminate\Http\RedirectResponse
    {
        $this->ensureSuperAdmin();
        if ($website_page->module_name && trim((string) request()->query('module')) !== trim((string) $website_page->module_name)) {
            $url = route('admin.website-pages.builder-v2.edit', ['website_page' => $website_page->id]).'?module='.rawurlencode($website_page->module_name);
            $wizardQ = $this->websitePagesIndexQuery($request);
            if ($wizardQ !== []) {
                $url .= '&'.http_build_query($wizardQ);
            }

            return redirect($url);
        }

        $themeFormContext = $this->websitePageThemeFormContext($request, $website_page);
        $themeSlug = $themeFormContext['defaultTheme']?->slug ?? 'modern';
        $homeSections = $website_page->getHomeSections();
        $defaults = ($website_page->page_type === 'home' || $website_page->slug === 'home')
            ? WebsitePage::defaultHomeSectionsForTheme($themeSlug)
            : WebsitePage::defaultPageSectionsForNonHome($themeSlug);

        $includeTemplateIds = [];
        foreach ($homeSections['section_order'] ?? [] as $sectionKey) {
            if (! is_string($sectionKey)) {
                continue;
            }
            $base = preg_replace('/_\d+$/', '', $sectionKey);
            if ($base === 'email_template') {
                $tid = $homeSections[$sectionKey]['template_id'] ?? null;
                if ($tid !== null && $tid !== '') {
                    $includeTemplateIds[] = (int) $tid;
                }
            }
            if ($base === 'text_block') {
                $sideTemplateId = $homeSections[$sectionKey]['side_template_id'] ?? null;
                if ($sideTemplateId !== null && $sideTemplateId !== '') {
                    $includeTemplateIds[] = (int) $sideTemplateId;
                }
            }
        }
        $includeFromConnection = null;
        $moduleNameForDb = $website_page->module_name;
        if ($moduleNameForDb && $this->moduleDb->supportsModuleDatabases()) {
            $connName = $this->moduleDb->getModuleConnectionName($moduleNameForDb);
            if (Config::has("database.connections.{$connName}")) {
                $includeFromConnection = $connName;
            }
        }
        $emailTemplatesForBuilder = $this->getEmailTemplatesForWebsiteForm(null, array_unique($includeTemplateIds), $includeFromConnection)
            ->map(static fn ($template) => [
                'id' => (int) $template->id,
                'name' => (string) $template->name,
                'type' => (string) $template->type,
            ])
            ->values()
            ->all();

        $moduleNameForComponents = $this->moduleNameForWebsiteComponents($website_page->module_name, $request);
        $tenantThemeSlug = $this->tenantThemeSlugForWebsiteComponents($request, $website_page);
        $componentService = app(FrontendComponentService::class);
        $mapComponent = static function ($c): array {
            return [
                'id' => (string) ($c->id ?? ''),
                'name' => (string) ($c->name ?? $c->id ?? ''),
                'description' => (string) ($c->description ?? ''),
                'moduleName' => (string) ($c->module_name ?? ''),
                'themeName' => (string) ($c->theme_name ?? ''),
                'themeSlug' => (string) ($c->theme_slug ?? ''),
                'sectionKey' => 'component:'.(string) ($c->id ?? ''),
                'disabled' => ! empty($c->disabled),
            ];
        };
        $catalogComponents = $componentService->availableForPage($moduleNameForComponents, $tenantThemeSlug)
            ->map($mapComponent)
            ->values()
            ->all();
        $disabledCatalogComponents = $componentService->disabledForPage($moduleNameForComponents, $tenantThemeSlug)
            ->map($mapComponent)
            ->values()
            ->all();

        $taxiSetup = app(\App\Modules\NexaTaxi\Services\TaxiTenantSetupService::class);
        $pageCompany = $website_page->company_id
            ? \App\Models\Company::query()->find((int) $website_page->company_id)
            : null;
        $bookingSetupNotice = null;
        if ($pageCompany && $taxiSetup->appliesTo($pageCompany) && ! $taxiSetup->isBookingModuleAllowed($pageCompany)) {
            $bookingSetupNotice = $taxiSetup->status($pageCompany, auth()->user())['booking_block_message']
                ?? __('Voeg eerst een voertuig toe voordat je de boekingsmodule plaatst.');
            $catalogComponents = array_values(array_filter(
                $catalogComponents,
                fn (array $c) => ! $taxiSetup->isBookingComponentId((string) ($c['id'] ?? ''))
            ));
        }

        $themeComponentDefaults = [];
        foreach ($componentService->all() as $themeComp) {
            $themeId = trim((string) ($themeComp->id ?? ''));
            if ($themeId === '' || empty($themeComp->theme_slug)) {
                continue;
            }
            $themeComponentDefaults['component:'.$themeId] = $componentService->defaultSectionData($themeId);
        }

        $wizardIndexQuery = $this->websitePagesIndexQuery($request);
        $wizardBackUrl = $this->resolveTenantWizardReturnUrl($request);
        $classicEditUrl = route('admin.website-pages.edit', ['website_page' => $website_page]);
        if ($website_page->module_name) {
            $classicEditUrl .= '?module='.rawurlencode($website_page->module_name);
        }
        if ($wizardIndexQuery !== []) {
            $classicEditUrl .= (str_contains($classicEditUrl, '?') ? '&' : '?').http_build_query($wizardIndexQuery);
        }

        $builderV2EditUrl = route('admin.website-pages.builder-v2.edit', ['website_page' => $website_page]);
        if ($website_page->module_name) {
            $builderV2EditUrl .= '?module='.rawurlencode($website_page->module_name);
        }
        if ($wizardIndexQuery !== []) {
            $builderV2EditUrl .= (str_contains($builderV2EditUrl, '?') ? '&' : '?').http_build_query($wizardIndexQuery);
        }

        $previewUrl = route('admin.website-pages.preview', $website_page);
        if ($website_page->module_name) {
            $previewUrl .= '?module='.rawurlencode($website_page->module_name);
        }

        $env = app(\App\Services\EnvService::class);
        $googleMapsApiKey = $this->websiteBuilder->resolveGoogleMapsApiKeyForPage($website_page);
        if ($googleMapsApiKey === '') {
            $googleMapsApiKey = trim((string) ($env->getGoogleMapsApiKey() ?? ''));
        }
        $googleMapsMapId = $this->websiteBuilder->resolveGoogleMapsMapIdForPage($website_page);
        if ($googleMapsMapId === '') {
            $googleMapsMapId = $env->getGoogleMapsMapId() ?? '';
        }

        $siteBranding = $this->websiteBuilder->getSiteBrandingForWebsitePage($website_page);

        $bootstrap = [
            'page' => [
                'id' => (int) $website_page->id,
                'title' => (string) $website_page->title,
                'menuTitle' => (string) ($website_page->menu_title ?? ''),
                'slug' => (string) $website_page->slug,
                'pageType' => (string) $website_page->page_type,
                'moduleName' => $website_page->module_name,
                'companyId' => $website_page->company_id,
            ],
            'pageMeta' => $this->buildPageMetaPayloadForBuilder($request, $website_page),
            'pageMetaOptions' => $this->buildPageMetaOptionsForBuilder($request, $website_page),
            'themeSlug' => $themeSlug,
            'themeName' => $themeFormContext['defaultTheme']?->name ?? $themeSlug,
            'homeSections' => $homeSections,
            'defaults' => $defaults,
            'catalog' => [
                'sections' => array_map(
                    static fn ($sectionType) => is_array($sectionType) && isset($sectionType['label']) && is_string($sectionType['label'])
                        ? array_merge($sectionType, ['label' => __($sectionType['label'])])
                        : $sectionType,
                    WebsitePage::getAvailableHomeSectionTypesForTheme($themeSlug)
                ),
                'components' => $catalogComponents,
                'disabledComponents' => $disabledCatalogComponents,
            ],
            'taxiBookingSetupNotice' => $bookingSetupNotice,
            'taxiVehiclesUrl' => \Illuminate\Support\Facades\Route::has('admin.taxi.vehicles.index')
                ? route('admin.taxi.vehicles.index')
                : null,
            'componentDefaults' => array_merge([
                'component:taxi.boekingsmodule' => app(\App\Services\NexaTaxiBookingPricingService::class)->getDefaultSectionConfig(),
                'component:taxi.boekingsmodule_v2' => app(\App\Services\NexaTaxiBookingPricingService::class)->getDefaultSectionConfig(),
                'component:taxi.algemene_boekingsmodule' => app(\App\Services\NexaTaxiBookingPricingService::class)->getDefaultSectionConfig(),
                'component:taxiroyaal.boekingsmodule' => app(\App\Services\NexaTaxiBookingPricingService::class)->getDefaultSectionConfig(),
            ], $themeComponentDefaults, $this->googleReviewsComponentDefaultsForBuilder($website_page)),
            'routes' => [
                'save' => route('admin.website-pages.builder-v2.update', ['website_page' => $website_page]),
                'updateMeta' => route('admin.website-pages.builder-v2.update-meta', ['website_page' => $website_page]),
                'generateSeo' => route('admin.website-pages.generate-seo'),
                'generateSectionImage' => route('admin.website-pages.generate-section-image'),
                'preview' => $previewUrl,
                'blockPreview' => route('admin.website-pages.block-preview'),
                'toggleComponentDisabled' => route('admin.frontend-components.toggle-disabled'),
                'classicEdit' => $classicEditUrl,
                'index' => route('admin.website-pages.index', $wizardIndexQuery),
                'self' => $builderV2EditUrl,
                'uploadHeroImage' => route('admin.website-pages.upload-hero-image'),
                'uploadFooterLogo' => route('admin.website-pages.upload-footer-logo'),
                'uploadWebsiteMedia' => route('admin.website-media.upload'),
                'websiteMediaServeBase' => url('/website-media'),
                'postcodeLookup' => route('admin.postcode.lookup'),
                'nexaPricingEdit' => route('admin.nexa-pricing.edit'),
            ],
            'nexaPricing' => app(\App\Services\NexaPricingService::class)->get(),
            'capabilities' => $this->builderCapabilitiesForPage($request, $website_page),
            'googleMapsApiKey' => $googleMapsApiKey,
            'googleMapsMapId' => $googleMapsMapId,
            'siteBrandingLogoUrl' => (string) ($siteBranding['logo_url'] ?? ''),
            'wizardBackUrl' => $wizardBackUrl,
            'emailTemplates' => $emailTemplatesForBuilder,
            'heroicons' => \App\Support\HeroiconSelectOptions::catalogForPicker(),
        ];

        return view('admin.website-pages-v2.edit', [
            'page' => $website_page,
            'bootstrap' => $bootstrap,
            'wizardBackUrl' => $wizardBackUrl,
        ]);
    }

    /**
     * Pagina-informatie (titel, slug, module, SEO, …) vanuit de v2 builder.
     */
    public function updatePageMetaV2(Request $request, WebsitePage $website_page): JsonResponse
    {
        $this->ensureSuperAdmin();
        $this->hydrateWebsitePageWizardParamsFromSession($request);

        $moduleName = $this->resolveCanonicalModuleName($request->input('module_name'));
        $usesModuleDatabase = $this->websitePageUsesSeparateModuleDatabase($website_page, $moduleName);
        $connection = $usesModuleDatabase ? $website_page->getConnectionName() : null;
        $slugRule = $this->buildSlugUniqueRule(
            $connection,
            $moduleName,
            (int) $website_page->id,
            $this->resolveCompanyIdForWebsitePageSlugRule($request, $website_page)
        );
        $companyIdRules = $this->websitePageCompanyIdValidationRules($request, $website_page, $connection);

        try {
            $data = $request->validate(array_merge([
                'slug' => [
                    'required',
                    'string',
                    'max:255',
                    'regex:/^[a-z0-9\-]+$/',
                    $slugRule,
                ],
                'title' => 'required|string|max:255',
                'menu_title' => 'nullable|string|max:80',
                'meta_description' => 'nullable|string|max:500',
                'page_type' => 'required|in:home,about,contact,custom,module',
                'module_name' => 'nullable|string|max:255',
                'frontend_theme_id' => 'nullable|integer|exists:frontend_themes,id',
                'is_active' => 'boolean',
                'show_in_menu' => 'boolean',
                'sort_order' => 'nullable|integer|min:0',
            ], $companyIdRules), [
                'slug.unique' => __('Deze slug wordt al gebruikt voor dit bedrijf binnen deze module. Kies een andere slug.'),
                'company_id.required' => __('Kies een bedrijf waaraan deze pagina wordt gekoppeld.'),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'ok' => false,
                'message' => collect($e->errors())->flatten()->first(),
                'errors' => $e->errors(),
            ], 422);
        }

        $data['is_active'] = $request->boolean('is_active', true);
        $menuTitleInput = $request->input('menu_title', $request->input('menuTitle'));
        if ($menuTitleInput !== null) {
            $data['menu_title'] = $menuTitleInput;
        }
        $connForSchema = $website_page->getConnection()->getName();
        $showInMenuValue = $this->requestHasInput($request, 'show_in_menu')
            ? $request->boolean('show_in_menu')
            : (bool) $website_page->getAttribute('show_in_menu');
        if (! $this->websitePagesTableHasColumn($connForSchema, 'show_in_menu')) {
            unset($data['show_in_menu']);
        } else {
            $data['show_in_menu'] = $showInMenuValue;
        }
        $this->ensureWebsitePagesSortOrderColumn($connForSchema);
        if (! $this->websitePagesTableHasColumn($connForSchema, 'sort_order')) {
            unset($data['sort_order']);
        } else {
            $data['sort_order'] = $this->resolveWebsitePageSortOrderForSave($request, $website_page);
        }
        $data['module_name'] = $moduleName;
        if (WebsitePage::isCentralMarketingWelcomeSlug((string) $website_page->slug)
            && ($website_page->module_name === null || $website_page->module_name === '')) {
            $data['slug'] = WebsitePage::CENTRAL_WELCOME_SLUG;
            $data['module_name'] = null;
            $data['page_type'] = 'custom';
            if (\Illuminate\Support\Facades\Schema::connection($connForSchema)->hasColumn($website_page->getTable(), 'company_id')) {
                $data['company_id'] = null;
            }
        }
        $this->mergeCompanyIdIntoWebsitePageSaveData($data, $request, $connForSchema, $website_page);
        $this->mergeMenuTitleIntoWebsitePageSaveData($data, $connForSchema, $website_page);
        $activeTheme = $this->resolveThemeModelForWebsitePageSave($request, $data, $moduleName);
        $resolvedThemeId = $activeTheme ? (int) $activeTheme->id : null;
        if ($this->websitePagesTableHasColumn($connForSchema, 'frontend_theme_id')) {
            $data['frontend_theme_id'] = $resolvedThemeId;
        } else {
            unset($data['frontend_theme_id']);
        }

        try {
            $website_page->update($data);
            $mirrorSyncData = $data;
            if ($resolvedThemeId !== null) {
                $mirrorSyncData['frontend_theme_id'] = $resolvedThemeId;
            }
            $this->syncWebsitePageMirrorConnection($website_page->fresh(), $mirrorSyncData);
        } catch (\Throwable $e) {
            \Log::error('Website page builder v2 meta update failed', [
                'page_id' => $website_page->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => __('Opslaan mislukt: :error', ['error' => $e->getMessage()]),
            ], 422);
        }

        $fresh = $website_page->fresh();
        $resolvedTheme = $this->websiteBuilder->getThemeForPage($fresh);

        return response()->json([
            'ok' => true,
            'message' => __('Pagina-informatie opgeslagen.'),
            'pageMeta' => $this->buildPageMetaPayloadForBuilder($request, $fresh),
            'page' => [
                'title' => (string) $fresh->title,
                'menuTitle' => (string) ($fresh->menu_title ?? ''),
                'slug' => (string) $fresh->slug,
                'pageType' => (string) $fresh->page_type,
                'moduleName' => $fresh->module_name,
                'companyId' => $fresh->company_id,
            ],
            'themeSlug' => $resolvedTheme?->slug ?? 'modern',
            'themeName' => $resolvedTheme?->name ?? ($resolvedTheme?->slug ?? 'modern'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPageMetaPayloadForBuilder(Request $request, WebsitePage $page): array
    {
        $themeFormContext = $this->websitePageThemeFormContext($request, $page);
        $selectedThemeId = $themeFormContext['selectedThemeId'];

        return [
            'title' => (string) $page->title,
            'menuTitle' => (string) ($page->menu_title ?? ''),
            'slug' => (string) $page->slug,
            'pageType' => (string) $page->page_type,
            'moduleName' => $page->module_name,
            'frontendThemeId' => $selectedThemeId !== null && $selectedThemeId !== ''
                ? (int) $selectedThemeId
                : null,
            'isActive' => (bool) $page->is_active,
            'showInMenu' => (bool) ($page->show_in_menu ?? true),
            'sortOrder' => (int) ($page->sort_order ?? 0),
            'metaDescription' => (string) ($page->meta_description ?? ''),
            'companyId' => $page->company_id !== null && $page->company_id !== ''
                ? (int) $page->company_id
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPageMetaOptionsForBuilder(Request $request, WebsitePage $page): array
    {
        $installedModules = $this->moduleManager->getInstalledModules();
        $moduleThemes = $this->getModuleThemesForForm($installedModules);
        $themeFormContext = $this->websitePageThemeFormContext($request, $page);
        $tenant = $this->buildWebsitePageCompanyContext($request, $page);
        $isCentralWelcome = WebsitePage::isCentralMarketingWelcomeSlug((string) $page->slug)
            && ($page->module_name === null || $page->module_name === '');

        return [
            'modules' => collect($installedModules)->map(function ($module) use ($moduleThemes) {
                $name = $module->getName();
                $moduleModel = $moduleThemes->get($name);
                $themeId = $moduleModel?->frontend_theme_id ?? $moduleModel?->theme?->id;

                return [
                    'name' => $name,
                    'displayName' => $module->getDisplayName(),
                    'themeId' => $themeId !== null && $themeId !== '' ? (int) $themeId : null,
                ];
            })->values()->all(),
            'themes' => $themeFormContext['selectableThemes']->map(static fn ($theme) => [
                'id' => (int) $theme->id,
                'name' => (string) $theme->name,
                'slug' => (string) ($theme->slug ?? ''),
            ])->values()->all(),
            'isCentralWelcome' => $isCentralWelcome,
            'slugReadonly' => $isCentralWelcome,
            'tenant' => [
                'visible' => (bool) $tenant['visible'],
                'showCompanyDropdown' => (bool) $tenant['show_company_dropdown'],
                'storedCompanyName' => $tenant['stored_company']?->name,
                'effectiveCompanyName' => $tenant['effective_company']?->name,
                'companies' => $tenant['companies']->map(static fn ($company) => [
                    'id' => (int) $company->id,
                    'name' => (string) $company->name,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * Sla alleen home_sections op vanuit de v2 builder (JSON).
     */
    public function updateV2(Request $request, WebsitePage $website_page): JsonResponse
    {
        $this->ensureSuperAdmin();
        $request->validate([
            'home_sections' => 'required|array',
        ]);
        // InputBag::get() gooit 400 op arrays; all()[key] houdt dotted keys en boolean false intact.
        $jsonPayload = $request->json()->all();
        $input = $jsonPayload['home_sections'] ?? null;
        if (! is_array($input)) {
            $input = $request->input('home_sections');
        }
        if (! is_array($input)) {
            $input = [];
        }

        $saveData = [
            'page_type' => $website_page->page_type,
            'frontend_theme_id' => $website_page->frontend_theme_id,
            'module_name' => $website_page->module_name,
            'company_id' => $website_page->company_id,
        ];
        $activeTheme = $this->resolveThemeModelForWebsitePageSave($request, $saveData, $website_page->module_name);
        $themeSlug = $activeTheme ? ($activeTheme->slug ?? 'modern') : 'modern';

        $orderInput = $input['section_order'] ?? null;
        if (is_array($orderInput)) {
            $input['section_order'] = implode(',', array_values(array_filter($orderInput, fn ($k) => is_string($k) && $k !== '')));
        }

        $rawStoredHomeSections = is_array($website_page->home_sections) ? $website_page->home_sections : [];
        $existingSections = $website_page->getHomeSections();

        foreach (['footer', 'copyright', 'visibility', 'admin_collapsed'] as $preserveKey) {
            if (! array_key_exists($preserveKey, $input) && array_key_exists($preserveKey, $existingSections)) {
                $input[$preserveKey] = $existingSections[$preserveKey];
            }
        }

        $removedSectionKeys = $this->parseRemovedSectionKeysFromInput($input, $request);
        $isHome = $website_page->page_type === 'home' || $website_page->slug === 'home';
        // V2 stuurt de complete JSON-volgorde. Ontbrekende componenten zijn bewust verwijderd;
        // mergePreservedComponentSectionOrder is alleen nodig voor klassieke form-posts.

        try {
            $homeSections = $isHome
                ? $this->normalizeHomeSections($input, $themeSlug, false, [], $removedSectionKeys, $rawStoredHomeSections)
                : $this->normalizeHomeSections($input, $themeSlug, true, [], $removedSectionKeys, $rawStoredHomeSections);

            $taxiSetup = app(\App\Modules\NexaTaxi\Services\TaxiTenantSetupService::class);
            $pageCompany = $website_page->company_id
                ? Company::query()->find((int) $website_page->company_id)
                : null;
            if (
                $pageCompany
                && $taxiSetup->appliesTo($pageCompany)
                && ! $taxiSetup->isBookingModuleAllowed($pageCompany)
                && $taxiSetup->sectionOrderContainsBooking($homeSections['section_order'] ?? [])
            ) {
                return response()->json([
                    'ok' => false,
                    'message' => $taxiSetup->status($pageCompany, auth()->user())['booking_block_message']
                        ?? __('Voeg eerst een voertuig toe voordat je de boekingsmodule plaatst.'),
                ], 422);
            }

            $reviewsCompanyId = $this->resolveGoogleReviewsCompanyIdForSave(
                ['company_id' => $website_page->company_id, 'home_sections' => $homeSections],
                $website_page,
                $request
            );
            $this->persistGoogleReviewsSettingsFromHomeSectionsInput($input, $reviewsCompanyId, $request);

            $website_page->update(['home_sections' => $homeSections]);
            $this->syncWebsitePageMirrorConnection($website_page->fresh(), ['home_sections' => $homeSections]);
        } catch (\Throwable $e) {
            \Log::error('Website page builder v2 update failed', [
                'page_id' => $website_page->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => __('Opslaan mislukt: :error', ['error' => $e->getMessage()]),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => __('Pagina opgeslagen.'),
            'homeSections' => $website_page->fresh()->getHomeSections(),
        ]);
    }

    protected function ensureSuperAdmin(): void
    {
        $user = auth()->user();
        $companyId = $this->resolveTenantCompanyIdForWebsitePagesList(request());
        $page = request()->route('website_page');
        if ($companyId === null && is_object($page) && isset($page->company_id) && $page->company_id) {
            $companyId = (int) $page->company_id;
        }

        app(TenantConfigAccessService::class)->assertWebsiteAccess($user, $companyId);
    }

    /**
     * Pagina's zoals getoond op de admin-index (centrale site of geselecteerde tenant).
     *
     * @return Collection<int, WebsitePage>
     */
    private function loadWebsitePagesForCurrentAdminContext(Request $request): Collection
    {
        $tenantCompanyId = $this->resolveTenantCompanyIdForWebsitePagesList($request);
        $websitePagesTenantScopedActive = $tenantCompanyId !== null;

        if ($websitePagesTenantScopedActive) {
            $pages = $this->websiteBuilder->loadAllPagesForAdminIndex(
                $tenantCompanyId,
                true
            );
            $pages = $pages
                ->filter(function ($page) use ($tenantCompanyId) {
                    if (! $page instanceof WebsitePage) {
                        return false;
                    }
                    $cid = $page->company_id;

                    return $cid !== null && $cid !== '' && (int) $cid === $tenantCompanyId;
                })
                ->values();
        } else {
            $pages = $this->websiteBuilder->loadAllPagesForAdminIndex(null, false)
                ->filter(function ($page) {
                    if (! $page instanceof WebsitePage) {
                        return false;
                    }
                    $cid = $page->company_id ?? null;

                    return $cid === null || $cid === '';
                })
                ->values();
        }

        if ($websitePagesTenantScopedActive) {
            $pages = $pages->reject(function ($page) {
                if (! $page instanceof WebsitePage) {
                    return false;
                }

                return WebsitePage::isCentralMarketingWelcomeSlug((string) $page->slug)
                    && ($page->module_name === null || $page->module_name === '')
                    && (! isset($page->company_id) || $page->company_id === null || $page->company_id === '');
            })->values();
        }

        return $pages;
    }

    private function websitePagesAreSameAdminRow(WebsitePage $left, WebsitePage $right): bool
    {
        if ((int) $left->id !== (int) $right->id) {
            return false;
        }

        return strtolower((string) ($left->module_name ?? '')) === strtolower((string) ($right->module_name ?? ''));
    }

    /**
     * @return array{gpsTracking: bool, superAdmin: bool}
     */
    private function builderCapabilitiesForPage(Request $request, WebsitePage $page): array
    {
        $companyId = (int) ($page->company_id ?: $this->resolveTenantCompanyIdForWebsitePagesList($request) ?: 0);
        $company = $companyId > 0 ? Company::query()->find($companyId) : null;

        return [
            'gpsTracking' => app(CompanyEntitlementService::class)->allows($company, \App\Support\TenantPackageCapability::GPS_TRACKING),
            'superAdmin' => (bool) auth()->user()?->hasRole('super-admin'),
        ];
    }

    /**
     * Tenant/wizard-context voor de lijst website-pagina's: gekozen bedrijf in sidebar of wizard_company in URL.
     */
    private function resolveTenantCompanyIdForWebsitePagesList(Request $request): ?int
    {
        $wizardListId = $this->resolveExplicitWizardCompanyId($request);
        if ($wizardListId !== null) {
            return $wizardListId;
        }

        return $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
    }

    /**
     * Querystring + hidden fields voor navigatie (wizard of super-admin met tenant in sidebar).
     *
     * @return array<string, int>
     */
    private function websitePagesIndexQuery(Request $request): array
    {
        $q = [];
        $fwRaw = $request->input('from_wizard');
        $fromWizardFlag = $request->boolean('from_wizard')
            || $fwRaw === '1'
            || $fwRaw === 1
            || $fwRaw === true;

        if ($fromWizardFlag) {
            $companyId = $request->input('wizard_company');
            if ($companyId !== null && $companyId !== '' && is_numeric($companyId)) {
                $q = [
                    'from_wizard' => 1,
                    'wizard_company' => (int) $companyId,
                    'wizard_step' => AdminCompanyWizardController::clampStep((int) $request->input('wizard_step', 6)),
                ];
            }
        }

        if (auth()->check() && auth()->user()->hasRole('super-admin')) {
            $fromRequest = $request->input('tenant_company');
            if ($fromRequest !== null && $fromRequest !== '' && is_numeric($fromRequest)) {
                if (! isset($q['wizard_company'])) {
                    $q['tenant_company'] = (int) $fromRequest;
                }
            } elseif (! isset($q['wizard_company'])) {
                $st = session('selected_tenant');
                if ($st !== null && $st !== '' && is_numeric($st)) {
                    $q['tenant_company'] = (int) $st;
                }
            }
        }

        return $q;
    }

    private function resolveTenantWizardReturnUrl(Request $request): ?string
    {
        $q = $this->websitePagesIndexQuery($request);
        if ($q === [] || ! isset($q['wizard_company'], $q['wizard_step'])) {
            return null;
        }
        $company = Company::find($q['wizard_company']);
        if (! $company) {
            return null;
        }

        return route('admin.companies.wizard.step', [$company, $q['wizard_step']]);
    }

    /**
     * Zorg dat POST/PUT wizard_company/from_wizard krijgt als die velden door formulier-limiet of navigatie ontbreken
     * maar de tenant-onboarding-sessie nog actief is.
     */
    private function hydrateWebsitePageWizardParamsFromSession(Request $request): void
    {
        if ($request->filled('wizard_company') && is_numeric($request->input('wizard_company'))) {
            return;
        }
        $sid = session(AdminCompanyWizardController::SESSION_ACTIVE_ONBOARDING_COMPANY_ID);
        if ($sid === null || $sid === '' || ! is_numeric($sid) || ! Company::whereKey((int) $sid)->exists()) {
            return;
        }
        $request->merge([
            'from_wizard' => '1',
            'wizard_company' => (string) (int) $sid,
            'wizard_step' => (string) AdminCompanyWizardController::clampStep((int) $request->input('wizard_step', 6)),
        ]);
    }

    /**
     * Of `company_id` op de centrale website_pages-tabel bestaat (public). Module-connecties geven vaak false
     * terug voor Schema::hasColumn terwijl rijen wél in public.website_pages staan — merge dan niet overslaan.
     */
    private function centralWebsitePagesHasCompanyIdColumn(): bool
    {
        $table = (new WebsitePage)->getTable();

        return Schema::connection(config('database.default'))->hasColumn($table, 'company_id');
    }

    /**
     * Koppel website_pages aan een bedrijf (tenant) wanneer de kolom bestaat: wizard, geselecteerde tenant of user.company_id.
     */
    private function mergeCompanyIdIntoWebsitePageSaveData(array &$data, Request $request, string $connectionForSchema, ?WebsitePage $existing): void
    {
        if (! $this->centralWebsitePagesHasCompanyIdColumn()) {
            return;
        }
        if ($existing !== null
            && WebsitePage::isCentralMarketingWelcomeSlug((string) $existing->slug)
            && ($existing->module_name === null || $existing->module_name === '')) {
            $data['company_id'] = null;

            return;
        }
        $resolved = $this->resolveWebsitePageCompanyIdForPersistence($request, $existing);
        if ($resolved !== null) {
            $data['company_id'] = $resolved;

            return;
        }
        if ($existing !== null) {
            $data['company_id'] = $existing->getAttribute('company_id');
        }
    }

    /**
     * Tenant/wizard/sessie: welk bedrijf impliciet actief is (zonder formulier-dropdown).
     */
    /**
     * Alleen tenant/sidebar (normaal gebruik). Geen wizard_company — die gaat via resolveExplicitWizardCompanyId().
     */
    private function resolveWebsitePageCompanyIdFromImplicitContext(Request $request): ?int
    {
        if (auth()->check() && auth()->user()->hasRole('super-admin')) {
            $tc = $request->input('tenant_company');
            if ($tc !== null && $tc !== '' && is_numeric($tc)) {
                $id = (int) $tc;

                return Company::whereKey($id)->exists() ? $id : null;
            }
            $st = session('selected_tenant');
            if ($st !== null && $st !== '') {
                $id = (int) $st;

                return Company::whereKey($id)->exists() ? $id : null;
            }
        }
        $user = auth()->user();
        if ($user && $user->company_id) {
            $id = (int) $user->company_id;

            return Company::whereKey($id)->exists() ? $id : null;
        }

        return null;
    }

    /**
     * Wizard-flow: company_id = wizard_company uit URL/hidden velden (niet de sidebar-tenant).
     */
    private function resolveExplicitWizardCompanyId(Request $request): ?int
    {
        $raw = $request->input('wizard_company');
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }
        $id = (int) $raw;
        if (! Company::whereKey($id)->exists()) {
            return null;
        }

        $fw = $request->input('from_wizard');
        $fromWizard = $request->boolean('from_wizard')
            || $fw === '1'
            || $fw === 1
            || $fw === true;

        $hasWizardStep = $request->has('wizard_step')
            && $request->input('wizard_step') !== null
            && $request->input('wizard_step') !== '';

        if ($fromWizard || $hasWizardStep) {
            return $id;
        }

        return null;
    }

    /**
     * Definitieve company_id bij opslaan: bestaande koppeling blijft; anders impliciete tenant; anders gekozen dropdown.
     */
    private function resolveWebsitePageCompanyIdForPersistence(Request $request, ?WebsitePage $existing): ?int
    {
        if ($existing !== null) {
            $cid = $existing->getAttribute('company_id');
            if ($cid !== null && $cid !== '') {
                return (int) $cid;
            }
        }
        if ($existing !== null
            && WebsitePage::isCentralMarketingWelcomeSlug((string) $existing->slug)
            && ($existing->module_name === null || $existing->module_name === '')) {
            return null;
        }

        $wizardId = $this->resolveExplicitWizardCompanyId($request);
        if ($wizardId !== null) {
            return $wizardId;
        }

        $rawCompany = $request->input('company_id');
        if ($rawCompany !== null && $rawCompany !== '' && is_numeric($rawCompany)) {
            $id = (int) $rawCompany;

            return Company::whereKey($id)->exists() ? $id : null;
        }

        $implicit = $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        if ($implicit !== null) {
            return $implicit;
        }

        return $this->resolveWizardCompanyIdFromOnboardingSession();
    }

    private function resolveWizardCompanyIdFromOnboardingSession(): ?int
    {
        $sid = session(AdminCompanyWizardController::SESSION_ACTIVE_ONBOARDING_COMPANY_ID);
        if ($sid === null || $sid === '' || ! is_numeric($sid)) {
            return null;
        }
        $id = (int) $sid;

        return Company::whereKey($id)->exists() ? $id : null;
    }

    /**
     * Validatieregels voor company_id wanneer de kolom bestaat en er geen impliciete tenant is.
     *
     * @return array<string, array<int, mixed>>
     */
    private function websitePageCompanyIdValidationRules(Request $request, ?WebsitePage $existing, ?string $moduleConnection): array
    {
        if (! $this->centralWebsitePagesHasCompanyIdColumn()) {
            return [];
        }
        if (! auth()->check() || ! auth()->user()->hasRole('super-admin')) {
            return [];
        }
        if ($this->resolveExplicitWizardCompanyId($request) !== null
            || $this->resolveWebsitePageCompanyIdFromImplicitContext($request) !== null
            || ($request->filled('company_id') && is_numeric($request->input('company_id')))) {
            return ['company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')]];
        }

        // Centrale NEXA Suite-pagina's (geen tenant): bedrijf is optioneel.
        return ['company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')]];
    }

    /**
     * Context voor super-admin UI: opgeslagen bedrijf, impliciete tenant, of dropdown om te kiezen.
     *
     * @return array{visible: bool, has_company_column: bool, stored_company: ?\App\Models\Company, effective_company: ?\App\Models\Company, stored_id: ?int, show_company_dropdown: bool, companies: \Illuminate\Support\Collection<int, \App\Models\Company>}
     */
    /**
     * Website-voorbeeld: tenant-site (dev: ?_tenant_host=… op APP_URL; productie: primair domein)
     * of de centrale NEXA-site als er geen tenant is gekozen.
     * Inclusief nexa_admin_preview + admin_back voor terug naar admin.
     * Zonder tenant: lege ?_tenant_host= wist een eerder gesimuleerde tenant uit de sessie.
     */
    private function buildWebsiteDevPreviewUrl(Request $request, ?WebsitePage $page): ?string
    {
        $company = $this->resolveCompanyForWebsiteDevPreview($request, $page);
        $host = $this->resolveTenantPreviewHost($company);

        $adminBack = $page !== null
            ? route('admin.website-pages.edit', array_merge(['website_page' => $page], $this->websitePagesIndexQuery($request)), false)
            : route('admin.website-pages.index', $this->websitePagesIndexQuery($request), false);

        $previewQuery = [
            'nexa_admin_preview' => 1,
            'admin_back' => $adminBack,
        ];

        $devParam = (string) config('tenancy.dev_effective_host_query_param', '');

        if ($host === null || $host === '') {
            if (! app()->isProduction() && $devParam !== '') {
                $previewQuery[$devParam] = '';
            }

            return url('/').'?'.http_build_query($previewQuery, '', '&', PHP_QUERY_RFC3986);
        }

        if (! app()->isProduction() && $devParam !== '') {
            $previewQuery[$devParam] = $host;

            return url('/').'?'.http_build_query($previewQuery, '', '&', PHP_QUERY_RFC3986);
        }

        $scheme = $request->secure() ? 'https' : 'http';

        return $scheme.'://'.$host.'/?'.http_build_query($previewQuery, '', '&', PHP_QUERY_RFC3986);
    }

    private function resolveCompanyForWebsiteDevPreview(Request $request, ?WebsitePage $page): ?Company
    {
        if ($page !== null && $page->getAttribute('company_id')) {
            $found = Company::query()->find((int) $page->company_id);
            if ($found) {
                return $found;
            }
        }

        $context = $this->buildWebsitePageCompanyContext($request, $page);
        $fromContext = $context['effective_company'] ?? $context['stored_company'] ?? null;
        if ($fromContext instanceof Company) {
            return $fromContext;
        }

        $tenantId = $this->resolveTenantCompanyIdForWebsitePagesList($request);
        if ($tenantId !== null) {
            return Company::query()->find($tenantId);
        }

        return null;
    }

    private function resolveTenantPreviewHost(?Company $company): ?string
    {
        if ($company === null) {
            return null;
        }

        return TenantFrontendUrl::resolvePrimaryHostForCompany((int) $company->id);
    }

    private function buildWebsitePageCompanyContext(Request $request, ?WebsitePage $page): array
    {
        $isSuperAdmin = auth()->check() && auth()->user()->hasRole('super-admin');
        $storedId = $page !== null ? $page->getAttribute('company_id') : null;
        $storedId = ($storedId !== null && $storedId !== '') ? (int) $storedId : null;
        $storedCompany = $storedId ? Company::query()->find($storedId) : null;
        $implicitId = $this->resolveExplicitWizardCompanyId($request)
            ?? $this->resolveWebsitePageCompanyIdFromImplicitContext($request);
        $implicitCompany = $implicitId ? Company::query()->find($implicitId) : null;
        $hasColumn = $this->centralWebsitePagesHasCompanyIdColumn()
            || ($page !== null && Schema::connection($page->getConnection()->getName())->hasColumn((new WebsitePage)->getTable(), 'company_id'));
        $visible = $isSuperAdmin && $hasColumn;
        $showCompanyDropdown = $visible && $storedId === null && $implicitId === null;
        $companies = ($visible && $storedId === null)
            ? Company::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        return [
            'visible' => $visible,
            'has_company_column' => $hasColumn,
            'stored_company' => $storedCompany,
            'effective_company' => $implicitCompany,
            'stored_id' => $storedId,
            'show_company_dropdown' => $showCompanyDropdown,
            'companies' => $companies,
        ];
    }

    /**
     * @param  iterable<int, WebsitePage>  $pages
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function websitePagesCompanyNameMapForIndex(iterable $pages): \Illuminate\Support\Collection
    {
        if (! auth()->check() || ! auth()->user()->hasRole('super-admin')) {
            return collect();
        }
        $ids = collect($pages)
            ->pluck('company_id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Company::query()
            ->whereIn('id', $ids)
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name]);
    }
}
