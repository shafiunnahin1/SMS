<?php

namespace Tests\Feature\Mobile;

use App\Models\{Batch, BatchTeacher, Exam, ExamSubject, FeeCategory, Institution, Notice, ParentStudent, Program, Result, Student, Subject, Teacher};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

// D273 / D276 RM.2 part 2 (mobile-app.md section 4): exams, exam subjects, marks and notices reach each role's phone by the web's
// own rules - a teacher only the subjects they mark in their own batches, a parent / student only published exams and nothing
// while dues hold the result back, notices by NoticeAudience - and nothing at all when the institution has the module off.
class MobileSyncExamNoticeTest extends MobileTestCase
{
    /**
     * Class 6: batch A (the teacher is its class teacher) with s1 (the student) and s3, batch B with s2 (the parent's child).
     * Bangla: the teacher is its subject teacher. Physics: the teacher has it in batch B only (batch_teachers). Math: not theirs.
     * E1 (published): all three subjects, every student marked. E2 (upcoming): Math only, s1 marked.
     */
    private function world(string $slug): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug);
        $w = ['i' => $i];
        foreach (['admin', 'accountant', 'teacher', 'parent', 'student'] as $role) {
            $w[$role] = $this->user($i, $role, ['must_change_password' => false, 'email' => "{$role}@{$slug}.test"]);
        }
        Tenancy::as($i, function () use (&$w) {
            $t = Teacher::create(['user_id' => $w['teacher']->id, 'employee_id' => 'T1']);
            $p = Program::create(['name' => 'Class 6']);
            $w['a'] = Batch::create(['program_id' => $p->id, 'name' => 'A', 'teacher_id' => $t->id]);
            $w['b'] = Batch::create(['program_id' => $p->id, 'name' => 'B']);
            $w['bangla'] = Subject::create(['program_id' => $p->id, 'name' => 'Bangla', 'teacher_id' => $t->id, 'full_marks' => 100, 'pass_marks' => 33]);
            $w['physics'] = Subject::create(['program_id' => $p->id, 'name' => 'Physics', 'full_marks' => 100, 'pass_marks' => 33]);
            $w['math'] = Subject::create(['program_id' => $p->id, 'name' => 'Math', 'full_marks' => 100, 'pass_marks' => 33]);
            BatchTeacher::create(['batch_id' => $w['b']->id, 'teacher_id' => $t->id, 'subject_id' => $w['physics']->id]);
            $svc = app(StudentService::class);
            $w['s1'] = $svc->create(['name' => 'One', 'guardian_phone' => '01711000001'], $w['a'], ['roll_no' => 1]);
            $w['s2'] = $svc->create(['name' => 'Two', 'guardian_phone' => '01711000002'], $w['b'], ['roll_no' => 1]);
            $w['s3'] = $svc->create(['name' => 'Three', 'guardian_phone' => '01711000003'], $w['a'], ['roll_no' => 2]);
            Student::whereKey($w['s1']->id)->update(['user_id' => $w['student']->id]);
            ParentStudent::create(['parent_user_id' => $w['parent']->id, 'student_id' => $w['s2']->id, 'relationship' => 'mother']);

            $w['e1'] = Exam::create(['name' => 'Half yearly', 'program_id' => $p->id, 'exam_type' => 'term', 'academic_year' => 2026, 'status' => 'published']);
            $w['e2'] = Exam::create(['name' => 'Class test', 'program_id' => $p->id, 'exam_type' => 'class_test', 'academic_year' => 2026, 'status' => 'upcoming']);
            foreach (['bangla', 'physics', 'math'] as $k) {
                $w['es1'][$k] = ExamSubject::create(['exam_id' => $w['e1']->id, 'subject_id' => $w[$k]->id, 'full_marks' => 100, 'pass_marks' => 33])->id;
                foreach (['s1', 's2', 's3'] as $s) {
                    $w['r1'][$s][$k] = Result::create(['exam_id' => $w['e1']->id, 'student_id' => $w[$s]->id, 'subject_id' => $w[$k]->id, 'marks_obtained' => '70.50'])->id;
                }
            }
            $w['es2'] = ExamSubject::create(['exam_id' => $w['e2']->id, 'subject_id' => $w['math']->id, 'full_marks' => 20, 'pass_marks' => 7])->id;
            $w['r2'] = Result::create(['exam_id' => $w['e2']->id, 'student_id' => $w['s1']->id, 'subject_id' => $w['math']->id, 'marks_obtained' => '15.00'])->id;

            $n = fn (array $a) => Notice::create($a + ['title' => 'N', 'content' => 'Text', 'published_at' => now()->subHour()])->id;
            $w['n'] = [
                'all'       => $n(['target' => 'all']),
                'parentsB'  => $n(['target' => 'parents', 'program_id' => $p->id, 'batch_id' => $w['b']->id]),
                'parentsA'  => $n(['target' => 'parents', 'program_id' => $p->id, 'batch_id' => $w['a']->id]),
                'teachers'  => $n(['target' => 'teachers']),
                'scheduled' => $n(['target' => 'all', 'published_at' => now()->addDay()]),
            ];
        });
        return $w;
    }

    private function rowsOf(array $w, string $role, string $uuid = self::UUID_A): array
    {
        return $this->snapshot($w['i'], $this->phoneToken($w['i'], "{$role}@{$w['i']->slug}.test", $uuid));
    }

    private static function sorted(array $ids): array
    {
        sort($ids);
        return $ids;
    }

    public function test_the_teacher_gets_only_the_subjects_they_mark_in_their_own_batches(): void
    {
        $w = $this->world('dhanmondi');
        $other = $this->world('mirpur');

        [$rows] = $this->rowsOf($w, 'teacher');
        $this->assertSame([$w['e1']->id], self::idsOf($rows, 'exams'), 'E2 has only Math, which is not theirs');
        $this->assertSame(self::sorted([$w['es1']['bangla'], $w['es1']['physics']]), self::idsOf($rows, 'exam_subjects'));
        // Bangla: subject teacher, all their students; Physics: batch B only (s2); Math: never
        $this->assertSame(self::sorted([$w['r1']['s1']['bangla'], $w['r1']['s2']['bangla'], $w['r1']['s3']['bangla'], $w['r1']['s2']['physics']]),
            self::idsOf($rows, 'results'));
        $mark = collect($rows['results'])->firstWhere('id', $w['r1']['s1']['bangla']);
        $this->assertSame('70.50', $mark['marks_obtained'], 'marks travel as strings, never floats (G9)');
        $this->assertSame(self::sorted([$w['n']['all'], $w['n']['teachers']]), self::idsOf($rows, 'notices'));
        foreach (['exams' => [$other['e1']->id, $other['e2']->id], 'results' => [$other['r2']], 'notices' => array_values($other['n'])] as $entity => $ids) {
            foreach ($ids as $id) $this->assertNotContains($id, self::idsOf($rows, $entity), "{$entity} of another institution");
        }
    }

    public function test_parent_and_student_get_only_published_exams_of_their_own_child(): void
    {
        $w = $this->world('dhanmondi');

        [$rows] = $this->rowsOf($w, 'parent');
        $this->assertSame([$w['e1']->id], self::idsOf($rows, 'exams'), 'E2 is not published');
        $this->assertSame(self::sorted(array_values($w['es1'])), self::idsOf($rows, 'exam_subjects'));
        $this->assertSame(self::sorted(array_values($w['r1']['s2'])), self::idsOf($rows, 'results'));
        $this->assertSame(self::sorted([$w['n']['all'], $w['n']['parentsB']]), self::idsOf($rows, 'notices'), 'not batch A, not the scheduled one');

        [$rows] = $this->rowsOf($w, 'student', self::UUID_B);
        $this->assertSame([$w['e1']->id], self::idsOf($rows, 'exams'));
        $this->assertSame(self::sorted(array_values($w['r1']['s1'])), self::idsOf($rows, 'results'));
        $this->assertNotContains($w['r2'], self::idsOf($rows, 'results'), 'an unpublished mark never reaches the phone');
        $this->assertSame([$w['n']['all']], self::idsOf($rows, 'notices'));
    }

    public function test_admin_gets_every_exam_and_notice_and_the_accountant_only_notices(): void
    {
        $w = $this->world('dhanmondi');

        [$rows] = $this->rowsOf($w, 'admin');
        $this->assertSame(['programs', 'batches', 'subjects', 'students', 'enrollments', 'exams', 'exam_subjects', 'results', 'fee_categories', 'fee_structures', 'cash_day', 'expense_heads', 'notices'], array_keys($rows));
        $this->assertSame(self::sorted([$w['e1']->id, $w['e2']->id]), self::idsOf($rows, 'exams'));
        $this->assertCount(10, $rows['results']);
        $this->assertSame(self::sorted(array_values($w['n'])), self::idsOf($rows, 'notices'), 'the admin also sees the scheduled notice');

        [$rows] = $this->rowsOf($w, 'accountant', self::UUID_B);
        $this->assertSame(['programs', 'batches', 'students', 'enrollments', 'fee_categories', 'fee_structures', 'cash_day', 'expense_heads', 'notices'], array_keys($rows));
        $this->assertSame([$w['n']['all']], self::idsOf($rows, 'notices'));
    }

    public function test_dues_hold_back_the_results_on_the_phone_as_in_the_portal(): void
    {
        $w = $this->world('dhanmondi');
        Tenancy::as($w['i'], fn () => FeeCategory::create(['name' => 'Tuition', 'amount' => '600.00', 'frequency' => 'monthly', 'applicable_to' => 'all']));
        $token = $this->phoneToken($w['i'], 'parent@dhanmondi.test');
        [$rows] = $this->snapshot($w['i'], $token);
        $this->assertNotEmpty($rows['results'], 'blocking is off by default');

        $this->api('PUT', $this->hostOf($w['i']), 'admin/settings/general', $w['admin'], ['fees' => ['block_admit_card' => false, 'block_result' => true,
            'block_threshold' => ['mode' => 'any', 'value' => null], 'block_message' => null]])->assertOk();
        [$rows] = $this->snapshot($w['i'], $token);
        $this->assertSame([], self::idsOf($rows, 'results'));
        $this->assertSame([], self::idsOf($rows, 'exams'));
        $this->assertNotEmpty($rows['students'], 'the child itself is still there');
    }

    public function test_a_module_switched_off_leaves_its_rows_off_the_phone(): void
    {
        $w = $this->world('dhanmondi');
        $w['i']->forceFill(['enabled_modules' => ['exams' => false, 'notices' => false]])->save();

        [$rows] = $this->rowsOf($w, 'admin');
        $this->assertSame(['programs', 'batches', 'subjects', 'students', 'enrollments', 'fee_categories', 'fee_structures', 'cash_day', 'expense_heads'], array_keys($rows));
        [$rows] = $this->rowsOf($w, 'teacher', self::UUID_B);
        $this->assertArrayNotHasKey('results', $rows);
        $this->assertArrayNotHasKey('notices', $rows);
    }

    public function test_changes_carry_edited_marks_newly_published_exams_and_removed_notices(): void
    {
        $w = $this->world('dhanmondi');
        Tenancy::as($w['i'], function () {   // MySQL's own clock, as the rows were written an hour ago
            foreach (['programs', 'batches', 'subjects', 'students', 'enrollments', 'attendances', 'exams', 'exam_subjects', 'results', 'notices'] as $t) {
                DB::table($t)->where('institution_id', Tenancy::current()->id)->update(['updated_at' => DB::raw('CURRENT_TIMESTAMP - INTERVAL 1 HOUR')]);   // test data only
            }
        });
        $teacher = $this->phoneToken($w['i'], 'teacher@dhanmondi.test');
        $student = $this->phoneToken($w['i'], 'student@dhanmondi.test', self::UUID_B);
        [, $tCursor] = $this->snapshot($w['i'], $teacher);
        [, $sCursor] = $this->snapshot($w['i'], $student);

        Tenancy::as($w['i'], function () use ($w) {
            Result::whereKey($w['r1']['s3']['bangla'])->update(['marks_obtained' => '80.00']);
            Exam::whereKey($w['e2']->id)->update(['status' => 'published']);
            Notice::whereKey($w['n']['teachers'])->delete();
        });

        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($tCursor), $teacher)->assertOk();
        $this->assertSame('changed', $res->json('data.entities.results.mode'));
        $this->assertSame([$w['r1']['s3']['bangla']], array_column($res->json('data.entities.results.rows'), 'id'));
        $this->assertSame('80.00', $res->json('data.entities.results.rows.0.marks_obtained'));
        $this->assertSame('full', $res->json('data.entities.notices.mode'), 'a notice left the list');
        $this->assertSame([$w['n']['all']], $res->json('data.entities.notices.ids'));

        $res = $this->mobile('GET', $this->hostOf($w['i']), 'sync/changes?cursor=' . urlencode($sCursor), $student)->assertOk();
        $this->assertSame('full', $res->json('data.entities.exams.mode'), 'E2 joined the list when it was published');
        $this->assertSame(self::sorted([$w['e1']->id, $w['e2']->id]), $res->json('data.entities.exams.ids'));
        $this->assertContains($w['r2'], $res->json('data.entities.results.ids'));
    }
}
