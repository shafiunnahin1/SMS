<?php

namespace App\Http\Middleware;

use App\Models\MobileDevice;
use App\Services\Mobile\MobileTokenService;
use Closure;
use Illuminate\Http\Request;

// Alias `mobile.device` (D273 RM.1): after `tenant`, `auth:sanctum` and `tenant.user` on /api/mobile/v1. Binds the phone the token
// belongs to as `mobile.device` and notes when it was last seen (at most once a minute, no request data stored).
class CurrentMobileDevice
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->user()?->currentAccessToken();
        $device = MobileTokenService::isMobile($token)
            ? MobileDevice::where('user_id', $request->user()->id)->where('device_uuid', MobileTokenService::uuidOf($token))->first()
            : null;
        if (!$device || $device->isRevoked()) {   // the Sanctum callback already refuses these; kept as a second lock
            return response()->json(['success' => false, 'error' => 'unauthenticated', 'message' => __('errors.unauthenticated')], 401);
        }
        if (!$device->last_seen_at || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        app()->instance('mobile.device', $device);
        try {
            return $next($request);
        } finally {
            app()->forgetInstance('mobile.device');
        }
    }
}
