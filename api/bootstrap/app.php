<?php

use App\Exceptions\TenantNotBoundException;
use App\Http\Middleware\{AcademicYearMiddleware, EnsureHostUser, EnsurePasswordChanged, EnsureUserBelongsToTenant, FeatureMiddleware, ModuleMiddleware, PlatformScope,
    RoleMiddleware, SubscriptionCheck, TenantMiddleware};
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Psr\Log\LogLevel;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // D202 PUB.4: the SEO shell, robots.txt and sitemap.xml - outside the web group (no session, no cookie)
        then: fn () => \Illuminate\Support\Facades\Route::group([], base_path('routes/public.php')),
    )
    ->withMiddleware(function (Middleware $middleware) {
        // D51: requests from our own SPA (same host) get a session + CSRF check (Sanctum stateful); SessionBearer then uses the
        // session's token. Requests without a matching Referer/Origin (mobile, API clients, tests) stay stateless Bearer requests.
        $middleware->statefulApi();
        // An API guest gets the 401 envelope (exceptions below), never a redirect to a `login` route that does not exist (that was a 500)
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);          // security-checklist.md: HSTS, nosniff, no framing
        $middleware->throttleApi();                                                   // API 300/min per user (owner, 2026-10-11): the `api` limiter in AppServiceProvider
        $middleware->appendToGroup('api', \App\Http\Middleware\SessionBearer::class);
        // Laravel sorts middleware by priority and would run `auth:sanctum` first: the session's token must be in place before it
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\SessionBearer::class);
        // docs/I18N.md section 6: the tenant, then its language, BEFORE `auth:sanctum` - so even "please log in" is in the right language
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, TenantMiddleware::class);
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\SetLocale::class);
        // D33/D86: authenticate the bearer/session identity before rejecting salary support access, before tenant lookup.
        $middleware->appendToGroup('api', \App\Http\Middleware\SalarySensitiveScope::class);
        $middleware->prependToPriorityList(TenantMiddleware::class, \App\Http\Middleware\SalarySensitiveScope::class);
        $middleware->alias([
            'tenant'         => TenantMiddleware::class,            // modes: tenant | tenant:optional | tenant:central
            'tenant.user'    => EnsureUserBelongsToTenant::class,
            'host.user'      => EnsureHostUser::class,              // routes on both hosts (/auth/me, /auth/logout)
            'password.fresh' => EnsurePasswordChanged::class,
            'tenancy.bypass' => PlatformScope::class,               // Super Admin /super/* only
            'module'         => ModuleMiddleware::class,
            'feature'        => FeatureMiddleware::class,
            'role'           => RoleMiddleware::class,
            'subscription'   => SubscriptionCheck::class,
            'academic_year'  => AcademicYearMiddleware::class,
            'mobile.device'  => \App\Http\Middleware\CurrentMobileDevice::class,   // D273 RM.1: the phone behind a mobile token
            'mobile.version' => \App\Http\Middleware\MobileAppVersion::class,      // D273 RM.2: an app below config('mobile.min_app_version') gets 426
            'device.auth'    => \App\Http\Middleware\DeviceAuth::class,      // D249 ADV.1: signed device punches, no login
            'presence.key'   => \App\Http\Middleware\PresenceKey::class,   // D383 WIFI.1: the key of an attendance phone, no login
            'locale'         => \App\Http\Middleware\SetLocale::class,     // right after `tenant` (docs/I18N.md section 6, D53)
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A tenant model used without a bound tenant is a code bug that could have leaked data: alert loudly
        $exceptions->level(TenantNotBoundException::class, LogLevel::CRITICAL);
        // Step 9.1 (D64): an unexpected exception also alerts a person (webhook/email, throttled, no message text - AlertService).
        // Expected refusals are not alerts: validation, auth, 404 are in Laravel's dontReport; business rules and SMS retries are skipped here.
        $exceptions->reportable(function (\Throwable $e) {
            if ($e instanceof \App\Exceptions\BusinessException || $e instanceof \App\Exceptions\SmsGatewayException) return;
            app(\App\Services\Ops\AlertService::class)->exception($e);
        });

        // Standard error envelope for the API (docs/API-ERRORS.md)
        $api = fn (Request $request) => $request->is('api/*');
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($api) {
            if (!$api($request)) return null;
            // D273 RM.1: the phone was revoked - the app wipes its local data (mobile-app.md section 16)
            $error = app()->bound(\App\Services\Mobile\MobileTokenService::REVOKED_FLAG) ? 'device_revoked' : 'unauthenticated';
            app()->forgetInstance(\App\Services\Mobile\MobileTokenService::REVOKED_FLAG);
            return response()->json(['success' => false, 'error' => $error, 'message' => __("errors.{$error}")], 401);
        });
        $exceptions->render(fn (ValidationException $e, Request $request) => $api($request)
            ? response()->json(['success' => false, 'error' => 'validation_failed', 'message' => __('errors.validation_failed'), 'errors' => $e->errors()], 422) : null);
        // Laravel turns ModelNotFoundException into this before render callbacks run; also covers unknown API paths
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($api) {
            if (!$api($request)) return null;
            // an unknown path matched no route, so SetLocale never ran: the app's own language code still decides
            if (!$request->route() && in_array($l = \App\Http\Middleware\SetLocale::fromHeader($request), config('i18n.supported'), true)) app()->setLocale($l);
            return response()->json(['success' => false, 'error' => 'not_found', 'message' => __('errors.not_found')], 404);
        });
    })->create();
