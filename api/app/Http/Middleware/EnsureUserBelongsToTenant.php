<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Alias `tenant.user`: runs after `tenant` + `auth:sanctum` on every tenant route, so even routes without a role
// check require user.institution_id === bound tenant.
class EnsureUserBelongsToTenant
{
    public function handle(Request $request, Closure $next)
    {
        $user   = $request->user();
        $tenant = app('currentInstitution');          // `tenant` middleware ran first, so this is bound
        // D250 MB.2: a branch token works only on its own branch's host, and only while the head office may still enter it
        $branchId = $user ? \App\Services\Branches\BranchSessionService::branchOf($user->currentAccessToken()) : null;
        if ($branchId !== null) {
            $svc = app(\App\Services\Branches\BranchSessionService::class);
            if ($branchId !== (int) $tenant->id || !$svc->allowed($user, $tenant)) {
                return response()->json(['success' => false, 'error' => 'institution_mismatch', 'message' => __('errors.institution_mismatch')], 403);
            }
            $svc->actAs($user, $tenant);
            try {
                $response = $next($request);
                if (!$request->isMethodSafe() && !$request->is('api/v1/branch-session/leave')) {
                    $svc->recordWrite($user, $request->method(), (string) $request->route()?->uri(), $response->getStatusCode());
                }
                return $response;
            } finally {
                app()->forgetInstance('branch.actor');
            }
        }
        if (!$user || in_array($user->role, \App\Models\User::PLATFORM_ROLES, true) || (int) $user->institution_id !== (int) $tenant->id) {
            return response()->json(['success' => false, 'error' => 'institution_mismatch',
                                     'message' => __('errors.institution_mismatch')], 403);
        }
        // D275 ADF.2: a student or parent token is refused while the admission is incomplete
        if (in_array($user->role, ['student', 'parent'], true) && app(\App\Services\Admission\AdmissionCompletionService::class)->blocksLogin($user)) {
            return response()->json(['success' => false, 'error' => 'admission_incomplete', 'message' => __('errors.admission_incomplete')], 403);
        }
        return $next($request);
    }
}
