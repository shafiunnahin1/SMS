<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Program, Student, YearStudent};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D300 (2)(3) AY.2: places in a class of a coming year - admission (staff / admin) and promotion (principal) are independent;
// the student keeps the current class until the year switch.
class YearStudentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admission_and_promotion_into_next_year(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('ysschool', 'school');
        $admin = $this->makeUser($i, 'admin');
        $teacher = $this->makeUser($i, 'teacher');
        $host = $this->hostOf($i);
        [$y26, $y27, $six, $seven, $nine, $students] = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $six = Program::create(['name' => '৬ষ্ঠ']); $seven = Program::create(['name' => '৭ম']); $nine = Program::create(['name' => '৯ম', 'has_groups' => true]);
            $a = Batch::create(['program_id' => $six->id, 'name' => 'ক', 'academic_year_id' => $y26->id]);
            $students = collect(range(1, 3))->map(function ($n) use ($a) {
                $s = Student::create(['student_id' => "S-$n", 'guardian_phone' => '0171111111' . $n]);
                app(EnrollmentService::class)->enroll($s, $a, ['enrolled_at' => '2026-01-05']);
                return $s->id;
            })->all();
            return [$y26, $y27, $six, $seven, $nine, $students];
        });

        // the principal promotes; a teacher may not; a class with groups needs a group
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $teacher, ['program_id' => $seven->id, 'student_ids' => $students])->assertForbidden();
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $admin, ['program_id' => $nine->id, 'student_ids' => $students])->assertStatus(422)->assertJsonPath('error', 'group_required');
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $admin, ['program_id' => $seven->id, 'student_ids' => [$students[0], $students[1]]])
            ->assertOk()->assertJsonPath('data.promoted', 2)->assertJsonPath('data.skipped', []);

        // admission of the third into the same year; a second place in that year is refused, and the promoted are skipped
        $this->api('POST', $host, "academic/years/{$y27->id}/students", $admin, ['student_id' => $students[2], 'program_id' => $seven->id])->assertCreated()
            ->assertJsonPath('data.source', 'admission')->assertJsonPath('data.status', 'waiting')->assertJsonPath('data.now.program', '৬ষ্ঠ');
        $this->api('POST', $host, "academic/years/{$y27->id}/students", $admin, ['student_id' => $students[2], 'program_id' => $six->id])->assertStatus(422)->assertJsonPath('error', 'already_in_year');
        // D317: the two promoted are skipped; the admitted one (admission before promotion) is promoted on the same place
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $admin, ['program_id' => $seven->id, 'student_ids' => $students])
            ->assertOk()->assertJsonPath('data.promoted', 1)->assertJsonCount(2, 'data.skipped');
        // already studying in the current year: no second place in it
        $this->api('POST', $host, "academic/years/{$y26->id}/students", $admin, ['student_id' => $students[0], 'program_id' => $seven->id])->assertStatus(422)->assertJsonPath('error', 'already_in_year');

        // everyone keeps the current class; the list shows the coming class for teachers
        $this->assertSame(3, Tenancy::as($i, fn () => \App\Models\Enrollment::where('status', 'active')->count()));
        $rows = $this->api('GET', $host, "academic/years/{$y27->id}/students?program_id={$seven->id}", $teacher)->assertOk()->json('data');
        $this->assertCount(3, $rows);
        $this->assertSame(['promotion', 'promotion', 'admission'], array_column($rows, 'source'));

        // cancel a waiting place (principal); it can be placed again; a year that is over is refused
        $this->api('DELETE', $host, "academic/years/{$y27->id}/students/{$students[2]}", $teacher)->assertForbidden();
        $this->api('DELETE', $host, "academic/years/{$y27->id}/students/{$students[2]}", $admin)->assertOk();
        $this->assertCount(2, $this->api('GET', $host, "academic/years/{$y27->id}/students", $admin)->json('data'));
        $this->api('POST', $host, "academic/years/{$y27->id}/students", $admin, ['student_id' => $students[2], 'program_id' => $six->id])->assertCreated();
        $this->assertSame(1, Tenancy::as($i, fn () => YearStudent::where('student_id', $students[2])->count()), 'the cancelled row is reused');
        $old = Tenancy::as($i, fn () => AcademicYear::create(['name' => '2025', 'start_date' => '2025-01-01', 'end_date' => '2025-12-31']));
        $this->api('POST', $host, "academic/years/{$old->id}/promote", $admin, ['program_id' => $seven->id, 'student_ids' => $students])->assertStatus(422)->assertJsonPath('error', 'academic_year_over');
    }
}
