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

    // D335 FAF.1: the next year form is the full admission form - its fields are kept and checked by the same rules
    public function test_the_new_student_form_is_the_full_admission_form(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-10 10:00:00');
        $i = $this->makeInstitution('fafschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        [$y27, $play] = Tenancy::as($i, function () {
            AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            return [AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']), Program::create(['name' => 'প্লে'])];
        });
        $url = "academic/years/{$y27->id}/new-student";
        $base = ['name' => 'Full Child', 'guardian_phone' => '01722222222', 'gender' => 'female', 'religion' => 'islam', 'program_id' => $play->id];

        // the same field errors as adding a student
        $this->api('POST', $host, $url, $admin, $base + ['father_phone' => '123', 'guardian_email' => 'not-an-email'])->assertStatus(422)
            ->assertJsonValidationErrors(['father_phone', 'guardian_email']);

        // full-form fields are kept; the admin's admission date stays
        $id = $this->api('POST', $host, $url, $admin, $base + ['mother_name' => 'Test Mother', 'father_occupation' => 'Farmer', 'blood_group' => 'O+',
            'address' => 'Test Road', 'admission_date' => '2026-12-01', 'board_reg_no' => '1234567890'])->assertCreated()->assertJsonPath('data.status', 'confirmed')->json('data.student.id');
        $st = Tenancy::as($i, fn () => Student::find($id));
        $this->assertSame(['Test Mother', 'Farmer', 'O+', 'Test Road', '2026-12-01'], [$st->mother_name, $st->father_occupation, $st->blood_group, $st->address, $st->admission_date?->toDateString()]);

        // a teacher does not set the admission date or board numbers (D294): today and empty
        $tid = $this->api('POST', $host, $url, $teacher, array_merge($base, ['guardian_phone' => '01733333333', 'admission_date' => '2026-01-01', 'board_reg_no' => '1111111111']))->assertCreated()->json('data.student.id');
        $ts = Tenancy::as($i, fn () => Student::find($tid));
        $this->assertSame('2026-12-10', $ts->admission_date?->toDateString());
        $this->assertNull($ts->board_reg_no);
    }
}
