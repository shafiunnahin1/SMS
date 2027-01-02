<?php

namespace Tests\Feature\Presence;

use App\Jobs\{AnnounceCheckOutJob, SendBellJob};
use App\Models\{AttendanceDevice, AuditLog, DevicePunch, Holiday, Institution, LeaveApplication, LeaveType, MobileDevice, PayrollItem, PayrollRun, PersonCredential, PresenceEvent, PresenceGap, PresenceNetwork, StaffMember, Teacher, TeacherAttendance, User};
use App\Services\Devices\DevicePunchProcessor;
use App\Services\Export\ExportMap;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Log, Queue};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// D383 (1)-(3), (6), (10), (13) WIFI.1: attendance by the institution's Wi-Fi router
class PresenceTest extends TestCase
{
    use RefreshDatabase;

    private const BSSID = 'a4:2b:b0:11:22:33';
    private const DAY = '2026-11-18';   // a Wednesday

    private Institution $i;
    private string $host;
    private User $admin;
    private int $router;
    private string $ip = '203.0.113.9';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->at('08:00');
        $this->i = $this->makeInstitution('wifi-x', 'school');
        $this->host = $this->hostOf($this->i);
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->mode('on');
        $this->router = Tenancy::as($this->i, fn () => PresenceNetwork::create(['bssid' => self::BSSID, 'label' => 'Office', 'registered_by' => $this->admin->id, 'registered_at' => now()])->id);
    }

    private function at(string $time, string $date = self::DAY): void { $this->travelTo(Carbon::parse("{$date} {$time}", 'Asia/Dhaka')->utc()); }

    private function mode(string $mode, array $more = []): void
    {
        $this->i->forceFill(['settings' => array_replace($this->i->fresh()->settings ?? [], ['hr' => ['weekly_holidays' => [5]], 'presence' => ['mode' => $mode, 'teacher_start' => '09:00'] + $more])])->save();
    }

    private function teacher(string $name): array
    {
        return Tenancy::as($this->i, function () use ($name) {
            $u = User::create(['institution_id' => $this->i->id, 'name' => $name, 'email' => Str::slug($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            return [$u, Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-' . $name])];
        });
    }

    private function enroll(User $u, ?string $uuid = null, array $more = ['agreed' => true]): TestResponse
    {
        return $this->api('POST', $this->host, 'presence/phone', $u, ['device_uuid' => $uuid ?? (string) Str::uuid(), 'app_version' => '1.2.0'] + $more);
    }

    private function key(User $u): string { return $this->enroll($u)->assertOk()->json('data.key'); }

    private function phone(string $key, string $path, array $body): TestResponse
    {
        $this->app['auth']->forgetGuards();
        return $this->withServerVariables(['REMOTE_ADDR' => $this->ip])->withHeaders(['Authorization' => "Bearer {$key}"])->postJson("http://{$this->host}/api/v1/{$path}", $body);
    }

    private function event(string $event, string $time, array $more = [], string $date = self::DAY): array
    {
        $at = Carbon::parse("{$date} {$time}", 'Asia/Dhaka');
        return $more + ['id' => (string) Str::uuid(), 'event' => $event, 'source' => 'wifi', 'router_id' => $this->router, 'occurred_at' => $at->toIso8601String(), 'age_seconds' => max(0, now()->getTimestamp() - $at->getTimestamp())];
    }

    private function send(string $key, array ...$events): array
    {
        return $this->phone($key, 'presence/events', ['sent_at' => now()->toIso8601String(), 'events' => $events])->assertOk()->json('data.results.*.status');
    }

    private function row(Teacher $t, string $date = self::DAY): ?array
    {
        $r = Tenancy::as($this->i, fn () => TeacherAttendance::where('teacher_id', $t->id)->whereDate('date', $date)->first());
        return $r ? [$r->status, substr((string) $r->getRawOriginal('check_in'), 0, 5), substr((string) $r->getRawOriginal('check_out'), 0, 5)] : null;
    }

    /** @return array<int, array{0:int,1:string}> who was told what */
    private function told(): array
    {
        return Queue::pushed(SendBellJob::class)->filter(fn ($j) => str_starts_with($this->of($j, 'type'), 'presence_'))->map(fn ($j) => [$this->of($j, 'userIds'), $this->of($j, 'type')])->values()->all();
    }

    private function of(object $job, string $key) { return (fn () => $this->{$key})->call($job); }

    private function settle(): void { $this->artisan('presence:settle')->assertSuccessful(); }

    public function test_a_day_from_the_pocket(): void
    {
        [$u, $t] = $this->teacher('Karim');
        $key = $this->key($u);
        $this->at('08:55');
        $in = $this->event('in', '08:52');
        $this->assertSame(['saved'], $this->send($key, $in));
        $this->assertSame(['duplicate'], $this->send($key, $in));
        $this->assertSame(['present', '08:52', ''], $this->row($t));

        // ten minutes away is no leaving; half an hour is a gap of the day, not its end
        $this->at('12:40');
        $this->send($key, $this->event('out', '11:00'), $this->event('in', '11:10'), $this->event('out', '12:00'), $this->event('in', '12:30'));
        $this->assertSame(['present', '08:52', ''], $this->row($t));
        $this->assertSame([['12:00', '12:30', 'gap', 'auto_counted']], Tenancy::as($this->i, fn () => PresenceGap::all()->map(fn ($g) => [$g->out_at->setTimezone('Asia/Dhaka')->format('H:i'), $g->in_at->setTimezone('Asia/Dhaka')->format('H:i'), $g->kind, $g->status])->all()));

        // the leaving counts at the moment of leaving, once the time away is over
        $this->at('16:16');
        $this->send($key, $this->event('out', '16:01'));
        $this->assertSame(['present', '08:52', ''], $this->row($t));
        $this->at('16:22');
        $this->settle();
        $this->settle();
        $this->assertSame(['present', '08:52', '16:01'], $this->row($t));
        $this->assertSame([[[$u->id], 'presence_in'], [[$u->id], 'presence_out']], $this->told());

        $me = $this->api('GET', $this->host, 'presence/me', $u)->assertOk()->json('data');
        $this->assertSame(['present', '08:52', '16:01', false], array_values($me['row']));
        $this->assertCount(1, $me['gaps']);
    }

    public function test_late_and_no_start_time(): void
    {
        [$a, $ta] = $this->teacher('A');
        [$b, $tb] = $this->teacher('B');
        [$ka, $kb] = [$this->key($a), $this->key($b)];
        $this->at('09:30');
        $this->send($ka, $this->event('in', '09:10'));
        $this->send($kb, $this->event('in', '09:11'));
        $this->assertSame(['present', 'late'], [$this->row($ta)[0], $this->row($tb)[0]]);
        // an earlier event that arrives later puts it right
        $this->send($kb, $this->event('in', '08:50'));
        $this->assertSame(['present', '08:50', ''], $this->row($tb));

        $this->mode('on', ['late_minutes' => 0]);
        $this->i->forceFill(['settings' => array_replace_recursive($this->i->fresh()->settings, ['presence' => ['teacher_start' => null]])])->save();
        [$c, $tc] = $this->teacher('C');
        $this->send($this->key($c), $this->event('in', '09:29'));
        $this->assertSame('present', $this->row($tc)[0]);
    }

    public function test_the_network_goes_down_and_comes_back(): void
    {
        $all = array_map(fn ($n) => $this->teacher($n), ['A', 'B', 'C', 'D']);
        $keys = array_map(fn ($x) => $this->key($x[0]), $all);
        $this->at('09:00');
        foreach ($keys as $k) $this->send($k, $this->event('in', '08:50'));
        $this->at('11:45');
        foreach (array_slice($keys, 0, 3) as $k) $this->send($k, $this->event('out', '11:20'));
        $this->settle();
        $this->assertSame(['', '', ''], array_map(fn ($x) => $this->row($x[1])[2], array_slice($all, 0, 3)), 'not decided yet');
        $this->at('12:00');
        foreach (array_slice($keys, 0, 2) as $k) $this->send($k, $this->event('in', '11:50'));
        $this->at('13:00');
        $this->settle();
        foreach ($all as [, $t]) $this->assertSame(['present', '08:50', ''], $this->row($t));
        $this->assertSame(['network_down'], Tenancy::as($this->i, fn () => PresenceGap::current()->pluck('kind')->unique()->values()->all()));
        $this->assertNotContains('presence_out', array_column($this->told(), 1));

        // nobody comes back within the hour: they went home
        $this->at('16:20');
        foreach ([$keys[0], $keys[1], $keys[3]] as $k) $this->send($k, $this->event('out', '16:00'));
        $this->settle();
        $this->assertSame('', $this->row($all[0][1])[2]);
        $this->at('17:01');
        $this->settle();
        $this->assertSame(['16:00', '16:00', '16:00'], [$this->row($all[0][1])[2], $this->row($all[1][1])[2], $this->row($all[3][1])[2]]);
    }

    public function test_by_hand_leave_holiday_and_approved_pay_win(): void
    {
        [$hand, $th] = $this->teacher('Hand');
        [$leave, $tl] = $this->teacher('Leave');
        [$paid, $tp] = $this->teacher('Paid');
        [$kh, $kl, $kp] = [$this->key($hand), $this->key($leave), $this->key($paid)];
        Tenancy::as($this->i, function () use ($th, $leave, $tp) {
            TeacherAttendance::create(['teacher_id' => $th->id, 'date' => self::DAY, 'status' => 'absent', 'marked_by' => $this->admin->id]);
            $type = LeaveType::create(['name' => 'Casual', 'days_per_year' => 10, 'is_paid' => true]);
            $l = LeaveApplication::create(['user_id' => $leave->id, 'leave_type_id' => $type->id, 'from_date' => self::DAY, 'to_date' => self::DAY, 'total_days' => 1, 'status' => 'approved']);
            AuditLog::record('leave.approved', $l, ['dates' => [self::DAY], 'is_paid' => true]);
            $run = PayrollRun::create(['month' => '2026-11', 'status' => 'approved', 'approved_at' => now()]);
            PayrollItem::create(['run_id' => $run->id, 'payee_type' => 'teacher', 'payee_id' => $tp->id, 'days_in_month' => 30, 'breakdown' => []]);
        });
        $this->at('09:00');
        $this->assertSame(['saved'], $this->send($kh, $this->event('in', '08:50')));
        $this->assertSame(['not_working_day'], $this->send($kl, $this->event('in', '08:50')));
        $this->assertSame(['saved'], $this->send($kp, $this->event('in', '08:50')));
        $this->assertSame([['absent', '', ''], null, null], [$this->row($th), $this->row($tl), $this->row($tp)]);
        $this->assertSame([$paid->id], $this->api('GET', $this->host, 'presence/review', $this->admin)->assertOk()->json('data.payroll.*.user_id'));

        // the hand entry of that month is refused too, for this person only
        $save = fn (Teacher $t, string $status) => $this->api('POST', $this->host, 'teacher-attendance', $this->admin, ['date' => self::DAY, 'records' => [['teacher_id' => $t->id, 'status' => $status]]]);
        $save($tp, 'present')->assertStatus(422);
        $save($th, 'present')->assertOk();

        Tenancy::as($this->i, fn () => Holiday::create(['title' => 'H', 'date' => '2026-11-19']));
        $this->at('09:00', '2026-11-19');
        $this->assertSame(['not_working_day'], $this->send($kh, $this->event('in', '08:50', [], '2026-11-19')));
        $this->at('09:00', '2026-11-20');   // Friday, the weekly holiday
        $this->assertSame(['not_working_day'], $this->send($kh, $this->event('in', '08:50', [], '2026-11-20')));
        $this->assertNotContains('presence_in', array_column($this->told(), 1));
    }

    public function test_the_clock_of_the_phone(): void
    {
        [$u, $t] = $this->teacher('Clock');
        $key = $this->key($u);
        $this->at('10:00');
        // a changed clock does not matter while the phone's own counter runs
        $this->assertSame(['saved'], $this->send($key, ['occurred_at' => '2026-11-18T08:00:00+06:00', 'age_seconds' => 600] + $this->event('in', '08:00')));
        $this->assertSame('09:50', $this->row($t)[1]);
        // after a restart the clock is used, and a wrong one goes to the admin
        [$w, $tw] = $this->teacher('Wrong');
        $kw = $this->key($w);
        $body = fn (string $sent) => ['sent_at' => $sent, 'events' => [['age_seconds' => null, 'occurred_at' => '2026-11-18T08:10:00+06:00'] + $this->event('in', '08:10')]];
        $this->assertSame('review', $this->phone($kw, 'presence/events', $body('2026-11-18T08:20:00+06:00'))->assertOk()->json('data.results.0.status'));
        $this->assertNull($this->row($tw));
        $this->assertSame([$w->id], $this->api('GET', $this->host, 'presence/review', $this->admin)->json('data.clock.*.user_id'));
        $this->assertSame('saved', $this->phone($kw, 'presence/events', $body('2026-11-18T10:00:00+06:00'))->json('data.results.0.status'));
        $this->assertSame('08:10', $this->row($tw)[1]);
        // yesterday's leaving arrives today: the row is filled, nobody is told
        $this->at('16:20', '2026-11-19');
        $this->assertSame(['too_old'], $this->send($key, ['age_seconds' => 9 * 86400] + $this->event('out', '16:00')));
        $before = count($this->told());
        $this->assertSame(['saved'], $this->send($key, $this->event('out', '16:00')));
        $this->at('16:26', '2026-11-19');
        $this->settle();
        $this->assertSame(['late', '09:50', '16:00'], $this->row($t));
        $this->assertCount($before, $this->told());
    }

    public function test_the_key_and_what_it_opens(): void
    {
        [$u] = $this->teacher('Key');
        $key = $this->key($u);
        $body = ['sent_at' => now()->toIso8601String(), 'events' => [$this->event('in', '07:59')]];
        $this->phone('wrong', 'presence/events', $body)->assertUnauthorized();
        $this->phone($key, 'presence/status', ['permission' => 'always', 'location' => true])->assertOk()->assertJsonPath('data.mode', 'on');
        foreach (['presence/me', 'auth/me', 'notifications', 'presence/settings', 'teacher-attendance'] as $path) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$key}"])->getJson("http://{$this->host}/api/v1/{$path}")->assertUnauthorized();
        }
        // another institution does not know it
        $far = $this->makeInstitution('wifi-far', 'school');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$key}"])->postJson('http://' . $this->hostOf($far) . '/api/v1/presence/events', $body)->assertUnauthorized();
        // no address of a Wi-Fi is taken from a phone, at any depth
        Log::spy();
        foreach ([['bssid' => self::BSSID] + $body, ['events' => [['BSSID' => self::BSSID] + $body['events'][0]]] + $body] as $bad) {
            $this->assertStringNotContainsString(self::BSSID, $this->phone($key, 'presence/events', $bad)->assertStatus(422)->getContent());
        }
        Log::shouldNotHaveReceived('info');
        $this->assertSame(['unknown_router'], $this->send($key, ['router_id' => 999999] + $this->event('in', '07:59')));

        $row = fn () => Tenancy::as($this->i, fn () => MobileDevice::where('user_id', $u->id)->first());
        $this->assertSame([hash('sha256', $key), 'always', true], [$row()->attendance_key_hash, $row()->attendance_permission, $row()->attendance_location_on]);
        $this->assertArrayNotHasKey('attendance_key_hash', $row()->toArray());
        $this->assertContains('mobile_devices.attendance_key_hash', app(ExportMap::class)->nulledColumns('backup', true));

        // a new password, a closed account and the admin's word each end it; the approval outlives the password
        $u->fresh()->forceFill(['password' => 'Other@12345'])->save();
        $this->phone($key, 'presence/events', $body)->assertUnauthorized();
        $key = $this->enroll($u->fresh(), $row()->device_uuid, [])->assertOk()->assertJsonPath('data.status', 'approved')->json('data.key');
        $u->fresh()->forceFill(['is_active' => false])->save();
        $this->phone($key, 'presence/events', $body)->assertUnauthorized();
        $u->fresh()->forceFill(['is_active' => true])->save();
        $key = $this->enroll($u->fresh(), $row()->device_uuid, [])->json('data.key');
        $this->api('POST', $this->host, "presence/phones/{$row()->id}/decision", $this->admin, ['decision' => 'revoke'])->assertOk();
        $this->phone($key, 'presence/events', $body)->assertUnauthorized();
        $this->assertArrayNotHasKey('key', $this->enroll($u->fresh(), $row()->device_uuid)->assertOk()->assertJsonPath('data.status', 'revoked')->json('data'));
    }

    public function test_one_phone_for_one_person(): void
    {
        [$a] = $this->teacher('A');
        [$b] = $this->teacher('B');
        [$one, $two] = [(string) Str::uuid(), (string) Str::uuid()];
        $this->enroll($a, $one, [])->assertStatus(422)->assertJsonPath('error', 'presence_consent_needed');
        $d = $this->enroll($a, $one)->assertOk()->assertJsonPath('data.status', 'approved')->json('data');
        $this->assertSame([['id' => $this->router, 'hash' => hash_hmac('sha256', self::BSSID, $d['salt'])]], $d['routers']);
        $this->enroll($b, $one)->assertStatus(409)->assertJsonPath('error', 'presence_phone_taken');
        $this->assertSame(1, AuditLog::anyInstitution()->where('action', 'consent.presence.acknowledged')->count());

        $this->assertArrayNotHasKey('key', $this->enroll($a, $two)->assertOk()->assertJsonPath('data.status', 'pending')->json('data'));
        $list = $this->api('GET', $this->host, 'presence/phones', $this->admin)->assertOk()->json('data');
        $this->assertSame(['pending', 'approved'], array_column($list, 'status'));
        $this->api('POST', $this->host, "presence/phones/{$list[0]['id']}/decision", $a, ['decision' => 'approve'])->assertForbidden();
        $this->api('POST', $this->host, "presence/phones/{$list[0]['id']}/decision", $this->admin, ['decision' => 'approve'])->assertOk();
        $this->phone($d['key'], 'presence/status', ['permission' => 'always', 'location' => true])->assertUnauthorized();
        $this->assertNotNull($this->enroll($a, $two)->json('data.key'));
        $this->enroll($a, $one)->assertJsonPath('data.status', 'replaced');

        // nobody without a teacher or staff record; staff with one do
        foreach (['student', 'parent'] as $role) $this->enroll($this->makeUser($this->i, $role))->assertForbidden();
        $this->enroll($this->admin)->assertForbidden()->assertJsonPath('error', 'presence_not_staff');
        $this->api('GET', $this->host, 'presence/me', $this->admin)->assertOk()->assertJsonPath('data', null);
        $acc = $this->makeUser($this->i, 'accountant');
        $this->enroll($acc)->assertForbidden();
        Tenancy::as($this->i, fn () => StaffMember::create(['user_id' => $acc->id, 'name' => 'Acc', 'employee_id' => 'S-1', 'status' => 'active']));
        $this->enroll($acc)->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_trial_and_switching_on(): void
    {
        [$u, $t] = $this->teacher('Trial');
        $key = $this->key($u);
        $this->mode('trial');
        $this->at('09:20');
        $this->send($key, $this->event('in', '09:15'));
        $this->assertNull($this->row($t));
        $this->assertSame([], $this->told());
        $day = collect($this->api('GET', $this->host, 'presence/days?date=' . self::DAY, $this->admin)->assertOk()->json('data.people'))->firstWhere('user_id', $u->id);
        $this->assertSame(['09:15', true, null], [$day['check_in'], $day['late'], $day['row']]);
        $this->api('GET', $this->host, 'presence/days', $u)->assertForbidden();

        $this->mode('off');
        $this->assertSame(['off'], $this->send($key, $this->event('in', '09:16')));

        $new = $this->makeInstitution('wifi-new', 'school');
        $h = $this->hostOf($new);
        $boss = $this->makeUser($new, 'admin');
        $this->api('PUT', $h, 'presence/settings', $boss, ['mode' => 'trial'])->assertOk();
        $this->assertCount(3, $this->api('PUT', $h, 'presence/settings', $boss, ['mode' => 'on'])->assertStatus(422)->json('errors.mode'));
        foreach (['02:00:00:00:00:00', 'a4:2b:b0:11:22', 'xx'] as $bad) $this->api('POST', $h, 'presence/networks', $boss, ['bssid' => $bad])->assertStatus(422);
        $id = $this->api('POST', $h, 'presence/networks', $boss, ['bssid' => 'A4-2B-B0-11-22-33', 'ssid' => 'IPS'])->assertCreated()->assertJsonPath('data.bssid', self::BSSID)->json('data.id');
        $this->api('POST', $h, 'presence/networks', $boss, ['bssid' => self::BSSID])->assertStatus(422);
        $this->api('POST', $h, "presence/networks/{$id}/revoke", $boss)->assertOk();
        $this->api('POST', $h, 'presence/networks', $boss, ['bssid' => self::BSSID])->assertCreated()->assertJsonPath('data.id', $id);
        $this->api('PUT', $h, 'presence/settings', $boss, ['mode' => 'on', 'teacher_start' => '09:00', 'weekly_holidays' => [5]])->assertOk()->assertJsonPath('data.missing', []);
        $this->assertSame([5], data_get($new->fresh()->settings, 'hr.weekly_holidays'));
    }

    public function test_the_public_address_of_a_router(): void
    {
        [$u] = $this->teacher('Net');
        $key = $this->key($u);
        $net = fn () => Tenancy::as($this->i, fn () => PresenceNetwork::find($this->router)->only(['last_ipv4', 'last_ipv6']));
        $this->ip = '172.18.0.5';
        $this->assertSame(['seen'], $this->send($key, $this->event('seen', '08:00')));
        $this->assertSame([null, null], array_values($net()));
        $this->ip = '8.8.8.8';
        $this->send($key, $this->event('out', '07:59'), $this->event('in', '07:40'));   // on mobile data, and an old event
        $this->assertSame([null, null], array_values($net()));
        $this->send($key, $this->event('seen', '08:00'));
        $this->ip = '2001:4860:4860::8888';
        $this->send($key, $this->event('in', '08:00'));
        $this->assertSame(['8.8.8.8', '2001:4860:4860::8888'], array_values($net()));
        $this->assertArrayNotHasKey('last_ipv4', $this->api('GET', $this->host, 'presence/networks', $this->admin)->json('data.0'));
    }

    public function test_the_device_and_the_hand_tell_the_person_too(): void
    {
        [$u, $t] = $this->teacher('Dev');
        [$v, $tv] = $this->teacher('Other');
        $this->at('16:00');
        Tenancy::as($this->i, function () use ($t) {
            $dev = AttendanceDevice::create(['name' => 'Gate', 'key_id' => 'dev_w', 'secret' => 's', 'utc_offset_minutes' => 360]);
            PersonCredential::create(['person_type' => 'teacher', 'person_id' => $t->id, 'kind' => 'rfid', 'value' => 'K']);
            foreach (['02:45:00', '09:30:00'] as $utc) DevicePunch::create(['device_id' => $dev->id, 'credential_value' => 'K', 'punched_at' => self::DAY . " {$utc}", 'direction' => 'auto', 'status' => 'pending']);
            app(DevicePunchProcessor::class)->processPending();
        });
        $this->assertSame([[[$u->id], 'presence_in']], $this->told());
        Queue::assertPushed(AnnounceCheckOutJob::class, 1);
        $job = Queue::pushed(AnnounceCheckOutJob::class)->first();
        Tenancy::as($this->i, fn () => app()->call([$job, 'handle']));
        $this->assertSame([[$u->id], 'presence_out'], $this->told()[1]);
        // the router joins the row of the device: the earlier arrival stays, the later leaving counts
        $this->at('17:00');
        $this->send($this->key($u), $this->event('in', '09:00'), $this->event('out', '16:10'));
        $this->at('17:06');
        $this->settle();
        $this->assertSame(['present', '08:45', '16:10'], $this->row($t));

        // the whole list saved: only the changed person is told, and the untouched row stays the router's
        $save = fn () => $this->api('POST', $this->host, 'teacher-attendance', $this->admin, ['date' => self::DAY, 'records' => [
            ['teacher_id' => $t->id, 'status' => 'present', 'check_in' => '08:45', 'check_out' => '16:10'], ['teacher_id' => $tv->id, 'status' => 'late', 'check_in' => '09:40']]])->assertOk();
        $before = count($this->told());
        $save();
        $save();
        $this->assertSame([[[$v->id], 'presence_edited']], array_slice($this->told(), $before));
        $this->assertNull(Tenancy::as($this->i, fn () => TeacherAttendance::where('teacher_id', $t->id)->value('marked_by')));
    }

    public function test_review_list_gap_decision_and_pruning(): void
    {
        [$a] = $this->teacher('A');
        [$b] = $this->teacher('B');
        $this->at('08:00', '2026-11-01');
        [$ka, $kb] = [$this->key($a), $this->key($b)];
        foreach (['01', '02', '03', '04', '05'] as $d) {
            $this->at('17:00', "2026-11-{$d}");
            $this->send($ka, $this->event('in', '08:50:00', [], "2026-11-{$d}"), $this->event('out', '12:00', [], "2026-11-{$d}"), $this->event('in', '13:00', [], "2026-11-{$d}"), $this->event('out', '16:00:00', [], "2026-11-{$d}"));
            $this->send($kb, $this->event('in', '08:50:10', [], "2026-11-{$d}"), $this->event('out', '16:00:09', [], "2026-11-{$d}"));
        }
        $this->at('10:00', '2026-11-07');   // Saturday; the last working day is Thursday the 5th
        $r = $this->api('GET', $this->host, 'presence/review', $this->admin)->assertOk()->json('data');
        $this->assertSame([[$a->id, $b->id]], array_column($r['together'], 'user_ids'));
        $this->assertSame([], $r['silent']);
        $this->at('10:00', '2026-11-09');
        $this->assertCount(2, $this->api('GET', $this->host, 'presence/review', $this->admin)->json('data.silent'));

        $gap = $this->api('GET', $this->host, 'presence/gaps?date=2026-11-05', $this->admin)->assertOk()->json('data.0');
        $this->api('POST', $this->host, "presence/gaps/{$gap['id']}/decision", $this->admin, ['decision' => 'reject', 'note' => 'x'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->api('POST', $this->host, "presence/gaps/{$gap['id']}/decision", $this->admin, ['decision' => 'approve'])->assertStatus(409);
        $this->assertSame(['rejected'], $this->api('GET', $this->host, 'presence/gaps?date=2026-11-05', $this->admin)->json('data.*.status'));

        $this->at('10:00', '2027-11-05');
        $this->artisan('presence:prune')->assertSuccessful();
        $this->assertSame(6, Tenancy::as($this->i, fn () => PresenceEvent::count()));
    }
}
