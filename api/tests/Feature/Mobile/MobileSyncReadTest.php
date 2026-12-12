<?php

namespace Tests\Feature\Mobile;

use App\Models\{Attendance, Batch, Enrollment, Institution, ParentStudent, Program, Student, Teacher};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D273 / D276 RM.2 (mobile-app.md section 4): the first load and the change feed give each role exactly its own rows - the teacher
// its batches, the parent its children, the student itself, the admin its institution - and never another institution's.
class MobileSyncReadTest extends MobileTestCase
{
    /** A school: batch b1 (the teacher's) with student s1, batch b2 with student s2 (the parent's child), recent and old attendance */
    private function world(string $slug): array
    {
        $i = $this->makeInstitution($slug);
        $w = ['i' => $i];
        $w['admin'] = $this->user($i, 'admin', ['must_change_password' => false, 'email' => "admin@{$slug}.test"]);
        $w['accountant'] = $this->user($i, 'accountant', ['must_change_password' => false, 'email' => "acc@{$slug}.test"]);
        $w['teacher'] = $this->user($i, 'teacher', ['must_change_password' => false, 'email' => "teacher@{$slug}.test"]);
        $w['parent'] = $this->user($i, 'parent', ['must_change_password' => false, 'email' => "parent@{$slug}.test"]);
        $w['studentUser'] = $this->user($i, 'student', ['must_change_password' => false, 'email' => "student@{$slug}.test", 'name' => 'Rahim']);
        Tenancy::as($i, function () use (&$w) {
            $teacher = Teacher::create(['user_id' => $w['teacher']->id, 'employee_id' => 'T1']);
            $w['program'] = Program::create(['name' => 'Class 6']);
            $w['b1'] = Batch::create(['program_id' => $w['program']->id, 'name' => 'A', 'teacher_id' => $teacher->id]);
            $w['b2'] = Batch::create(['program_id' => $w['program']->id, 'name' => 'B']);
            $w['s1'] = Student::create(['student_id' => 'S1', 'guardian_phone' => '01711111111', 'user_id' => $w['studentUser']->id]);
            $w['s2'] = Student::create(['student_id' => 'S2', 'guardian_phone' => '01711111112']);
            app(EnrollmentService::class)->enroll($w['s1'], $w['b1']);
            app(EnrollmentService::class)->enroll($w['s2'], $w['b2']);
            ParentStudent::create(['parent_user_id' => $w['parent']->id, 'student_id' => $w['s2']->id, 'relationship' => 'mother']);
            foreach ([[$w['s1'], $w['b1']], [$w['s2'], $w['b2']]] as [$s, $b]) {
                $w['att'][$s->student_id] = Attendance::create(['student_id' => $s->id, 'program_id' => $b->program_id, 'batch_id' => $b->id,
                    'date' => now()->toDateString(), 'status' => 'present'])->id;
            }
            $w['oldAtt'] = Attendance::create(['student_id' => $w['s1']->id, 'program_id' => $w['program']->id, 'batch_id' => $w['b1']->id,
                'date' => now()->subDays(200)->toDateString(), 'status' => 'absent'])->id;
        });
        return $w;
    }

    /** MySQL stamps updated_at with its own clock (and zone), which travel() cannot move: age the rows by that clock, an hour back */
    private function ageRows(Institution $i): void
    {
        Tenancy::as($i, function () {
            foreach ([Program::class, Batch::class, Student::class, Enrollment::class, Attendance::class] as $m) {
                $m::query()->update(['updated_at' => DB::raw('CURRENT_TIMESTAMP - INTERVAL 1 HOUR')]);
            }
        });
    }

    public function test_the_teacher_gets_only_own_batch_paged_and_never_another_institution(): void
    {
        config(['mobile.sync.page_size' => 1]);   // every row its own page: paging must not lose or repeat a row
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');

        [$rows, $cursor] = $this->snapshot($w['i'], $this->phoneToken($w['i'], 'teacher@dhanmondi.test'));
        $this->assertNotEmpty($cursor);
        $this->assertSame([$w['b1']->id], self::idsOf($rows, 'batches'));
        $this->assertSame([$w['program']->id], self::idsOf($rows, 'programs'));
        $this->assertSame([$w['s1']->id], self::idsOf($rows, 'students'));
        $this->assertSame([$w['att']['S1']], self::idsOf($rows, 'attendances'), 'own batch, recent days only');
        $this->assertSame('Rahim', $rows['students'][0]['name']);
        $this->assertArrayNotHasKey('guardian_phone', $rows['students'][0]);
        foreach (['b1', 'b2', 's1', 's2', 'program'] as $k) {
            $this->assertNotContains($other[$k]->id, self::idsOf($rows, $k === 'program' ? 'programs' : ($k[0] === 'b' ? 'batches' : 'students')));
        }
    }

