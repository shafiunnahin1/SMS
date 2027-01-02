<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as RouteDef;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// docs/TESTING.md "RouteMiddlewareContractTest" (Step 8.2): every route, read from the router itself - every tenant route has
// auth:sanctum + tenant.user (+ module: when it belongs to a module); no closures; tenancy.bypass only on /super/*, and every
// /super/* route is central-host + super_admin + tenancy.bypass; every /writer/* route (D65) is central-host + the writer roles +
// password.fresh and never bypasses; nothing on tenant:optional serves tenant data. A new route that
// fits none of the known groups fails here until it is placed in one.
class RouteMiddlewareContractTest extends TestCase
{
    /** Framework routes outside the API (each with its reason) */
    private const FRAMEWORK = [
        'GET /' => 'D202 PUB.4: the SPA shell with the institution\'s SEO tags (PublicShellController, no session)',
        'GET up' => 'Laravel health ping (no data)',
        'GET storage/{path}' => 'local private-disk serving of signed temporaryUrl() links (signature checked by Laravel)',
        'PUT storage/{path}' => 'Laravel 12 local-disk upload for signed temporaryUploadUrl() links - we never issue one; unsigned = refused (SecurityHeadersTest)',
        'GET api/v1/sanctum/csrf-cookie' => 'Sanctum CSRF cookie for the SPA login',
    ];

    /** API routes without a login - each must answer without tenant data */
    private const PUBLIC = [
        'POST api/v1/public/institutions' => 'D90 pending signup, central host, gated exposure and signup limiter; no token',
        'POST api/v1/public/institutions/{id}/verify' => 'D90 recipient proof, central host and challenge limiter; no token',
        'POST api/v1/public/institutions/{id}/verification' => 'D90 central resend, generic 202 and tracking/contact limiters',
        'GET api/v1/public/learners/class-levels' => 'D165 ST.1: central host; the active class names only, throttle 30/min',
        'POST api/v1/public/learners' => 'D165 ST.1: central host; an inactive student account in the learners institution until the mobile code, signup limiter',
        'POST api/v1/public/learners/{id}/verify' => 'D165 ST.1: central host; the mobile code switches the pending account on, challenge limiter',
        'POST api/v1/public/learners/{id}/resend' => 'D165 ST.1: central host; a new code to the pending account\'s own mobile, resend limiter',
        'POST api/v1/public/teacher-accounts' => 'D390 TCH.1: central host; an inactive teacher account in the teachers institution until the mobile code, signup limiter',
        'POST api/v1/public/teacher-accounts/{id}/verify' => 'D390 TCH.1: central host; the mobile code switches the pending account on, challenge limiter',
        'POST api/v1/public/teacher-accounts/{id}/resend' => 'D390 TCH.1: central host; a new code to the pending account\'s own mobile, resend limiter',
        'GET api/v1/bootstrap' => 'theme, terms, enabled modules - allow-listed settings only',
        'GET api/v1/health' => 'status only',
        'POST api/v1/auth/login' => 'throttle:login', 'POST api/v1/auth/verify-otp' => 'throttle:otp',   // D68 (4)
        'POST api/v1/auth/google' => 'throttle:login; R2.1.1/D111 Google sign-in of an existing verified-email account only',
        'POST api/v1/auth/forgot-password' => 'throttle:login', 'POST api/v1/auth/reset-password' => 'throttle:login',
        'GET api/v1/wallet/student/bkash/callback' => 'D218 WAL.3: central host; finds its own record by ref (D58 pattern), throttle 60/min',
        'GET api/v1/fees/payment/{gateway}/notify' => 'D217 OPAY.1: central host; the ref finds the payment, the gateway adapter authenticates; throttle 120/min',
        'POST api/v1/fees/payment/{gateway}/notify' => 'D217 OPAY.1: the same notification by POST',
        'POST api/v1/dev/fakeqr/pay' => 'D217 OPAY.1: the fake gateway simulator, registered outside production only; throttle 60/min',
        'GET api/v1/billing/bkash/callback' => 'central host; finds its own record by ref (D58), throttle 60/min',
        'GET api/v1/qb/student-orders/bkash/callback' => 'QB.9: central host; finds its own order by ref, throttle 60/min',
        'GET api/v1/billing/subscription/bkash/callback' => 'D187 SUB.2: central host; finds its own checkout by ref, throttle 60/min',
        'GET api/v1/public/qb/quizzes' => 'QB.10: central host; public quizzes only, throttle:public-quiz 300/min',
        'GET api/v1/public/qb/quizzes/{id}' => 'QB.10: central host; questions without answers, throttle:public-quiz 300/min',
        'POST api/v1/public/qb/quizzes/{id}/check' => 'QB.10: central host; marks only (never the answers), nothing saved, throttle:public-quiz 300/min',
        'GET api/v1/public/platform' => 'D251 LND.1: central host; landing page types, module prices and video only, throttle 60/min',
        'GET api/v1/public/platform/logo' => 'D262 LOGO.1: central host; the platform logo image the Super Admin uploaded, nothing private, throttle 120/min',
    ];

