<?php
namespace Tests\Feature\Hr;

use App\Models\{LeaveType, StaffMember};
use App\Support\Tenancy;
use Tests\Feature\Access\PanelRequests;

// the answers the leave, attendance and pay pages need to show people by name (found while writing the guides of MENU.15)
class HrPageGapsTest extends PayrollRunTestCase
{
    use PanelRequests;

    public function test_a_leave_names_the_person_and_the_teacher_gets_the_types_with_their_own_list(): void
    {
        [$i, $admin, $staff] = $this->payroll(); $h = $this->hostOf($i);
        [$user] = $this->teacher($i);
        $type = $this->api('POST', $h, 'hr/leave-types', $admin, ['name' => 'Casual', 'max_days_per_year' => 10, 'is_paid' => true])->assertCreated()->json('data.id');
        $this->api('GET', $h, 'teacher/leave', $user)->assertOk()->assertJsonCount(0, 'data')->assertJsonFragment(['id' => $type, 'name' => 'Casual', 'max_days_per_year' => 10]);
        $dates = ['leave_type_id' => $type, 'from_date' => '2026-10-20', 'to_date' => '2026-10-20'];
        $this->api('POST', $h, 'teacher/leave', $user, $dates)->assertCreated();
        $this->api('POST', $h, 'hr/leaves', $admin, ['staff_id' => $staff->id] + $dates)->assertCreated();
        $rows = collect($this->api('GET', $h, 'hr/leaves', $admin)->assertOk()->json('data'));
        $this->assertSame([$staff->name, $user->name], $rows->pluck('name')->all());
        $this->assertSame(['Casual', 'Casual'], $rows->pluck('leave_type')->all());
        // another institution's types never reach the teacher
        $b = $this->makeInstitution('hr-gaps-other');
        Tenancy::as($b, fn () => LeaveType::factory()->create(['name' => 'Foreign type']));
        $this->assertStringNotContainsString('Foreign type', $this->api('GET', $h, 'teacher/leave', $user)->getContent());
    }

    public function test_a_run_and_the_reports_say_who_gets_how_much_before_and_after_the_approval(): void
    {
        [$i, $admin, $staff, $accountant] = $this->payroll(); $h = $this->hostOf($i);
        $id = $this->api('POST', $h, 'hr/payroll-runs', $accountant, ['month' => '2026-10'])->assertCreated()->json('data.id');
        $item = $this->api('GET', $h, "hr/payroll-runs/{$id}", $admin)->assertOk()->assertJsonPath('data.status', 'draft')->json('data.items.0');
        $this->assertSame([$staff->name, 'staff'], [$item['payee_name'], $item['payee_type']]);
        $this->api('POST', $h, "hr/payroll-runs/{$id}/review", $accountant)->assertOk();
        $this->api('POST', $h, "hr/payroll-runs/{$id}/approve", $admin)->assertOk();
        // a person who has left keeps their name in the register
        Tenancy::as($i, fn () => StaffMember::whereKey($staff->id)->delete());
        $this->api('GET', $h, 'hr/reports/register?month=2026-10', $admin)->assertOk()->assertJsonPath('data.0.items.0.payee_name', $staff->name)->assertJsonPath('data.0.items.0.net', $item['net']);
        $this->assertSame($staff->name, collect($this->api('GET', $h, 'hr/revisions', $admin)->assertOk()->json('data'))->firstWhere('payee_id', $staff->id)['payee_name']);
    }

    public function test_whoever_has_the_attendance_page_reads_the_staff_list_it_needs(): void
    {
        [$i, , $staff] = $this->payroll(); $h = $this->hostOf($i);
        [$user] = $this->teacher($i);
        $this->tick($user, ['t-att' => 'edit']);
        $this->panel('GET', $h, 'hr/staff', $user)->assertOk();
        $this->panel('POST', $h, 'hr/staff-attendance', $user, ['date' => '2026-10-20', 'records' => [['staff_id' => $staff->id, 'status' => 'present', 'check_in' => '08:05']]])->assertOk();
        $this->panel('POST', $h, 'hr/staff', $user, ['employee_id' => 'X', 'name' => 'X'])->assertForbidden();
    }
}