    public function test_the_parent_gets_only_own_child_and_the_student_only_itself(): void
    {
        $w = $this->world('dhanmondi');

        [$rows] = $this->snapshot($w['i'], $this->phoneToken($w['i'], 'parent@dhanmondi.test'));
        $this->assertSame([$w['s2']->id], self::idsOf($rows, 'students'));
        $this->assertSame([$w['b2']->id], self::idsOf($rows, 'batches'));
        $this->assertSame([$w['att']['S2']], self::idsOf($rows, 'attendances'));

        [$rows] = $this->snapshot($w['i'], $this->phoneToken($w['i'], 'student@dhanmondi.test', self::UUID_B));
        $this->assertSame([$w['s1']->id], self::idsOf($rows, 'students'));
        $this->assertSame([$w['b1']->id], self::idsOf($rows, 'batches'));
        $this->assertSame([$w['att']['S1']], self::idsOf($rows, 'attendances'));
    }

    public function test_the_admin_gets_the_institution_and_the_accountant_only_programs_and_batches(): void
    {
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');

        [$rows] = $this->snapshot($w['i'], $this->phoneToken($w['i'], 'admin@dhanmondi.test'));
        // RM.2 part 2 added exams and notices, part 3 the money entities (their own rules: MobileSyncExamNoticeTest, MobileSyncMoneyTest)
        $this->assertSame(['programs', 'batches', 'subjects', 'students', 'enrollments', 'exams', 'exam_subjects', 'results', 'fee_categories', 'fee_structures', 'cash_day', 'expense_heads', 'notices'], array_keys($rows));
        $this->assertSame([$w['s1']->id, $w['s2']->id], self::idsOf($rows, 'students'));
        $this->assertSame([$w['b1']->id, $w['b2']->id], self::idsOf($rows, 'batches'));
        $this->assertNotContains($other['s1']->id, self::idsOf($rows, 'students'));

        [$rows] = $this->snapshot($w['i'], $this->phoneToken($w['i'], 'acc@dhanmondi.test', self::UUID_B));
        $this->assertSame(['programs', 'batches', 'students', 'enrollments', 'fee_categories', 'fee_structures', 'cash_day', 'expense_heads', 'notices'], array_keys($rows));
    }

    public function test_changes_send_changed_rows_new_members_and_the_current_id_list(): void
    {
        $w = $this->world('dhanmondi');
        $this->ageRows($w['i']);
        $token = $this->phoneToken($w['i'], 'teacher@dhanmondi.test');
        [, $cursor] = $this->snapshot($w['i'], $token);

        Tenancy::as($w['i'], fn () => Student::whereKey($w['s1']->id)->update(['status' => 'inactive']));
        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($cursor), $token)->assertOk();
        $this->assertSame('changed', $res->json('data.entities.students.mode'));
        $this->assertSame(['inactive'], array_column($res->json('data.entities.students.rows'), 'status'));
        $this->assertSame([], $res->json('data.entities.batches.rows'), 'an unchanged entity sends no rows');
        $this->assertSame([$w['b1']->id], $res->json('data.entities.batches.ids'));

