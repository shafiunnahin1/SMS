<?php

namespace Tests\Feature\Devices;

use App\Jobs\{AnnounceAttendanceJob, ProcessDevicePunches};
use App\Models\{Attendance, AttendanceDevice, DevicePunch, PersonCredential, StaffAttendance, StaffMember, StudentLeaveRequest, Teacher, TeacherAttendance};
use App\Services\Devices\{AttendanceDeviceService, DevicePunchProcessor};
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D249 ADV.2 (attendance-devices.md sections 4, 5 and 8): classification against the batch period (present / late / review),
// Dhaka dates, debounce, manual attendance and approved leave win, teachers' and staff check-in / check-out, the unmatched queue
// (assign, reprocess), the silent-device alert and the 90-day raw-JSON prune.
class DevicePunchProcessTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_punches_become_attendance(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 04:00:00', 'UTC'));   // Wednesday 10:00 in Dhaka
        $s = $this->school('adp');
        $h = $s['host'];
        $admin = $s['admin'];
        [$mine, $other, $sister] = [$s['mine'], $s['other'], $s['sister']];
        $i = $s['i'];
        $i->forceFill(['settings' => ['devices' => ['staff_start' => '09:00']]])->save();
        [$dev, $karimId, $guard] = Tenancy::as($i, function () use ($s, $mine, $other, $sister) {
            $s['a']->forceFill(['schedule' => array_map(fn ($d) => ['day' => $d, 'start' => '08:00', 'end' => '09:30'], ['sat', 'sun', 'mon', 'tue', 'wed'])])->save();
            $dev = AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_adp', 'secret' => 'sekret', 'utc_offset_minutes' => 360]);
            $karimId = Teacher::where('user_id', $s['karimUser']->id)->value('id');
            $guard = StaffMember::create(['name' => 'Guard', 'employee_id' => 'S-1', 'status' => 'active']);
            foreach ([['student', $mine->id, 'M'], ['student', $other->id, 'O'], ['student', $sister->id, 'S'], ['teacher', $karimId, 'K'], ['staff', $guard->id, 'G']] as [$t, $id, $v]) {
                PersonCredential::create(['person_type' => $t, 'person_id' => $id, 'kind' => 'rfid', 'value' => $v]);
            }
            // by hand: Other absent on Saturday; Karim's Monday marked by the admin
            Attendance::create(['student_id' => $other->id, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'date' => '2026-11-14', 'status' => 'absent', 'taken_by' => $s['admin']->id]);
            TeacherAttendance::create(['teacher_id' => $karimId, 'date' => '2026-11-16', 'status' => 'absent', 'marked_by' => $s['admin']->id]);
            StudentLeaveRequest::create(['student_id' => $other->id, 'from_date' => '2026-11-15', 'to_date' => '2026-11-15', 'total_days' => 1, 'status' => 'approved']);
            return [$dev, $karimId, $guard];
        });
        // the signed ingest queues the processing
        $body = '{"punches":[{"c":"M","t":"2026-11-14T08:02:11"}]}';
        $ts = (string) now()->getTimestamp();
        $this->call('POST', "http://{$h}/api/v1/device/punches", [], [], [], ['HTTP_X_DEVICE_KEY' => 'dev_adp', 'HTTP_X_TIMESTAMP' => $ts,
            'HTTP_X_SIGNATURE' => AttendanceDeviceService::signature('sekret', $ts, $body), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        Queue::assertPushed(ProcessDevicePunches::class, fn ($j) => $j->institutionId === $i->id);

        // more punches, local Dhaka times (stored in UTC, 6 hours earlier)
        $punch = fn (string $c, string $local, string $d = 'auto') => Tenancy::as($i, fn () => DevicePunch::create(['device_id' => $dev->id, 'credential_value' => $c,
            'punched_at' => Carbon::parse($local, 'Asia/Dhaka')->utc()->format('Y-m-d H:i:s'), 'direction' => $d, 'status' => 'pending']));
        $punch('M', '2026-11-14 08:02:40');                 // 29 s after the first: a duplicate
        $punch('M', '2026-11-14 13:00:00', 'out');           // a record only
        $punch('M', '2026-11-15 08:10:00');                 // present (inside the grace)
        $punch('M', '2026-11-16 08:11:00');                 // late
        $punch('M', '2026-11-17 09:00:00');                 // late
        $punch('M', '2026-11-18 09:05:00');                 // review: more than 60 minutes
        $punch('O', '2026-11-14 08:01:00');                 // a hand-taken row is there: unchanged
        $punch('O', '2026-11-15 08:01:00');                 // approved leave wins
        $punch('S', '2026-11-14 08:00:00');                 // batch B has no period: review
        $punch('K', '2026-11-14 08:55:00');
        $punch('K', '2026-11-14 16:30:00');
        $punch('K', '2026-11-15 00:05:00');                 // just after midnight: Sunday in Dhaka
        $punch('K', '2026-11-16 08:30:00');                 // marked by hand: unchanged
        $punch('G', '2026-11-14 09:20:00');                 // after 09:00 + 10: late
        $punch('UNK', '2026-11-16 08:05:00');
        $punch('LATE', '2026-11-17 08:30:00');
        Tenancy::as($i, fn () => (new ProcessDevicePunches($i->id))->handle(app(DevicePunchProcessor::class)));

        $att = fn ($student, $date) => Tenancy::as($i, fn () => Attendance::where('student_id', $student->id)->whereDate('date', $date)->first());
        $this->assertSame(['present', 'device', null], [$att($mine, '2026-11-14')->status, $att($mine, '2026-11-14')->note, $att($mine, '2026-11-14')->taken_by]);
        $this->assertSame('present', $att($mine, '2026-11-15')->status);
        $this->assertSame('late', $att($mine, '2026-11-16')->status);
        $this->assertSame('late', $att($mine, '2026-11-17')->status);
        $this->assertNull($att($mine, '2026-11-18'));
        $this->assertSame('absent', $att($other, '2026-11-14')->status);
        $this->assertSame('leave', $att($other, '2026-11-15')->status);
        $this->assertNull($att($sister, '2026-11-14'));
        $statuses = Tenancy::as($i, fn () => DevicePunch::orderBy('id')->pluck('status')->all());
        $this->assertSame(['processed', 'duplicate', 'processed', 'processed', 'processed', 'processed', 'matched', 'processed', 'processed', 'matched',
            'processed', 'processed', 'processed', 'processed', 'processed', 'unmatched', 'unmatched'], $statuses);

        $ta = fn ($date) => Tenancy::as($i, fn () => TeacherAttendance::where('teacher_id', $karimId)->whereDate('date', $date)->first());
        $this->assertSame(['present', '08:55:00', '16:30:00'], [$ta('2026-11-14')->status, $ta('2026-11-14')->check_in, $ta('2026-11-14')->check_out]);
        $this->assertSame('00:05:00', $ta('2026-11-15')->check_in);
        $this->assertSame(['absent', null], [$ta('2026-11-16')->status, $ta('2026-11-16')->check_in]);
        $g = Tenancy::as($i, fn () => StaffAttendance::where('staff_id', $guard->id)->first());
        $this->assertSame(['late', '09:20:00'], [$g->status, $g->check_in]);
        $this->assertSame(1, Tenancy::as($i, fn () => app(\App\Services\Hr\AttendanceSummary::class)->forPayee('staff', $guard->id, '2026-11'))['late_count']);

        // the review list: unknown cards and silent devices
        $list = $this->api('GET', $h, 'device-punches?status=unmatched', $admin)->assertOk();
        $this->assertSame(['LATE', 'UNK'], array_column($list->json('data'), 'credential'));
        $this->assertSame('2026-11-17 08:30:00', $list->json('data.0.punched_at'));
        $this->assertSame(2, $list->json('meta.unmatched'));
        $this->assertSame([], $list->json('meta.silent_devices'));
        $this->assertSame(['S'], array_column($this->api('GET', $h, 'device-punches?date=2026-11-14&status=matched', $admin)->json('data'), 'credential'));
        $this->assertSame(['M'], array_column($this->api('GET', $h, 'device-punches?date=2026-11-18&status=matched', $admin)->json('data'), 'credential'));
        $this->api('GET', $h, 'device-punches', $s['karimUser'])->assertForbidden();

        // assign: the card is bound and its punches processed - never put on anyone by guess before
        $unk = Tenancy::as($i, fn () => DevicePunch::where('credential_value', 'UNK')->value('id'));
        $this->api('POST', $h, "device-punches/{$unk}/assign", $admin, ['person_type' => 'student', 'person_id' => $other->id])->assertOk()->assertJsonPath('data.status', 'processed');
        $this->assertSame('present', $att($other, '2026-11-16')->status);
        $this->api('POST', $h, "device-punches/{$unk}/assign", $admin, ['person_type' => 'student', 'person_id' => $other->id])->assertStatus(422)->assertJsonPath('error', 'punch_not_unmatched');
        $late = Tenancy::as($i, fn () => DevicePunch::where('credential_value', 'LATE')->value('id'));
        $this->api('POST', $h, "device-punches/{$late}/assign", $admin, ['person_type' => 'student', 'person_id' => $mine->id, 'kind' => 'rfid'])->assertOk();   // M is Mine's, LATE is free
        $this->api('POST', $h, 'device-punches/reprocess', $admin)->assertOk()->assertJsonPath('data.unmatched', 0);

        // reprocess after a card is added by hand
        $punch('NEW', '2026-11-18 08:05:00');
        Tenancy::as($i, fn () => app(DevicePunchProcessor::class)->processPending());
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_id' => $other->id, 'kind' => 'qr', 'value' => 'NEW'])->assertCreated();
        $this->api('POST', $h, 'device-punches/reprocess', $admin)->assertOk()->assertJsonPath('data.reprocessed', 1)->assertJsonPath('data.unmatched', 0);
        $this->assertSame('present', $att($other, '2026-11-18')->status);
        // D365 PUSH.3: the parents hear of today's punch only, not of the days that were caught up
        $told = Queue::pushed(AnnounceAttendanceJob::class);
        $this->assertSame([[[$other->id => 'present'], '2026-11-18']], $told->map(fn ($j) => [$j->statuses, $j->date])->all());

        // a device silent for 15 minutes in school hours tells the admins once
        Tenancy::as($i, fn () => $dev->forceFill(['last_seen_at' => now()->subMinutes(20)])->save());
        $this->artisan('devices:health')->assertSuccessful();
        $this->artisan('devices:health')->assertSuccessful();
        $this->assertSame(['device_silent'], $admin->fresh()->notifications()->get()->pluck('data.type')->all());
        $this->assertSame('Gate', $this->api('GET', $h, 'device-punches', $admin)->json('meta.silent_devices.0.name'));

        // 90 days on, the raw JSON goes; the row stays
        $this->travel(91)->days();
        $this->artisan('devices:prune')->assertSuccessful();
        $this->assertSame(0, Tenancy::as($i, fn () => DevicePunch::whereNotNull('raw')->count()));
        $this->assertSame(18, Tenancy::as($i, fn () => DevicePunch::count()));
    }
}
