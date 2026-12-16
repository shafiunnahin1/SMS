<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, FinalResult, Program, ResultSheet, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D345 FRR.2: the published result sheets of last year to pick from (drafts never), and new rolls from the picked sheet:
// passed by position, then special promotions, then the other returning students by total, then newcomers; NULL = the old way.
class RollFromResultSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_rolls_and_promotion_list_from_a_published_result_sheet(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('frr2school', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        $s = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => 'Six']), Program::create(['name' => 'Seven'])];
            $a = Batch::create(['program_id' => $six->id, 'name' => 'A', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach (['S-1', 'S-2', 'S-3', 'S-4'] as $n => $code) {
                $st[] = $x = Student::create(['student_id' => $code, 'guardian_phone' => '0171111111' . $n]);
                app(EnrollmentService::class)->enroll($x, $a, ['enrolled_at' => '2026-01-05']);
            }
            $sheet = ResultSheet::create(['program_id' => $six->id, 'academic_year_id' => $y26->id, 'name' => 'Annual', 'rule' => ['components' => []], 'status' => 'published', 'version' => 1, 'published_at' => now()]);
            $draft = ResultSheet::create(['program_id' => $six->id, 'academic_year_id' => $y26->id, 'name' => 'Draft', 'rule' => ['components' => []], 'status' => 'draft', 'version' => 1]);
            // S-2 first (80), S-1 second (70), S-3 failed (40) but specially promoted, S-4 failed (50)
            foreach ([[0, true, 70, 2], [1, true, 80, 1], [2, false, 40, null], [3, false, 50, null]] as [$k, $pass, $total, $pos]) {
                FinalResult::create(['result_sheet_id' => $sheet->id, 'student_id' => $st[$k]->id, 'total_percentage' => $total, 'is_pass' => $pass, 'position_program' => $pos, 'details' => []]);
            }
            $newcomer = Student::create(['student_id' => 'N-1', 'guardian_phone' => '01722222222']);
            return compact('y27', 'six', 'seven', 'st', 'sheet', 'draft', 'newcomer');
        });

        // the sheets to pick from: published only, of last year, with each student's pass, total and position
        $list = $this->api('GET', $host, "academic/years/{$s['y27']->id}/result-sheets?program_id={$s['six']->id}", $teacher)->assertOk()->json('data');
        $this->assertSame([$s['sheet']->id], array_column($list, 'id'));
        $this->assertSame([true, true, false, false], array_column($list[0]['results'], 'is_pass'));
        $this->assertSame([], $this->api('GET', $host, "academic/years/{$s['y27']->id}/result-sheets?program_id={$s['seven']->id}", $teacher)->assertOk()->json('data'));
        $this->api('GET', $host, "academic/years/{$s['y27']->id}/result-sheets", $this->makeUser($i, 'accountant'))->assertForbidden();

        $this->api('POST', $host, "academic/years/{$s['y27']->id}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => array_map(fn ($x) => $x->id, $s['st'])])->assertOk();
        Tenancy::as($i, fn () => YearStudent::where('student_id', $s['st'][2]->id)->update(['promotion_kind' => 'special', 'special_reason' => 'synthetic reason']));
        $this->api('POST', $host, "academic/years/{$s['y27']->id}/students", $admin, ['student_id' => $s['newcomer']->id, 'program_id' => $s['seven']->id])->assertCreated();

        $url = "academic/years/{$s['y27']->id}/roll-setup";
        $p = ['program_id' => $s['seven']->id];
        // a draft sheet is refused; the published one ranks: S-2, S-1 (passed by position), S-3 (special), S-4, then the newcomer
        $this->api('PUT', $host, $url, $teacher, $p + ['weights' => [], 'result_sheet_id' => $s['draft']->id])->assertStatus(422)->assertJsonPath('error', 'roll_sheet_invalid');
        $res = $this->api('PUT', $host, $url, $teacher, $p + ['weights' => [], 'result_sheet_id' => $s['sheet']->id])->assertOk();
        $this->assertSame(['S-2', 'S-1', 'S-3', 'S-4', 'N-1'], array_column(array_column($res->json('data.rows'), 'student'), 'student_id'));
        $this->assertSame($s['sheet']->id, $res->json('data.result_sheet_id'));
        $this->api('POST', $host, "$url/apply", $teacher, $p)->assertOk();
        $rolls = Tenancy::as($i, fn () => YearStudent::with('student')->get()->mapWithKeys(fn ($y) => [$y->student->student_id => $y->roll_no])->sortKeys()->all());
        $this->assertSame(['N-1' => 5, 'S-1' => 2, 'S-2' => 1, 'S-3' => 3, 'S-4' => 4], $rolls);

        // back to the old way: no sheet and no weights -> nothing to rank by
        $this->api('PUT', $host, $url, $teacher, $p + ['weights' => [], 'result_sheet_id' => null])->assertStatus(422)->assertJsonPath('error', 'roll_setup_missing');
    }
}
