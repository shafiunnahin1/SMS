<?php

namespace App\Support;

use App\Models\AdminPageGrant;
use App\Models\User;
use Illuminate\Http\Request;

// D312 (3) DLG.3: a teacher, accountant or staff member working in the admin panel (header X-Admin-Panel: 1). On a route that admits
// `admin`, ONE request is handled as `admin` when the route belongs to a page the real admin granted them (AdminPageRoutes), or is a
// shared read-only lookup. The role is changed in memory only - the User model never saves it (User::booted), as D206 does.
// A route of a page not granted, a principal-only route and any unmapped route get 403 `page_not_granted` (fails closed).
final class AdminPanel
{
    public const ATTRIBUTE = 'admin_panel_user_id';
    public const ROLES = ['teacher', 'accountant', 'institution_staff'];

    /** null: nothing to do; true: handle as admin; false: refuse */
    public static function decide(Request $request, ?User $user): ?bool
    {
        if (!$user || $request->header('X-Admin-Panel') !== '1' || !in_array($user->role, self::ROLES, true) || !$user->is_active) return null;
        $route = $request->route();
        if (!$route) return null;
        $roles = [];
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'role:')) $roles = array_merge($roles, explode(',', substr($m, 5)));
        }
        if (!in_array('admin', $roles, true)) return null;   // not an admin route: their own rights only
        $target = AdminPageRoutes::resolve($request->method(), preg_replace('#^api/v1/#', '', $route->uri()));
        $ok = $target === AdminPageRoutes::LOOKUP
            || (is_array($target) && AdminPageGrant::where('user_id', $user->id)->whereIn('page_key', $target)->exists());
        if ($ok) return true;
        // a route their own role already opens stays theirs (no more rights than before); anything else is refused
        return in_array($user->role, $roles, true) ? null : false;
    }

    public static function enter(Request $request, User $user): void
    {
        $request->attributes->set(self::ATTRIBUTE, $user->id);
        self::asAdmin($user);
    }

    /** a user object of the panel user (the signed-in one or a fresh copy) acts as admin for this request */
    public static function asAdmin(?User $user): ?User
    {
        if ($user && app()->bound('request') && (int) request()->attributes->get(self::ATTRIBUTE) === (int) $user->id
            && in_array($user->getOriginal('role'), self::ROLES, true)) {
            $user->setAttribute('role', 'admin');
            $user->adminPanel = true;
        }
        return $user;
    }

    public static function active(?User $user): bool
    {
        return (bool) ($user?->adminPanel ?? false);
    }
}
