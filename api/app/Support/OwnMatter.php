<?php

namespace App\Support;

use App\Models\{DepartmentDutyAssignment, DepartmentMembership, FeeWaiver, LeaveApplication, ParentStudent, PayrollItem, SalaryAdjustment, SalaryAdvance, SalaryRevision, StaffMember, Student, Teacher, TeacherPayout, User};
use Illuminate\Http\Request;

// D206 TDM.3 (owner choice): a teacher in department mode never acts on their own matters - their own leave or its cover, their
// own pay rows (advances, adjustments, revisions, pay accounts, salary history), their own attendance row, staff / teacher record or profile.
// Checked once per request, after the department-mode switch and before any controller or validation; 403 `own_matter`.
// D312 (3) / D353 (4) keep it for a person working in the admin panel by a page tick: there also their own account and access rights.
final class OwnMatter
{
    private const PAYEE_ROUTES = ['hr/advances/{id}' => SalaryAdvance::class, 'hr/advances/{id}/{action}' => SalaryAdvance::class,
        'hr/adjustments/{id}/approve' => SalaryAdjustment::class, 'hr/adjustments/{id}/cancel' => SalaryAdjustment::class,
        'hr/revisions/{id}' => SalaryRevision::class, 'hr/revisions/{id}/approve' => SalaryRevision::class, 'hr/revisions/{id}/cancel' => SalaryRevision::class,
        'hr/revisions/{id}/reject' => SalaryRevision::class, 'hr/revisions/{id}/letter.pdf' => SalaryRevision::class,
        'hr/payroll-items/{id}' => PayrollItem::class];   // hold, release, returned

    public static function refused(Request $request, User $user): bool
    {
        $route = $request->route();
        if (!$route) return false;
        $uri = preg_replace('#^api/v1/#', '', $route->uri());
        $teacherIds = Teacher::withTrashed()->where('user_id', $user->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $staffIds = StaffMember::withTrashed()->where('user_id', $user->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $mine = fn (?string $type, $id) => $id !== null && (($type === 'teacher' && in_array((int) $id, $teacherIds, true)) || ($type === 'staff' && in_array((int) $id, $staffIds, true)));

        // their own profile / record
        if ($uri === 'staff/profile' || $uri === 'profile' || str_starts_with($uri, 'profile/')) return true;   // D292 PRF.1
        if (str_starts_with($uri, 'hr/staff/{id}') && in_array((int) $route->parameter('id'), $staffIds, true)) return true;
        if ($uri === 'teachers/{id}' && !$request->isMethodSafe() && in_array((int) $route->parameter('id'), $teacherIds, true)) return true;
        // their own attendance row (the other rows are saved in a request without it)
        foreach (['teacher-attendance' => ['teacher_id', $teacherIds], 'hr/staff-attendance' => ['staff_id', $staffIds]] as $path => [$key, $ids]) {
            if ($uri === $path && !$request->isMethodSafe() && collect((array) $request->input('records'))->contains(fn ($r) => is_array($r) && in_array((int) ($r[$key] ?? 0), $ids, true))) return true;
        }
        // their own leave and its cover (a teacher's leave names the login, a staff member's the staff record)
        $leave = $route->parameter('leave') ?? (str_starts_with($uri, 'hr/leaves/{id}/') ? $route->parameter('id') : null);
        if ($leave !== null && LeaveApplication::whereKey((int) $leave)->where(fn ($q) => $q->where('user_id', $user->id)->orWhereIn('staff_id', $staffIds))->exists()) return true;
        if ($uri === 'hr/leaves' && !$request->isMethodSafe() && ((int) $request->input('user_id') === (int) $user->id || in_array((int) $request->input('staff_id'), $staffIds, true))) return true;   // D366 (7)
        // their own pay: a person route, a payee in the request, or a pay row that names them
        if ((str_starts_with($uri, 'hr/people/{type}/{id}') || str_starts_with($uri, 'hr/final-settlement/{type}/{id}')) && $mine($route->parameter('type'), $route->parameter('id'))) return true;
        if (str_starts_with($uri, 'teacher-payouts/{id}') && TeacherPayout::whereKey((int) $route->parameter('id'))->whereIn('teacher_id', $teacherIds)->exists()) return true;
        if ($mine($request->input('payee_type'), $request->input('payee_id'))) return true;
        if (!$request->isMethodSafe() && self::ownChildDiscount($route, $uri, $request, $user)) return true;
        if (isset(self::PAYEE_ROUTES[$uri]) && ($row = (self::PAYEE_ROUTES[$uri])::find((int) $route->parameter('id'))) && $mine($row->payee_type, $row->payee_id)) return true;
        return !$request->isMethodSafe() && str_starts_with($uri, 'admin/') && self::ownAccess($route, $uri, $request, $user);
    }

    /** D275 ADF.3: never a discount for their own child (the guardian number is theirs, or a parent account with their number) - asked
     *  for or given on the discounts page, given with the admission or at the fee counter, or decided on (approve, reject, end) */
    private static function ownChildDiscount(\Illuminate\Routing\Route $route, string $uri, Request $request, User $user): bool
    {
        $phone = User::normalisePhone($user->phone);
        if (!$phone) return false;
        $own = fn (?Student $s) => $s && (User::normalisePhone($s->guardian_phone) === $phone
            || ParentStudent::where('student_id', $s->id)->whereIn('parent_user_id', User::where('phone', $phone)->select('id'))->exists());
        $off = fn ($v) => is_scalar($v) && trim((string) $v, '0. ') !== '';   // any discount above zero (checked before validation)
        return match (true) {
            $uri === 'fees/waivers' => $own(Student::find((int) $request->input('student_id'))),
            str_starts_with($uri, 'fees/waivers/{id}/') => $own(FeeWaiver::find((int) $route->parameter('id'))?->student),
            $uri === 'fees/collect' => ($off($request->input('discount')) || collect((array) $request->input('lines'))->contains(fn ($l) => is_array($l) && $off($l['discount'] ?? null)))
                && $own(Student::find((int) $request->input('student_id'))),
            $uri === 'students' => $request->filled('waivers') && is_scalar($request->input('guardian_phone')) && User::normalisePhone((string) $request->input('guardian_phone')) === $phone,
            default => false,
        };
    }

    /** the access page (D359 PGR.1): their own account, department membership, duties or teacher features - nobody widens their own rights */
    private static function ownAccess(\Illuminate\Routing\Route $route, string $uri, Request $request, User $user): bool
    {
        $memberships = DepartmentMembership::where('user_id', $user->id);
        return match ($uri) {
            'admin/staff/{id}', 'admin/staff/{id}/activation', 'admin/users/{id}/teacher-features' => (int) $route->parameter('id') === (int) $user->id,
            'admin/departments/{department}/members' => (int) $request->input('user_id') === (int) $user->id,
            'admin/department-memberships/{id}', 'admin/department-memberships/{id}/duties' => $memberships->whereKey((int) $route->parameter('id'))->exists(),
            'admin/departments/{department}/duties/{duty}' => DepartmentDutyAssignment::where('duty_id', (int) $route->parameter('duty'))->where('status', 'active')->whereIn('membership_id', $memberships->select('id'))->exists(),
            default => false,
        };
    }
}