    /** D202 PUB.4: the SEO shell, robots and sitemap - the paths infra/nginx.conf sends to Laravel; no auth, no tenant binding, no web group */
    private const SHELL = ['GET notices', 'GET admission', 'GET privacy', 'GET terms', 'GET robots.txt', 'GET sitemap.xml'];

    /** D202 PUB.2: tenant-host routes without a login - the public website only */
    private const TENANT_PUBLIC = ['GET api/v1/public/site', 'GET api/v1/public/notices', 'GET api/v1/public/calendar', 'GET api/v1/public/alumni', 'POST api/v1/public/admission', 'GET api/v1/public/admission/cycle/{id}/transparency', 'GET api/v1/public/admission/status', 'GET api/v1/public/admission/cycles', 'GET api/v1/public/verify/{code}',
        'GET api/v1/public/teachers', 'GET api/v1/public/people', 'GET api/v1/public/achievers', 'GET api/v1/public/testimonials',
        'GET api/v1/public/gallery', 'GET api/v1/public/gallery/{id}', 'GET api/v1/public/manifest'];   // D209 ACY.3, ACY.5; D210 CERT.1; D286 WEB.1; D364 GAL.1, LOGO.2

    /** Routes for a signed-in user on EITHER host (Super Admin on central, everyone else on their own host) */
    private const ANY_HOST_AUTH = ['GET api/v1/auth/me', 'POST api/v1/auth/logout', 'POST api/v1/uploads/from-link' /* D394 UPL.3: an outside file, no tenant data */];
    // D273 RM.1: the mobile app's own-account routes (like the web's /auth/logout and sessions: no subscription or password gate);
    // every OTHER mobile route is a data route and must carry password.fresh and subscription as well
    private const MOBILE_ACCOUNT = ['POST api/mobile/v1/auth/logout', 'GET api/mobile/v1/devices', 'POST api/mobile/v1/devices/{id}/revoke', 'PUT api/mobile/v1/devices/current/push-token',
        'GET api/mobile/v1/bootstrap'];   // D273 RM.2: modules, terms and branding, like the web's public bootstrap (no subscription gate)
    // D273 RM.2: before sign-in, on the institution's host only: what the web's login page shows, rate-limited
    private const MOBILE_PUBLIC = ['GET api/mobile/v1/bootstrap/public' => 'throttle:mobile-public'];
    // D273 RM.2: routes that answer 426 app_update_required to an app below config('mobile.min_app_version')
    private const MOBILE_VERSIONED = ['POST api/mobile/v1/auth/login', 'GET api/mobile/v1/bootstrap'];

    /** URI prefix (after api/v1/) => the module that must gate it (ModuleGate, config/release.php) */
    private const MODULES = [
        'students' => 'students', 'enrollments' => 'enrollments', 'attendance' => 'attendance', 'attendance-devices' => 'attendance_devices', 'branches' => 'multi_branch', 'fees/' => 'fees', 'parent/fees' => 'fees',
        'exams' => 'exams', 'results' => 'exams', 'parent/children/{id}/results' => 'exams', 'parent/children/{id}/attendance' => 'attendance',
        'sms-logs' => 'sms', 'subscription/sms-credits' => 'sms', 'admin/settings/sms-sender' => 'sms', 'admin/reports' => 'reports',
        'accountant/reports' => 'reports', 'imports' => 'data_migration', 'parent/consents' => 'students', 'students/{id}/enrollments' => 'enrollments',
    ];

