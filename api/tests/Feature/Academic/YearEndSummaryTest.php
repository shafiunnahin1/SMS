<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Exam, ExamMarkSubmission, ExamSubject, FeeCategory, Program, ResultSheet, Student, Subject, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D348 YE.3: the year-end page's summary per class - marks, result, promotion, rolls, sections and admission fee; read only.
class YearEndSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_summary_counts_each_step_and_writes_nothing(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('yearend', 'school');
        $admin = $this->makeUser($i, 'admin');
        $s = Tenancy::as($i, function () {
            FeeCategory::create(['name' => 'Session', 'amount' => 500, 'frequency' => 'yearly', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => 'Class 6', 'numeric_name' => 6]), Program::create(['name' => 'Class 7', 'numeric_name' => 7])];
            $old = Batch::create(['program_id' => $six->id, 'name' => 'A', 'academic_year_id' => $y26->id]);
            $st = [];
            foreach ([1, 2, 3] as $n) {
                $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111112$n"]);
                app(EnrollmentService::class)->enroll($st[$n], $old, ['enrolled_at' => '2026-01-05']);
            }
            $exam = Exam::create(['name' => 'Annual', 'program_id' => $six->id, 'exam_type' => 'term', 'academic_year' => 2026, 'start_date' => '2026-11-01']);
            $es = [];
            foreach (['Bangla', 'Math'] as $n => $name) $es[] = ExamSubject::create(['exam_id' => $exam->id, 'subject_id' => Subject::create(['name' => $name, 'code' => "S$n", 'program_id' => $six->id])->id, 'full_marks' => 100, 'pass_marks' => 33]);
            ExamMarkSubmission::create(['exam_subject_id' => $es[0]->id, 'status' => 'submitted']);
            ResultSheet::create(['program_id' => $six->id, 'academic_year_id' => $y26->id, 'name' => 'Final', 'rule' => [], 'status' => 'published']);
            return compact('y27', 'six', 'seven', 'st');
        });
        $host = $this->hostOf($i);
        $y = $s['y27']->id;
        $this->api('POST', $host, "academic/years/{$y}/promote", $admin, ['program_id' => $s['seven']->id, 'student_ids' => [$s['st'][1]->id, $s['st'][2]->id]])->assertOk();
        $count = fn () => Tenancy::as($i, fn () => YearStudent::count() + ExamMarkSubmission::count() + ResultSheet::count());
        $before = $count();

        $rows = collect($this->api('GET', $host, "academic/years/{$y}/year-end", $admin)->assertOk()
            ->assertJsonPath('data.academic_year.name', '2027')->assertJsonPath('data.current_year.name', '2026')->json('data.rows'))->keyBy('program.id');
        $six = $rows[$s['six']->id]; $seven = $rows[$s['seven']->id];
        $this->assertSame([1, 2], [$six['marks']['done'], $six['marks']['total']]);
        $this->assertSame([1, 1], [$six['result']['done'], $six['result']['sheets']]);
        $this->assertSame([2, 3], [$six['promotion']['done'], $six['promotion']['total']]);
        $this->assertSame([0, 2], [$seven['rolls']['done'], $seven['rolls']['total']]);
        $this->assertSame([0, 2], [$seven['sections']['done'], $seven['sections']['total']]);
        $this->assertSame(2, $seven['fee']['total']);
        $this->assertSame(['Class 6', 'Class 7'], $rows->pluck('program.name')->values()->all());
        $this->assertSame($before, $count());

        $other = $this->makeInstitution('yearend-other', 'school');
        $foreign = Tenancy::as($other, fn () => AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'])->id);
        $this->api('GET', $host, "academic/years/{$foreign}/year-end", $admin)->assertNotFound();
    }
}
