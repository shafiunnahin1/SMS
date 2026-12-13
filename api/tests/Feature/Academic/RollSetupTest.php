<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Exam, ExamGroup, ExamSubject, Program, Result, Student, Subject, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D300 (5) AY.3: rolls of a class in a coming year from exam groups of the previous year with a percentage each;
// the whole class is ranked by merit, newcomers follow in admission order; teachers and staff may do it.
class RollSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_rolls_from_weighted_exam_groups(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('rollschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $a = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $b = Batch::create(['program_id' => $six->id, 'name' => 'খ', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([['S-1', $a], ['S-2', $a], ['S-3', $b], ['S-4', $b]] as [$code, $batch]) {
                $st[] = $x = Student::create(['student_id' => $code, 'guardian_phone' => '0171111111' . count($st)]);
                app(EnrollmentService::class)->enroll($x, $batch, ['enrolled_at' => '2026-01-05']);
            }
            $math = Subject::create(['program_id' => $six->id, 'name' => 'Math', 'full_marks' => 100, 'pass_marks' => 33]);
            $half = ExamGroup::create(['name' => 'ষাণ্মাসিক', 'academic_year' => 2026]);
            $final = ExamGroup::create(['name' => 'বার্ষিক', 'academic_year' => 2026]);
            $mk = function (ExamGroup $g, array $marks) use ($six, $math) {
                $e = Exam::create(['name' => $g->name, 'program_id' => $six->id, 'academic_year' => 2026, 'exam_type' => 'term', 'exam_group_id' => $g->id]);
                ExamSubject::firstOrCreate(['exam_id' => $e->id, 'subject_id' => $math->id], ['full_marks' => 100, 'pass_marks' => 33]);
                foreach ($marks as $sid => $m) Result::create(['exam_id' => $e->id, 'student_id' => $sid, 'subject_id' => $math->id, 'marks_obtained' => $m]);
            };
            // half-yearly: S-1 90, S-2 50, S-3 70; annual: S-1 40, S-2 90, S-3 70; S-4 sat nothing
            $mk($half, [$st[0]->id => 90, $st[1]->id => 50, $st[2]->id => 70]);
            $mk($final, [$st[0]->id => 40, $st[1]->id => 90, $st[2]->id => 70]);
            $newcomer = Student::create(['student_id' => 'N-1', 'guardian_phone' => '01722222222']);
            return compact('y27', 'seven', 'st', 'half', 'final', 'newcomer');
        });
        // promotion of the four, then a newcomer's admission
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => array_map(fn ($x) => $x->id, $s['st'])])->assertOk();
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/students", $admin, ['student_id' => $s['newcomer']->id, 'program_id' => $s['seven']->id])->assertCreated();

        $url = "academic/years/{$s['y27']->id}/roll-setup";
        $p = ['program_id' => $s['seven']->id];
        // the percentages must add up to 100; one exam group once; nothing to apply before saving
        $this->api('PUT', $host, $url, $teacher, [])->assertStatus(422);
        $this->api('PUT', $host, $url, $teacher, $p + ['weights' => [['exam_group_id' => $s['half']->id, 'percent' => 50], ['exam_group_id' => $s['final']->id, 'percent' => 40]]])
            ->assertStatus(422)->assertJsonPath('error', 'roll_weights_sum');
        $this->api('PUT', $host, $url, $teacher, $p + ['weights' => [['exam_group_id' => $s['half']->id, 'percent' => 50], ['exam_group_id' => $s['half']->id, 'percent' => 50]]])
            ->assertStatus(422)->assertJsonPath('error', 'roll_weights_invalid');
        $this->api('POST', $host, "$url/apply", $teacher, $p)->assertStatus(422)->assertJsonPath('error', 'roll_setup_missing');

        // annual 70%, half-yearly 30%: S-2 78, S-3 70, S-1 55; S-4 (no result) and the newcomer follow in admission order
        // (D317: that is the absent rule `last`; the default `zero` is RollRulesTest)
        $res = $this->api('PUT', $host, $url, $teacher, $p + ['absent_rule' => 'last', 'weights' => [['exam_group_id' => $s['half']->id, 'percent' => 30], ['exam_group_id' => $s['final']->id, 'percent' => 70]]])->assertOk();
        $this->assertSame(['S-2', 'S-3', 'S-1', 'S-4', 'N-1'], array_column(array_column($res->json('data.rows'), 'student'), 'student_id'));
        $this->assertSame([78, 70, 55, null, null], array_map(fn ($v) => $v === null ? null : (int) round($v), array_column($res->json('data.rows'), 'score')));
        $this->assertNull(Tenancy::as($i, fn () => YearStudent::whereNotNull('roll_no')->first()), 'a preview writes nothing');
        $this->assertCount(2, $res->json('data.exam_groups'));

        $this->api('POST', $host, "$url/apply", $teacher, $p)->assertOk()->assertJsonPath('data.rows.0.current_roll', 1);
        $rolls = Tenancy::as($i, fn () => YearStudent::with('student')->get()->mapWithKeys(fn ($y) => [$y->student->student_id => $y->roll_no])->sortKeys()->all());
        $this->assertSame(['N-1' => 5, 'S-1' => 3, 'S-2' => 1, 'S-3' => 2, 'S-4' => 4], $rolls);
        $this->assertNotNull($this->api('GET', $host, "$url?program_id={$s['seven']->id}", $admin)->assertOk()->json('data.applied_at'));
        $this->api('GET', $host, "$url?program_id={$s['seven']->id}", $this->makeUser($i, 'accountant'))->assertForbidden();
    }
}
