<?php

namespace Tests\Feature\Devices;

use App\Models\{AttendanceDevice, AuditLog, DevicePunch, PersonCredential, StaffMember, Teacher, User};
use App\Services\Devices\AttendanceDeviceService;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D249 ADV.1 (attendance-devices.md sections 2, 3 and 8): devices with a secret shown once, the signed ingest (vector, 300 s window,
// tenant, disabled, rotate), idempotent storage in UTC, and the card / device user-ID mapping - never a fingerprint (D35).
class AttendanceDeviceTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function punch(string $host, string $key, string $secret, string $body, ?int $ts = null, ?string $sig = null)
    {
        $ts ??= now()->getTimestamp();
        $sig ??= AttendanceDeviceService::signature($secret, (string) $ts, $body);
        return $this->call('POST', "http://{$host}/api/v1/device/punches", [], [], [],
            ['HTTP_X_DEVICE_KEY' => $key, 'HTTP_X_TIMESTAMP' => (string) $ts, 'HTTP_X_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    public function test_the_spec_signature_vector(): void
    {
        $this->assertSame('a0d7f256868ccd69e5fc9a34c8dd07f96232c77fed90ad5477f339e1117507a4',
            AttendanceDeviceService::signature('s3cr3t', '1798761600', '{"punches":[{"c":"04A1B2C3","t":"2027-01-01T08:02:11+06:00"}]}'));
    }

    public function test_devices_signed_ingest_and_storage(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-14 03:00:00', 'UTC'));   // 09:00 in Dhaka (the tenant runs on Dhaka time)
        $s = $this->school('adv');
        $h = $s['host'];
        $admin = $s['admin'];

        // the admin adds a device: the secret comes back once, encrypted at rest, never listed
        $d = $this->api('POST', $h, 'attendance-devices', $admin, ['name' => 'Main gate', 'kind' => 'rfid', 'location' => 'Gate 1'])->assertCreated()->json('data');
        [$key, $secret] = [$d['key_id'], $d['secret']];
        $this->assertSame([360, 'active', 'rfid'], [$d['utc_offset_minutes'], $d['status'], $d['kind']]);
        $this->assertStringEndsWith('/api/v1/device/punches', $d['endpoint']);
        $list = $this->api('GET', $h, 'attendance-devices', $admin)->assertOk();
        $this->assertStringNotContainsString($secret, $list->getContent());
        $this->assertArrayNotHasKey('secret', $list->json('data.0'));
        $this->assertNotSame($secret, DB::table('attendance_devices')->value('secret'));   // encrypted
        $this->assertStringNotContainsString($secret, json_encode(AuditLog::anyInstitution()->where('action', 'like', 'attendance_device.%')->get()));

        // a signed batch: local device time minus +360 = UTC; the same punch again (or twice in one batch) is a duplicate
        $body = '{"punches":[{"c":"04A1B2C3","t":"2026-11-14T08:02:11","d":"in"},{"c":"04A1B2C3","t":"2026-11-14T08:02:11"},{"c":"9","t":"2026-11-14T08:05:00+06:00"},{"c":"","t":"2026-11-14T08:05:00"},{"c":"X","t":"2026-11-14 08:05"},{"c":"OLD","t":"2026-11-06T08:00:00"},{"c":"FUT","t":"2026-11-14T10:00:00"}]}';
        $r = $this->punch($h, $key, $secret, $body)->assertOk()->json('results');
        $this->assertSame(['accepted', 'duplicate', 'accepted', 'invalid', 'invalid', 'stale', 'invalid'], array_column($r, 'status'));
        $rows = Tenancy::as($s['i'], fn () => DevicePunch::orderBy('id')->get());
        $this->assertSame(['2026-11-14 02:02:11', '2026-11-14 02:05:00'], $rows->map(fn ($p) => $p->punched_at->format('Y-m-d H:i:s'))->all());
        $this->assertSame(['in', 'auto'], $rows->pluck('direction')->all());
        $this->assertSame(['pending', 'pending'], $rows->pluck('status')->all());
        $this->assertSame('duplicate', $this->punch($h, $key, $secret, '{"punches":[{"c":"04A1B2C3","t":"2026-11-14T08:02:11"}]}')->assertOk()->json('results.0.status'));
        $this->assertSame(2, Tenancy::as($s['i'], fn () => DevicePunch::count()));
        $this->assertNotNull(Tenancy::as($s['i'], fn () => AttendanceDevice::first()->last_seen_at));

        // refused with one 401 and nothing written: one byte changed, wrong secret, 301 s late, no key, unknown key, bad shape
        $one = '{"punches":[{"c":"NEW1","t":"2026-11-14T08:30:00"}]}';
        $sig = AttendanceDeviceService::signature($secret, (string) now()->getTimestamp(), $one);
        $this->punch($h, $key, $secret, str_replace('NEW1', 'NEW2', $one), null, $sig)->assertStatus(401)->assertJsonPath('error', 'unauthenticated');
        $this->punch($h, $key, 'wrong', $one)->assertStatus(401);
        $this->punch($h, $key, $secret, $one, now()->getTimestamp() - 301)->assertStatus(401);
        $this->punch($h, '', $secret, $one)->assertStatus(401);
        $this->punch($h, 'dev_nope', $secret, $one)->assertStatus(401);
        $this->punch($h, $key, $secret, $one, now()->getTimestamp() - 120)->assertOk();   // inside the window
        $this->punch($h, $key, $secret, '{"punches":[]}')->assertStatus(422);
        $this->punch($h, $key, $secret, json_encode(['punches' => array_fill(0, 501, ['c' => 'A', 't' => '2026-11-14T08:00:00'])]))->assertStatus(422);
        $this->punch($h, $key, $secret, str_repeat(' ', 262145))->assertStatus(413);
        $this->assertSame(3, Tenancy::as($s['i'], fn () => DevicePunch::count()));

        // another institution's host does not know this key (and does not say it exists)
        $t = $this->school('adv2');
        $this->punch($t['host'], $key, $secret, '{"punches":[{"c":"T","t":"2026-11-14T08:40:00"}]}')->assertStatus(401);

        // rotate: the old secret fails at once, the new one works; disable refuses; rotate turns it back on
        $new = $this->api('POST', $h, "attendance-devices/{$d['id']}/rotate-secret", $admin)->assertOk()->json('data.secret');
        $this->assertNotSame($secret, $new);
        $this->punch($h, $key, $secret, '{"punches":[{"c":"R","t":"2026-11-14T08:41:00"}]}')->assertStatus(401);
        $this->punch($h, $key, $new, '{"punches":[{"c":"R","t":"2026-11-14T08:41:00"}]}')->assertOk();
        $this->api('POST', $h, "attendance-devices/{$d['id']}/disable", $admin)->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->punch($h, $key, $new, '{"punches":[{"c":"S","t":"2026-11-14T08:42:00"}]}')->assertStatus(401);
        $this->api('PUT', $h, "attendance-devices/{$d['id']}", $admin, ['name' => 'Back gate', 'utc_offset_minutes' => 0])->assertOk()->assertJsonPath('data.name', 'Back gate')->assertJsonMissingPath('data.secret');
        $this->api('PUT', $h, "attendance-devices/{$d['id']}", $admin, ['kind' => 'palm'])->assertStatus(422);
        $this->assertSame(['attendance_device.created', 'attendance_device.disabled', 'attendance_device.secret_rotated', 'attendance_device.updated'],
            AuditLog::anyInstitution()->where('action', 'like', 'attendance_device.%')->orderBy('action')->pluck('action')->all());

        // only the admin keeps devices; a private batch has no such module
        $this->api('GET', $h, 'attendance-devices', $s['karimUser'])->assertForbidden();
        $pb = $this->makeInstitution('advpb', 'private_batch');
        $this->api('GET', $this->hostOf($pb), 'attendance-devices', $this->makeUser($pb, 'admin'))->assertForbidden()->assertJsonPath('error', 'module_disabled');
    }

    public function test_card_and_device_user_id_mapping(): void
    {
        $s = $this->school('adc');
        $h = $s['host'];
        [$admin, $karim, $mine, $sister] = [$s['admin'], $s['karimUser'], $s['mine'], $s['sister']];
        [$karimId, $member] = Tenancy::as($s['i'], function () use ($s) {
            $s['a']->forceFill(['teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id')])->save();
            return [Teacher::where('user_id', $s['karimUser']->id)->value('id'), StaffMember::create(['name' => 'Guard', 'employee_id' => 'S-9', 'status' => 'active'])];
        });

        // the admin binds anyone; one card is one person's; the same person's card again is fine
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'teacher', 'person_id' => $karimId, 'kind' => 'device_user', 'value' => '17'])->assertCreated()->assertJsonPath('data.person_name', $karim->name);
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'staff', 'person_id' => $member->id, 'kind' => 'rfid', 'value' => 'CARD-G'])->assertCreated()->assertJsonPath('data.person_code', 'S-9');
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_id' => $mine->id, 'kind' => 'rfid', 'value' => 'CARD-G'])->assertStatus(422)->assertJsonPath('error', 'credential_taken');
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'staff', 'person_id' => $member->id, 'kind' => 'rfid', 'value' => 'CARD-G'])->assertCreated();
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_id' => 999999, 'kind' => 'rfid', 'value' => 'Z'])->assertStatus(422);
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_id' => $mine->id, 'kind' => 'fingerprint', 'value' => 'Z'])->assertStatus(422);   // never a template

        // a teacher: students of their own batches only, and sees only those
        $this->api('POST', $h, 'person-credentials', $karim, ['person_type' => 'student', 'person_id' => $mine->id, 'kind' => 'rfid', 'value' => 'CARD-M'])->assertCreated();
        $this->api('POST', $h, 'person-credentials', $karim, ['person_type' => 'student', 'person_id' => $sister->id, 'kind' => 'rfid', 'value' => 'CARD-S'])->assertStatus(422);
        $this->api('POST', $h, 'person-credentials', $karim, ['person_type' => 'teacher', 'person_id' => $karimId, 'kind' => 'rfid', 'value' => 'CARD-K'])->assertStatus(422);
        $this->api('POST', $h, 'person-credentials', $admin, ['person_type' => 'student', 'person_id' => $sister->id, 'kind' => 'rfid', 'value' => 'CARD-S'])->assertCreated();
        $this->assertSame(['CARD-M'], array_column($this->api('GET', $h, 'person-credentials', $karim)->assertOk()->json('data'), 'value'));
        $this->assertCount(4, $this->api('GET', $h, 'person-credentials', $admin)->json('data'));
        $this->assertSame(['CARD-S'], array_column($this->api('GET', $h, "person-credentials?person_type=student&person_id={$sister->id}", $admin)->json('data'), 'value'));

        // staff: the admission key in the selected department, students only
        $s['i']->forceFill(['staff_department_mode' => 'department'])->save();
        $staff = function (string $name, array $keys) use ($s, $admin) {
            $u = User::create(['institution_id' => $s['i']->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'institution_staff', 'is_active' => true]);
            $u->forceFill(['must_change_password' => false])->save();
            $dep = Tenancy::as($s['i'], function () use ($u, $name, $keys, $admin) {
                $svc = app(\App\Services\DepartmentService::class);
                $dep = $svc->create($admin, ['name' => "Dept {$name}"]);
                $m = $svc->addMember($admin, $dep->id, ['user_id' => $u->id]);
                $svc->assignDuties($admin, $m->id, ['duty_ids' => [$svc->createDuty($admin, $dep->id, ['code' => strtoupper($name), 'name' => $name, 'permission_keys' => $keys])->id]]);
                return $dep->id;
            });
            return [$u, $dep];
        };
        $as = function (User $u, int $dep, string $method, string $path, array $body = []) use ($h) {
            $this->app['auth']->forgetGuards();
            return $this->json($method, "http://{$h}/api/v1/{$path}", $body, ['Authorization' => 'Bearer ' . $u->createToken('t')->plainTextToken, 'X-Department-Id' => (string) $dep]);
        };
        [$admitter, $ad] = $staff('Admitter', ['staff.student.store']);
        [$other, $od] = $staff('Clerk', ['staff.online_quiz.read']);
        $as($admitter, $ad, 'POST', 'person-credentials', ['person_type' => 'student', 'person_id' => $s['other']->id, 'kind' => 'qr', 'value' => 'QR-O'])->assertCreated();
        $as($admitter, $ad, 'POST', 'person-credentials', ['person_type' => 'staff', 'person_id' => $member->id, 'kind' => 'qr', 'value' => 'QR-G'])->assertStatus(422);
        $this->assertNotContains('teacher', array_column($as($admitter, $ad, 'GET', 'person-credentials')->assertOk()->json('data'), 'person_type'));
        $as($other, $od, 'GET', 'person-credentials')->assertForbidden();
        $this->api('GET', $h, 'person-credentials', $s['parent'])->assertForbidden();

        // import: all rows or none
        $csv = fn (string $text) => UploadedFile::fake()->createWithContent('cards.csv', $text);
        $this->app['auth']->forgetGuards();
        $sid = fn ($st) => Tenancy::as($s['i'], fn () => \App\Models\Student::find($st->id)->student_id);
        $bad = $this->call('POST', "http://{$h}/api/v1/person-credentials/import", [], [], ['file' => $csv("student_id,value\n{$sid($mine)},CARD-M2\nNOPE,CARD-X\n{$sid($sister)},CARD-M2\n")],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $admin->createToken('t')->plainTextToken, 'HTTP_ACCEPT' => 'application/json'])->assertStatus(422);
        $this->assertSame([3, 4], array_column($bad->json('errors'), 'row'));
        $this->app['auth']->forgetGuards();
        $this->call('POST', "http://{$h}/api/v1/person-credentials/import", [], [], ['file' => $csv("student_id,value,kind\n{$sid($mine)},CARD-M2,\n{$sid($sister)},7,device_user\n")],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $admin->createToken('t')->plainTextToken, 'HTTP_ACCEPT' => 'application/json'])->assertOk()->assertJsonPath('data.imported', 2);
        $this->app['auth']->forgetGuards();
        $this->call('POST', "http://{$h}/api/v1/person-credentials/import", [], [], ['file' => $csv("student_id,value\n{$sid($sister)},CARD-M\n")],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $admin->createToken('t')->plainTextToken, 'HTTP_ACCEPT' => 'application/json'])->assertStatus(422)->assertJsonPath('errors.0.row', 2);   // CARD-M is Mine's
        $this->assertSame(['rfid', 'device_user'], Tenancy::as($s['i'], fn () => PersonCredential::where('person_type', 'student')->whereIn('value', ['CARD-M2', '7'])->orderBy('id')->pluck('kind')->all()));
    }
}
