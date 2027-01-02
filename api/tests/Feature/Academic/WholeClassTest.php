<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Attendance, AuditLog, Batch, Enrollment, Exam, ExamSubject, FeeCategory, Program, Result, Student, Subject, YearStudent};
use App\Services\{EnrollmentService, ExamService, FeeService};
use App\Services\Academic\{YearSectionService, YearSwitchService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D399 YR.2: the whole class by main roll, divided before or after the year starts; the enrollment, its attendance, marks and dues stay
class WholeClassTest extends TestCase
{
    use RefreshDatabase;

    private $i; private $admin; private string $host; private array $s; private string $base;

    private function school(int $n = 6, string $today = '2027-01-10 10:00:00'): void
    {
        Queue::fake();
        $this->travelTo($today);
        $this->i = $this->makeInstitution('wholeschool', 'school');
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->host = $this->hostOf($this->i);
        $this->s = Tenancy::as($this->i, function () use ($n) {
            FeeCategory::create(['name' => 'বেতন', 'amount' => 500, 'frequency' => 'monthly']);
            $y = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true]);
            $six = Program::create(['name' => 'Six', 'numeric_name' => 6]);
            $st = [];
            foreach (range(1, $n) as $k) {
                $st[$k] = Student::create(['student_id' => "W-$k", 'guardian_phone' => '0171111110' . $k, 'gender' => $k <= 2 ? 'male' : null]);
                YearStudent::create(['academic_year_id' => $y->id, 'program_id' => $six->id, 'student_id' => $st[$k]->id, 'source' => 'promotion', 'promoted_at' => '2026-12-01', 'admitted_at' => '2026-12-01', 'status' => 'confirmed', 'roll_no' => $k]);
            }
            return compact('y', 'six', 'st');
        });
        $this->base = "academic/years/{$this->s['y']->id}/sections";
    }

    private function move(): void { Tenancy::as($this->i, fn () => app(YearSwitchService::class)->take($this->s['y'])); }

    /** [name of the section or null, section roll] of each student */
    private function seats(): array
    {
        return Tenancy::as($this->i, fn () => collect($this->s['st'])->map(function ($s) {
            $e = Enrollment::with('batch')->where('student_id', $s->id)->where('status', 'active')->sole();
            $this->assertSame([$e->batch_id, (int) $e->roll_no], [$s->fresh()->batch_id, (int) $s->fresh()->roll_no], 'the cache of the student follows');
            return [$e->batch->whole_class ? null : $e->batch->name, (int) $e->roll_no];
        })->all());
    }

    private function sections(string ...$names): array
    {
        return array_column($this->api('POST', $this->host, $this->base, $this->admin, ['program_id' => $this->s['six']->id, 'names' => $names])->assertCreated()->json('data.sections'), 'id', 'name');
    }

    private function divide(string $method, array $more)
    {
        return $this->api('POST', $this->host, "{$this->base}/divide", $this->admin, $more + ['program_id' => $this->s['six']->id, 'method' => $method]);
    }

    private function members(): array
    {
        return $this->api('GET', $this->host, "{$this->base}?program_id={$this->s['six']->id}", $this->admin)->assertOk()->json('data.members');
    }

    public function test_dividing_after_the_year_started_keeps_the_enrollment_attendance_marks_and_dues(): void
    {
        $this->school();
        $this->move();
        [$before, $dues, $exam, $es] = Tenancy::as($this->i, function () {
            $whole = Batch::where('whole_class', true)->sole();
            foreach ($this->s['st'] as $s) Attendance::create(['student_id' => $s->id, 'program_id' => $this->s['six']->id, 'batch_id' => $whole->id, 'date' => '2027-01-06', 'status' => 'present']);
            $sub = Subject::create(['program_id' => $this->s['six']->id, 'name' => 'Bangla']);
            $exam = Exam::create(['program_id' => $this->s['six']->id, 'batch_id' => $whole->id, 'name' => 'Test', 'exam_type' => 'class_test', 'academic_year' => 2027, 'start_date' => '2027-01-08', 'end_date' => '2027-01-08']);
            $es = ExamSubject::create(['exam_id' => $exam->id, 'subject_id' => $sub->id, 'full_marks' => 100, 'pass_marks' => 33]);
            Result::create(['exam_id' => $exam->id, 'student_id' => $this->s['st'][2]->id, 'subject_id' => $sub->id, 'marks_obtained' => 77, 'percentage' => 77, 'is_pass' => true]);
            return [Enrollment::orderBy('id')->pluck('id', 'student_id')->all(), $this->dues(), $exam, $es];
        });
        ['ক' => $a, 'খ' => $b] = $this->sections('ক', 'খ');
        $this->divide('odd_even', ['odd_batch_id' => $a, 'even_batch_id' => $b])->assertOk()->assertJsonPath('data.unassigned', 0);

        $this->assertSame([['ক', 1], ['খ', 2], ['ক', 3], ['খ', 4], ['ক', 5], ['খ', 6]], array_values($this->seats()));
        Tenancy::as($this->i, function () use ($before, $dues, $exam, $es, $a, $b) {
            $this->assertSame($before, Enrollment::orderBy('id')->pluck('id', 'student_id')->all(), 'the same enrollments, none added');
            $this->assertSame([1, 2, 3, 4, 5, 6], YearStudent::orderBy('id')->pluck('roll_no')->all());
            $this->assertSame([3, 3, 6], [Attendance::where('batch_id', $a)->count(), Attendance::where('batch_id', $b)->count(), Attendance::count()]);
            $this->assertSame($dues, $this->dues());
            $this->assertCount(6, app(ExamService::class)->sitters($exam, $es), 'an exam of the whole-class list still has everybody');
            $sheet = app(ExamService::class)->sheet($exam, $this->s['st'][2], false);
            $this->assertSame([77.0, 2, 'খ — ২০২৭'], [$sheet['total']['obtained'], (int) $sheet['student']['roll_no'], $sheet['student']['batch']]);
            $this->assertSame('archived', Batch::where('whole_class', true)->value('status'), 'an empty whole-class list is put away');
            $this->assertSame(6, AuditLog::where('action', 'enrollment.section_changed')->count());
        });

        // out of the section: back in the whole-class list, by main roll; the day marked in the section comes along
        $this->api('POST', $this->host, "{$this->base}/transfer", $this->admin, ['student_ids' => [$this->s['st'][3]->id], 'batch_id' => null])->assertOk()->assertJsonPath('data.moved', 1);
        $this->assertSame([null, 3], $this->seats()[3]);
        Tenancy::as($this->i, function () {
            $whole = Batch::where('whole_class', true)->sole();
            $this->assertSame(['running', 1], [$whole->status, Attendance::where('batch_id', $whole->id)->count()]);
        });
        $this->assertSame([3, null], collect($this->members())->where('student_id', $this->s['st'][3]->id)->map(fn ($m) => [$m['roll_no'], $m['batch_id']])->first());
    }

    private function dues(): array
    {
        return collect($this->s['st'])->flatMap(fn ($s) => app(FeeService::class)->dueLines($s->fresh())->map(fn ($l) => [$l['key'], $l['amount']]))->values()->all();
    }

    public function test_a_section_numbers_from_one_and_goes_back_to_the_main_roll(): void
    {
        $this->school();
        $this->move();
        ['ক' => $a, 'খ' => $b] = $this->sections('ক', 'খ');
        $this->divide('odd_even', ['odd_batch_id' => $a, 'even_batch_id' => $b])->assertOk();
        $this->api('POST', $this->host, "{$this->base}/rolls", $this->admin, ['batch_id' => $b, 'own' => true])->assertOk();
        $this->assertSame([['খ', 1], ['খ', 2], ['খ', 3]], [$this->seats()[2], $this->seats()[4], $this->seats()[6]]);
        // who joins takes the next one; the main roll shows beside it
        $this->api('POST', $this->host, "{$this->base}/transfer", $this->admin, ['student_ids' => [$this->s['st'][1]->id], 'batch_id' => $b])->assertOk();
        $this->assertSame(['খ', 4], $this->seats()[1]);
        $this->assertSame([1, 4], collect($this->members())->where('student_id', $this->s['st'][1]->id)->map(fn ($m) => [$m['roll_no'], $m['section_roll']])->first());
        $this->api('POST', $this->host, "{$this->base}/rolls", $this->admin, ['batch_id' => $b, 'own' => false])->assertOk();
        $this->assertSame([['খ', 1], ['খ', 2], ['খ', 4], ['খ', 6]], [$this->seats()[1], $this->seats()[2], $this->seats()[4], $this->seats()[6]]);
    }

    public function test_by_result_and_in_equal_shares_and_a_full_section_moves_nobody(): void
    {
        $this->school();
        $this->move();
        Tenancy::as($this->i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
            $sheet = \App\Models\ResultSheet::create(['program_id' => $this->s['six']->id, 'academic_year_id' => $y26->id, 'name' => 'Final', 'rule' => ['components' => []], 'status' => 'published', 'published_at' => '2026-12-20', 'version' => 1]);
            foreach ([1 => 50, 2 => 60, 3 => 90, 4 => 80, 5 => 70] as $k => $p) \App\Models\FinalResult::create(['result_sheet_id' => $sheet->id, 'student_id' => $this->s['st'][$k]->id, 'total_percentage' => $p, 'is_pass' => true, 'details' => []]);
        });
        ['ক' => $a, 'খ' => $b] = $this->sections('ক', 'খ');
        // best first: 3 4 5 2 1, then 6 who has no result
        $this->divide('merit', ['parts' => [['batch_id' => $b, 'count' => 4], ['batch_id' => $a, 'count' => 2]]])->assertOk();
        $this->assertSame(['ক', 'খ', 'খ', 'খ', 'খ', 'ক'], array_column($this->seats(), 0));
        $this->divide('balanced', ['batch_ids' => [$a, $b]])->assertOk();   // a b b a a b
        $this->assertSame([1 => 'ক', 2 => 'ক', 3 => 'ক', 4 => 'খ', 5 => 'খ', 6 => 'খ'], array_map(fn ($x) => $x[0], $this->seats()));

        Tenancy::as($this->i, fn () => Batch::whereKey($a)->update(['max_capacity' => 3]));
        $was = $this->seats();
        $this->divide('serial', ['ranges' => [['batch_id' => $a, 'from' => 1, 'to' => 6]]])->assertStatus(422)->assertJsonPath('error', 'section_full');
        $this->assertSame($was, $this->seats());
        $this->assertSame([3, 3], Tenancy::as($this->i, fn () => [YearStudent::where('batch_id', $a)->count(), YearStudent::where('batch_id', $b)->count()]));
    }

    public function test_who_came_another_way_gets_a_main_roll_and_who_left_is_not_listed(): void
    {
        $this->school(3);
        $this->move();
        ['ক' => $a] = $this->sections('ক');
        [$new, $typed] = Tenancy::as($this->i, function () use ($a) {
            [$new, $typed] = [Student::create(['student_id' => 'N-1', 'guardian_phone' => '01711111191']), Student::create(['student_id' => 'N-2', 'guardian_phone' => '01711111192'])];
            app(EnrollmentService::class)->enroll($new, Batch::find($a));
            app(EnrollmentService::class)->enroll($typed, Batch::find($a), ['roll_no' => 2]);   // typed by hand: the main roll 2 is another's
            app(EnrollmentService::class)->end(Enrollment::where('student_id', $this->s['st'][1]->id)->where('status', 'active')->sole(), 'dropped');
            return [$new, $typed];
        });
        $rows = collect($this->members())->map(fn ($m) => [$m['student_id'], $m['roll_no'], $m['section_roll'], $m['batch_id']])->all();
        $this->assertSame([[$this->s['st'][2]->id, 2, 2, null], [$this->s['st'][3]->id, 3, 3, null], [$new->id, 4, 4, $a], [$typed->id, 5, 2, $a]], $rows);
        $this->members();
        $this->assertSame(1, Tenancy::as($this->i, fn () => AuditLog::where('action', 'year_student.joined')->count()), 'once');
    }

    public function test_main_rolls_set_after_the_start_are_followed_by_the_section_rolls(): void
    {
        $this->school(3);
        $this->move();
        $ids = Tenancy::as($this->i, fn () => YearStudent::orderBy('id')->pluck('id')->all());
        $put = fn (array $rows) => $this->api('POST', $this->host, "academic/years/{$this->s['y']->id}/roll-setup/manual", $this->admin, ['program_id' => $this->s['six']->id, 'rows' => $rows]);
        $put([['id' => $ids[0], 'roll_no' => 2]])->assertStatus(422)->assertJsonPath('error', 'roll_taken');
        $put([['id' => $ids[0], 'roll_no' => 2], ['id' => $ids[1], 'roll_no' => 1]])->assertOk();
        $this->assertSame([2, 1, 3], array_column($this->seats(), 1));
    }

    public function test_sections_made_before_the_start_take_their_students_and_their_own_rolls(): void
    {
        $this->school(4, '2026-12-20 10:00:00');
        ['ক' => $a, 'খ' => $b] = $this->sections('ক', 'খ');
        $this->divide('odd_even', ['odd_batch_id' => $a, 'even_batch_id' => $b])->assertOk();
        $this->api('POST', $this->host, "{$this->base}/rolls", $this->admin, ['batch_id' => $b, 'own' => true])->assertOk();
        $this->travelTo('2027-01-01 09:25:00');
        $this->move();
        $this->assertSame([['ক', 1], ['খ', 1], ['ক', 3], ['খ', 2]], array_values($this->seats()));
        $this->assertSame([1, 2, 3, 4], Tenancy::as($this->i, fn () => YearStudent::orderBy('id')->pluck('roll_no')->all()));
    }

    public function test_a_deleted_student_gets_no_place_and_is_not_listed_and_deleting_ends_the_waiting_ones(): void
    {
        $this->school(3);
        $this->move();
        ['ক' => $a] = $this->sections('ক');
        [$old, $new, $next] = Tenancy::as($this->i, function () use ($a) {
            // a row from before deleting ended a waiting admission: the student is gone, the enrollment still waits
            $old = Student::create(['student_id' => 'D-1', 'guardian_phone' => '01711111181']);
            app(EnrollmentService::class)->enroll($old, Batch::find($a))->forceFill(['status' => 'pending', 'is_primary' => false])->save();
            $old->delete();
            $new = Student::create(['student_id' => 'D-2', 'guardian_phone' => '01711111182']);
            app(EnrollmentService::class)->enroll($new, Batch::find($a))->forceFill(['status' => 'pending', 'is_primary' => false])->save();
            $y28 = AcademicYear::create(['name' => '2028', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31']);
            foreach ([$old, $new] as $k => $s) $next[] = YearStudent::create(['academic_year_id' => $y28->id, 'program_id' => $this->s['six']->id, 'student_id' => $s->id, 'source' => 'admission', 'admitted_at' => '2027-01-05', 'status' => 'confirmed', 'roll_no' => $k + 1]);
            return [$old, $new, $next];
        });
        $this->assertSame([$this->s['st'][1]->id, $this->s['st'][2]->id, $this->s['st'][3]->id, $new->id], array_column($this->members(), 'student_id'));
        $listed = $this->api('GET', $this->host, "academic/years/{$next[0]->academic_year_id}/sections?program_id={$this->s['six']->id}", $this->admin)->assertOk()->json('data.members');
        $this->assertSame([$new->id], array_column($listed, 'student_id'));
        $this->bindTenant($this->i);
        $this->assertSame(0, YearStudent::where('student_id', $old->id)->where('academic_year_id', $this->s['y']->id)->count());
        $this->assertSame('pending', Enrollment::where('student_id', $old->id)->value('status'), 'the old row itself is left alone');

        $this->api('DELETE', $this->host, "students/{$new->id}", $this->admin)->assertSuccessful();
        $this->bindTenant($this->i);
        $this->assertSame(['dropped', 'cancelled'], [Enrollment::where('student_id', $new->id)->value('status'), $next[1]->fresh()->status]);
        $this->assertSame(1, AuditLog::where('action', 'year_student.cancelled')->count());
        $this->assertCount(3, $this->members());
    }

    public function test_boy_or_girl_is_filled_only_where_it_is_missing(): void
    {
        $this->school(4);
        $st = $this->s['st'];
        $outside = Tenancy::as($this->i, fn () => Student::create(['student_id' => 'X-1', 'guardian_phone' => '01711111190']));
        $this->api('POST', $this->host, "{$this->base}/genders", $this->makeUser($this->i, 'teacher'), ['male' => [$st[3]->id], 'female' => [$st[1]->id, $st[4]->id, $outside->id]])->assertOk()->assertJsonPath('data.filled', 2);
        $this->assertSame(['male', 'male', 'male', 'female', null], Tenancy::as($this->i, fn () => Student::orderBy('id')->pluck('gender')->all()));
    }
}