    /** @return array<string, RouteDef> "METHOD uri" => route */
    private function routes(): array
    {
        $out = [];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            foreach (array_diff($r->methods(), ['HEAD']) as $m) $out["{$m} {$r->uri()}"] = $r;
        }
        return $out;
    }

    private static function has(RouteDef $r, string $mw): bool { return in_array($mw, $r->gatherMiddleware(), true); }
    private static function hasPrefix(RouteDef $r, string $p): bool { return (bool) array_filter($r->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, $p)); }

    public function test_every_route_is_in_a_known_group_with_its_middleware(): void
    {
        $problems = [];
        foreach ($this->routes() as $key => $r) {
            if (isset(self::FRAMEWORK[$key])) continue;
            $uri = $r->uri();
            if (in_array($key, self::SHELL, true)) {
                if (!str_starts_with($r->getActionName(), 'App\\Http\\Controllers\\Public\\PublicShellController@')) $problems[] = "{$key}: not the SEO shell controller";
                if ($r->gatherMiddleware() !== []) $problems[] = "{$key}: the shell takes no middleware (no session, auth or tenant binding)";
                continue;
            }
            // D273 RM: the mobile app's API - only on an institution's host, never tenant:optional or bypassing tenancy
            if (str_starts_with($uri, 'api/mobile/')) {
                if (!str_starts_with($uri, 'api/mobile/v1/')) { $problems[] = "{$key}: unversioned mobile route"; continue; }
                if ($r->getActionName() === 'Closure') $problems[] = "{$key}: closure route";
                if (self::has($r, 'tenant:optional') || self::has($r, 'tenant:central') || self::has($r, 'tenancy.bypass')) $problems[] = "{$key}: invalid mobile boundary";
                $versioned = in_array($key, self::MOBILE_VERSIONED, true) || !in_array($key, [...self::MOBILE_ACCOUNT, ...array_keys(self::MOBILE_PUBLIC)], true);
                if ($versioned && !self::has($r, 'mobile.version')) $problems[] = "{$key}: missing mobile.version";
                if (isset(self::MOBILE_PUBLIC[$key])) {
                    foreach (['tenant', 'locale', self::MOBILE_PUBLIC[$key]] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                    if (self::hasPrefix($r, 'auth:')) $problems[] = "{$key}: a public mobile route takes no token";
                    continue;
                }
                if ($key === 'POST api/mobile/v1/auth/login') {
                    foreach (['tenant', 'locale', 'throttle:login'] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                    if (self::hasPrefix($r, 'auth:')) $problems[] = "{$key}: the login takes no token";
                    continue;
                }
                $need = ['tenant', 'locale', 'auth:sanctum', 'tenant.user', 'mobile.device'];
                if (!in_array($key, self::MOBILE_ACCOUNT, true)) array_push($need, 'password.fresh', 'subscription');
                foreach ($need as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                continue;
            }
            if (!str_starts_with($uri, 'api/v1/')) { $problems[] = "{$key}: outside api/v1 and not a known framework route"; continue; }
            if ($r->getActionName() === 'Closure') $problems[] = "{$key}: closure route";
            $path = substr($uri, strlen('api/v1/'));

            // D90 adds one exact unauthenticated tenant-bound identity endpoint, not a general public exception.
            if ($key === 'POST api/v1/auth/activate') {
                foreach (['tenant', 'locale', 'throttle:activation-verify'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid activation boundary";
                continue;
            }
            // D250 MB.2: the branch host takes a one-time head office entry code - tenant-bound, no login, throttled
            if ($key === 'POST api/v1/branch-session/start') {
                foreach (['tenant', 'locale', 'throttle:10,1'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid branch-entry boundary";
                continue;
            }
            // D249 ADV.1: device punches - tenant-bound, no login; the device signs each batch (device.auth), behind its module and a per-device throttle
            if ($key === 'POST api/v1/device/punches') {
                foreach (['tenant', 'device.auth', 'module:attendance_devices', 'throttle:device'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid device boundary";
                continue;
            }
            // D383 WIFI.1: the attendance phone - tenant-bound, no login; its own key (presence.key), its module and a throttle per key
            if (in_array($key, ['POST api/v1/presence/events', 'POST api/v1/presence/status'], true)) {
                foreach (['tenant', 'locale', 'presence.key', 'module:teacher_attendance', 'throttle:presence'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid attendance phone boundary";
                continue;
            }
            // D324 FEE.4: a receipt's QR page - tenant-bound, no login, behind the fees module and the verify-code throttle (works without the website)
            if ($key === 'GET api/v1/public/fee-receipts/{code}') {
                foreach (['tenant', 'locale', 'module:fees', 'throttle:verify-code'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid receipt-page boundary";
                continue;
            }
            // D379 LGL.1: the published privacy policy and terms - tenant-bound, no login, a throttle; needed whatever the modules are
            if ($key === 'GET api/v1/public/legal/{doc}') {
                foreach (['tenant', 'locale', 'throttle:60,1'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid legal-page boundary";
                continue;
            }
            // D202 PUB.2: the institution's public website - tenant-bound, no login, behind its module and a throttle (never tenant:optional)
            if (in_array($key, self::TENANT_PUBLIC, true)) {
                foreach (['tenant', 'locale', 'module:public_site', 'throttle:60,1'] as $mw) if (!self::has($r, $mw)) $problems[] = "$key: missing $mw";
                if ($key === 'POST api/v1/public/admission' && !self::has($r, 'throttle:admission')) $problems[] = "$key: missing throttle:admission";
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant:optional') || self::has($r, 'tenancy.bypass')) $problems[] = "$key: invalid public-site boundary";
                continue;
            }
            if (isset(self::PUBLIC[$key])) {
                if (self::hasPrefix($r, 'auth:') || self::has($r, 'tenant')) $problems[] = "{$key}: listed public but has auth/tenant";
                if (str_starts_with($path, 'auth/') && !self::has($r, $path === 'auth/verify-otp' ? 'throttle:otp' : 'throttle:login')) $problems[] = "{$key}: login-type route without its throttle";   // D68 (4): the code check has its own limiter
                continue;
            }
            if (in_array($key, self::ANY_HOST_AUTH, true)) {
                if (!self::has($r, 'auth:sanctum') || !self::has($r, 'host.user') || !self::has($r, 'tenant:optional')) $problems[] = "{$key}: needs tenant:optional + auth:sanctum + host.user";
                continue;
            }
            if (str_starts_with($path, 'super/')) {
                foreach (['tenant:central', 'auth:sanctum', 'role:super_admin', 'tenancy.bypass'] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                continue;
            }
            if (str_starts_with($path, 'writer/')) {                           // D65 QB.2: the question-bank writers' panel - platform content, no tenant
                foreach (['tenant:central', 'auth:sanctum', 'role:content_writer,content_moderator,super_admin', 'password.fresh'] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                if (self::has($r, 'tenancy.bypass')) $problems[] = "{$key}: the writers' panel never bypasses tenancy";
                continue;
            }
            if (str_starts_with($path, 'platform/')) {                         // D350 GDE.2: platform page guides - central, super admin only, no tenant
                foreach (['tenant:central', 'auth:sanctum', 'role:super_admin'] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
                if (self::has($r, 'tenancy.bypass')) $problems[] = "{$key}: platform guides never bypass tenancy";
                continue;
            }
            // everything else: a tenant route
            foreach (['tenant', 'auth:sanctum', 'tenant.user', 'password.fresh', 'subscription'] as $mw) if (!self::has($r, $mw)) $problems[] = "{$key}: missing {$mw}";
            if (self::has($r, 'tenancy.bypass')) $problems[] = "{$key}: tenancy.bypass outside /super";
            // the most specific prefix decides (students/{id}/enrollments belongs to enrollments, not students)
            $best = null;
            foreach (self::MODULES as $prefix => $module) {
                $match = str_contains($prefix, '{') ? $path === $prefix : str_starts_with($path, $prefix);
                if ($match && ($best === null || strlen($prefix) > strlen($best))) $best = $prefix;
            }
            $module = $best === null ? null : self::MODULES[$best];
            if ($module && !self::has($r, "module:{$module}")) $problems[] = "{$key}: missing module:{$module}";
        }
        $this->assertSame([], $problems);
    }

    public function test_tenancy_bypass_and_optional_tenant_are_used_only_where_listed(): void
    {
        foreach ($this->routes() as $key => $r) {
            $path = substr($r->uri(), strlen('api/v1/'));
            if (self::has($r, 'tenancy.bypass')) $this->assertStringStartsWith('super/', $path, "{$key}: tenancy.bypass");
            if (self::has($r, 'tenant:optional')) $this->assertTrue(isset(self::PUBLIC[$key]) || in_array($key, self::ANY_HOST_AUTH, true), "{$key}: tenant:optional serves no tenant data");
        }
    }

    public function test_the_listed_exceptions_still_exist(): void
    {
        $all = $this->routes();
        foreach ([...array_keys(self::FRAMEWORK), ...array_keys(self::PUBLIC), ...self::ANY_HOST_AUTH, ...self::TENANT_PUBLIC, 'GET api/v1/public/fee-receipts/{code}', 'GET api/v1/public/legal/{doc}', ...self::SHELL, ...self::MOBILE_ACCOUNT, ...array_keys(self::MOBILE_PUBLIC), ...self::MOBILE_VERSIONED] as $key) {
            $this->assertArrayHasKey($key, $all, "stale exception {$key}");
        }
    }
}
