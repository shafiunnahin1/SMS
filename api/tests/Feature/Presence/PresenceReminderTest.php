<?php

namespace Tests\Feature\Presence;

use App\Jobs\SendPushJob;
use App\Models\{Institution, MobileDevice, PresenceNetwork, StaffMember, Teacher, TeacherAttendance, User};
use App\Services\Push\{FcmClient, Push};
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Http, Queue};
use Illuminate\Support\Str;
use Tests\TestCase;

// D383 (4), (13) WIFI.2: the reminder about a phone that is off or silent, and "I give attendance by hand"
class PresenceReminderTest extends TestCase
{
    use RefreshDatabase;

    private Institution $i;
    private string $host;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['services.fcm.project_id' => 'p', 'services.fcm.credentials' => __FILE__]);   // any file: nothing is sent, the queue is a fake
        $this->at('08:30', '2026-11-18');
        $this->i = $this->makeInstitution('wifi-r', 'school');
        $this->host = $this->hostOf($this->i);
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->mode('on');
        Tenancy::as($this->i, fn () => PresenceNetwork::create(['bssid' => 'a4:2b:b0:11:22:33', 'registered_by' => $this->admin->id, 'registered_at' => now()]));
    }

    private function at(string $time, string $date): void { $this->travelTo(Carbon::parse("{$date} {$time}", 'Asia/Dhaka')->utc()); }

    private function mode(string $mode): void
    {
        $this->i->forceFill(['settings' => array_replace($this->i->fresh()->settings ?? [], ['hr' => ['weekly_holidays' => [5]], 'presence' => ['mode' => $mode, 'teacher_start' => '09:00']])])->save();
    }

    private function teacher(string $name, array $phone = []): User
    {
        return Tenancy::as($this->i, function () use ($name, $phone) {
            $u = User::create(['institution_id' => $this->i->id, 'name' => $name, 'email' => Str::slug($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            Teacher::create(['user_id' => $u->id, 'employee_id' => "T-{$name}"]);
            $p = MobileDevice::create(['user_id' => $u->id, 'device_uuid' => (string) Str::uuid(), 'platform' => 'android', 'app_version' => '1.2.0', 'last_seen_at' => now()]);
            $p->forceFill($phone + ['attendance_status' => 'approved', 'attendance_status_at' => now()->subDays(20), 'attendance_seen_at' => now(), 'attendance_permission' => 'denied', 'attendance_location_on' => true, 'push_token' => "tok-{$name}"])->save();
            return $u;
        });
    }

    /** @return array<int, string> user id => type of the pushes since the last look */
    private function pushed(): array
    {
        $this->artisan('presence:remind')->assertSuccessful();
        $out = Queue::pushed(SendPushJob::class)->mapWithKeys(fn ($j) => [$j->userId => $j->type])->all();
        Queue::fake();
        return $out;
    }

    public function test_who_is_told_and_when(): void
    {
        $off = $this->teacher('Off');
        $gps = $this->teacher('Gps', ['attendance_permission' => 'always', 'attendance_location_on' => false]);
        $silent = $this->teacher('Silent', ['attendance_permission' => 'always', 'attendance_seen_at' => now()->subDays(3)]);
        $this->teacher('Fine', ['attendance_permission' => 'always']);
        $this->teacher('New', ['attendance_permission' => null, 'attendance_location_on' => null]);     // has not told its state yet
        $this->teacher('Waiting', ['attendance_status' => 'pending']);
        $hand = $this->teacher('Hand');
        $this->api('PUT', $this->host, 'presence/by-hand', $hand, ['on' => true])->assertOk()->assertJsonPath('data.by_hand', true);
        $done = $this->teacher('Done');
        Tenancy::as($this->i, fn () => TeacherAttendance::create(['teacher_id' => Teacher::where('user_id', $done->id)->value('id'), 'date' => '2026-11-18', 'status' => 'present', 'check_in' => '08:10:00']));

        $this->at('08:29', '2026-11-18');
        $this->assertSame([], $this->pushed());                                          // half an hour before 9:00, not earlier
        $this->at('08:30', '2026-11-18');
        $this->assertSame([$off->id => 'presence_off', $gps->id => 'presence_off', $silent->id => 'presence_silent'], $this->pushed());
        $this->at('08:35', '2026-11-18');
        $this->assertSame([], $this->pushed());                                          // once a day
        $first = $off->notifications()->sole();
        $first->markAsRead();

        $this->at('08:30', '2026-11-20');                                                // Friday, the weekly holiday
        $this->assertSame([], $this->pushed());
        $this->at('09:31', '2026-11-19');
        $this->assertSame([], $this->pushed());                                          // too late for that day
        $this->at('08:40', '2026-11-19');
        $this->assertArrayHasKey($off->id, $this->pushed());
        $again = $off->notifications()->sole();                                          // the same one row, new again
        $this->assertSame([$first->id, null], [$again->id, $again->read_at]);

        $this->mode('trial');
        $this->at('08:40', '2026-11-21');
        $this->assertSame([], $this->pushed());
    }

    public function test_only_the_attendance_phone_and_without_a_text_of_its_own(): void
    {
        $u = $this->teacher('Two');
        Tenancy::as($this->i, fn () => MobileDevice::create(['user_id' => $u->id, 'device_uuid' => (string) Str::uuid(), 'platform' => 'web', 'app_version' => 'web', 'last_seen_at' => now()])->forceFill(['push_token' => 'browser'])->save());
        $this->artisan('presence:remind')->assertSuccessful();
        $job = Queue::pushed(SendPushJob::class)->sole();
        Http::fake(['https://fcm.googleapis.com/*' => Http::response(['name' => 'x'])]);
        Cache::put('fcm:access:' . sha1((string) config('services.fcm.credentials')), 'access', 600);
        Tenancy::as($this->i, fn () => $job->handle(app(FcmClient::class), app(Push::class), app(\App\Services\SmsService::class)));
        Http::assertSentCount(1);
        Http::assertSent(function ($r) {
            $m = $r['message'];
            return $m['token'] === 'tok-Two' && !isset($m['notification']) && $m['android'] === ['priority' => 'HIGH'] && $m['data']['type'] === 'presence_off';
        });
    }

    public function test_by_hand_is_the_persons_own_and_the_admin_sees_it(): void
    {
        $u = $this->teacher('Hand');
        $u->forceFill(['notification_preferences' => ['push' => false]])->save();
        $this->api('PUT', $this->host, 'presence/by-hand', $u, [])->assertStatus(422);
        $this->api('PUT', $this->host, 'presence/by-hand', $u, ['on' => true])->assertOk();
        $this->assertSame(['push' => false, 'presence_by_hand' => true], $u->fresh()->notification_preferences);
        $this->api('GET', $this->host, 'presence/me', $u)->assertOk()->assertJsonPath('data.by_hand', true);
        $this->api('PUT', $this->host, 'presence/by-hand', $this->admin, ['on' => true])->assertStatus(403)->assertJsonPath('error', 'presence_not_staff');
        $row = collect($this->api('GET', $this->host, 'presence/days', $this->admin)->assertOk()->json('data.people'))->firstWhere('user_id', $u->id);
        $this->assertSame([true, 'off'], [$row['by_hand'], $row['phone']]);
        $this->api('PUT', $this->host, 'presence/by-hand', $u, ['on' => false])->assertOk();
        $this->assertFalse($this->api('GET', $this->host, 'presence/me', $u)->json('data.by_hand'));
    }

    public function test_the_settings_page_knows_staff_without_a_login(): void
    {
        $this->api('GET', $this->host, 'presence/settings', $this->admin)->assertOk()->assertJsonPath('data.staff', 0);
        Tenancy::as($this->i, fn () => StaffMember::create(['name' => 'Peon', 'employee_id' => 'S-1', 'designation' => 'Peon', 'joining_date' => '2026-01-01', 'status' => 'active']));
        $this->api('GET', $this->host, 'presence/settings', $this->admin)->assertJsonPath('data.staff', 1)->assertJsonPath('data.staff_without_login', 1);
    }
}
