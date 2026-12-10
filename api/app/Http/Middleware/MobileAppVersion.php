<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Alias `mobile.version` (D273 RM.2, mobile-app.md section 8 (2)): an app older than config('mobile.min_app_version') gets
// 426 app_update_required with the minimum, so it can show "please update". The version comes from the X-App-Version header,
// else the login body's app_version, else the version this phone registered with. Work waiting on the phone is not lost:
// the app keeps it and sends it after the update.
class MobileAppVersion
{
    public const HEADER = 'X-App-Version';

    public function handle(Request $request, Closure $next)
    {
        $version = collect([$request->header(self::HEADER), $request->input('app_version'),
            app()->bound('mobile.device') ? app('mobile.device')->app_version : null])->first(fn ($v) => self::valid($v));
        if ($version !== null && version_compare($version, (string) config('mobile.min_app_version'), '<')) {
            return response()->json(['success' => false, 'error' => 'app_update_required', 'message' => __('errors.app_update_required'),
                'data' => ['min_app_version' => (string) config('mobile.min_app_version')]], 426);
        }
        return $next($request);
    }

    /** Plain numbers and dots (1.4.0), as MobileLoginRequest validates; anything else is ignored here (the login answers 422) */
    public static function valid(mixed $v): bool
    {
        return is_string($v) && strlen($v) <= 20 && preg_match('/\A\d+(\.\d+){0,3}\z/', $v) === 1;
    }
}
