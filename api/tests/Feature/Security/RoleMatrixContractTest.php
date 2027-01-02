<?php

namespace Tests\Feature\Security;

use App\Models\{Institution, Teacher, User};
use App\Services\DepartmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue, Route};
use Tests\TestCase;

// docs/TESTING.md "RoleMatrixContractTest" (Step 8.2): every authenticated route x the six roles (+ the two D65 writer roles), against tests/Fixtures/role-matrix.php
// (docs/SECURITY.md as data). A role the matrix does not allow gets 403; an allowed role never gets 403 (nor a 500) - with
// placeholder ids it may well be 404 / 422, which is fine: the door opened. A route missing from the matrix fails the test.
class RoleMatrixContractTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['super_admin', 'admin', 'teacher', 'accountant', 'parent', 'student', 'content_writer', 'content_moderator'];
    private const PARAMS = ['{id}' => '999999', '{studentId}' => '999999', '{subjectId}' => '999999', '{institutionId}' => '999999',
        '{type}' => 'students', '{kind}' => 'students', '{action}' => 'dry-run', '{page}' => 'admin/students' /* D350: a page key */];

    private static function matrix(): array { return require base_path('tests/Fixtures/role-matrix.php'); }

    /** "METHOD uri" of every route behind auth:sanctum, except the any-host /auth/me and /auth/logout */
    private static function authRoutes(): array
    {
        $out = [];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $mw = $r->gatherMiddleware();
            if (!in_array('auth:sanctum', $mw, true) || in_array('host.user', $mw, true)) continue;
            // D273 RM.1: mobile routes take a phone token, which this web harness cannot send; their roles: tests/Feature/Mobile/*
            if (str_starts_with($r->uri(), 'api/mobile/')) continue;
            foreach (array_diff($r->methods(), ['HEAD']) as $m) $out[] = "{$m} {$r->uri()}";
        }
        sort($out);
        return $out;
    }

    public function test_the_matrix_lists_exactly_the_authenticated_routes(): void
    {
        $keys = array_keys(self::matrix());
        sort($keys);
        $this->assertSame([], array_values(array_diff(self::authRoutes(), $keys)), 'add these routes to tests/Fixtures/role-matrix.php');
        $this->assertSame([], array_values(array_diff($keys, self::authRoutes())), 'stale rows in the matrix');
        foreach (self::matrix() as $key => $roles) {
            $knownRoles = in_array($key, ['GET api/v1/teachers', 'GET api/v1/teacher/salary/advances', 'GET api/v1/teacher/dashboard', 'GET api/v1/accountant/dashboard', 'GET api/v1/sms-logs', 'GET api/v1/accountant/reports/{type}', 'GET api/v1/hr/people/{type}/{id}/salary', 'GET api/v1/attendance', 'POST api/v1/attendance', 'GET api/v1/attendance/report', 'GET api/v1/attendance/sheet' /* D403 ATS.1 */, 'GET api/v1/attendance/summary/{id}', 'PUT api/v1/attendance/{id}', 'GET api/v1/exams/{id}/subjects/{subjectId}/entry', 'GET api/v1/results', 'POST api/v1/results/bulk', 'GET api/v1/results/marksheet/{studentId}', 'PUT api/v1/results/{id}', 'DELETE api/v1/results/{id}', 'DELETE api/v1/exams/{id}/subjects/{subjectId}/marks' /* D340 DEL.1 */,
                'GET api/v1/students', 'GET api/v1/students/{id}', 'GET api/v1/students/{id}/enrollments' /* D169 STW.2: the read-only student view */, 'POST api/v1/students' /* STW.3 */, 'GET api/v1/students/upcoming-siblings', 'GET api/v1/students/address-options' /* D318 UPC.1, AFL.1 */, 'GET api/v1/page-guides/{page}', 'GET api/v1/guide-dismissals', 'PUT api/v1/guide-dismissals/{page}', 'DELETE api/v1/guide-dismissals/{page}' /* D350 GDE.2: self only */, 'GET api/v1/staff/attendance-batches' /* STW.5 */,
                'GET api/v1/ai/conversations', 'POST api/v1/ai/conversations', 'GET api/v1/ai/conversations/{id}', 'DELETE api/v1/ai/conversations/{id}', 'POST api/v1/ai/conversations/{id}/messages', 'PUT api/v1/ai/messages/{id}/rating' /* D168 AI-Q4S: own chats, help only */], true) || str_contains($key, ' api/v1/inventory/') || (str_contains($key, ' api/v1/question-bank/') && !str_ends_with($key, '/spending') && !str_ends_with($key, '/caps'))
                || in_array($key, ['GET api/v1/expenses', 'POST api/v1/expenses', 'GET api/v1/expenses/report', 'GET api/v1/expenses/{id}', 'PUT api/v1/expenses/{id}', 'DELETE api/v1/expenses/{id}', 'GET api/v1/cashbook', 'GET api/v1/cashbook/range', 'GET api/v1/cashbook/ledger' /* D356 */, 'GET api/v1/cashbook/periods' /* D357 */, 'POST api/v1/cashbook/{date}/close', 'GET api/v1/cashbook/{date}/report.{ext}', 'POST api/v1/fees/collect', 'GET api/v1/fees/dues', 'GET api/v1/fees/waivers', 'POST api/v1/fees/waivers' /* D275 ADF.3 */, 'GET api/v1/fees/receipt/{id}', 'GET api/v1/fees/payments', 'GET api/v1/fees/payments/student/{id}', 'GET api/v1/fee-refunds/refundable', 'GET api/v1/fee-refunds', 'POST api/v1/fee-refunds', 'GET api/v1/fee-refunds/{id}', 'POST api/v1/fee-refunds/{id}/{action}', 'GET api/v1/hr/adjustments', 'POST api/v1/hr/adjustments', 'GET api/v1/hr/adjustments/suggest-extra-class', 'GET api/v1/hr/advances', 'POST api/v1/hr/advances', 'GET api/v1/hr/advances/{id}', 'GET api/v1/hr/bonus-schemes', 'POST api/v1/hr/bonus-schemes', 'DELETE api/v1/hr/bonus-schemes/{id}', 'GET api/v1/hr/bonus-schemes/{id}', 'PUT api/v1/hr/bonus-schemes/{id}', 'POST api/v1/hr/bonus-schemes/{id}/cancel', 'POST api/v1/hr/bonus-schemes/{id}/preview', 'POST api/v1/hr/increment-batches', 'POST api/v1/hr/increment-batches/preview', 'GET api/v1/hr/people/{type}/{id}/pay-accounts', 'GET api/v1/hr/revisions', 'POST api/v1/hr/revisions', 'GET api/v1/hr/revisions/{id}', 'POST api/v1/hr/revisions/{id}/cancel', 'GET api/v1/hr/revisions/{id}/letter.pdf', 'GET api/v1/hr/salary-components', 'POST api/v1/hr/salary-components', 'DELETE api/v1/hr/salary-components/{id}', 'PUT api/v1/hr/salary-components/{id}', 'GET api/v1/hr/staff', 'GET api/v1/hr/staff/{id}', 'GET api/v1/hr/staff-attendance', 'POST api/v1/hr/staff-attendance'], true)
                || in_array($key, ['GET api/v1/hr/leaves/{leave}/substitution-slots', 'GET api/v1/hr/leaves/{leave}/substitution-slots/{slot}/candidates', 'GET api/v1/hr/substitution-slots', 'PUT api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer',
                    'DELETE api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer', 'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/refresh-source' /* D201 SUBM.3: cover reviewers */,
                    'GET api/v1/referrals', 'POST api/v1/referrals' /* D203 REF.1: own referrals */,
                    'GET api/v1/profile', 'PUT api/v1/profile', 'POST api/v1/profile/contact', 'POST api/v1/profile/contact/verify' /* D292 PRF.1: own profile */,
                    'GET api/v1/leads', 'GET api/v1/leads/referral-summary', 'POST api/v1/leads', 'PUT api/v1/leads/{id}' /* D204 GAP.3: lead duties */,
                    'GET api/v1/lesson-plans', 'GET api/v1/lesson-plans/assignments', 'POST api/v1/lesson-plans', 'PUT api/v1/lesson-plans/{id}', 'DELETE api/v1/lesson-plans/{id}', 'POST api/v1/lesson-plans/{id}/taught', 'POST api/v1/lesson-plans/{id}/skipped' /* D225: lesson-plan duties */,
                    'GET api/v1/library/books', 'POST api/v1/library/books', 'PUT api/v1/library/books/{id}', 'DELETE api/v1/library/books/{id}', 'POST api/v1/library/issue', 'POST api/v1/library/return/{issueId}', 'GET api/v1/library/issued', 'GET api/v1/library/overdue', 'GET api/v1/library/history/{studentId}' /* D227: library duties */,
                    'GET api/v1/teacher-attendance', 'POST api/v1/teacher-attendance', 'POST api/v1/teacher-attendance/cancel', 'POST api/v1/hr/staff-attendance/cancel', 'GET api/v1/teacher-attendance/requests/teacher', 'POST api/v1/teacher-attendance/requests/teacher/{id}/decision', 'GET api/v1/teacher-attendance/requests/staff', 'POST api/v1/teacher-attendance/requests/staff/{id}/decision', 'GET api/v1/presence/requests', 'POST api/v1/presence/requests', 'POST api/v1/presence/requests/{id}/cancel' /* D383 WIFI.6 */, 'GET api/v1/presence/me', 'POST api/v1/presence/phone', 'DELETE api/v1/presence/phone', 'PUT api/v1/presence/by-hand' /* D383 WIFI.2 */, 'POST api/v1/presence/browser', 'POST api/v1/presence/browser/mark' /* WIFI.3 */, 'GET api/v1/transport/vehicles', 'GET api/v1/transport/routes', 'GET api/v1/transport/routes/{id}/students', 'POST api/v1/transport/vehicles', 'PUT api/v1/transport/vehicles/{id}', 'DELETE api/v1/transport/vehicles/{id}', 'POST api/v1/transport/routes', 'PUT api/v1/transport/routes/{id}', 'DELETE api/v1/transport/routes/{id}', 'POST api/v1/transport/routes/{id}/stops', 'PUT api/v1/transport/stops/{id}', 'DELETE api/v1/transport/stops/{id}', 'POST api/v1/transport/assign', 'POST api/v1/transport/students/{id}/unassign', 'GET api/v1/online-classes', 'GET api/v1/online-classes/options', 'POST api/v1/online-classes', 'PUT api/v1/online-classes/{id}', 'DELETE api/v1/online-classes/{id}', 'PATCH api/v1/online-classes/{id}/complete', 'GET api/v1/hostel', 'POST api/v1/hostel', 'PUT api/v1/hostel/{id}', 'DELETE api/v1/hostel/{id}', 'GET api/v1/hostel/reports/occupancy', 'GET api/v1/hostel/available-rooms', 'GET api/v1/hostel/{id}/rooms', 'POST api/v1/hostel/{id}/rooms', 'PUT api/v1/hostel/{id}/rooms/{roomId}', 'DELETE api/v1/hostel/{id}/rooms/{roomId}', 'GET api/v1/hostel/allocations', 'POST api/v1/hostel/allocate', 'PATCH api/v1/hostel/allocations/{id}/checkout', 'GET api/v1/hostel/{id}/mess', 'PUT api/v1/hostel/{id}/mess', 'GET api/v1/hostel/{id}/meals', 'PUT api/v1/hostel/{id}/meals', 'GET api/v1/hostel/{id}/bazar', 'POST api/v1/hostel/{id}/bazar', 'POST api/v1/hostel/bazar/{id}/reverse', 'POST api/v1/hostel/{id}/mess/close', 'GET api/v1/hostel/{id}/mess/bills', 'POST api/v1/hostel/mess-bills/{id}/adjust', 'PUT api/v1/hostel/allocations/{id}/mess', 'GET api/v1/hostel/{id}/visitors', 'POST api/v1/hostel/{id}/visitors', 'PUT api/v1/hostel/visitors/{id}', 'GET api/v1/hostel/{id}/attendance', 'PUT api/v1/hostel/{id}/attendance', 'GET api/v1/meetings', 'POST api/v1/meetings', 'PUT api/v1/meetings/{id}', 'PATCH api/v1/meetings/{id}/cancel', 'PATCH api/v1/meetings/{id}/complete', 'GET api/v1/students/{id}/health', 'PUT api/v1/students/{id}/health', 'GET api/v1/health/reports', 'GET api/v1/health/reports/{programId}', 'GET api/v1/behavior', 'GET api/v1/behavior/find', 'GET api/v1/students/{id}/behavior', 'POST api/v1/students/{id}/behavior', 'PUT api/v1/behavior/{id}', 'POST api/v1/behavior/{id}/notify-parent', 'GET api/v1/behavior/summary/{studentId}', 'GET api/v1/scholarships', 'POST api/v1/scholarships', 'PUT api/v1/scholarships/{id}', 'PATCH api/v1/scholarships/{id}/close', 'GET api/v1/scholarships/{id}/applications', 'PATCH api/v1/scholarships/applications/{id}/award', 'PATCH api/v1/scholarships/applications/{id}/revoke', 'POST api/v1/scholarships/{id}/apply', 'GET api/v1/visitors', 'GET api/v1/visitors/report', 'POST api/v1/visitors/check-in', 'PATCH api/v1/visitors/{id}/check-out', 'GET api/v1/events/points', 'GET api/v1/events/competitions', 'GET api/v1/events/{id}/competition', 'PATCH api/v1/events/{id}/attendance', 'PATCH api/v1/events/{id}/attendance/{studentId}', 'POST api/v1/events/{id}/results', 'PUT api/v1/event-results/{id}', 'DELETE api/v1/event-results/{id}', 'GET api/v1/alumni', 'GET api/v1/alumni/candidates', 'GET api/v1/alumni/stats', 'POST api/v1/alumni', 'POST api/v1/alumni/from-students', 'GET api/v1/alumni/{id}', 'PUT api/v1/alumni/{id}', 'PATCH api/v1/alumni/{id}/verify', 'DELETE api/v1/alumni/{id}', 'GET api/v1/training-programs', 'POST api/v1/training-programs', 'GET api/v1/training-programs/{id}', 'PUT api/v1/training-programs/{id}', 'POST api/v1/training-programs/{id}/enroll', 'PATCH api/v1/training-programs/{id}/complete', 'GET api/v1/hr/cpd-report', 'GET api/v1/teachers/{id}/trainings', 'PUT api/v1/teacher-trainings/{id}', 'PATCH api/v1/teacher-trainings/{id}/cancel', 'GET api/v1/person-credentials', 'POST api/v1/person-credentials', 'POST api/v1/person-credentials/import' /* D249 ADV.1 */, 'GET api/v1/online-exams/options', 'GET api/v1/online-exams', 'POST api/v1/online-exams', 'GET api/v1/online-exams/{id}', 'PUT api/v1/online-exams/{id}', 'DELETE api/v1/online-exams/{id}', 'POST api/v1/online-exams/{id}/publish', 'GET api/v1/online-exams/{id}/questions', 'POST api/v1/online-exams/{id}/questions', 'POST api/v1/online-exams/{id}/questions/bulk', 'PUT api/v1/online-exam-questions/{id}', 'DELETE api/v1/online-exam-questions/{id}', 'GET api/v1/online-exams/{id}/results', 'GET api/v1/online-exams/{id}/leaderboard', 'GET api/v1/exam-attempts/{id}', 'PATCH api/v1/exam-attempts/{id}/grade', 'GET api/v1/exam-attempts/{id}/recordings', 'PATCH api/v1/exam-attempts/{id}/cancel', 'POST api/v1/students/{id}/password', 'POST api/v1/students/{id}/password/show' /* D381 STPW.1 */, 'PUT api/v1/students/{id}' /* D294 SAF.1: admission form; D231: online-class duties; D233: hostel duties; D235: meeting, health and behaviour duties; D236: scholarship duties; D240: visitor duties; D242: event duties; D243: alumni duties ; D244: CPD duties; D247: online-quiz duties */], true) ? [...self::ROLES, 'institution_staff'] : self::ROLES;
            $this->assertSame([], array_values(array_diff($roles, $knownRoles)), "{$key}: unknown role");
            if (str_starts_with(explode(' ', $key, 2)[1], 'api/v1/super/')) $this->assertSame(['super_admin'], $roles, "{$key}: the platform panel is Super Admin only");
        }
    }

    public function test_every_route_lets_in_exactly_the_roles_of_the_matrix(): void
    {
        Queue::fake();
        $i = $this->makeInstitution('matrix');
        // every R1 module and the custom_branding feature on, so only the ROLE can close a door here
        $i->forceFill(['enabled_modules' => array_fill_keys(config('release.modules'), true) + ['custom_branding' => true, 'custom_domain' => true /* D270 CDM.1 */], 'staff_department_mode' => 'department'])->save();
        $users = [];
        foreach (self::ROLES as $role) {
            $users[$role] = in_array($role, User::PLATFORM_ROLES, true) ? $this->makeUser(null, $role) : $this->makeUser($i, $role);
            $users[$role]->forceFill(['must_change_password' => false])->save();
        }
        $salaryTeacher = \App\Support\Tenancy::as($i, fn () => \App\Models\Teacher::create(['user_id'=>$users['teacher']->id,'employee_id'=>'MATRIX-HR']));
        $staff = $this->makeUser($i, 'institution_staff');
        $staff->forceFill(['must_change_password' => false])->save();
        $staffDepartmentId = Tenancy::as($i, function () use ($i, $users, $staff) {
            $departments = app(DepartmentService::class);
            $department = $departments->create($users['admin'], ['name' => 'Teacher index']);
            $membership = $departments->addMember($users['admin'], $department->id, ['user_id' => $staff->id]);
            $duty = $departments->createDuty($users['admin'], $department->id, ['code' => 'TEACHER_INDEX', 'name' => 'Teacher index', 'permission_keys' => ['staff.teacher.index', 'staff.salary_advance.mine', 'staff.dashboard.teacher', 'staff.dashboard.accountant', 'staff.sms_log.index', 'staff.report.dues', 'staff.report.fees']]);
            $departments->assignDuties($users['admin'], $membership->id, ['duty_ids' => [$duty->id]]);
            Teacher::create(['user_id' => $staff->id, 'employee_id' => 'MATRIX-STAFF']);
            return $department->id;
        });
        $central = 'admin.' . config('tenancy.base_domain');

        $wrong = [];
        // The growing route inventory exceeds the real 300/user/minute limit. Keep every role assertion,
        // but spread this exhaustive role test across clock windows; production throttling stays enabled.
        $checkedRoutes = 0;
        foreach (self::matrix() as $key => $allowed) {
            if (++$checkedRoutes % 100 === 0) $this->travel(61)->seconds();
            [$method, $uri] = explode(' ', $key, 2);
            $path = strtr(substr($uri, strlen('api/v1/')), self::PARAMS);
            // D143: exercise the writer curriculum-version route so its role middleware is reached.
            if ($uri === 'api/v1/writer/qb/{kind}') $path = 'writer/qb/curriculum-versions';
            // D90 adds two numeric row placeholders; retain the same role assertions and all existing substitutions.
            $path = strtr($path, ['{department}' => '999999', '{duty}' => '999999']);
            // D200 SUBL.4 adds two numeric row placeholders (a leave and its cover slot); same role assertions
            $path = strtr($path, ['{leave}' => '999999', '{slot}' => '999999', '{questionId}' => '999999']);   // D387 QBL.1: a question in the student's list
            // D84: use a valid shared action so route constraints do not preempt the role middleware.
            if ($uri === 'api/v1/hr/leaves/{id}/{action}') $path = str_replace('dry-run', 'cancel', $path);
            if ($uri === 'api/v1/fee-refunds/{id}/{action}') $path = str_replace('dry-run', 'process', $path);
            if ($uri === 'api/v1/hr/advances/{id}/{action}') $path = str_replace('dry-run', 'approve', $path);
            // D104: valid payroll action/file/report names so route constraints do not preempt the role middleware
            if ($uri === 'api/v1/hr/payroll-runs/{id}/{action}') $path = str_replace('dry-run', 'review', $path);
            if ($uri === 'api/v1/hr/payroll-runs/{id}/{file}') $path = 'hr/payroll-runs/999999/disbursement.csv';
            if ($uri === 'api/v1/hr/reports/{name}') $path = 'hr/reports/held';
            // R2.1.2 (D116): a dataset's {id} is its uuid; a well-formed one that matches no row
            if ($uri === 'api/v1/writer/graph-datasets/{id}') $path = 'writer/graph-datasets/00000000-0000-4000-8000-000000000000';
            // R2.1.3 (D123): an import's {id} is its uuid too
            if ($uri === 'api/v1/writer/imports/example.{format}') $path = 'writer/imports/example.json';
            if (str_starts_with($uri, 'api/v1/writer/imports/{id}')) $path = str_replace(['{id}', '{record}'], ['00000000-0000-4000-8000-000000000000', '999999'], substr($uri, 7));
            if (str_starts_with($uri, 'api/v1/super/qb/updates/')) $path = str_replace('{id}', '00000000-0000-4000-8000-000000000000', substr($uri, 7));   // D391: an import's and an update's uuid
            if ($uri === 'api/v1/hr/final-settlement/{type}/{id}/start') $path = 'hr/final-settlement/staff/999999/start';
            if ($uri === 'api/v1/hr/pf/{type}/{id}/statement.pdf') $path = 'hr/pf/staff/999999/statement.pdf';
            if ($uri === 'api/v1/sms/templates/{code}') $path = 'sms/templates/absent_alert';   // D374 CPL.1
            if (str_starts_with($uri, 'api/v1/admin/settings/legal/')) $path = 'admin/settings/legal/privacy' . (str_ends_with($uri, '/publish') ? '/publish' : '');   // D379 LGL.1
            // D106: valid accounting action/report names so route constraints do not preempt the role middleware
            if ($uri === 'api/v1/accounting/vouchers/{id}/{action}') $path = 'accounting/vouchers/999999/post';
            if ($uri === 'api/v1/accounting/reports/{name}') $path = 'accounting/reports/trial-balance';
            if (str_starts_with($uri, 'api/v1/accounting/bank-reconciliation/')) $path = str_replace(['{account_id}', 'dry-run'], ['999999', 'match'], $path);
            // D101: department staff hold per-report-type keys; use a reviewed financial type so the role assertion is not preempted.
            if ($uri === 'api/v1/accountant/reports/{type}') $path = 'accountant/reports/dues';
            if ($uri === 'api/v1/hr/people/{type}/{id}/salary') $path = 'hr/people/teacher/'.$salaryTeacher->id.'/salary';
            $host = str_starts_with($path, 'super/') || str_starts_with($path, 'writer/') || str_starts_with($path, 'platform/') /* D350 */ ? $central : $this->hostOf($i);
            foreach (self::ROLES as $role) {
                \Illuminate\Support\Facades\RateLimiter::clear(sha1((string) $users[$role]->id));   // D197: throttle:N,M shares one per-user key across routes; one call per route must not trip another route's limit
                $response = $this->api($method, $host, $path, $users[$role]);
                $status = $response->baseResponse->getStatusCode();     // a file download is a BinaryFileResponse
                $ok = in_array($role, $allowed, true);
                if ($ok && ($status === 403 || $status >= 500)) $wrong[] = "{$key} as {$role}: {$status} (allowed)";
                if (!$ok && $status !== 403) $wrong[] = "{$key} as {$role}: {$status} (should be 403)";
            }
            if (in_array($uri, ['api/v1/teachers', 'api/v1/teacher/salary/advances', 'api/v1/teacher/dashboard', 'api/v1/accountant/dashboard', 'api/v1/sms-logs', 'api/v1/accountant/reports/{type}'], true)) {
                $this->app['auth']->forgetGuards();
                $response = $this->json($method, 'http://'.$host.'/api/v1/'.$path, [], [
                    'Authorization' => 'Bearer '.$staff->createToken('role-matrix')->plainTextToken,
                    'X-Department-Id' => (string) $staffDepartmentId,
                ]);
                $status = $response->baseResponse->getStatusCode();
                if (in_array('institution_staff', $allowed, true) && ($status === 403 || $status >= 500)) $wrong[] = "{$key} as institution_staff: {$status} (allowed)";
            }
        }
        $this->assertSame([], $wrong);
    }
}
