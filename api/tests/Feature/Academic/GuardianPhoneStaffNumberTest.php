<?php

namespace Tests\Feature\Academic;

use App\Models\{Batch, ParentStudent, Program, Student, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// Owner (2026-12-10): a guardian number that is already a teacher's / staff login (or a deleted login) in the institution must not
// break the admission (it was a server error: one number per user in an institution). The student is saved with the number,
// no parent account is made for it, and the number keeps getting the student's SMS - like a student whose parent has no account.
class GuardianPhoneStaffNumberTest extends TestCase
{
    use RefreshDatabase;

    private function school(): array
    {
        Queue::fake();
        Storage::fake('private');
        $i = $this->makeInstitution('gpsschool', 'school');
        $batch = Tenancy::as($i, fn () => Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A']));
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $batch];
    }

    public function test_a_teachers_own_number_admits_the_child_without_a_parent_account(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        $teacher = $this->makeUser($i, 'teacher');
        $teacher->forceFill(['phone' => '01711550001'])->save();

        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Teacher Child Fixture', 'guardian_phone' => '01711550001', 'batch_id' => $batch->id])
            ->assertCreated()->assertJsonPath('data.guardian_phone', '01711550001')->json('data.id');
        Tenancy::as($i, function () use ($id, $teacher) {
            $this->assertSame(0, ParentStudent::where('student_id', $id)->count(), 'no parent account for a staff number');
            $this->assertSame(0, User::where('role', 'parent')->count());
            $this->assertSame('teacher', $teacher->fresh()->role, 'the teacher login is untouched');
        });

        // a second child of the same teacher too, and the import path takes the same rule (StudentService::create)
        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Second Child Fixture', 'guardian_phone' => '01711550001', 'batch_id' => $batch->id])->assertCreated();
    }

    public function test_changing_a_number_to_a_staff_number_or_a_deleted_login_never_fails(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        $staff = $this->makeUser($i, 'institution_staff');
        $staff->forceFill(['phone' => '01711550002'])->save();
        $gone = $this->makeUser($i, 'parent');
        $gone->forceFill(['phone' => '01711550003'])->save();
        $gone->delete();   // a deleted login still holds its number

        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Change Fixture', 'guardian_phone' => '01711550004', 'batch_id' => $batch->id])->assertCreated()->json('data.id');
        $this->assertSame(1, Tenancy::as($i, fn () => ParentStudent::where('student_id', $id)->count()));

        // the guardian number becomes a staff member's: the old parent loses the child, no new account, no error
        $this->api('PUT', $host, "students/{$id}", $admin, ['guardian_phone' => '01711550002'])->assertOk()->assertJsonPath('data.guardian_phone', '01711550002');
        $this->assertSame(0, Tenancy::as($i, fn () => ParentStudent::where('student_id', $id)->count()));

        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Deleted Login Fixture', 'guardian_phone' => '01711550003', 'batch_id' => $batch->id])->assertCreated();
        $this->assertSame(1, Tenancy::as($i, fn () => User::where('role', 'parent')->count()), 'only the first parent account; the deleted one is not brought back');
    }
}
