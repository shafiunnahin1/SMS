<?php

namespace App\Http\Middleware;

use App\Support\PortalPages;
use Closure;
use Illuminate\Http\Request;

// D322 (6) ACC.7: a student / parent portal page the institution switched off (or set to view only) is refused here
class PortalPageGate
{
    public function handle(Request $request, Closure $next)
    {
        $code = PortalPages::refusal($request, $request->user());
        if ($code !== null) {
            return response()->json(['success' => false, 'error' => $code, 'message' => __('errors.'.$code)], 403);
        }
        return $next($request);
    }
}
