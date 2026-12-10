<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Services\{DomainService, InstitutionSettings, ModuleGate, ThemeService};
use App\Services\Mobile\SyncScope;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D273 RM.2 (mobile-app.md sections 2ka, 8, 16). The tenant is the Host, as on the web.
class BootstrapController extends Controller
{
    public function __construct(private ThemeService $themes, private ModuleGate $gate, private InstitutionSettings $settings,
        private DomainService $domains, private SyncScope $scope) {}

    /** GET /bootstrap/public - before sign-in: "is this your institution?" Only what the web's login page already shows; no personal data. */
    public function public()
    {
        $i = Tenancy::current();
        $lang = $this->settings->language($i);
        return response()->json(['success' => true, 'data' => [
            'institution'     => ['name' => $i->name, 'institution_type' => $i->institution_type],
            'logo_url'        => $this->themes->getTheme($i)['logo_url'] ?? null,
            'locales'         => ['default' => $lang['default'], 'enabled' => $lang['enabled'], 'dir' => $this->dirs($lang['enabled'])],
            'min_app_version' => (string) config('mobile.min_app_version'),
            'canonical_host'  => $this->canonicalHost($i),
        ]]);
    }

    /** GET /bootstrap - after sign-in: modules, terms, languages, branding, minimum version, server time and the sync entities of this role */
    public function show(Request $request)
    {
        $i = Tenancy::current();
        $user = $request->user();
        $lang = $this->settings->language($i);
        return response()->json(['success' => true, 'data' => [
            'institution'     => $i->only(['id', 'name', 'institution_type']),
            'user'            => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role, 'locale' => $user->locale ?? null],
            'modules'         => $this->gate->enabledModules($i),
            'terms'           => $this->terms($i),
            'locales'         => ['default' => $lang['default'], 'enabled' => $lang['enabled'], 'dir' => $this->dirs($lang['enabled'])],
            'theme'           => $this->themes->getTheme($i),
            'min_app_version' => (string) config('mobile.min_app_version'),
            'canonical_host'  => $this->canonicalHost($i),
            'server_time'     => now()->toIso8601String(),
            'sync_entities'   => $this->scope->entityNames($user),
        ]]);
    }

    /** Section 2ka (6): the address the app should use; today always the subdomain (DomainService, custom domains come later) */
    private function canonicalHost(Institution $i): string
    {
        return (string) parse_url($this->domains->primaryUrl($i), PHP_URL_HOST);
    }

    /** Type defaults merged with the institution's overrides, per key and locale (as the web's /api/v1/bootstrap) */
    private function terms(Institution $i): array
    {
        $out = [];
        foreach (config("institution_types.{$i->institution_type}.terms", []) as $key => $byLocale) {
            $out[$key] = array_merge($byLocale, ($i->terminology ?? [])[$key] ?? []);
        }
        return $out;
    }

    private function dirs(array $locales): array
    {
        return array_intersect_key(InstitutionSettings::DIR, array_flip($locales));
    }
}
