<?php

namespace Tests\Feature\Attendance;

use App\Models\{AcademicYear, Attendance, Batch, BatchTeacher, Holiday, Institution, Program, StaffAttendanceGrant, Student, Teacher, User};
use App\Services\{DepartmentService, EnrollmentService, PdfService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D403 ATS.1: the monthly attendance sheet: empty or with the saved days, no column for a holiday, one section or the whole class,
// printed by whoever may take the attendance of that section.
class AttendanceSheetTest extends TestCase
{
    use RefreshDatabase;

    private ?array $printed = null;
    private string $html = '';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo('2027-02-10 10:00:00');
        $this->mock(PdfService::class)->shouldReceive('render')->andReturnUsing(function ($view, $data, $paper, $orientation) {
            $this->assertSame(['pdf.attendance-sheet', 'a4', 'landscape'], [$view, $paper, $orientation]);
            $this->printed = $data['sheets'];
            $this->html = view($view, $data + ['institution' => Tenancy::current(), 'theme' => app(\App\Services\ThemeService::class)->defaultTheme(), 'logo' => null, 'locale' => app()->getLocale(), 'dir' => 'ltr'])->render();
            return '%PDF';
        });
    }

    /** @return array{0: Institution, 1: User, 2: array<string, Batch>, 3: Student[]} */
    private function school(string $slug = 'sheet', string $type = 'school'): array
    {
        $i = $this->makeInstitution($slug, $type);
        $i->forceFill(['settings' => array_replace_recursive($i->settings ?? [], ['hr' => ['weekly_holidays' => [5]]])])->save();
        $admin = $this->makeUser($i, 'admin');
        [$b, $st] = Tenancy::as($i, function () use ($type) {
            $y = $type === 'school' ? AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true])->id : null;
            $p = Program::create(['name' => 'Class 6']);
            $b = [];
            foreach (['A', 'B', 'Empty'] as $n) $b[$n] = Batch::create(['program_id' => $p->id, 'name' => $n, 'status' => 'running', 'academic_year_id' => $y]);
            $b['other'] = Batch::create(['program_id' => Program::create(['name' => 'Class 7'])->id, 'name' => 'Z', 'status' => 'running', 'academic_year_id' => $y]);
            $st = [];
            foreach ([['S-1', 'A', 2], ['S-2', 'A', 1], ['S-3', 'B', 1], ['S-4', 'other', 1]] as [$code, $in, $roll]) {
                $s = Student::create(['student_id' => $code, 'guardian_phone' => '01711111111']);
                app(EnrollmentService::class)->enroll($s, $b[$in], ['enrolled_at' => '2027-01-05', 'roll_no' => $roll])->update(['roll_no' => $roll]);
                $st[$code] = $s;
            }
            Holiday::create(['title' => 'Language Day', 'date' => '2027-02-21', 'type' => 'public']);
            foreach ([['S-1', '2027-02-01', 'present'], ['S-2', '2027-02-01', 'absent'], ['S-1', '2027-02-03', 'late'], ['S-2', '2027-02-03', 'leave'], ['S-1', '2027-01-31', 'absent']] as [$code, $date, $status])
                Attendance::create(['student_id' => $st[$code]->id, 'batch_id' => $b['A']->id, 'program_id' => $b['A']->program_id, 'date' => $date, 'status' => $status]);
            return [$b, $st];
        });
        return [$i, $admin, $b, $st];
    }

    private function sheet(Institution $i, User $as, Batch $b, array $q = [])
    {
        $this->printed = null;
        return $this->api('GET', $this->hostOf($i), 'attendance/sheet?' . http_build_query($q + ['batch_id' => $b->id, 'month' => '2027-02']), $as);
    }

    public function test_the_sheet_is_empty_or_has_the_saved_days_and_no_column_for_a_holiday(): void
    {
        [$i, $admin, $b] = $this->school();
        $this->sheet($i, $admin, $b['A'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $s = $this->printed[0];
        $this->assertCount(1, $this->printed);
        $this->assertSame(23, count($s['days']));   // 28 days, 4 Fridays, 21 February
        foreach ([5, 12, 19, 26, 21] as $off) $this->assertArrayNotHasKey($off, $s['days']);
        $this->assertSame(2, count($s['holidays']));
        $this->assertStringContainsString('Language Day', $this->html);
        $this->assertSame(2, $s['count']);
        $rows = $s['pages'][0];
        $this->assertSame([1, 2, null, null, null, null, null], array_column($rows, 'roll'));   // by roll, then five empty rows
        $this->assertSame([[], []], [$rows[0]['marks'], $rows[1]['marks']], 'empty although two days are saved');

        $this->sheet($i, $admin, $b['A'], ['filled' => 1])->assertOk();
        $rows = $this->printed[0]['pages'][0];
        $this->assertSame([[1 => 'A', 3 => 'Lv'], [1 => 'P', 3 => 'Lt']], [$rows[0]['marks'], $rows[1]['marks']]);
        $this->assertStringContainsString('<td class="absent">A</td>', $this->html);
    }

    public function test_the_whole_class_gives_every_section_with_students_and_no_other_class(): void
    {
        [$i, $admin, $b] = $this->school();
        $this->sheet($i, $admin, $b['A'], ['whole' => 1])->assertOk();
        $this->assertCount(2, $this->printed);
        $this->assertStringContainsString('Class 6', $this->printed[0]['title']);
        $this->assertSame([2, 1], array_column($this->printed, 'count'));
        $this->assertSame(2, substr_count($this->html, '<section class="sheet">'));
        // a section of its own without students still prints: only empty rows
        $this->sheet($i, $admin, $b['Empty'])->assertOk();
        $this->assertSame([0, 5], [$this->printed[0]['count'], count($this->printed[0]['pages'][0])]);
    }

    public function test_a_long_list_goes_on_to_evenly_filled_pages(): void
    {
        [$i, $admin, $b] = $this->school();
        Tenancy::as($i, function () use ($b) {
            for ($n = 3; $n <= 40; $n++) app(EnrollmentService::class)->enroll(Student::create(['student_id' => "L-$n", 'guardian_phone' => '01711111111']), $b['A'], ['enrolled_at' => '2027-01-05']);
        });
        $this->sheet($i, $admin, $b['A'])->assertOk();
        $this->assertSame([23, 22], array_map('count', $this->printed[0]['pages']));   // 40 students and 5 empty rows
        $this->assertSame(2, substr_count($this->html, '<section class="sheet">'));
    }

    public function test_only_the_last_this_and_the_next_month_and_a_month_with_a_class_day(): void
    {
        [$i, $admin, $b] = $this->school();
        foreach (['2027-01', '2027-02', '2027-03'] as $m) $this->sheet($i, $admin, $b['A'], ['month' => $m])->assertOk();
        foreach (['2026-12', '2027-04'] as $m) $this->sheet($i, $admin, $b['A'], ['month' => $m])->assertStatus(422);
        Tenancy::as($i, function () { for ($d = 1; $d <= 31; $d++) Holiday::create(['title' => 'Ramadan', 'date' => sprintf('2027-03-%02d', $d), 'type' => 'optional']); });
        $this->sheet($i, $admin, $b['A'], ['month' => '2027-03'])->assertStatus(422)->assertJsonPath('error', 'no_class_days');
    }

    public function test_a_coaching_centre_prints_its_batch_name(): void
    {
        [$i, $admin, $b] = $this->school('sheetco', 'coaching');
        $this->sheet($i, $admin, $b['A'])->assertOk();
        $this->assertSame('A', $this->printed[0]['title']);
    }

    public function test_only_who_may_take_the_attendance_of_the_section_prints_it(): void
    {
        [$i, $admin, $b] = $this->school();
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $teacher = $this->makeUser($i, 'teacher');
        $staff = $this->makeUser($i, 'institution_staff');
        $office = Tenancy::as($i, function () use ($admin, $teacher, $staff, $b) {
            $b['A']->update(['teacher_id' => Teacher::create(['user_id' => $teacher->id, 'employee_id' => 'T-1', 'status' => 'active'])->id]);
            $s = app(DepartmentService::class);
            $office = $s->create($admin, ['name' => 'Office']);
            $m = $s->addMember($admin, $office->id, ['user_id' => $staff->id]);
            $s->assignDuties($admin, $m->id, ['duty_ids' => [$s->createDuty($admin, $office->id, ['code' => 'ATT', 'name' => 'Attendance', 'permission_keys' => ['staff.attendance.index']])->id]]);
            return $office;
        });
        $this->sheet($i, $teacher, $b['A'], ['whole' => 1])->assertOk();
        $this->assertCount(1, $this->printed, 'of the class, only the sections the teacher may take');
        $this->sheet($i, $teacher, $b['B'])->assertForbidden();

        $asStaff = function (Batch $x) use ($i, $staff, $office) {
            $this->app['auth']->forgetGuards();
            return $this->json('GET', 'http://' . $this->hostOf($i) . "/api/v1/attendance/sheet?batch_id={$x->id}&month=2027-02", [], ['Authorization' => 'Bearer ' . $staff->createToken('t')->plainTextToken, 'X-Department-Id' => (string) $office->id]);
        };
        $asStaff($b['A'])->assertForbidden();
        Tenancy::as($i, fn () => StaffAttendanceGrant::create(['batch_id' => $b['A']->id, 'user_id' => $staff->id, 'granted_by' => $admin->id]));
        $asStaff($b['A'])->assertOk();
        $asStaff($b['B'])->assertForbidden();

        $other = $this->makeInstitution('sheetb', 'school');
        $this->sheet($other, $this->makeUser($other, 'admin'), $b['A'])->assertNotFound();
        $this->sheet($i, $this->makeUser($i, 'parent'), $b['A'])->assertForbidden();
    }
}
