<?php

namespace App\Http\Middleware;

use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;

// D390 (4) TCH.1: self-registered teachers are strangers who share one platform institution, so only the routes named here - each about
// the caller alone - open for them; every other tenant route answers 404. Their wallet routes answer 404 at every real institution,
// where a teacher has no wallet (D390 (4) 3).
class SelfTeacherBoundary
{
    private const WALLET = 'api/v1/teacher/wallet';
    private const OWN = [
        'PATCH api/v1/auth/change-password', 'GET api/v1/auth/sessions', 'DELETE api/v1/auth/sessions/{id}', 'POST api/v1/auth/logout-all', 'PUT api/v1/auth/locale',
        'GET api/v1/notifications', 'PATCH api/v1/notifications/read-all', 'PATCH api/v1/notifications/{id}/read',
        'PUT api/v1/push-device', 'DELETE api/v1/push-device', 'GET api/v1/push-preference', 'PUT api/v1/push-preference', 'GET api/v1/alarm', 'PUT api/v1/alarm',
        'GET api/v1/profile', 'PUT api/v1/profile', 'POST api/v1/profile/contact', 'POST api/v1/profile/contact/verify', 'GET api/v1/teacher/features',
        'GET api/v1/page-guides/{page}', 'GET api/v1/guide-dismissals', 'PUT api/v1/guide-dismissals/{page}', 'DELETE api/v1/guide-dismissals/{page}',
        'GET ' . self::WALLET, 'POST ' . self::WALLET . '/recharge-requests', 'POST ' . self::WALLET . '/bkash', 'POST ' . self::WALLET . '/gift-coupon',
    ];

    public function handle(Request $request, Closure $next)
    {
        $uri = $request->route()->uri();
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $open = Tenancy::current()?->institution_type === 'teachers' ? in_array("{$method} {$uri}", self::OWN, true) : !(str_starts_with($uri, self::WALLET) && $request->user()?->role === 'teacher');   // other roles get the route's own 403
        abort_unless($open, 404);
        return $next($request);
    }
}
