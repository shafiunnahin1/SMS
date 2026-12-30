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

    public const VIEW_ONLY = 'view_only';

    /** null: nothing to do; true: handle as admin; false: refuse; VIEW_ONLY: the page is granted to view only and this is a write
     *  (D322 (2) ACC.1) */
    public static function decide(Request $request, ?User $user): bool|string|null
    {
        if (!$user || !in_array($user->role, self::ROLES, true) || !$user->is_active) return null;
        $route = $request->route();
        if (!$route) return null;
        $roles = null;   // the roles the route really admits: the rule of its group and its own both apply; null = no role rule
        foreach ($route->gatherMiddleware() as $m) {
            if (!is_string($m) || !str_starts_with($m, 'role:')) continue;
            $list = explode(',', substr($m, 5));
            $roles = $roles === null ? $list : array_values(array_intersect($roles, $list));
        }
        if ($request->header('X-Admin-Panel') !== '1') return config('auth_policy.own_work_gate') ? self::ownWork($request, $user, $roles ?? []) : null;
        $path = preg_replace('#^api/v1/#', '', $route->uri());
        $target = AdminPageRoutes::resolve($request->method(), $path);
        // a shared list is the admin's for a person with a page of the panel; without any tick it is their own rights only. The class,
        // group and year lists have no role rule: a staff member had their department's classes there (ONEP.1, D353 (3))
        if ($target === AdminPageRoutes::LOOKUP && in_array('admin', $roles ?? ['admin'], true)) {
            return AdminPageGrant::where('user_id', $user->id)->whereIn('page_key', AdminPages::keys())->exists() ? true : null;
        }
        if (!in_array('admin', $roles ?? [], true)) return null;   // not an admin route: their own rights only
        if (is_array($target)) $target = array_values(array_intersect([...$target, ...AdminPageRoutes::parts($request->method(), $path, $request->all())], AdminPages::keys()));   // D322 ACC.8: never-grantable pages ignore old grants
        $access = is_array($target) && $target ? AdminPageGrant::where('user_id', $user->id)->whereIn('page_key', $target)->pluck('access')->all() : [];
        // D322 (2): a read needs any grant; a write needs an edit grant
        $read = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        if ($access && ($read || in_array('edit', $access, true))) return true;
        if ($access && in_array($user->role, $roles, true)) return null;   // their own role already writes here
        if ($access) return self::VIEW_ONLY;
        // a route their own role already opens stays theirs (no more rights than before); anything else is refused
        return in_array($user->role, $roles, true) ? null : false;
    }

    // D353 (2) ONEP.1: own work on an admin page the person has "none" on is refused too (the page left their menu). Own pages with
    // no page on the access page stay (D353 (4)): own leave request (with its substitute choice), notices, own salary and payouts.
    public const OWN_KEEPS = ['leave', 'substitution', 'notices', 'teacher_payouts', 'payouts'];
    /** own-work routes that do not admit admin, with the admin page they belong to */
    public const OWN_ROUTES = ['GET teacher/batches' => ['batches']];

    /** a request without the panel header: null (their own rights) or false (the page is "none" for them) */
    private static function ownWork(Request $request, User $user, array $roles): ?bool
    {
        if (Tenancy::current()?->institution_type === 'teachers') return null;   // D390 TCH.2: a self-registered teacher has no admin who ticks pages; SelfTeacherBoundary says what is open
        $path = preg_replace('#^api/v1/#', '', $request->route()->uri());
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $target = in_array('admin', $roles, true) ? AdminPageRoutes::resolve($method, $path) : (self::OWN_ROUTES["$method $path"] ?? null);
        if (!is_array($target)) return null;   // a shared list, a real-admin-only or an unmapped route: their own rights as before
        $keys = array_values(array_intersect($target, AdminPages::keys()));
        if (!$keys || array_intersect($keys, self::OWN_KEEPS)) return null;
        if (in_array('exams', $keys, true)) $keys[] = 'results';   // D323 EXM.1: an older "results" grant opens the exams page
        if (array_intersect($keys, ['next-year', 'roll-setup', 'year-sections'])) $keys = array_merge($keys, ['next-year', 'roll-setup', 'year-sections']);   // D348 YE.3: one year-end page
        return AdminPageGrant::where('user_id', $user->id)->whereIn('page_key', array_unique($keys))->exists() ? null : false;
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

    /** the real head of the institution: the steps D161 (3), D162 and D340 (5) leave to the head alone - deciding on submitted marks,
     *  correcting or deleting in a published exam - are not opened by a tick on the exams page */
    public static function isHead(?User $user): bool
    {
        return $user?->role === 'admin' && !self::active($user);
    }

    /** D359 PGR.1: work a person authorised on one of these pages and that is finished later without them (the day a salary change
     *  starts, a staff member opening the activation link) still stands: the real admin, or a person who still has the page to edit */
    public static function standing(?User $user, string ...$pages): bool
    {
        if (!$user || !$user->is_active) return false;
        if ($user->getOriginal('role') === 'admin') return true;
        return in_array($user->getOriginal('role'), self::ROLES, true)
            && AdminPageGrant::where('user_id', $user->id)->whereIn('page_key', array_intersect($pages, AdminPages::keys()))->where('access', 'edit')->exists();
    }

    /** one step done in the name of a person who worked in the panel, outside their own request */
    public static function during(User $person, \Closure $step): mixed
    {
        $marks = request()->attributes;
        $before = $marks->get(self::ATTRIBUTE);
        $marks->set(self::ATTRIBUTE, $person->id);
        try {
            return $step($person);
        } finally {
            $before === null ? $marks->remove(self::ATTRIBUTE) : $marks->set(self::ATTRIBUTE, $before);
        }
    }
}