        // a student joins the teacher's batch: not a changed row, a new member - the list is sent again
        $s3 = Tenancy::as($w['i'], function () use ($w) {
            $s = Student::create(['student_id' => 'S3', 'guardian_phone' => '01711111113']);
            app(EnrollmentService::class)->enroll($s, $w['b1']);
            return $s;
        });
        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($res->json('data.cursor')), $token)->assertOk();
        $this->assertSame('full', $res->json('data.entities.students.mode'));
        $this->assertSame([$w['s1']->id, $s3->id], array_column($res->json('data.entities.students.rows'), 'id'));
        $this->assertSame([$w['s1']->id, $s3->id], $res->json('data.entities.students.ids'));

        // the student leaves the batch: the id lists no longer have it, so the phone removes it
        $enrollment = Tenancy::as($w['i'], fn () => Enrollment::where('student_id', $s3->id)->firstOrFail());
        Tenancy::as($w['i'], fn () => app(EnrollmentService::class)->end($enrollment, 'dropped'));
        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($res->json('data.cursor')), $token)->assertOk();
        $this->assertSame([$w['s1']->id], $res->json('data.entities.students.ids'));
        $this->assertNotContains($enrollment->id, $res->json('data.entities.enrollments.ids'));
    }

    public function test_a_renamed_student_is_sent_again(): void
    {
        $w = $this->world('dhanmondi');
        $token = $this->phoneToken($w['i'], 'teacher@dhanmondi.test');
        [, $cursor] = $this->snapshot($w['i'], $token);

        $w['studentUser']->forceFill(['name' => 'Rahim Uddin'])->save();   // users has no updated_at: the fingerprint catches it
        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($cursor), $token)->assertOk();
        $this->assertSame('full', $res->json('data.entities.students.mode'));
        $this->assertSame(['Rahim Uddin'], array_column($res->json('data.entities.students.rows'), 'name'));
    }

    public function test_an_old_broken_or_foreign_cursor_is_410(): void
    {
        $w = $this->world('dhanmondi');
        $teacher = $this->phoneToken($w['i'], 'teacher@dhanmondi.test');
        $admin = $this->phoneToken($w['i'], 'admin@dhanmondi.test', self::UUID_B);
        [, $cursor] = $this->snapshot($w['i'], $teacher);
        $host = $this->hostOf($w['i']);

        $this->mobile('GET', $host, 'sync/changes?cursor=garbage', $teacher)->assertStatus(410)->assertJsonPath('error', 'cursor_expired');
        $this->mobile('GET', $host, 'sync/changes', $teacher)->assertStatus(410);
        $this->mobile('GET', $host, 'sync/changes?cursor=' . urlencode($cursor), $admin)->assertStatus(410)->assertJsonPath('error', 'cursor_expired');
        $this->mobile('GET', $host, 'sync/snapshot?page=garbage', $teacher)->assertStatus(410);

        $this->travel(31)->days();
        $this->mobile('GET', $host, 'sync/changes?cursor=' . urlencode($cursor), $teacher)->assertStatus(410)->assertJsonPath('error', 'cursor_expired');
    }

    public function test_an_old_app_gets_426_and_sync_needs_a_phone_token(): void
    {
        $w = $this->world('dhanmondi');
        $host = $this->hostOf($w['i']);
        $token = $this->phoneToken($w['i'], 'teacher@dhanmondi.test');
        config(['mobile.min_app_version' => '2.1.0']);

        $this->mobile('GET', $host, 'sync/snapshot', $token)->assertStatus(426)
            ->assertJsonPath('error', 'app_update_required')->assertJsonPath('data.min_app_version', '2.1.0');   // the phone registered 1.0.0
        $this->mobile('GET', $host, 'sync/snapshot', $token, [], ['X-App-Version' => '2.0.9'])->assertStatus(426);
        $this->mobile('GET', $host, 'sync/snapshot', $token, [], ['X-App-Version' => '2.1.0'])->assertOk();
        $this->mobile('GET', $host, 'bootstrap', $token, [], ['X-App-Version' => '1.9'])->assertStatus(426);
        $this->mobileLogin($host, 'admin@dhanmondi.test', self::UUID_B)->assertStatus(426);   // the login body says 1.0.0
        $this->mobile('GET', $host, 'devices', $token)->assertOk();   // account routes stay open, so the user can still sign out

        $web = $w['teacher']->createToken('web')->plainTextToken;
        $this->mobile('GET', $host, 'sync/snapshot', $web, [], ['X-App-Version' => '2.1.0'])->assertUnauthorized();
        $this->mobile('GET', $host, 'sync/snapshot', null, [], ['X-App-Version' => '2.1.0'])->assertUnauthorized();
    }

    public function test_a_role_with_nothing_to_sync_still_gets_a_cursor(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'institution_staff', ['email' => 'staff@dhanmondi.test', 'must_change_password' => false]);
        $token = $this->phoneToken($i, 'staff@dhanmondi.test');
        [$rows, $cursor] = $this->snapshot($i, $token);
        $this->assertSame([], $rows);
        $this->mobile('GET', $this->hostOf($i), 'sync/changes?cursor=' . urlencode($cursor), $token)->assertOk()->assertJsonPath('data.entities', []);
    }
}
