<?php

namespace App\Http\Middleware;

use App\Support\AdminPanel;
use Closure;
use Illuminate\Http\Request;

// D312 (3) DLG.3: runs right after the login checks, before the department-mode switch, StaffIdentityBoundary and the role middleware.
class AdminPanelSwitch
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $decision = AdminPanel::decide($request, $user);
        if ($decision === AdminPanel::VIEW_ONLY) {   // D322 (2) ACC.1
            return response()->json(['success' => false, 'error' => 'page_view_only', 'message' => __('errors.page_view_only')], 403);
        }
        if ($decision === false) {
            return response()->json(['success' => false, 'error' => 'page_not_granted', 'message' => __('errors.page_not_granted')], 403);
        }
        if ($decision === true) {
            AdminPanel::enter($request, $user);
            // D206 TDM.3 as D312 (3) keeps it: never on their own matters
            if (\App\Support\OwnMatter::refused($request, $user)) {
                return response()->json(['success' => false, 'error' => 'own_matter', 'message' => __('errors.own_matter')], 403);
            }
        }
        return $next($request);
    }
}
