<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Program, Student, YearStudent};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D332/D333 NYA.4: a new student is created and admitted straight into a class of a coming year,
// confirmed whether paid or not; optional roll; optional referrer (teacher / staff).
class NewStudentAdmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_student_is_admitted_directly(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-10 10:00:00');
        $i = $this->makeInstitution('nyaschool', 'school');
        $other = $this->makeInstitution('nyaother', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $outsider = $this->makeUser($other, 'teacher');
        $host = $this->hostOf($i);
        [$y27, $play, $sec, $old] = Tenancy::as($i, function () {
            \App\Models\FeeCategory::create(['name' => 'ভর্তি ফি', 'amount' => 1000, 'frequency' => 'once', 'completes_admission' => true]);
            AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $play = Program::create(['name' => 'প্লে']);
            $sec = Batch::create(['program_id' => $play->id, 'name' => 'ক', 'academic_year_id' => $y27->id]);
            $old = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111111']);
            return [$y27, $play, $sec, $old];
        });
        $url = "academic/years/{$y27->id}/new-student";
        $base = ['name' => 'Test Child', 'guardian_phone' => '01722222222', 'gender' => 'male', 'religion' => 'islam', 'program_id' => $play->id];

        // a teacher may admit; no roll = next serial; confirmed though unpaid; no referrer without one
        $r = $this->api('POST', $host, $url, $teacher, $base)->assertCreated()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.roll_no', 1)->assertJsonPath('data.due', '1000.00');
        $first = $r->json('data.student.id');
        $this->assertNull(Tenancy::as($i, fn () => Student::find($first)->referred_by));

        // a given roll; a taken roll is refused; a referrer from another institution is refused
        $this->api('POST', $host, $url, $admin, $base + ['roll_no' => 5, 'referred_by' => $teacher->id])->assertCreated()->assertJsonPath('data.roll_no', 5);
        $this->api('POST', $host, $url, $admin, array_merge($base, ['guardian_phone' => '01733333333', 'roll_no' => 5]))->assertStatus(422)->assertJsonPath('error', 'roll_taken');
        $this->api('POST', $host, $url, $admin, array_merge($base, ['guardian_phone' => '01733333333', 'referred_by' => $outsider->id]))->assertStatus(422);
        $this->api('POST', $host, $url, $admin, array_merge($base, ['guardian_phone' => '01733333333']))->assertCreated()->assertJsonPath('data.roll_no', 6);
        $this->assertSame(3, Tenancy::as($i, fn () => YearStudent::where('admitted_direct', true)->count()));
        $this->assertSame(0, Tenancy::as($other, fn () => Student::count()));

        // the referrer shows on the profile; only the admin changes it
        $sid = Tenancy::as($i, fn () => Student::whereNotNull('referred_by')->value('id'));
        $this->api('GET', $host, "students/{$sid}", $admin)->assertOk()->assertJsonPath('data.referrer.id', $teacher->id);
        $this->api('PUT', $host, "students/{$sid}/referrer", $teacher, ['referred_by' => null])->assertForbidden();
        $this->api('PUT', $host, "students/{$sid}/referrer", $admin, ['referred_by' => null])->assertOk();
        $this->assertNull(Tenancy::as($i, fn () => Student::find($sid)->referred_by));
        $this->assertCount(2, $this->api('GET', $host, 'academic/referrers', $teacher)->assertOk()->json('data'));

        // the existing admission is unchanged: an ordinary unpaid place waits, the direct ones stay confirmed after the list
        $this->api('POST', $host, "academic/years/{$y27->id}/students", $admin, ['student_id' => $old->id, 'program_id' => $play->id])->assertCreated()->assertJsonPath('data.status', 'waiting');
        $rows = collect($this->api('GET', $host, "academic/years/{$y27->id}/students", $admin)->json('data'))->keyBy('student.id');
        $this->assertSame('waiting', $rows[$old->id]['status']);
        $this->assertSame('confirmed', $rows[$first]['status']);

        // the year switch moves a direct place with a section
        Tenancy::as($i, fn () => YearStudent::where('student_id', $first)->update(['batch_id' => $sec->id]));
        $this->travelTo('2027-01-01 00:25:00');
        $this->artisan('academic:switch-years')->assertSuccessful();
        $this->assertSame(1, Tenancy::as($i, fn () => \App\Models\Enrollment::where('student_id', $first)->where('batch_id', $sec->id)->where('status', 'active')->count()));
    }
}
