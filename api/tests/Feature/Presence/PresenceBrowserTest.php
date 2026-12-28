<?php

namespace Tests\Feature\Presence;

use App\Jobs\SendBellJob;
use App\Models\{Holiday, Institution, MobileDevice, PageGuide, PresenceEvent, PresenceNetwork, Teacher, TeacherAttendance, User};
use App\Services\Presence\{PresenceBrowser, PresencePhones, PresenceReview};
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// D383 (3), (5) WIFI.3: attendance from the browser of an iPhone, by the button and only at the school
class PresenceBrowserTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-11-18';   // a Wednesday
    private const SCHOOL = '203.0.113.9';

    private Institution $i;
    private string $host;
    private User $admin;
    private PresenceNetwork $router;
    private string $ip = self::SCHOOL;
    /** user id => the secret this person's browser keeps */
    private array $jar = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->at('08:50');
        $this->i = $this->makeInstitution('web-x', 'school');
        $this->host = $this->hostOf($this->i);
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->settings();
        $this->router = Tenancy::as($this->i, fn () => PresenceNetwork::create(['bssid' => 'a4:2b:b0:11:22:33', 'registered_by' => $this->admin->id, 'registered_at' => now()]));
        $this->heard(['last_ipv4' => self::SCHOOL]);
    }

    private function at(string $time): void { $this->travelTo(Carbon::parse(self::DAY . " {$time}", 'Asia/Dhaka')->utc()); }

    private function settings(array $more = []): void
    {
        $this->i->forceFill(['settings' => ['hr' => ['weekly_holidays' => [5]], 'presence' => $more + ['mode' => 'on', 'teacher_start' => '09:00', 'browser' => true]]])->save();
    }

    /** what the phones on the router showed just now */
    private function heard(array $f): void
    {
        foreach ($f as $k => $v) $f["{$k}_at"] = now();
        Tenancy::as($this->i, fn () => $this->router->forceFill($f)->save());
    }

    private function teacher(string $name): array
    {
        return Tenancy::as($this->i, function () use ($name) {
            $u = User::create(['institution_id' => $this->i->id, 'name' => $name, 'email' => Str::slug($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            return [$u, Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-' . $name])];
        });
    }

    /** $from: the browser of another person */
    private function web(string $method, User $u, string $path, array $body = [], ?User $from = null): TestResponse
    {
        $secret = $this->jar[($from ?? $u)->id] ?? null;
        $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => $this->ip]);
        $this->unencryptedCookies = $secret ? [PresenceBrowser::COOKIE => $secret] : [];
        $res = $this->api($method, $this->host, $path, $u, $body);
        if ($c = $res->getCookie(PresenceBrowser::COOKIE, false)) $this->jar[($from ?? $u)->id] = $c->getValue();
        return $res;
    }

    private function start(User $u): string { return $this->web('POST', $u, 'presence/browser', ['agreed' => true])->assertOk()->json('data.status'); }

    private function mark(User $u, string $event = 'in', ?User $from = null): TestResponse { return $this->web('POST', $u, 'presence/browser/mark', ['event' => $event], $from); }

    private function row(Teacher $t): ?array
    {
        $r = Tenancy::as($this->i, fn () => TeacherAttendance::where('teacher_id', $t->id)->whereDate('date', self::DAY)->first());
        return $r ? [$r->status, substr((string) $r->getRawOriginal('check_in'), 0, 5), substr((string) $r->getRawOriginal('check_out'), 0, 5), $r->note] : null;
    }

    private function events(): int { return Tenancy::as($this->i, fn () => PresenceEvent::count()); }

    public function test_check_in_and_out_by_the_button(): void
    {
        [$u, $t] = $this->teacher('Karim');
        $this->assertSame(['status' => null], $this->web('GET', $u, 'presence/me')->json('data.browser'));
        $this->web('POST', $u, 'presence/browser')->assertJsonValidationErrors('agreed');
        $this->web('POST', $u, 'presence/browser', ['agreed' => false])->assertStatus(422)->assertJsonPath('error', 'presence_consent_needed');
        $res = $this->web('POST', $u, 'presence/browser', ['agreed' => true])->assertOk()->assertExactJson(['success' => true, 'data' => ['status' => 'approved']]);
        $c = $res->getCookie(PresenceBrowser::COOKIE, false);
        $this->assertSame([true, 'lax', null, '/api'], [$c->isHttpOnly(), $c->getSameSite(), $c->getDomain(), $c->getPath()]);
        $this->assertSame(1, Tenancy::as($this->i, fn () => MobileDevice::where('attendance_key_hash', hash('sha256', $c->getValue()))->where('platform', 'web')->count()));
        $this->assertSame('approved', $this->start($u), 'again: the same browser');
        $this->assertSame(1, Tenancy::as($this->i, fn () => MobileDevice::count()));

        $this->mark($u, 'out')->assertStatus(422)->assertJsonPath('error', 'presence_not_in_yet');
        $this->mark($u)->assertOk();
        $this->assertSame(['present', '08:50', '', 'browser'], $this->row($t));
        $this->at('16:05');
        $this->mark($u, 'out')->assertStatus(422)->assertJsonPath('error', 'presence_not_school');   // the address is hours old
        $this->heard(['last_ipv4' => self::SCHOOL]);
        $this->mark($u, 'out')->assertOk();
        $this->assertSame(['present', '08:50', '16:05', 'browser'], $this->row($t), 'at once, nothing to wait for');
        $this->assertSame(2, Queue::pushed(SendBellJob::class)->count());

        $me = $this->web('GET', $u, 'presence/me')->json('data');
        $this->assertSame([['status' => 'approved'], []], [$me['browser'], $me['phones']]);
        $day = $this->web('GET', $this->admin, 'presence/days?date=' . self::DAY)->json('data.people.0');
        $this->assertSame(['browser', 'browser'], [$day['source'], $day['phone']]);
        $this->assertStringNotContainsString(self::SCHOOL, $this->web('GET', $this->admin, 'presence/settings')->getContent());
    }

    public function test_only_from_the_fresh_address_of_the_school(): void
    {
        [$u] = $this->teacher('Karim');
        $this->start($u);
        $refused = function (string $ip) use ($u) {
            $this->ip = $ip;
            $this->mark($u)->assertStatus(422)->assertJsonPath('error', 'presence_not_school');
        };
        $refused('203.0.113.10');
        $refused('2400:1a00:b1:2::7');                                   // the school is known by IPv4 only so far
        $this->heard(['last_ipv6' => '2400:1a00:b1:2::1']);
        $refused('2400:1a00:b1:3::7');
        // a container's address says nothing, even when it was stored
        $this->heard(['last_ipv4' => '172.18.0.1']);
        $refused('172.18.0.1');
        $this->assertSame(0, $this->events());
        $this->ip = '2400:1a00:b1:2:9:8:7:6';
        $this->assertTrue($this->web('GET', $this->admin, 'presence/settings')->json('data.browser_check.here'));
        $this->mark($u)->assertOk();
        $this->assertSame(1, $this->events());

        $this->heard(['last_ipv4' => self::SCHOOL]);
        $this->ip = self::SCHOOL;
        $this->travel(15)->minutes();
        $this->mark($u)->assertOk();
        $this->travel(1)->minutes();
        $refused(self::SCHOOL);
        $this->heard(['last_ipv4' => self::SCHOOL]);
        Tenancy::as($this->i, fn () => $this->router->forceFill(['revoked_at' => now()])->save());
        $refused(self::SCHOOL);
    }

    public function test_only_the_approved_browser_of_that_person(): void
    {
        [$a, $ta] = $this->teacher('A');
        [$b] = $this->teacher('B');
        $this->mark($a)->assertStatus(409)->assertJsonPath('error', 'presence_browser_unknown');
        $this->start($a);
        // B in the browser of A
        $this->mark($b, 'in', $a)->assertStatus(409)->assertJsonPath('error', 'presence_browser_unknown');
        $this->web('POST', $b, 'presence/browser', ['agreed' => true], $a)->assertStatus(409)->assertJsonPath('error', 'presence_phone_taken');

        // a second browser of A waits for the admin; asking once more from a third one is still one waiting
        $first = $this->jar[$a->id];
        unset($this->jar[$a->id]);
        $this->assertSame('pending', $this->start($a));
        unset($this->jar[$a->id]);
        $this->assertSame('pending', $this->start($a));
        $this->mark($a)->assertStatus(409);
        $waiting = collect($this->web('GET', $this->admin, 'presence/phones')->json('data'))->where('status', 'pending');
        $this->assertCount(1, $waiting);
        $this->assertTrue($waiting->first()['browser']);
        $this->web('POST', $this->admin, "presence/phones/{$waiting->first()['id']}/decision", ['decision' => 'approve'])->assertOk();
        $this->mark($a)->assertOk();
        $this->assertSame('08:50', $this->row($ta)[1]);
        $third = $this->jar[$a->id];
        $this->jar[$a->id] = $first;
        $this->assertSame('replaced', $this->web('GET', $a, 'presence/me')->json('data.browser.status'));
        $this->mark($a)->assertStatus(409);

        // a new password leaves the browser as it is (it needs the login anyway); a cancelled one is over
        $this->jar[$a->id] = $third;
        Tenancy::as($this->i, fn () => $a->fresh()->update(['password' => 'Other@12345']));
        $this->mark($a)->assertOk();
        $this->web('POST', $this->admin, "presence/phones/{$waiting->first()['id']}/decision", ['decision' => 'revoke'])->assertOk();
        $this->mark($a)->assertStatus(409);
        $this->assertSame('revoked', $this->start($a), 'the same browser does not come back by itself');
    }

    public function test_the_secret_of_a_browser_is_no_attendance_key_and_works_in_no_other_institution(): void
    {
        [$u] = $this->teacher('Karim');
        $this->start($u);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->jar[$u->id]])->postJson("http://{$this->host}/api/v1/presence/status", ['permission' => 'always', 'location' => true])->assertStatus(401);
        $this->flushHeaders();
        $other = $this->makeInstitution('web-y', 'school');
        $this->assertNull(Tenancy::as($other, fn () => app(PresenceBrowser::class)->status($u, $this->jar[$u->id])));
    }

    public function test_when_it_is_off_on_a_holiday_in_the_trial_and_for_others(): void
    {
        [$u, $t] = $this->teacher('Karim');
        $this->start($u);
        foreach ([['browser' => false], ['mode' => 'off']] as $off) {
            $this->settings($off);
            $this->mark($u)->assertStatus(409)->assertJsonPath('error', 'presence_browser_off');
            $this->web('POST', $u, 'presence/browser', ['agreed' => true])->assertStatus(409);
            $this->assertNull($this->web('GET', $u, 'presence/me')->json('data.browser'));
        }
        $this->settings(['mode' => 'trial']);
        $this->mark($u)->assertOk();
        $this->assertNull($this->row($t));
        $this->assertSame('08:50', $this->web('GET', $this->admin, 'presence/days?date=' . self::DAY)->json('data.people.0.check_in'));
        $this->settings();
        Tenancy::as($this->i, fn () => Holiday::create(['title' => 'X', 'date' => self::DAY, 'type' => 'public']));
        $this->mark($u)->assertStatus(422)->assertJsonPath('error', 'presence_day_off');
        $this->web('POST', $this->admin, 'presence/browser', ['agreed' => true])->assertForbidden();   // an admin without a teacher or staff record
        $student = $this->makeUser($this->i, 'student');
        $this->mark($student)->assertForbidden();
    }

    public function test_a_browser_is_no_silent_phone_and_says_nothing_about_the_network(): void
    {
        [$u] = $this->teacher('Karim');
        $this->start($u);
        $this->assertSame(0, Tenancy::as($this->i, function () use ($u) {
            MobileDevice::where('user_id', $u->id)->update(['attendance_status_at' => now()->subDays(9), 'attendance_seen_at' => now()->subDays(9)]);
            return count(app(PresenceReview::class)->all()['silent']);
        }));
        // three phones leave together and come back: the network, although four people came by the browser
        $phones = [];
        foreach (['P', 'Q', 'R'] as $n) $phones[] = $this->teacher($n)[0]->id;
        $web = [];
        foreach (['S', 'T', 'U', 'V'] as $n) $web[] = $this->teacher($n)[0]->id;
        $gaps = Tenancy::as($this->i, function () use ($phones, $web) {
            $put = fn ($id, $event, $time, $source) => PresenceEvent::create(['user_id' => $id, 'event' => $event, 'occurred_at' => Carbon::parse(self::DAY . " {$time}", 'Asia/Dhaka')->setTimezone(config('app.timezone')), 'received_at' => now(),
                'source' => $source, 'presence_network_id' => $this->router->id, 'client_uuid' => (string) Str::uuid(), 'clock_suspect' => false]);
            foreach ($web as $id) $put($id, 'in', '08:30', 'browser');
            foreach ($phones as $id) foreach ([['in', '08:30'], ['out', '11:00'], ['in', '11:40']] as [$e, $time]) $put($id, $e, $time, 'wifi');
            $day = app(\App\Services\Presence\PresenceDay::class);
            return array_column($day->compute($day->events(self::DAY), $phones[0])['gaps'], 'kind');
        });
        $this->assertSame(['network_down'], $gaps);
    }

    public function test_the_cookie_is_encrypted_for_the_site_and_the_guides_get_their_line_once(): void
    {
        [$u] = $this->teacher('Karim');
        $this->app['auth']->forgetGuards();
        $res = $this->actingAs($u)->withHeaders(['Referer' => "http://{$this->host}/"])->postJson("http://{$this->host}/api/v1/presence/browser", ['agreed' => true])->assertOk();
        $plain = $res->getCookie(PresenceBrowser::COOKIE)->getValue();
        $this->assertNotSame($plain, $res->getCookie(PresenceBrowser::COOKIE, false)->getValue());
        $this->assertSame(1, Tenancy::as($this->i, fn () => MobileDevice::where('attendance_key_hash', PresencePhones::hash($plain))->count()));

        PageGuide::where('page_key', 'staff/my-attendance')->delete();
        $after = 'There are also the buttons "Check in" and "Check out"; they work only on the school\'s Wi-Fi.';
        PageGuide::create(['page_key' => 'staff/my-attendance', 'version' => 2, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => "১\n২", 'steps_en' => "1\n{$after}\n3", 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        $m = require database_path('migrations/2027_02_10_000001_update_the_browser_attendance_page_guides.php');
        $m->up();
        $m->up();
        $g = PageGuide::where('page_key', 'staff/my-attendance')->sole();
        $lines = explode("\n", $g->steps_en);
        $this->assertSame([3, 4, $after, '3'], [$g->version, count($lines), $lines[1], $lines[3]]);
        $this->assertStringStartsWith('On an iPhone', $lines[2]);
    }
}
