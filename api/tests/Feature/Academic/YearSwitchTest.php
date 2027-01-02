<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Enrollment, FeeCategory, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D300 (4) AY.5: after the end date the next year becomes current by itself; places with a section become enrollments with
// their roll, the old enrollment ends as promoted; a place without a section goes to the whole-class list (D399).
class YearSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_year_switches_and_places_become_enrollments(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-20 10:00:00');
        $i = $this->makeInstitution('swschool', 'school');
        $coach = $this->makeInstitution('swcoach', 'coaching');
        $s = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => '৬ষ্ঠ']), Program::create(['name' => '৭ম'])];
            $old = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $new = Batch::create(['program_id' => $seven->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            Batch::create(['program_id' => $seven->id, 'name' => 'খ', 'academic_year_id' => $y27->id]);   // D334: two sections, so a place without one is in the whole-class list (D399)
            $st = [];
            foreach ([1, 2] as $n) {
                $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n"]);
                app(EnrollmentService::class)->enroll($st[$n], $old, ['enrolled_at' => '2026-01-05']);
            }
            YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $seven->id, 'student_id' => $st[1]->id, 'source' => 'promotion', 'promoted_at' => '2026-11-01', 'admitted_at' => '2026-11-01', 'roll_no' => 7, 'batch_id' => $new->id]);
            YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $seven->id, 'student_id' => $st[2]->id, 'source' => 'promotion', 'promoted_at' => '2026-11-01', 'admitted_at' => '2026-11-01', 'roll_no' => 3]);
            return compact('y26', 'y27', 'new', 'st');
        });
        Tenancy::as($coach, fn () => AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]));

        // before the end date nothing changes
        $this->artisan('academic:switch-years')->assertSuccessful();
        $this->assertTrue(Tenancy::as($i, fn () => (bool) $s['y26']->fresh()->is_current));

        // the day after the end date: 2027 is current, the place with a section is enrolled with its roll, the other in the whole-class list with its roll (D399)
        $this->travelTo('2027-01-01 00:25:00');
        $this->artisan('academic:switch-years')->assertSuccessful()->expectsOutputToContain('switched=1 enrolled=2 waiting=0 failed=0');
        Tenancy::as($i, function () use ($s) {
            $this->assertFalse((bool) $s['y26']->fresh()->is_current);
            $this->assertTrue((bool) $s['y27']->fresh()->is_current);
            $e = Enrollment::where('student_id', $s['st'][1]->id)->where('status', 'active')->firstOrFail();
            $this->assertSame([$s['new']->id, 7, $s['y27']->id, '2027-01-01'], [$e->batch_id, (int) $e->roll_no, $e->academic_year_id, $e->enrolled_at->toDateString()]);
            $this->assertSame('promoted', Enrollment::where('student_id', $s['st'][1]->id)->where('batch_id', '!=', $s['new']->id)->value('status'));
            $this->assertSame(['active', $e->id], [YearStudent::where('student_id', $s['st'][1]->id)->value('status'), YearStudent::where('student_id', $s['st'][1]->id)->value('enrollment_id')]);
            $w = Enrollment::with('batch')->where('student_id', $s['st'][2]->id)->where('status', 'active')->firstOrFail();
            $this->assertSame([true, null, $s['y27']->id, 3, '2027-01-01'], [$w->batch->whole_class, $w->batch->max_capacity, $w->batch->academic_year_id, (int) $w->roll_no, $w->enrolled_at->toDateString()], 'no section: the whole-class list');
            $this->assertSame(['promoted'], Enrollment::where('student_id', $s['st'][2]->id)->where('id', '!=', $w->id)->pluck('status')->all());
        });
        $this->assertTrue(Tenancy::as($coach, fn () => (bool) AcademicYear::first()->is_current), 'coaching has no year switch');

        // running again changes nothing more
        $this->travelTo('2027-01-03 00:25:00');
        $this->artisan('academic:switch-years')->expectsOutputToContain('switched=0 enrolled=0 waiting=0 failed=0');
        $this->assertSame(3, Tenancy::as($i, fn () => (int) Enrollment::where('student_id', $s['st'][2]->id)->where('status', 'active')->value('roll_no')));
    }
}
