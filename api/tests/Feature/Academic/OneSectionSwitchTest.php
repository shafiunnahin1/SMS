<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Enrollment, FeeCategory, Program, Student, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D334 NYA.5: at the year switch a confirmed place without a section goes into its class's only section
class OneSectionSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_section_is_taken_by_itself(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-20 10:00:00');
        $i = $this->makeInstitution('onesec', 'school');
        $s = Tenancy::as($i, function () {
            FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 1000, 'frequency' => 'once', 'completes_admission' => true]);
            AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$play, $one] = [Program::create(['name' => 'প্লে']), Program::create(['name' => '১ম'])];
            $only = Batch::create(['program_id' => $play->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            Batch::create(['program_id' => $one->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            Batch::create(['program_id' => $one->id, 'name' => 'খ', 'academic_year_id' => $y27->id]);
            $st = [];
            foreach ([1, 2, 3] as $n) $st[$n] = Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111111$n"]);
            // 1: direct, confirmed, one-section class; 2: ordinary unpaid (waiting), same class; 3: direct, two-section class
            YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $play->id, 'student_id' => $st[1]->id, 'source' => 'admission', 'admitted_at' => '2026-12-01', 'roll_no' => 4, 'admitted_direct' => true, 'status' => 'confirmed']);
            YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $play->id, 'student_id' => $st[2]->id, 'source' => 'admission', 'admitted_at' => '2026-12-01', 'roll_no' => 5]);
            YearStudent::create(['academic_year_id' => $y27->id, 'program_id' => $one->id, 'student_id' => $st[3]->id, 'source' => 'admission', 'admitted_at' => '2026-12-01', 'roll_no' => 1, 'admitted_direct' => true, 'status' => 'confirmed']);
            return compact('only', 'st');
        });

        $this->travelTo('2027-01-01 00:25:00');
        $this->artisan('academic:switch-years')->assertSuccessful()->expectsOutputToContain('switched=1 enrolled=2 waiting=1 failed=0');
        Tenancy::as($i, function () use ($s) {
            $e = Enrollment::where('student_id', $s['st'][1]->id)->where('status', 'active')->firstOrFail();
            $this->assertSame([$s['only']->id, 4], [$e->batch_id, (int) $e->roll_no]);
            $this->assertSame(0, Enrollment::where('student_id', $s['st'][2]->id)->count(), 'not confirmed: not moved');
            $this->assertTrue(Enrollment::with('batch')->where('student_id', $s['st'][3]->id)->where('status', 'active')->firstOrFail()->batch->whole_class, 'two sections: the whole-class list (D399)');
            $this->assertNull(YearStudent::where('student_id', $s['st'][3]->id)->value('batch_id'));
        });
    }
}
