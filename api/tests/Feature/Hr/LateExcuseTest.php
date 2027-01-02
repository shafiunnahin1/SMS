<?php

namespace Tests\Feature\Hr;

use App\Models\{AuditLog, PayrollRun, StaffAttendance, Teacher, TeacherAttendance, User};
use App\Services\Hr\AttendanceSummary;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Access\PanelRequests;

// D400 (4) PRL.4: a late day excused with a reason, by the admin or a person ticked for the page; and the working days without an entry
class LateExcuseTest extends PayrollRunTestCase
{
    use PanelRequests;

    private function teacherUser($i): User
    {
        static $n = 0; $n++;
        return Tenancy::as($i, fn () => User::create(['institution_id' => $i->id, 'name' => "Person {$n}", 'email' => "person{$n}@example.test", 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]));
    }

    private function rules($i, array $payroll): void
    {
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['payroll' => $payroll, 'hr' => ['weekly_holidays' => [5]]])])->save();
        $this->bindTenant($i->fresh());
    }

    private function late($staff, int ...$days): array
    {
        return array_map(fn ($d) => StaffAttendance::factory()->create(['staff_id' => $staff->id, 'date' => sprintf('2026-10-%02d', $d), 'status' => 'late', 'check_in' => '09:40:00'])->id, $days);
    }

    public function test_an_excused_late_day_is_not_counted_in_the_pay_and_can_be_taken_back(): void
    {
        Queue::fake();
        $this->travelTo('2026-10-31 12:00:00');
        [$i, $admin, $staff, $accountant] = $this->payroll();
        $this->rules($i, ['late_policy' => ['lates_per_day' => 3], 'attendance_from' => '2026-10-31']);
        $host = $this->hostOf($i);
        [$a] = $this->late($staff, 11, 12, 13);
        StaffAttendance::factory()->create(['staff_id' => $staff->id, 'date' => '2026-10-31', 'status' => 'present']);
        $run = $this->draft($accountant);
        $this->assertSame('1.00', collect($run->items->first()->breakdown)->firstWhere('code', 'absence')['parts'][0]['days']);

        $url = "teacher-attendance/late/staff/{$a}";
        $this->api('POST', $host, $url, $admin, [])->assertUnprocessable();
        $this->api('POST', $host, $url, $admin, ['reason' => 'Bus strike'])->assertOk();
        $this->api('POST', $host, $url, $admin, ['reason' => 'Another'])->assertOk();   // pressed twice: the first one holds
        $this->bindTenant($i->fresh());
        $row = StaffAttendance::find($a);
        $this->assertSame(['late', '09:40:00', $admin->id, 'Bus strike'], [$row->status, $row->getRawOriginal('check_in'), (int) $row->late_excused_by, $row->late_excuse_reason]);
        $d = app(AttendanceSummary::class)->days('staff', $staff->id, '2026-10');
        $this->assertSame([2, 1, 4], [$d['late_count'], $d['excused_late_count'], $d['present_days']]);
        $shown = $this->api('GET', $host, "hr/payroll-runs/{$run->id}", $accountant)->assertOk()->assertJsonPath('stale', true);
        $this->assertSame(1, array_values($shown->json('days'))[0]['excused_late_count']);
        $this->api('POST', $host, "hr/payroll-runs/{$run->id}/recompute", $accountant)->assertOk();
        $this->bindTenant($i->fresh());
        $item = PayrollRun::with('items')->find($run->id)->items->first();
        $this->assertSame([2, null], [(int) $item->late_count, collect($item->breakdown)->firstWhere('code', 'absence')]);

        $list = $this->api('GET', $host, 'teacher-attendance/late?month=2026-10', $admin)->assertOk()->json('data');
        $this->assertSame(['2026-10-13', '2026-10-12', '2026-10-11'], array_column($list, 'date'));
        $this->assertSame([true, 'Bus strike', $admin->name, '09:40', false, false], [$list[2]['excused'], $list[2]['reason'], $list[2]['excused_by'], $list[2]['check_in'], $list[2]['own'], $list[2]['closed']]);
        $this->api('GET', $host, 'hr/staff-attendance?date=2026-10-11', $admin)->assertOk()->assertJsonPath('data.0.late_excused', true);

        $this->api('DELETE', $host, $url, $admin)->assertOk();
        $this->bindTenant($i->fresh());
        $this->assertSame([3, 0], [($d = app(AttendanceSummary::class)->days('staff', $staff->id, '2026-10'))['late_count'], $d['excused_late_count']]);
        $this->assertSame([1, 1], [AuditLog::where('action', 'attendance.late_excused')->count(), AuditLog::where('action', 'attendance.late_excuse_taken_back')->count()]);
        $this->assertSame('Bus strike', AuditLog::where('action', 'attendance.late_excuse_taken_back')->first()->old_data['late_excuse_reason'] ?? AuditLog::where('action', 'attendance.late_excuse_taken_back')->first()->new_data['old']['late_excuse_reason']);
    }

    public function test_only_the_admin_and_the_ticked_persons_excuse_and_never_the_own_late_day(): void
    {
        [$i, $admin, $staff] = $this->payroll();
        $host = $this->hostOf($i);
        $head = $this->teacherUser($i); $other = $this->teacherUser($i); $viewer = $this->teacherUser($i); $keeper = $this->teacherUser($i);
        $this->tick($head, ['late-days' => 'edit']); $this->tick($viewer, ['late-days' => 'view']); $this->tick($keeper, ['t-att' => 'edit']);
        $this->bindTenant($i->fresh());
        [$a] = $this->late($staff, 11);
        $t = Teacher::create(['user_id' => $head->id, 'employee_id' => 'T-9', 'designation' => 'Head Teacher']);
        $own = TeacherAttendance::create(['teacher_id' => $t->id, 'date' => '2026-10-11', 'status' => 'late', 'check_in' => '09:40'])->id;

        $url = "teacher-attendance/late/staff/{$a}"; $why = ['reason' => 'Rain'];
        foreach ([$other, $viewer, $keeper] as $u) $this->panel('POST', $host, $url, $u, $why)->assertForbidden();
        $this->panel('GET', $host, 'teacher-attendance/late?month=2026-10', $viewer)->assertOk()->assertJsonCount(2, 'data');
        $this->panel('GET', $host, 'teacher-attendance/late?month=2026-10', $keeper)->assertForbidden();
        $this->panel('GET', $host, 'hr/payroll-runs', $head)->assertForbidden();   // no salary with this tick
        $seen = $this->panel('GET', $host, 'teacher-attendance/late?month=2026-10', $head)->assertOk()->json('data');
        $this->assertSame(['staff' => false, 'teacher' => true], collect($seen)->sortBy('type')->pluck('own', 'type')->all());
        $this->panel('POST', $host, "teacher-attendance/late/teacher/{$own}", $head, $why)->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->panel('POST', $host, $url, $head, $why)->assertOk();
        $this->api('POST', $host, "teacher-attendance/late/teacher/{$own}", $admin, $why)->assertOk();
        $this->panel('DELETE', $host, "teacher-attendance/late/teacher/{$own}", $head)->assertForbidden();

        // another institution never reaches the row
        $b = $this->makeInstitution('late-b', 'school');
        $this->api('POST', $this->hostOf($b), $url, $this->makeUser($b, 'admin'), $why)->assertNotFound();
    }

    public function test_only_a_late_day_of_an_open_month_is_excused_and_a_corrected_day_loses_it(): void
    {
        [$i, $admin, $staff, $accountant] = $this->payroll();
        $host = $this->hostOf($i);
        [$a, $b] = $this->late($staff, 11, 12);
        $present = StaffAttendance::factory()->create(['staff_id' => $staff->id, 'date' => '2026-10-13', 'status' => 'present'])->id;
        $why = ['reason' => 'Rain'];
        $this->api('POST', $host, "teacher-attendance/late/staff/{$present}", $admin, $why)->assertUnprocessable();
        foreach ([$a, $b] as $id) $this->api('POST', $host, "teacher-attendance/late/staff/{$id}", $admin, $why)->assertOk();
        // the status is corrected, then set to late again: an old excuse does not come back; a changed time alone keeps it
        $save = fn ($day, $status) => $this->api('POST', $host, 'hr/staff-attendance', $admin, ['date' => $day, 'records' => [['staff_id' => $staff->id, 'status' => $status, 'check_in' => '09:50', 'check_out' => null]]])->assertSuccessful();
        $save('2026-10-11', 'present'); $save('2026-10-11', 'late'); $save('2026-10-12', 'late');
        $this->bindTenant($i->fresh());
        $this->assertSame([false, null, true], [StaffAttendance::find($a)->lateExcused(), StaffAttendance::find($a)->late_excuse_reason, StaffAttendance::find($b)->lateExcused()]);

        $run = $this->draft($accountant);
        PayrollRun::whereKey($run->id)->update(['status' => 'approved']);
        $this->api('POST', $host, "teacher-attendance/late/staff/{$a}", $admin, $why)->assertUnprocessable();
        $this->api('DELETE', $host, "teacher-attendance/late/staff/{$b}", $admin)->assertUnprocessable();
        $this->assertSame([true, true], $this->api('GET', $host, 'teacher-attendance/late?month=2026-10', $admin)->json('data.*.closed'));
        $this->assertSame([], $this->api('GET', $host, 'teacher-attendance/missing?month=2026-10', $admin)->json('data'));
    }

    public function test_the_working_days_without_an_entry_are_listed_from_the_day_attendance_counts(): void
    {
        [$i, $admin, $staff, $accountant] = $this->payroll();   // 15 October
        $this->rules($i, ['attendance_from' => '2026-10-11']);
        $host = $this->hostOf($i);
        $u = $this->teacherUser($i); $keeper = $this->teacherUser($i); $this->tick($keeper, ['t-att' => 'edit']);
        $this->bindTenant($i->fresh());
        $t = Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-9']);
        Teacher::create(['user_id' => $this->teacherUser($i)->id, 'employee_id' => 'T-10', 'status' => 'inactive']);
        $this->bindTenant($i->fresh());
        $this->late($staff, 11, 12, 13, 14, 15);
        foreach ([11, 12, 14] as $d) TeacherAttendance::create(['teacher_id' => $t->id, 'date' => "2026-10-{$d}", 'status' => 'present']);

        $list = $this->panel('GET', $host, 'teacher-attendance/missing?month=2026-10', $keeper)->assertOk()->json('data');
        $this->assertSame(['2026-10-15', '2026-10-13'], array_column($list, 'date'));
        $this->assertSame([['type' => 'teacher', 'id' => $t->id, 'name' => $u->name]], $list[1]['people']);
        $this->api('GET', $host, 'teacher-attendance/missing?month=2026-09', $admin)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', $host, 'teacher-attendance/missing', $admin)->assertUnprocessable();
        $this->api('GET', $host, 'teacher-attendance/missing?month=2026-10', $accountant)->assertForbidden();
    }
}
