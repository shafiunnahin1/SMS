<?php

namespace Tests\Feature\Attendance;

use App\Models\{AcademicYear, Attendance, Batch, Holiday, Institution, Program, Student, Teacher, User};
use App\Services\{EnrollmentService, PdfService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D403 ATS.2: the month report of a section or a whole class: every day of the month, holidays marked, an untaken day empty, totals and
// the rate as before; on the screen and on paper.
class AttendanceMonthReportTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Institution, 1: User, 2: array<string, Batch>} */
    private function school(): array
    {
        $this->travelTo('2027-02-10 10:00:00');
        $i = $this->makeInstitution('monthrep', 'school');
        $i->forceFill(['settings' => array_replace_recursive($i->settings ?? [], ['hr' => ['weekly_holidays' => [5]]])])->save();
        $b = Tenancy::as($i, function () {
            $y = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true])->id;
            $p = Program::create(['name' => 'Class 6'])->id;
            foreach (['A', 'B', 'Empty'] as $n) $b[$n] = Batch::create(['program_id' => $p, 'name' => $n, 'status' => 'running', 'academic_year_id' => $y]);
            foreach ([['S-1', 'A', 2], ['S-2', 'A', 1], ['S-3', 'B', 1]] as [$code, $in, $roll]) {
                $st[$code] = Student::create(['student_id' => $code, 'guardian_phone' => '01711111111']);
                app(EnrollmentService::class)->enroll($st[$code], $b[$in], ['enrolled_at' => '2027-01-05'])->update(['roll_no' => $roll]);
            }
            Holiday::create(['title' => 'Language Day', 'date' => '2027-02-21', 'type' => 'public']);
            // 5 February is a Friday: a class was held all the same
            foreach ([['S-1', 1, 'present'], ['S-1', 2, 'late'], ['S-1', 5, 'present'], ['S-2', 1, 'absent'], ['S-2', 2, 'leave'], ['S-2', 5, 'present']] as [$code, $d, $status])
                Attendance::create(['student_id' => $st[$code]->id, 'batch_id' => $b['A']->id, 'program_id' => $p, 'date' => sprintf('2027-02-%02d', $d), 'status' => $status]);
            return $b;
        });
        return [$i, $this->makeUser($i, 'admin'), $b];
    }

    private function report(Institution $i, User $as, Batch $b, array $q = [])
    {
        return $this->api('GET', $this->hostOf($i), 'attendance/report?' . http_build_query($q + ['batch_id' => $b->id, 'month' => '2027-02']), $as);
    }

    public function test_every_day_is_there_and_an_untaken_day_counts_for_nothing(): void
    {
        [$i, $admin, $b] = $this->school();
        $data = $this->report($i, $admin, $b['A'])->assertOk()->json('data');
        $days = collect($data['grid']['days'])->keyBy('day');
        $this->assertCount(28, $days);
        $this->assertSame([5, 12, 19, 21, 26], $days->filter(fn ($d) => $d['off'] !== null)->keys()->sort()->values()->all());
        $this->assertSame('Language Day', $days[21]['off']);
        $this->assertCount(1, $data['grid']['sections']);
        $s = $data['grid']['sections'][0];
        $this->assertSame([2, 3], [$s['count'], $s['taken']]);
        $this->assertSame([1, 2], array_column($s['rows'], 'roll'));
        $this->assertSame(['1' => 'A', '2' => 'Lv', '5' => 'P'], $s['rows'][0]['marks']);
        $pick = fn (array $r) => [$r['present'], $r['absent'], $r['late'], $r['leave'], $r['total_days'], (float) $r['percentage']];
        $this->assertSame([[1, 1, 0, 1, 3, 33.33], [2, 0, 1, 0, 3, 66.67]], array_map($pick, $s['rows']));
        // the same numbers as the list of the report
        $list = collect($data['rows'])->keyBy('student_id');
        foreach ($s['rows'] as $r) $this->assertSame($pick($list[$r['student_id']]), $pick($r));
    }

    public function test_the_whole_class_shows_every_section_the_person_may_see(): void
    {
        [$i, $admin, $b] = $this->school();
        $this->assertSame([$b['A']->id, $b['B']->id], array_column($this->report($i, $admin, $b['A'], ['whole' => 1])->assertOk()->json('data.grid.sections'), 'id'));
        $teacher = $this->makeUser($i, 'teacher');
        Tenancy::as($i, fn () => $b['A']->update(['teacher_id' => Teacher::create(['user_id' => $teacher->id, 'employee_id' => 'T-1', 'status' => 'active'])->id]));
        $this->assertSame([$b['A']->id], array_column($this->report($i, $teacher, $b['A'], ['whole' => 1])->assertOk()->json('data.grid.sections'), 'id'));
        $this->report($i, $teacher, $b['B'], ['whole' => 1])->assertForbidden();
        $this->report($i, $teacher, $b['B'], ['format' => 'pdf'])->assertForbidden();
    }

    public function test_the_paper_holds_the_marks_the_totals_and_grey_holidays(): void
    {
        [$i, $admin, $b] = $this->school();
        $html = '';
        $this->mock(PdfService::class)->shouldReceive('render')->andReturnUsing(function ($view, $data) use (&$html) {
            $html = view($view, $data + ['institution' => Tenancy::current(), 'theme' => app(\App\Services\ThemeService::class)->defaultTheme(), 'logo' => null, 'locale' => 'en', 'dir' => 'ltr'])->render();
            return '%PDF';
        });
        $this->report($i, $admin, $b['A'], ['format' => 'pdf', 'whole' => 1])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, substr_count($html, '<section class="sheet">'));
        $this->assertSame(5 * 2 + 5 * 3, substr_count($html, 'off-day"'), 'five grey days in two headings and three rows');
        $this->assertStringContainsString('<td class="off-day">P</td>', $html);
        $this->assertMatchesRegularExpression('/<td class="sum">(66\.67|৬৬\.৬৭)<\/td>/u', $html);
        $this->assertStringContainsString('<td class="sum">—</td>', $html, 'nothing taken: no rate');
        // a section without students is still a page
        $this->report($i, $admin, $b['Empty'], ['format' => 'pdf'])->assertOk();
        $this->assertSame(1, substr_count($html, '<section class="sheet">'));
        $this->report($i, $admin, $b['A'], ['format' => 'xlsx'])->assertStatus(422);
    }
}
