<?php

namespace Tests\Feature\Presence;

use App\Jobs\SendBellJob;
use App\Models\{AttendanceDevice, AuditLog, DepartmentDuty, DepartmentDutyAssignment, DepartmentMembership, DevicePunch, Institution, InstitutionDepartment, LeaveApplication, LeaveType, PayrollItem, PayrollRun, PersonCredential, PresenceEvent, StaffAttendance, StaffAttendanceRequest, StaffMember, Teacher, TeacherAttendance, User};
use App\Services\Devices\DevicePunchProcessor;
use App\Services\Hr\AttendanceSummary;
use App\Services\Presence\PresenceDay;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Access\PanelRequests;
use Tests\TestCase;

// D383 (11)-(13) WIFI.6: requests for the own attendance, who may enter and cancel, and the days without an entry
class AttendanceRequestTest extends TestCase
{
    use RefreshDatabase, PanelRequests;

    private const DAY = '2026-11-18';   // a Wednesday

    private Institution $i;
    private string $host;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(Carbon::parse(self::DAY . ' 17:30', 'Asia/Dhaka')->utc());
        $this->i = $this->makeInstitution('ask-x', 'school');
        $this->i->forceFill(['settings' => array_replace($this->i->settings ?? [], ['hr' => ['weekly_holidays' => [5]], 'presence' => ['mode' => 'on', 'teacher_start' => '09:00']])])->save();
        $this->host = $this->hostOf($this->i);
        $this->admin = $this->makeUser($this->i, 'admin');
    }

    private function teacher(string $id = 'T-1'): array
    {
        $u = Tenancy::as($this->i, fn () => User::create(['institution_id' => $this->i->id, 'name' => $id, 'email' => strtolower($id) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]));
        return [$u, Tenancy::as($this->i, fn () => Teacher::create(['user_id' => $u->id, 'employee_id' => $id]))];
    }

    private function ask(User $u, array $data = []) { return $this->api('POST', $this->host, 'presence/requests', $u, $data + ['date' => self::DAY, 'check_in' => '09:05', 'check_out' => '16:00', 'reason' => 'Phone was off']); }

    private function row(Teacher $t, string $date = self::DAY): ?array
    {
        $r = Tenancy::as($this->i, fn () => TeacherAttendance::where('teacher_id', $t->id)->whereDate('date', $date)->first());
        return $r ? [$r->status, substr((string) $r->getRawOriginal('check_in'), 0, 5), substr((string) $r->getRawOriginal('check_out'), 0, 5)] : null;
    }

    private function told(): array
    {
        return Queue::pushed(SendBellJob::class)->map(fn ($j) => (fn () => [$this->type, $this->userIds])->call($j))->filter(fn ($x) => in_array($x[0], ['request_waiting', 'presence_request', 'presence_edited'], true))->values()->all();
    }

    public function test_a_request_is_sent_and_decided_once(): void
    {
        [$u, $t] = $this->teacher();
        [$helper] = $this->teacher('T-2');
        $this->tick($helper, ['t-att' => 'edit']);
        $id = $this->ask($u)->assertCreated()->json('data.id');
        $this->ask($u)->assertStatus(409)->assertJsonPath('error', 'attendance_request_waiting');
        $this->assertSame([['request_waiting', [$this->admin->id, $helper->id]]], $this->told());

        // two may decide; the first one holds
        $list = $this->panel('GET', $this->host, 'teacher-attendance/requests/teacher', $helper)->assertOk()->json('data');
        $this->assertSame([[$id, false, null]], array_map(fn ($r) => [$r['id'], $r['own'], $r['row']], $list));
        $this->panel('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $helper, ['decision' => 'approve', 'check_in' => '09:20'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $this->admin, ['decision' => 'reject'])->assertStatus(409);
        $this->assertSame(['late', '09:20', '16:00'], $this->row($t));
        $this->assertSame(['presence_request', [$u->id]], $this->told()[1]);
        $this->assertCount(2, $this->told());
        $this->api('GET', $this->host, 'teacher-attendance/requests/teacher', $this->admin)->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(['approved'], $this->api('GET', $this->host, 'presence/requests', $u)->assertOk()->json('data.*.status'));

        // a later request for the leaving only keeps the arrival; `late` or `present` may be said
        $id = $this->ask($u, ['check_in' => null, 'check_out' => '16:30'])->json('data.id');
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $this->admin, ['decision' => 'approve', 'status' => 'present'])->assertOk();
        $this->assertSame(['present', '09:20', '16:30'], $this->row($t));
        // the reason is in no message
        Queue::assertPushed(SendBellJob::class, fn ($j) => !str_contains(serialize($j), 'Phone was off'));
    }

    public function test_what_cannot_be_asked(): void
    {
        [$u, $t] = $this->teacher();
        $this->ask($u, ['date' => '2026-11-14'])->assertStatus(422);
        $this->ask($u, ['date' => '2026-11-19'])->assertStatus(422);
        $this->ask($u, ['check_in' => null, 'check_out' => null])->assertStatus(422);
        $this->ask($u, ['check_in' => '16:00', 'check_out' => '09:00'])->assertStatus(422);
        $this->ask($u, ['check_out' => '18:00'])->assertStatus(422);
        $this->ask($this->admin)->assertForbidden()->assertJsonPath('error', 'presence_not_staff');
        foreach (['student', 'parent'] as $role) $this->ask($this->makeUser($this->i, $role))->assertForbidden();
        $id = $this->ask($u, ['date' => '2026-11-15'])->assertCreated()->json('data.id');
        [$other] = $this->teacher('T-2');
        $this->api('POST', $this->host, "presence/requests/{$id}/cancel", $other)->assertNotFound();
        $this->api('POST', $this->host, "presence/requests/{$id}/cancel", $u)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->api('POST', $this->host, "presence/requests/{$id}/cancel", $u)->assertStatus(409);
        $this->api('GET', $this->host, 'teacher-attendance/requests/teacher', $u)->assertForbidden();

        // an approved leave, and a month whose pay is approved: neither asked nor decided
        $waiting = $this->ask($u, ['date' => '2026-11-16'])->json('data.id');
        Tenancy::as($this->i, function () use ($u, $t) {
            $type = LeaveType::create(['name' => 'Casual', 'days_per_year' => 10, 'is_paid' => true]);
            $l = LeaveApplication::create(['user_id' => $u->id, 'leave_type_id' => $type->id, 'from_date' => '2026-11-17', 'to_date' => '2026-11-17', 'total_days' => 1, 'status' => 'approved']);
            AuditLog::record('leave.approved', $l, ['dates' => ['2026-11-17'], 'is_paid' => true]);
        });
        $this->ask($u, ['date' => '2026-11-17'])->assertStatus(422);
        Tenancy::as($this->i, function () use ($t) {
            $run = PayrollRun::create(['month' => '2026-11', 'status' => 'approved', 'approved_at' => now()]);
            PayrollItem::create(['run_id' => $run->id, 'payee_type' => 'teacher', 'payee_id' => $t->id, 'days_in_month' => 30, 'breakdown' => []]);
        });
        $this->ask($u)->assertStatus(422);
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$waiting}/decision", $this->admin, ['decision' => 'approve'])->assertStatus(422);
        $this->assertNull($this->row($t, '2026-11-16'));
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$waiting}/decision", $this->admin, ['decision' => 'reject', 'note' => 'x'])->assertOk();
    }

    public function test_nobody_but_an_admin_decides_on_the_own(): void
    {
        [$u, $t] = $this->teacher();
        $this->tick($u, ['t-att' => 'edit']);
        $id = $this->ask($u)->json('data.id');
        $this->assertSame([['request_waiting', [$this->admin->id]]], $this->told());
        $this->assertTrue($this->panel('GET', $this->host, 'teacher-attendance/requests/teacher', $u)->assertOk()->json('data.0.own'));
        $this->panel('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $u, ['decision' => 'approve'])->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->panel('POST', $this->host, 'teacher-attendance/cancel', $u, ['teacher_id' => $t->id, 'date' => self::DAY])->assertForbidden();
        $this->assertNotNull($this->row($t));

        // an admin who teaches decides on the own
        $mine = Tenancy::as($this->i, fn () => Teacher::create(['user_id' => $this->admin->id, 'employee_id' => 'T-A']));
        $id = $this->ask($this->admin)->assertCreated()->json('data.id');
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->assertNotNull($this->row($mine));

        // a page tick to view only reads
        [$viewer] = $this->teacher('T-V');
        $this->tick($viewer, ['t-att' => 'view']);
        $this->panel('GET', $this->host, 'teacher-attendance/requests/teacher', $viewer)->assertOk();
        $this->panel('POST', $this->host, 'teacher-attendance/cancel', $viewer, ['teacher_id' => $t->id, 'date' => self::DAY])->assertForbidden();
    }

    public function test_a_cancelled_entry_stays_away(): void
    {
        [$u, $t] = $this->teacher();
        $this->api('POST', $this->host, 'teacher-attendance', $this->admin, ['date' => self::DAY, 'records' => [['teacher_id' => $t->id, 'status' => 'present', 'check_in' => '08:55']]])->assertOk();
        $this->api('POST', $this->host, 'teacher-attendance/cancel', $this->admin, ['teacher_id' => $t->id, 'date' => self::DAY])->assertOk();
        $this->assertNull($this->row($t));
        $this->api('POST', $this->host, 'teacher-attendance/cancel', $this->admin, ['teacher_id' => $t->id, 'date' => self::DAY])->assertNotFound();
        $log = AuditLog::anyInstitution()->where('action', 'attendance.cancelled')->first();
        $this->assertSame(['present', '08:55:00'], [$log->new_data['old']['status'], $log->new_data['old']['check_in']]);

        // neither the device nor the router fills it
        Tenancy::as($this->i, function () use ($u, $t) {
            $dev = AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_v', 'secret' => 's', 'utc_offset_minutes' => 360]);
            PersonCredential::create(['person_type' => 'teacher', 'person_id' => $t->id, 'kind' => 'rfid', 'value' => 'K']);
            DevicePunch::create(['device_id' => $dev->id, 'credential_value' => 'K', 'punched_at' => self::DAY . ' 03:00:00', 'direction' => 'auto', 'status' => 'pending']);
            app(DevicePunchProcessor::class)->processPending();
            PresenceEvent::create(['user_id' => $u->id, 'event' => 'in', 'occurred_at' => Carbon::parse(self::DAY . ' 08:50', 'Asia/Dhaka')->utc(), 'received_at' => now(), 'source' => 'wifi']);
            app(PresenceDay::class)->settle(self::DAY);
        });
        $this->assertNull($this->row($t));
        // a person does: by a request, or by hand
        $id = $this->ask($u)->json('data.id');
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$id}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->assertSame('09:05', $this->row($t)[1]);
        // the void row is nobody's request
        $this->api('GET', $this->host, 'teacher-attendance/requests/teacher?status=approved', $this->admin)->assertJsonCount(1, 'data');
    }

    public function test_a_department_key_opens_its_own_kind_only(): void
    {
        [$u, $t] = $this->teacher();
        $this->i->forceFill(['staff_department_mode' => 'department'])->save();
        $clerk = $this->makeUser($this->i, 'institution_staff');
        [$dept, $me, $cook] = Tenancy::as($this->i, function () use ($clerk) {
            $d = InstitutionDepartment::create(['name' => 'Office', 'status' => 'active', 'created_by' => $this->admin->id]);
            $duty = DepartmentDuty::create(['department_id' => $d->id, 'name' => 'Attendance', 'code' => 'ATT', 'created_by' => $this->admin->id, 'permission_keys' => ['staff.teacher_attendance.index', 'staff.teacher_attendance.store'], 'status' => 'active']);
            $m = DepartmentMembership::create(['department_id' => $d->id, 'user_id' => $clerk->id, 'status' => 'active', 'created_by' => $this->admin->id]);
            DepartmentDutyAssignment::create(['membership_id' => $m->id, 'duty_id' => $duty->id, 'status' => 'active', 'assigned_by' => $this->admin->id, 'assigned_at' => now()]);
            return [$d, StaffMember::create(['user_id' => $clerk->id, 'name' => 'Clerk', 'employee_id' => 'S-1', 'status' => 'active']), StaffMember::create(['name' => 'Cook', 'employee_id' => 'S-2', 'status' => 'active'])];
        });
        $as = function (string $method, string $path, array $data = []) use ($clerk, $dept) {
            $this->withHeaders(['X-Department-Id' => (string) $dept->id]);
            return $this->api($method, $this->host, $path, $clerk, $data);
        };
        $id = $this->ask($u)->assertCreated()->json('data.id');
        $this->assertContains($clerk->id, $this->told()[0][1]);
        $as('GET', 'teacher-attendance/requests/teacher')->assertOk()->assertJsonCount(1, 'data');
        $as('GET', 'teacher-attendance/requests/staff')->assertForbidden();
        $as('POST', "teacher-attendance/requests/teacher/{$id}/decision", ['decision' => 'approve'])->assertOk();
        $as('POST', 'teacher-attendance/cancel', ['teacher_id' => $t->id, 'date' => self::DAY])->assertOk();
        $as('POST', 'hr/staff-attendance/cancel', ['staff_id' => $cook->id, 'date' => self::DAY])->assertForbidden();
        $this->assertNull($this->row($t));

        // the clerk's own request goes to the admin; a person without a login can be entered and cancelled
        $own = $this->ask($clerk)->assertCreated()->json('data.id');
        $this->assertSame([$this->admin->id], collect($this->told())->last()[1]);
        $this->api('POST', $this->host, "teacher-attendance/requests/staff/{$own}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->api('POST', $this->host, "teacher-attendance/requests/teacher/{$own}/decision", $this->admin, ['decision' => 'approve'])->assertNotFound();
        $this->api('POST', $this->host, 'hr/staff-attendance', $this->admin, ['date' => self::DAY, 'records' => [['staff_id' => $cook->id, 'status' => 'present']]])->assertOk();
        $this->api('POST', $this->host, 'hr/staff-attendance/cancel', $this->admin, ['staff_id' => $cook->id, 'date' => self::DAY])->assertOk();
        $this->assertSame([$me->id], Tenancy::as($this->i, fn () => StaffAttendance::pluck('staff_id')->all()));
        $this->assertSame(1, Tenancy::as($this->i, fn () => StaffAttendanceRequest::where('kind', 'void')->whereNull('user_id')->count()));
    }

    public function test_the_days_without_an_entry(): void
    {
        [, $t] = $this->teacher();
        Tenancy::as($this->i, function () use ($t) {
            foreach (range(1, 16) as $d) if (!in_array($d, [6, 13], true)) TeacherAttendance::create(['teacher_id' => $t->id, 'date' => sprintf('2026-11-%02d', $d), 'status' => $d === 3 ? 'absent' : 'present', 'marked_by' => $this->admin->id]);
            $this->assertSame(['2026-11-17', '2026-11-18'], app(AttendanceSummary::class)->unmarked('teacher', $t->id, '2026-11'));
            $run = PayrollRun::create(['month' => '2026-11', 'status' => 'draft']);
            $this->item = PayrollItem::create(['run_id' => $run->id, 'payee_type' => 'teacher', 'payee_id' => $t->id, 'days_in_month' => 30, 'breakdown' => []]);
        });
        $this->api('GET', $this->host, "hr/payroll-runs/{$this->item->run_id}", $this->admin)->assertOk()->assertJsonPath("unmarked_days.{$this->item->id}", ['2026-11-17', '2026-11-18']);
    }

    private PayrollItem $item;
}
