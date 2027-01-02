<?php

namespace Tests\Feature\Security;

use App\Models\{Batch, Exam, ExamSubject, FeeCategory, Program, Student, Subject, User};
use App\Services\{ExamService, StudentService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDef;
use Illuminate\Support\Facades\Route;
use Tests\Feature\TenantIsolationTest;
use Tests\TestCase;

// docs/TESTING.md "CrossTenantRouteTest" (Step 8.2): EVERY tenant route with an id, given a valid id of ANOTHER institution,
// answers 404 - never 200 or 403 (no existence leak). TenantIsolationTest already does this as the admin for every {id} route it
// can; the routes it leaves out (null there) are the parent-only ones, the two-id entry sheet and the marksheet - they are called
// here with the role that may use them. Together the two cover every {id} route: a new one fails TenantIsolationTest until listed.
class CrossTenantRouteTest extends TestCase
{
    use RefreshDatabase;

    /** route => [role who may call it, how to build the path from the other tenant's ids] */
    private function plan(array $mine, array $theirs): array
    {
        return [
            'GET api/v1/staff/departments/{id}/portal' => ['institution_staff', "staff/departments/{$theirs['department']}/portal"],
            'GET api/v1/parent/children/{id}/export'       => ['parent', "parent/children/{$theirs['student']}/export"],
            'GET api/v1/parent/children/{id}/results'      => ['parent', "parent/children/{$theirs['student']}/results"],
            'POST api/v1/parent/children/{id}/leave-requests' => ['parent', "parent/children/{$theirs['student']}/leave-requests"],   // D197 AAD.3
            'POST api/v1/parent/children/{id}/gift-coupon' => ['parent', "parent/children/{$theirs['student']}/gift-coupon"],   // D390 GIFT.2
            'GET api/v1/parent/children/{id}/final-results' => ['parent', "parent/children/{$theirs['student']}/final-results"],   // D197 AAD.2
            'GET api/v1/parent/children/{id}/hifz'         => ['parent', "parent/children/{$theirs['student']}/hifz"],   // D214 MAD.1
            'GET api/v1/parent/children/{id}/analytics'    => ['parent', "parent/children/{$theirs['student']}/analytics"],   // D248 ANL.1
            'GET api/v1/parent/children/{id}/analytics.pdf' => ['parent', "parent/children/{$theirs['student']}/analytics.pdf"],   // D248 ANL.3
            'GET api/v1/parent/children/{id}/syllabus'     => ['parent', "parent/children/{$theirs['student']}/syllabus"],   // D224 SYL.2
            'GET api/v1/parent/children/{id}/library'      => ['parent', "parent/children/{$theirs['student']}/library"],   // D227 LIB.1
            'GET api/v1/parent/children/{id}/transport'    => ['parent', "parent/children/{$theirs['student']}/transport"],   // D229 TRN.1
            'GET api/v1/parent/children/{id}/online-classes' => ['parent', "parent/children/{$theirs['student']}/online-classes"],   // D231 OCL.1
            'GET api/v1/parent/children/{id}/hostel'       => ['parent', "parent/children/{$theirs['student']}/hostel"],   // D233 HST.1
            'GET api/v1/parent/children/{id}/teachers'     => ['parent', "parent/children/{$theirs['student']}/teachers"],   // D235 MTG.1
            'GET api/v1/parent/children/{id}/health'       => ['parent', "parent/children/{$theirs['student']}/health"],   // D235 HLT.1
            'GET api/v1/parent/children/{id}/behavior'     => ['parent', "parent/children/{$theirs['student']}/behavior"],   // D235 BHV.1
            'GET api/v1/parent/children/{id}/scholarships' => ['parent', "parent/children/{$theirs['student']}/scholarships"],   // D236 SCH.1
            'GET api/v1/parent/children/{id}/awards'       => ['parent', "parent/children/{$theirs['student']}/awards"],   // D242 EVT.1
            'GET api/v1/parent/children/{id}/online-exams' => ['parent', "parent/children/{$theirs['student']}/online-exams"],   // D247 OQZ.1
            'GET api/v1/messages/{id}'                    => ['parent', "messages/{$theirs['users']['teacher']->id}"],   // D374 MSG.1: the other person's user id
            'PATCH api/v1/parent/meetings/{id}/confirm'    => ['parent', "parent/meetings/{$theirs['meeting']}/confirm"],
            'PATCH api/v1/parent/meetings/{id}/reschedule' => ['parent', "parent/meetings/{$theirs['meeting']}/reschedule"],
            'PATCH api/v1/parent/meetings/{id}/cancel'     => ['parent', "parent/meetings/{$theirs['meeting']}/cancel"],
            'GET api/v1/parent/children/{id}/hostel/mess'  => ['parent', "parent/children/{$theirs['student']}/hostel/mess"],   // D233 HST.3
            'GET api/v1/parent/children/{id}/hostel/attendance' => ['parent', "parent/children/{$theirs['student']}/hostel/attendance"],   // D233 HST.4
            'GET api/v1/parent/children/{id}/hostel/visitors' => ['parent', "parent/children/{$theirs['student']}/hostel/visitors"],
            'PUT api/v1/hostel/{id}/rooms/{roomId}'        => ['admin', "hostel/{$theirs['hostel']}/rooms/{$theirs['room']}"],
            'DELETE api/v1/hostel/{id}/rooms/{roomId}'     => ['admin', "hostel/{$theirs['hostel']}/rooms/{$theirs['room']}"],
            'GET api/v1/parent/children/{id}/attendance'   => ['parent', "parent/children/{$theirs['student']}/attendance"],
            'GET api/v1/results/marksheet/{studentId}'     => ['admin', "results/marksheet/{$theirs['student']}?exam_id={$theirs['exam']}&format=json"],
            'GET api/v1/exams/{id}/subjects/{subjectId}/entry' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/entry"],
            'PUT api/v1/exams/{id}/seat-plan/{studentId}' => ['admin', "exams/{$theirs['exam']}/seat-plan/{$theirs['student']}"],   // D213 CAL.3
            'PUT api/v1/exams/{id}/subjects/{subjectId}/paper' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/paper"],      // D158 (3)
            'DELETE api/v1/exams/{id}/subjects/{subjectId}/paper' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/paper"],
            'DELETE api/v1/exams/{id}/subjects/{subjectId}' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}"],   // D297 EXG.1
            'DELETE api/v1/exams/{id}/subjects/{subjectId}/marks' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/marks?confirm=1"],   // D340 DEL.1
            'DELETE api/v1/academic/years/{id}/students/{studentId}' => ['admin', "academic/years/{$theirs['year']}/students/{$theirs['student']}"],   // D300 AY.2
            'POST api/v1/academic/years/{id}/students/{studentId}/special-promote' => ['admin', "academic/years/{$theirs['year']}/students/{$theirs['student']}/special-promote"],   // D317 NYA.2
            'POST api/v1/exams/{id}/subjects/{subjectId}/mcq-import' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/mcq-import"],
            'POST api/v1/exams/{id}/subjects/{subjectId}/submission' => ['admin', "exams/{$theirs['exam']}/subjects/{$theirs['subject']}/submission"],   // D162
            'PATCH api/v1/teacher/leave/{id}/submit' => ['teacher', "teacher/leave/{$theirs['leave']}/submit"],   // D366 LCR.1
            'GET api/v1/teacher/leave/{id}/application.pdf' => ['teacher', "teacher/leave/{$theirs['leave']}/application.pdf"],   // D393 LVF.3
            'GET api/v1/hr/leaves/{leave}/substitution-slots' => ['admin', "hr/leaves/{$theirs['leave']}/substitution-slots"],   // D200 SUBL.5
            'GET api/v1/hr/leaves/{leave}/substitution-slots/{slot}/candidates' => ['admin', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/candidates"],
            'PUT api/v1/hr/leaves/{leave}/substitution-slots/{slot}/nomination' => ['teacher', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/nomination"],   // D200 SUBL.4
            'DELETE api/v1/hr/leaves/{leave}/substitution-slots/{slot}/nomination' => ['teacher', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/nomination"],
            'PUT api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer' => ['admin', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/offer"],
            'DELETE api/v1/hr/leaves/{leave}/substitution-slots/{slot}/offer' => ['admin', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/offer"],
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/accept' => ['teacher', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/accept"],
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/decline' => ['teacher', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/decline"],
            'PATCH api/v1/hr/leaves/{leave}/substitution-slots/{slot}/refresh-source' => ['admin', "hr/leaves/{$theirs['leave']}/substitution-slots/{$theirs['slot']}/refresh-source"],
            'GET api/v1/teacher/salary/slips/{id}.pdf' => ['teacher', "teacher/salary/slips/{$theirs['payroll_item']}.pdf"],
        ];
    }

    /** Parameters that are not row ids: the route only reads the caller's own rows (each named test proves it) */
    /** D273 RM.1: mobile {id} routes need a phone token; the named test proves another institution's row is 404 */
    private const MOBILE_ROW_IDS = [
        'POST api/mobile/v1/devices/{id}/revoke',   // MobileDeviceTest::test_another_institutions_phone_is_404
        'GET api/mobile/v1/students/{id}/dues',     // D279: MobileStudentDuesTest::test_another_institutions_student_is_404
        'POST api/mobile/v1/offline/items/{kind}/{id}/link',   // D278 RM.16: MobileOfflineLinkTest::test_another_institutions_homework_is_404 (question-bank kinds are catalogue rows)
    ];

    private const NOT_ROW_IDS = [
        'GET api/v1/page-guides/{page}', 'PUT api/v1/guide-dismissals/{page}', 'DELETE api/v1/guide-dismissals/{page}', // D350 GDE.2: a page key; PageGuideTest: only the caller's own dismissal changes
        'GET api/v1/cashbook/{date}/report.{ext}', 'POST api/v1/cashbook/{date}/close', 'POST api/v1/cashbook/{date}/reopen', // CashBookTenancyTest: dates/format read only the caller's cashbook
        'GET api/v1/admin/reports/{type}', 'GET api/v1/accountant/reports/{type}',     // report name; ReportTest: a foreign program_id is 422
        'GET api/v1/public/fee-receipts/{code}',                                       // D324 FEE.4: a QR code; ReceiptLinkTest: another institution's code is 404
        'GET api/v1/public/legal/{doc}', 'PUT api/v1/admin/settings/legal/{doc}', 'POST api/v1/admin/settings/legal/{doc}/publish',   // D379 LGL.1: privacy | terms; LegalTextTest
        'GET api/v1/public/verify/{code}',                                             // D210 CERT.1: a verify code; CertificateTest: another institution's code is 'not_found'
        'GET api/v1/hr/reports/{name}',                                                 // payroll report name; reads only the caller's runs (PayrollTenancyTest)
        'GET api/v1/inventory/reports/{name}', 'POST api/v1/inventory/{type}',             // report name / movement type; InventoryTenancyTest: a foreign item_id is 404
        'GET api/v1/accounting/reports/{name}',                                         // report name; AccountingTenancyTest: a foreign account_id/budget_id is 404
        'GET api/v1/inventory/sales/{receipt_no}/receipt.pdf',                         // InventoryTenancyTest: another institution's STR- receipt is 404
        'GET api/v1/imports/templates/{kind}.xlsx',                                    // template name, no data
        'POST api/v1/question-bank/blueprints/{id}/plan', 'GET api/v1/question-bank/blueprints/{id}/candidates',   // D126: platform blueprint ids; picks only this institution's own unlocks (QbBlueprintTest)
        'PUT api/v1/parent/consents/{type}',                                           // consent type of the caller's own children
        'GET api/v1/question-bank/concepts/{id}', 'GET api/v1/question-bank/resources/{id}', 'GET api/v1/question-bank/questions/{id}',
        'GET api/v1/student/qb/questions/{id}', 'GET api/v1/student/qb/concepts/{id}', 'GET api/v1/student/qb/resources/{id}', 'POST api/v1/student/qb/practice/{id}/submit', 'GET api/v1/student/qb/orders/{ref}',
        'PUT api/v1/student/qb/lists/{id}', 'DELETE api/v1/student/qb/lists/{id}', 'POST api/v1/student/qb/lists/{id}/read', 'PUT api/v1/student/qb/lists/{id}/reminder', 'DELETE api/v1/student/qb/lists/{id}/reminder', 'PUT api/v1/student/qb/lists/{id}/questions/{questionId}', 'DELETE api/v1/student/qb/lists/{id}/questions/{questionId}',   // D387 QBL.1: own lists (StudentListsTest: another student, another institution 404)
        'PUT api/v1/student/qb/reads/{questionId}', 'DELETE api/v1/student/qb/reads/{questionId}',   // catalogue ids; the mark is the caller's own
        // D387 QBL.3: catalogue question ids, and comments every institution shares; only the writer deletes one (QuestionCommentsTest)
        'GET api/v1/student/qb/questions/{id}/comments', 'POST api/v1/student/qb/questions/{id}/comments', 'DELETE api/v1/student/qb/comments/{id}', 'POST api/v1/student/qb/comments/{id}/report',
        'GET api/v1/question-bank/questions/{id}/comments', 'POST api/v1/question-bank/questions/{id}/comments', 'DELETE api/v1/question-bank/comments/{id}', 'POST api/v1/question-bank/comments/{id}/report',
        'GET api/mobile/v1/offline/download/{token}',          // D280 RM.16: a one-time token bound to the user, the phone and the institution (MobileOfflineLinkTest)
        'POST api/v1/student/qb/quiz-packages/{id}/buy', 'POST api/v1/student/qb/quiz-packages/{id}/wallet-buy', 'POST api/v1/student/qb/quizzes/{id}/attempts',   // QB.10: catalogue rows
        'PUT api/v1/admin/settings/payments/gateways/{gateway}',   // D217 OPAY.3: a registry key, not a row id
        'POST api/v1/admin/settings/payments/gateways/{gateway}/test',
        'DELETE api/v1/admin/settings/payments/gateways/{gateway}',
        'GET api/v1/wallet/channels/{method}/qr',   // D264 WQR.3: a payment-method key; the platform's own QR, no institution rows
        'POST api/v1/fees/payment/{gateway}/create',   // D217 OPAY.2: {gateway} is a registry key, {ref} a payment reference - ParentPaymentApiTest (another institution's ref 404)
        'GET api/v1/parent/online-payments/{ref}',
        'POST api/v1/events/{id}/register',   // D213 CAL.2: student only; EventTest: another institution's event 404
        'DELETE api/v1/events/{id}/register',
        'POST api/v1/homework/{id}/submit',   // D212 HW.2: student only; HomeworkSubmissionTest: another institution's homework 404
        'PUT api/v1/teacher-payouts/{id}', 'POST api/v1/teacher-payouts/{id}/approve', 'POST api/v1/teacher-payouts/{id}/pay',   // D223 TPO.1: coaching / private-batch only (these tenants are schools); TeacherPayoutTest: another institution's payout 404
        'POST api/v1/online-exams/{id}/start', 'POST api/v1/online-exams/{id}/page', 'POST api/v1/online-exams/{id}/answers', 'POST api/v1/online-exams/{id}/events', 'POST api/v1/online-exams/{id}/submit', 'GET api/v1/online-exams/{id}/my-result', 'POST api/v1/online-exams/{id}/recordings',   // D247 OQZ.1/OQZ.4: student only; OnlineExamTest: another institution's exam 404
        'GET api/v1/student/exams/{id}/admit-card',   // D193 ADM.1: own card only (AdmitCardTest: another institution's exam 404)
        'GET api/v1/student/qb/attempts/{id}', 'PUT api/v1/student/qb/attempts/{id}', 'POST api/v1/student/qb/attempts/{id}/submit',   // QB.10: own attempt (QbQuizTest: another student 404)   // QB.9: catalogue rows / own order by ref (QbStudentTest)   // QB.5: platform catalogue rows; QbLibraryTest: another institution's unlock opens nothing
    ];

    private function tenant(string $slug): array
    {
        $i = $this->makeInstitution($slug, 'school');
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['opt_in_modules' => config('institution_types.opt_in')])])->save();   // D214: opt-in modules on, so the tenant boundary (404) answers
        $users = ['admin' => $this->makeUser($i, 'admin')];
        $ids = Tenancy::as($i, function () use ($slug) {
            \Illuminate\Support\Facades\Queue::fake();
            FeeCategory::create(['name' => 'Tuition', 'amount' => 100, 'frequency' => 'monthly']);
            $program = Program::create(['name' => "P {$slug}"]);
            $batch = Batch::create(['program_id' => $program->id, 'name' => "B {$slug}"]);
            $student = app(StudentService::class)->create(['name' => "Child {$slug}", 'guardian_phone' => '01711111111'], $batch);
            $subject = Subject::create(['program_id' => $program->id, 'name' => 'Math']);
            $exam = app(ExamService::class)->create(['name' => 'Term', 'program_id' => $program->id, 'exam_type' => 'term', 'academic_year' => 2026]);
            $hostel = \App\Models\Hostel::create(['name' => "H {$slug}", 'type' => 'boys', 'total_rooms' => 1]);   // D233 HST.1
            $room = \App\Models\HostelRoom::create(['hostel_id' => $hostel->id, 'room_number' => '101', 'capacity' => 2]);
            $teacher = \App\Models\Teacher::create(['user_id' => \App\Models\User::where('institution_id', \App\Support\Tenancy::current()->id)->value('id'), 'employee_id' => "MT-{$slug}", 'status' => 'active']);   // D235 MTG.1
            $meeting = \App\Models\ParentMeeting::create(['student_id' => $student->id, 'teacher_id' => $teacher->id, 'subject' => 'Visit', 'proposed_date' => '2030-01-01', 'proposed_time' => '10:00']);
            $year = \App\Models\AcademicYear::create(['name' => '2099', 'start_date' => '2099-01-01', 'end_date' => '2099-12-31']);   // D300 AY.2
            \App\Models\YearStudent::create(['academic_year_id' => $year->id, 'program_id' => \App\Models\Program::create(['name' => 'Y'])->id, 'student_id' => $student->id, 'source' => 'promotion', 'admitted_at' => '2099-01-01']);
            return ['year' => $year->id, 'student' => $student->id, 'exam' => $exam->id, 'subject' => ExamSubject::where('exam_id', $exam->id)->value('subject_id') ?? $subject->id, 'hostel' => $hostel->id, 'room' => $room->id, 'meeting' => $meeting->id];
        });
        $users['parent'] = Tenancy::as($i, fn () => Student::find($ids['student'])->parents()->first());
        $users['parent']->forceFill(['must_change_password' => false])->save();
        $users['institution_staff'] = $this->makeUser($i, 'institution_staff');
        $users['teacher'] = $this->makeUser($i, 'teacher');
        $ids['payroll_item'] = Tenancy::as($i, function () use ($users) {
            $teacher = \App\Models\Teacher::create(['user_id' => $users['teacher']->id, 'employee_id' => 'PAY-T', 'status' => 'active']);
            return \App\Models\PayrollItem::factory()->create(['payee_id' => $teacher->id])->id;
        });
        // D200 SUBL.4: one leave of the tenant's teacher with one cover slot
        [$ids['leave'], $ids['slot']] = Tenancy::as($i, function () use ($users, $ids) {
            $teacher = \App\Models\Teacher::where('user_id', $users['teacher']->id)->first();
            $type = \App\Models\LeaveType::create(['name' => 'Casual', 'max_days_per_year' => 10, 'is_paid' => true]);
            $leave = \App\Models\LeaveApplication::create(['user_id' => $users['teacher']->id, 'leave_type_id' => $type->id, 'from_date' => '2035-01-07', 'to_date' => '2035-01-07', 'total_days' => 1, 'status' => 'pending']);
            $program = \App\Models\Student::find($ids['student'])->enrollments()->value('program_id');
            $routine = \App\Models\Routine::create(['program_id' => $program, 'subject_id' => $ids['subject'], 'teacher_id' => $teacher->id, 'day_of_week' => 'sun', 'start_time' => '09:00', 'end_time' => '09:45']);
            $slot = \App\Models\LeaveSubstitutionSlot::create(['leave_application_id' => $leave->id, 'routine_id' => $routine->id, 'original_teacher_id' => $teacher->id,
                'occurrence_date' => '2035-01-07', 'source_start_time' => '09:00', 'source_end_time' => '09:45']);
            return [$leave->id, $slot->id];
        });
        $ids['department'] = Tenancy::as($i, function () use ($users) {
            $service = app(\App\Services\DepartmentService::class);
            $department = $service->create($users['admin'], ['name' => 'Own context']);
            $service->addMember($users['admin'], $department->id, ['user_id' => $users['institution_staff']->id]);
            return $department->id;
        });
        return ['institution' => $i, 'users' => $users] + $ids;
    }

    public function test_every_id_route_left_out_by_tenant_isolation_answers_404_for_another_institutions_row(): void
    {
        $a = $this->tenant('crossa');
        $b = $this->tenant('crossb');

        // which {id} routes did TenantIsolationTest leave to us? (its list is the one that fails when a route is missing)
        $m = new \ReflectionMethod(TenantIsolationTest::class, 'foreignIds');
        $left = array_keys(array_filter($m->invoke(new TenantIsolationTest('x')), fn ($v) => $v === null));
        $plan = $this->plan($a, $b);
        $this->assertEqualsCanonicalizing($left, [...array_keys($plan), ...self::NOT_ROW_IDS, ...self::MOBILE_ROW_IDS], 'every route TenantIsolationTest skips is covered here or named as not a row id');

        foreach ($plan as $key => [$role, $path]) {
            [$method] = explode(' ', $key, 2);
            $res = $this->api($method, $this->hostOf($a['institution']), $path, $a['users'][$role]);
            $this->assertSame(404, $res->status(), "{$key} as {$role} with another institution's ids: " . $res->getContent());
        }

        // the same routes work for the caller's own rows (so the 404 above is the tenant boundary, not a broken route)
        $this->api('GET', $this->hostOf($a['institution']), "parent/children/{$a['student']}/export", $a['users']['parent'])->assertOk();
        $this->api('GET', $this->hostOf($a['institution']), "exams/{$a['exam']}/subjects/{$a['subject']}/entry", $a['users']['admin'])->assertOk();
        // mixed: my exam with their subject
        $this->api('GET', $this->hostOf($a['institution']), "staff/departments/{$a['department']}/portal", $a['users']['institution_staff'])->assertOk();
        $this->api('GET', $this->hostOf($a['institution']), "exams/{$a['exam']}/subjects/{$b['subject']}/entry", $a['users']['admin'])->assertNotFound();
    }

    public function test_every_tenant_route_with_a_parameter_is_known_to_one_of_the_two_tests(): void
    {
        $m = new \ReflectionMethod(TenantIsolationTest::class, 'foreignIds');
        $known = array_keys($m->invoke(new TenantIsolationTest('x')));
        $withParam = [];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            /** @var RouteDef $r */
            if (!in_array('tenant', $r->gatherMiddleware(), true) || !str_contains($r->uri(), '{')) continue;
            foreach (array_diff($r->methods(), ['HEAD']) as $method) $withParam[] = "{$method} {$r->uri()}";
        }
        $this->assertSame([], array_values(array_diff($withParam, $known)));
    }
}
