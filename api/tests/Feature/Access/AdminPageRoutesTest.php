<?php

namespace Tests\Feature\Access;

use App\Support\{AdminPageRoutes, AdminPages};
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// D312 DLG.2: every live route that admits `admin` is classified - admin menu page(s), shared read-only lookup or real admin only;
// page keys are grantable ones; the never-grantable areas stay principal-only; a lookup is read-only.
class AdminPageRoutesTest extends TestCase
{
    /** grantable pages with no admin route of their own yet (their screens are not built) */
    private const NO_ROUTES_YET = ['sms-templates', 'sms-campaigns', 'emergency'];

    public function test_every_admin_route_is_classified(): void
    {
        $unclassified = [];
        $reached = [];
        foreach (Route::getRoutes() as $route) {
            $roles = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'role:'));
            if (!$roles || !in_array('admin', explode(',', substr($roles, 5)), true) || !str_starts_with($route->uri(), 'api/v1/')) continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $t = AdminPageRoutes::resolve($method, substr($route->uri(), 7));
                if ($t === null) { $unclassified[] = "{$method} {$route->uri()}"; continue; }
                if (is_array($t)) {
                    $this->assertNotEmpty($t);
                    foreach ($t as $k) { $this->assertContains($k, AdminPages::keys(), "{$method} {$route->uri()} names an unknown page"); $reached[$k] = true; }
                } else {
                    $this->assertContains($t, [AdminPageRoutes::LOOKUP, AdminPageRoutes::PRINCIPAL]);
                    if ($t === AdminPageRoutes::LOOKUP) $this->assertSame('GET', $method, "{$route->uri()}: a lookup is read-only");
                }
            }
        }
        $this->assertSame([], $unclassified, 'classify these routes in App\Support\AdminPageRoutes');
        $this->assertSame(self::NO_ROUTES_YET, array_values(array_diff(AdminPages::keys(), array_keys($reached))));
    }

    public function test_never_grantable_areas_and_samples(): void
    {
        foreach (['GET subscription/modules', 'POST subscription/checkout', 'POST admin/handover/new-admin', 'PUT admin/users/5/page-grants',
            'GET admin/portal-pages/student', 'POST admin/domains', 'PUT admin/settings/payments/gateways/x', 'POST admin/staff', 'PUT admin/staff-mode',
            'GET audit-logs', 'POST students/5/anonymize', 'POST branches/2/enter', 'GET wallet/recharge-requests', 'DELETE admin/departments/3'] as $r) {
            [$m, $p] = explode(' ', $r, 2);
            $this->assertSame(AdminPageRoutes::PRINCIPAL, AdminPageRoutes::resolve($m, $p), $r);
        }
        $this->assertSame(AdminPageRoutes::LOOKUP, AdminPageRoutes::resolve('GET', 'students'));
        $this->assertSame(AdminPageRoutes::LOOKUP, AdminPageRoutes::resolve('HEAD', 'subjects'));
        $this->assertSame(['students'], AdminPageRoutes::resolve('POST', 'students'));
        $this->assertSame(['students'], AdminPageRoutes::resolve('PUT', 'students/9'));
        $this->assertSame(['subjects'], AdminPageRoutes::resolve('PUT', 'subjects/9'));
        $this->assertSame(['collect'], AdminPageRoutes::resolve('POST', 'fees/collect'));
        $this->assertSame(['results'], AdminPageRoutes::resolve('GET', 'exams/1/subjects/2/entry'));
        $this->assertSame(['exams'], AdminPageRoutes::resolve('POST', 'exams/1/publish'));
        $this->assertSame(['roll-setup'], AdminPageRoutes::resolve('POST', 'academic/years/3/roll-setup/apply'));
        $this->assertSame(AdminPageRoutes::PRINCIPAL, AdminPageRoutes::resolve('POST', 'hr/payroll-runs/4/approve'));   // D322 ACC.8: never grantable
        $this->assertSame(AdminPageRoutes::PRINCIPAL, AdminPageRoutes::resolve('POST', 'imports'));
        $this->assertSame(['exports'], AdminPageRoutes::resolve('GET', 'admin/exports'));   // D322 ACC.8: grantable now
        $this->assertSame(['achievers'], AdminPageRoutes::resolve('POST', 'admin/site/achievers'));
        $this->assertNull(AdminPageRoutes::resolve('GET', 'no-such-area'));
    }
}
