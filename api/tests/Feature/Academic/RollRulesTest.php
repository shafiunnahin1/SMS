<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, AuditLog, Batch, Exam, ExamGroup, ExamSubject, Program, Result, Student, Subject, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D317 RSU.1: absent rule (a returning student who missed everything counts 0 and stays before newcomers), tie rules,
// rolls set by hand (kept, never shared, audited), and the lock (recompute, apply and hand edits refused until unlocked).
class RollRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_rules_hand_set_rolls_and_lock(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('rollrules', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => 'প্লে']), Program::create(['name' => 'নার্সারি'])];
            $a = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([['S-1', 2], ['S-2', 1], ['S-3', 3], ['S-4', 4]] as [$code, $roll]) {
                $st[] = $x = Student::create(['student_id' => $code, 'guardian_phone' => '0171111111' . count($st)]);
                app(EnrollmentService::class)->enroll($x, $a, ['enrolled_at' => '2026-01-05', 'roll_no' => $roll]);
            }
            $math = Subject::create(['program_id' => $six->id, 'name' => 'Math', 'full_marks' => 100, 'pass_marks' => 33]);
            $half = ExamGroup::create(['name' => 'ষাণ্মাসিক', 'academic_year' => 2026]);
            $final = ExamGroup::create(['name' => 'বার্ষিক', 'academic_year' => 2026]);
            $mk = function (ExamGroup $g, array $marks) use ($six, $math) {
                $e = Exam::create(['name' => $g->name, 'program_id' => $six->id, 'academic_year' => 2026, 'exam_type' => 'term', 'exam_group_id' => $g->id]);
                ExamSubject::firstOrCreate(['exam_id' => $e->id, 'subject_id' => $math->id], ['full_marks' => 100, 'pass_marks' => 33]);
                foreach ($marks as $sid => $m) Result::create(['exam_id' => $e->id, 'student_id' => $sid, 'subject_id' => $math->id, 'marks_obtained' => $m]);
            };
            // 50/50: S-3 90; S-1 (60, 80) and S-2 (80, 60) tie on 70; S-4 sat nothing
            $mk($half, [$st[0]->id => 60, $st[1]->id => 80, $st[2]->id => 90]);
            $mk($final, [$st[0]->id => 80, $st[1]->id => 60, $st[2]->id => 90]);
            $newcomer = Student::create(['student_id' => 'N-1', 'guardian_phone' => '01722222222']);
            return compact('y27', 'seven', 'st', 'half', 'final', 'newcomer');
        });
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => array_map(fn ($x) => $x->id, $s['st'])])->assertOk();
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/students", $admin, ['student_id' => $s['newcomer']->id, 'program_id' => $s['seven']->id])->assertCreated();
        $url = "academic/years/{$s['y27']->id}/roll-setup";
        $p = ['program_id' => $s['seven']->id];
        $w = ['weights' => [['exam_group_id' => $s['half']->id, 'percent' => 50], ['exam_group_id' => $s['final']->id, 'percent' => 50]]];
        $order = fn ($res) => array_column(array_column($res->json('data.rows'), 'student'), 'student_id');

        // default: absent = 0 (S-4 ranked with 0, before the newcomer); equal marks by the old roll (S-2 had roll 1)
        $res = $this->api('PUT', $host, $url, $teacher, $p + $w)->assertOk()->assertJsonPath('data.absent_rule', 'zero')->assertJsonPath('data.tie_rule', 'old_roll');
        $this->assertSame(['S-3', 'S-2', 'S-1', 'S-4', 'N-1'], $order($res));
        $this->assertSame([90, 70, 70, 0, null], array_map(fn ($v) => $v === null ? null : (int) round($v), array_column($res->json('data.rows'), 'score')));
        $this->assertSame([false, false, false, false, true], array_column($res->json('data.rows'), 'newcomer'));
        // tie by the last exam (annual) then the old roll: S-1 (80) before S-2 (60)
        $res = $this->api('PUT', $host, $url, $teacher, $p + $w + ['tie_rule' => 'last_exam_then_old_roll'])->assertOk();
        $this->assertSame(['S-3', 'S-1', 'S-2', 'S-4', 'N-1'], $order($res));

        // a roll set by hand stays; the others take the free numbers; two cannot share one
        $place = fn ($code) => Tenancy::as($i, fn () => YearStudent::whereHas('student', fn ($q) => $q->where('student_id', $code))->value('id'));
        $this->api('POST', $host, "$url/manual", $teacher, $p + ['rows' => [['id' => $place('N-1'), 'roll_no' => 1], ['id' => $place('S-4'), 'roll_no' => 1]]])->assertStatus(422)->assertJsonPath('error', 'roll_taken');
        $res = $this->api('POST', $host, "$url/manual", $teacher, $p + ['rows' => [['id' => $place('N-1'), 'roll_no' => 1]]])->assertOk();
        $this->assertSame(['N-1', 'S-3', 'S-1', 'S-2', 'S-4'], $order($res));
        $this->assertSame([true, false, false, false, false], array_column($res->json('data.rows'), 'manual'));
        $this->assertSame(1, Tenancy::as($i, fn () => AuditLog::where('action', 'roll_setup.manual')->where('user_id', $teacher->id)->count()));

        // finalise needs the rolls applied; after it nothing changes them until it is unlocked (anyone with the page)
        $this->api('POST', $host, "$url/lock", $teacher, $p)->assertStatus(422)->assertJsonPath('error', 'roll_setup_not_applied');
        $this->api('POST', $host, "$url/apply", $teacher, $p)->assertOk();
        $rolls = fn () => Tenancy::as($i, fn () => YearStudent::with('student')->get()->mapWithKeys(fn ($y) => [$y->student->student_id => $y->roll_no])->sortKeys()->all());
        $this->assertSame(['N-1' => 1, 'S-1' => 3, 'S-2' => 4, 'S-3' => 2, 'S-4' => 5], $rolls());
        $this->assertNotNull($this->api('POST', $host, "$url/lock", $admin, $p)->assertOk()->json('data.locked_at'));
        $this->api('PUT', $host, $url, $teacher, $p + $w)->assertStatus(422)->assertJsonPath('error', 'roll_setup_locked');
        $this->api('POST', $host, "$url/apply", $teacher, $p)->assertStatus(422)->assertJsonPath('error', 'roll_setup_locked');
        $this->api('POST', $host, "$url/manual", $teacher, $p + ['rows' => [['id' => $place('S-4'), 'roll_no' => 9]]])->assertStatus(422)->assertJsonPath('error', 'roll_setup_locked');
        $this->assertSame(['N-1' => 1, 'S-1' => 3, 'S-2' => 4, 'S-3' => 2, 'S-4' => 5], $rolls());
        $this->assertNull($this->api('POST', $host, "$url/unlock", $teacher, $p)->assertOk()->json('data.locked_at'));
        $this->assertSame(1, Tenancy::as($i, fn () => AuditLog::where('action', 'roll_setup.unlocked')->count()));
        // back to the computed roll
        $res = $this->api('POST', $host, "$url/manual", $teacher, $p + ['rows' => [['id' => $place('N-1'), 'roll_no' => null]]])->assertOk();
        $this->assertSame('N-1', $order($res)[4]);
    }
}
