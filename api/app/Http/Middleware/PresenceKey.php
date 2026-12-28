<?php

namespace App\Http\Middleware;

use App\Services\Presence\PresencePhones;
use Closure;
use Illuminate\Http\Request;

// Alias `presence.key` (D383 (1) WIFI.1): after `tenant`. The Bearer value is the attendance key of ONE approved phone of this institution;
// it opens nothing but the two routes behind this middleware. 401 only for a key that is void for good: the app then forgets it.
class PresenceKey
{
    public function __construct(private PresencePhones $phones) {}

    public function handle(Request $request, Closure $next)
    {
        $found = $this->phones->byKey($request->bearerToken());
        if (!$found) return response()->json(['success' => false, 'error' => 'unauthenticated', 'message' => __('errors.unauthenticated')], 401);
        $request->attributes->set('presence.phone', $found[0]);
        $request->attributes->set('presence.user', $found[1]);
        return $next($request);
    }
}
