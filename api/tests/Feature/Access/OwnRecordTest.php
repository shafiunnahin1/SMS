<?php

namespace Tests\Feature\Access;

use App\Models\{StaffAttendance, Teacher, TeacherAttendance};
use App\Support\Tenancy;
use Tests\Feature\Hr\LeaveTestCase;

// D206, kept for page ticks by D312 (3) and D353 (4): a person works on everybody's record and attendance row but their own.
class OwnRecordTest extends LeaveTestCase
{
    use PanelRequests;

    public function test_a_ticked_teacher_changes_every_teacher_record_and_row_but_their_own(): void
    {
        [$i, $admin, $staff] = $this->setupHr();
        [$user, $me] = $this->teacher($i);
        $h = $this->hostOf($i);
        $other = Tenancy::as($i, fn () => Teacher::create(['user_id' => $this->makeUser($i, 'accountant')->id, 'employee_id' => 'T-OTHER']));
        $as = fn (string $method, string $path, array $data = []) => $this->panel($method, $h, $path, $user, $data);

        $this->tick($user, ['teachers' => 'edit', 'website' => 'edit', 't-att' => 'edit']);
        $as('PUT', "teachers/{$me->id}", ['designation' => 'Head'])->assertForbidden()->assertJsonPath('error', 'own_matter');
        $as('PUT', "teachers/{$me->id}", ['show_public' => true, 'gender' => 'male', 'public_bio' => null])->assertForbidden()->assertJsonPath('error', 'own_matter');
        $as('DELETE', "teachers/{$me->id}")->assertForbidden()->assertJsonPath('error', 'own_matter');
        $as('GET', "teachers/{$me->id}")->assertOk();
        $as('PUT', "teachers/{$other->id}", ['designation' => 'Senior teacher'])->assertOk();
        Tenancy::as($i, fn () => $this->assertSame([null, false, 'Senior teacher'], [$me->fresh()->designation, $me->fresh()->trashed(), $other->fresh()->designation]));

        // a day's list with the own row in it is refused whole, without it saved
        $row = fn (int $id, string $status = 'present') => ['teacher_id' => $id, 'status' => $status];
        $as('POST', 'teacher-attendance', ['date' => '2026-10-20', 'records' => [$row($other->id), $row($me->id)]])->assertForbidden()->assertJsonPath('error', 'own_matter');
        Tenancy::as($i, fn () => $this->assertSame(0, TeacherAttendance::count()));
        $as('POST', 'teacher-attendance', ['date' => '2026-10-20', 'records' => [$row($other->id, 'late')]])->assertOk();
        $as('GET', 'teacher-attendance?date=2026-10-20')->assertOk()->assertJsonCount(1, 'data');
        $as('POST', 'hr/staff-attendance', ['date' => '2026-10-20', 'records' => [['staff_id' => $staff->id, 'status' => 'present']]])->assertOk();
        // the admin marks everybody
        $this->api('POST', $h, 'teacher-attendance', $admin, ['date' => '2026-10-20', 'records' => [$row($me->id)]])->assertOk();
        $this->api('PUT', $h, "teachers/{$me->id}", $admin, ['designation' => 'Teacher'])->assertOk();
        Tenancy::as($i, fn () => $this->assertSame([2, 1], [TeacherAttendance::count(), StaffAttendance::count()]));
    }

    public function test_a_ticked_staff_member_marks_every_staff_row_but_their_own(): void
    {
        [$i, , $staff] = $this->setupHr();
        $user = $this->tick($this->makeUser($i, 'institution_staff'), ['t-att' => 'edit', 'hr-staff' => 'edit']);
        $h = $this->hostOf($i);
        $me = Tenancy::as($i, fn () => \App\Models\StaffMember::create(['user_id' => $user->id, 'employee_id' => 'S-ME', 'name' => 'Me']));
        $save = fn (array $ids) => $this->panel('POST', $h, 'hr/staff-attendance', $user, ['date' => '2026-10-20', 'records' => array_map(fn ($id) => ['staff_id' => $id, 'status' => 'present'], $ids)]);

        $save([$staff->id, $me->id])->assertForbidden()->assertJsonPath('error', 'own_matter');
        Tenancy::as($i, fn () => $this->assertSame(0, StaffAttendance::count()));
        $save([$staff->id])->assertOk();
        $this->panel('PUT', $h, "hr/staff/{$me->id}", $user, ['designation' => 'Head clerk'])->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->panel('PUT', $h, "hr/staff/{$staff->id}", $user, ['designation' => 'Clerk'])->assertOk();
        Tenancy::as($i, fn () => $this->assertSame(1, StaffAttendance::count()));
    }
}
