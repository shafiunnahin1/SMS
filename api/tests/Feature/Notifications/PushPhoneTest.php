<?php

namespace Tests\Feature\Notifications;

use App\Jobs\{SendBellJob, SendPushJob};
use App\Models\{AuditLog, Institution, MobileDevice, User};
use App\Notifications\GeneralNotification;
use App\Services\Auth\TokenService;
use App\Services\Notifications\Bell;
use App\Services\Push\Push;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Log, Queue};
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// D365 (2)-(5), (7) PUSH.1: the phone of the IPS Live app, when its push token is forgotten and when not, the push of a bell row, and the switches
class PushPhoneTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f';
    private const OTHER = '7a2b3c4d-5e6f-4a7b-9c8d-1e2f3a4b5c6d';

    private Institution $i;
    private string $host;
    private ?string $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->i = $this->makeInstitution('push-x');
        $this->host = $this->hostOf($this->i);
        config(['services.fcm.project_id' => 'demo', 'services.fcm.credentials' => __FILE__]);   // any file: nothing is sent here
    }

    private static function body(?string $token = 'tok-1', string $uuid = self::PHONE): array
    {
        return ['device_uuid' => $uuid, 'platform' => 'android', 'app_version' => '1.1.0', 'push_token' => $token];
    }

    private function register(User $u, ?string $token = 'tok-1', string $uuid = self::PHONE): TestResponse
    {
        return $this->api('PUT', $this->hostOf(Institution::find($u->institution_id)), 'push-device', $u, self::body($token, $uuid));
    }

    /** the push tokens kept for a person, by phone */
    private function tokens(User $u): array
    {
        return MobileDevice::anyInstitution()->where('user_id', $u->id)->orderBy('id')->pluck('push_token')->all();
    }

    /** a request of the site: same-host Referer and its session cookie */
    private function web(string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $req = $this->withHeaders(['Referer' => "http://{$this->host}/", 'Accept' => 'application/json']);
        if ($this->cookie) $req = $req->withCredentials()->withCookie(config('session.cookie'), $this->cookie);
        $res = $req->json($method, "http://{$this->host}/api/v1/{$path}", $data);
        if ($c = $res->getCookie(config('session.cookie'))) $this->cookie = $c->getValue();
        $this->flushHeaders();
        return $res;
    }

    private function setPush(array $push): void
    {
        $this->i->forceFill(['settings' => array_replace($this->i->fresh()->settings ?? [], ['push' => $push])])->save();
    }

    public function test_each_of_the_six_roles_registers_the_own_phone_and_the_answer_and_log_hold_no_token(): void
    {
        $log = Log::spy();
        foreach (['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent'] as $n => $role) {
            $u = $this->makeUser($this->i, $role);
            $res = $this->register($u, "secret-{$n}")->assertOk()->assertJsonPath('data.registered', true);
            $this->assertStringNotContainsString('secret-', $res->getContent());
            $this->assertSame(["secret-{$n}"], $this->tokens($u), $role);
        }
        foreach (['info', 'warning', 'error', 'debug'] as $level) $log->shouldNotHaveReceived($level);
        $this->api('PUT', $this->host, 'push-device', null, self::body())->assertUnauthorized();
        foreach ([['device_uuid' => 'x'], ['platform' => 'windows'], ['app_version' => str_repeat('1', 21)], ['push_token' => str_repeat('a', 256)]] as $bad) {
            $this->api('PUT', $this->host, 'push-device', $u, $bad + self::body())->assertStatus(422);
        }
    }

    public function test_a_browser_is_registered_by_the_same_rules_and_stays_out_of_the_mobile_api(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $b = $this->makeUser($this->i, 'parent');
        $web = fn (User $u, ?string $token, string $uuid = self::OTHER) => $this->api('PUT', $this->host, 'push-device', $u, ['platform' => 'web'] + self::body($token, $uuid));
        $this->register($a, 'tok-phone');
        $this->assertStringNotContainsString('tok-web', $web($a, 'tok-web')->assertOk()->assertJsonPath('data.registered', true)->getContent());
        $rows = MobileDevice::anyInstitution()->where('user_id', $a->id)->orderBy('id')->pluck('platform')->all();
        $this->assertSame(['android', 'web'], $rows);
        $web($b, 'tok-web')->assertOk();                                   // the next person on the same browser
        $this->assertSame([['tok-phone', null], ['tok-web']], [$this->tokens($a), $this->tokens($b)]);
        $this->api('DELETE', $this->host, 'push-device', $a, ['device_uuid' => self::OTHER])->assertOk();
        $this->assertSame(['tok-web'], $this->tokens($b), 'only the own row');
        $this->api('DELETE', $this->host, 'push-device', $b, ['device_uuid' => self::OTHER])->assertOk();
        $this->assertSame([null], $this->tokens($b));

        // not listed, not revoked and not signed in through /api/mobile/v1
        $id = MobileDevice::anyInstitution()->where('user_id', $a->id)->where('platform', 'web')->value('id');
        [$list, $revoke] = Tenancy::as($this->i, function () use ($a, $id) {
            $c = app(\App\Http\Controllers\Mobile\DeviceController::class);
            $req = tap(\Illuminate\Http\Request::create('/x'))->setUserResolver(fn () => $a);
            try { $c->revoke($req, $id); $gone = false; } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) { $gone = true; }
            return [$c->index($req)->getData(true)['data'], $gone];
        });
        $this->assertSame(['android'], array_column($list, 'platform'));
        $this->assertTrue($revoke);
        $this->assertSame('sometimes|in:android,ios', (new \App\Http\Requests\Mobile\MobileLoginRequest)->rules()['platform']);
    }

    public function test_one_phone_two_people_the_token_follows_the_last_one_and_a_null_token_clears(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $b = $this->makeUser($this->i, 'parent');
        $far = $this->makeUser($this->makeInstitution('push-y'), 'parent');
        $this->register($a);
        $this->register($a, 'tok-2', self::OTHER);
        $this->register($b);
        $this->assertSame([[null, 'tok-2'], ['tok-1']], [$this->tokens($a), $this->tokens($b)]);
        $this->register($far);
        $this->assertSame([[null], ['tok-1']], [$this->tokens($b), $this->tokens($far)], 'whichever institution');
        $this->register($far, null)->assertOk()->assertJsonPath('data.registered', false);
        $this->assertSame([null], $this->tokens($far));
        $this->assertSame(2, MobileDevice::anyInstitution()->where('user_id', $a->id)->count());
    }

    public function test_delete_forgets_the_own_phone_only(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $b = $this->makeUser($this->i, 'parent');
        $this->register($a);
        $this->register($b, 'tok-b', self::OTHER);
        $this->api('DELETE', $this->host, 'push-device', $a, ['device_uuid' => self::OTHER])->assertOk();
        $this->assertSame([['tok-1'], ['tok-b']], [$this->tokens($a), $this->tokens($b)]);
        $this->api('DELETE', $this->host, 'push-device', $a, ['device_uuid' => self::PHONE])->assertOk();
        $this->assertSame([[null], ['tok-b']], [$this->tokens($a), $this->tokens($b)]);
    }

    public function test_a_revoked_phone_is_refused_without_ending_the_login(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $this->register($a);
        MobileDevice::anyInstitution()->update(['revoked_at' => now(), 'push_token' => null]);
        $this->register($a)->assertStatus(409)->assertJsonPath('error', 'device_revoked');
        $this->assertSame([null], $this->tokens($a));
    }

    public function test_a_logout_of_the_site_forgets_the_phone_of_that_session_only(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $this->register($a, 'tok-2', self::OTHER);
        $this->web('POST', 'auth/login', ['login' => $a->email, 'password' => 'Secret@1234'])->assertOk();
        $this->web('PUT', 'push-device', self::body())->assertOk();
        $this->web('POST', 'auth/logout')->assertOk();
        $this->assertSame(['tok-2', null], $this->tokens($a));
    }

    public function test_every_way_of_ending_logins_forgets_the_phones_but_an_expired_login_or_a_lockout_does_not(): void
    {
        $a = $this->makeUser($this->i, 'teacher');
        $admin = $this->makeUser($this->i, 'admin');
        $again = function () use ($a) { $this->register($a->fresh()); $this->assertSame(['tok-1'], $this->tokens($a)); };
        $gone = fn (string $why) => $this->assertSame([null], $this->tokens($a), $why);

        $again(); $this->api('POST', $this->host, 'auth/logout-all', $a)->assertOk(); $gone('logout-all');
        $again(); $this->api('POST', $this->host, "admin/users/{$a->id}/force-logout", $admin)->assertOk(); $gone('force logout');
        $again(); $id = $a->createToken('web')->accessToken->id; $this->api('DELETE', $this->host, "auth/sessions/{$id}", $a)->assertOk(); $gone('a session ended from the list');
        foreach (['password' => 'Other@1234', 'phone' => '01711112222', 'email' => 'new@example.test', 'role' => 'accountant'] as $field => $value) {
            $again(); $a->fresh()->forceFill([$field => $value])->save(); $gone($field);
        }
        $again(); $a->fresh()->forceFill(['is_active' => false])->save(); $gone('switched off');
        $a->fresh()->forceFill(['is_active' => true])->save();

        $again();
        $a->fresh()->forceFill(['locked_until' => now()->addMinutes(15)])->save();
        $this->assertSame([0, ['tok-1']], [$a->tokens()->count(), $this->tokens($a)], 'a lockout ends the logins, not the push');
        $a->fresh()->forceFill(['locked_until' => null])->save();
        $again();
        $this->travel(3)->days();   // every web login has run out by now
        $this->artisan('push:forget-idle');
        $this->assertSame(['tok-1'], $this->tokens($a), 'an expired login keeps the push');
        app(TokenService::class)->revokeAll($a->fresh(), null, false);
        $this->assertSame(['tok-1'], $this->tokens($a));
        $this->travel(88)->days();
        $this->artisan('push:forget-idle');
        $gone('90 days without opening the app');
    }

    public function test_a_new_bell_row_is_pushed_once_to_people_with_a_phone_and_only_when_the_switches_are_on(): void
    {
        Queue::fake();
        $with = $this->makeUser($this->i, 'parent');
        $without = $this->makeUser($this->i, 'teacher');
        $this->register($with);
        $tell = fn (string $key, string $type = 'notice_new') => Tenancy::as($this->i->fresh(), fn () => app(Bell::class)->tell([$with->id, $without->id], $type, 'bell.notice', ['title' => 'T', 'content' => 'C'], ['notice_id' => 1], $key));

        $this->assertSame(2, $tell('n:1'));
        Queue::assertPushed(SendPushJob::class, 1);                               // on by default (D372)
        $this->setPush(['enabled' => false]);
        $tell('n:off');
        Queue::assertPushed(SendPushJob::class, 1);                               // the institution switched it off
        $this->setPush(['enabled' => true, 'events' => ['notice_new' => false]]);
        $tell('n:2');
        Queue::assertPushed(SendPushJob::class, 1);                                          // this event is off
        $this->setPush(['enabled' => true]);
        $this->assertSame(2, $tell('n:3'));
        $this->assertSame(0, $tell('n:3'), 'the job ran again');
        $tell('n:4', 'no_such_type');                                             // not an event of the push list
        Queue::assertPushed(SendPushJob::class, 2);
        $row = $with->notifications()->where('id', Queue::pushed(SendPushJob::class)->last()->notificationId)->sole();
        $this->assertSame('notice_new', $row->data['type'], 'the push carries the id of the bell row');
        config(['services.fcm.project_id' => null]);
        $this->assertSame(2, $tell('n:5'), 'no Firebase: the bell as ever');
        Queue::assertPushed(SendPushJob::class, 2);
        Queue::assertNotPushed(SendBellJob::class);
    }

    public function test_the_admin_switches_push_and_each_event_and_nobody_else_does(): void
    {
        $admin = $this->makeUser($this->i, 'admin');
        $all = array_fill_keys(Push::EVENTS, true);
        $this->api('GET', $this->host, 'admin/settings/push', $admin)->assertOk()->assertExactJson(['success' => true, 'data' => ['enabled' => true, 'ready' => true, 'events' => $all]]);   // D372
        $this->api('PUT', $this->host, 'admin/settings/push', $admin, ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);
        $this->api('PUT', $this->host, 'admin/settings/push', $admin, ['events' => ['fee_paid' => false]])->assertOk()
            ->assertJsonPath('data.events', array_replace($all, ['fee_paid' => false]))->assertJsonPath('data.enabled', false);   // stays as chosen
        $this->assertSame(2, AuditLog::anyInstitution()->where('action', 'push_settings.updated')->count());
        foreach ([[], ['events' => ['otp' => true]], ['events' => ['fee_paid' => 'loud']], ['enabled' => 'x']] as $bad) $this->api('PUT', $this->host, 'admin/settings/push', $admin, $bad)->assertStatus(422);
        foreach (['teacher', 'accountant', 'institution_staff', 'student', 'parent'] as $role) {
            $this->api('PUT', $this->host, 'admin/settings/push', $this->makeUser($this->i, $role), ['enabled' => true])->assertForbidden();
        }
        $this->assertFalse((bool) $this->i->fresh()->settings['push']['enabled']);
    }

    public function test_a_message_the_bell_had_before_is_pushed_too_once_and_only_to_its_person(): void
    {
        Queue::fake();
        $other = $this->makeInstitution('push-y');
        $stranger = $this->makeUser($other, 'parent');
        $this->register($stranger, 'tok-y');
        $send = fn (User $u, string $type) => Tenancy::as($this->i->fresh(), fn () => $u->notify(new GeneralNotification('T', 'B', $type)));
        foreach (['admin' => 'subscription_grace', 'teacher' => 'marks_reminder', 'accountant' => 'salary_revision', 'institution_staff' => 'cpd_enrolled', 'student' => 'online_class_scheduled', 'parent' => 'meeting_reminder'] as $role => $type) {
            $u = $this->makeUser($this->i, $role);
            $n = Queue::pushed(SendPushJob::class)->count();
            $send($u, $type);
            Queue::assertPushed(SendPushJob::class, $n);                          // no phone yet
            $this->register($u, "tok-{$role}");
            $send($u, $type);
            Queue::assertPushed(SendPushJob::class, $n + 1);
            $job = Queue::pushed(SendPushJob::class)->last();
            $this->assertSame([$u->id, $type], [$job->userId, $job->type]);
            $this->assertTrue($u->notifications()->whereKey($job->notificationId)->exists(), 'the push carries the id of the bell row');
        }
        $n = Queue::pushed(SendPushJob::class)->count();
        $send($stranger, 'meeting_reminder');                                     // D25
        $send($u, 'no_such_type');
        $this->setPush(['events' => ['meeting' => false]]);                        // one switch for all messages about meetings
        $send($u, 'meeting_reminder');
        $send($u, 'meeting_cancelled');
        Queue::assertPushed(SendPushJob::class, $n);
    }

    public function test_a_push_problem_never_stops_the_message_or_the_work(): void
    {
        $u = $this->makeUser($this->i, 'parent');
        $this->register($u);
        $this->partialMock(Push::class, fn ($m) => $m->shouldReceive('reachable')->andThrow(new \RuntimeException('push is down')));
        Tenancy::as($this->i->fresh(), fn () => $u->notify(new GeneralNotification('T', 'B', 'behavior_note')));
        $this->assertSame(1, $u->notifications()->count());
    }

    public function test_every_message_type_with_a_page_belongs_to_an_event(): void
    {
        $pages = explode("\n}\n", explode('export const PAGES = {', file_get_contents(base_path('../frontend/src/features/notifications/target.js')))[1])[0];
        preg_match_all('/\b([a-z]+(?:_[a-z]+)+): /', $pages, $m);
        $this->assertGreaterThan(40, count($m[1]));
        $this->assertSame([], array_values(array_filter($m[1], fn ($t) => !in_array(Push::eventOf($t), Push::EVENTS, true))));
        $this->assertSame([], array_diff(Push::EVENT_OF, Push::EVENTS));
    }

    public function test_every_event_has_its_texts(): void
    {
        foreach (['bn', 'en'] as $l) {
            $this->assertEqualsCanonicalizing(array_merge(...array_map(fn ($e) => ["{$e}_title", "{$e}_body"], Push::EVENTS)), array_keys(require lang_path("{$l}/push.php")));
        }
    }

    public function test_each_role_chooses_push_for_themselves_and_the_other_choices_stay(): void
    {
        Queue::fake();                                                            // the institution chose nothing: on (D372)
        foreach (['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent'] as $n => $role) {
            $u = $this->makeUser($this->i, $role);
            $u->forceFill(['notification_preferences' => ['sms' => false]])->save();
            $this->register($u, "tok-{$n}");
            $this->api('GET', $this->host, 'push-preference', $u)->assertOk()->assertExactJson(['success' => true, 'data' => ['offered' => true, 'on' => true, 'web' => null]]);
            $this->api('PUT', $this->host, 'push-preference', $u, ['on' => false])->assertOk()->assertJsonPath('data.on', false);
            $this->assertSame(['sms' => false, 'push' => false], $u->fresh()->notification_preferences);
            $tell = fn (string $key) => Tenancy::as($this->i->fresh(), fn () => app(Bell::class)->tell([$u->id], 'holiday_new', 'calendar.holiday', ['title' => 'T', 'dates' => 'D'], [], $key));
            $this->assertSame(1, $tell("off:{$n}"), 'the bell row comes all the same');
            Queue::assertPushed(SendPushJob::class, $n);
            $this->api('PUT', $this->host, 'push-preference', $u, ['on' => true])->assertOk();
            $tell("on:{$n}");
            Queue::assertPushed(SendPushJob::class, $n + 1);
            $this->assertSame(["tok-{$n}"], $this->tokens($u), 'the choice does not forget the phone');
        }
        $this->api('PUT', $this->host, 'push-preference', $u, [])->assertStatus(422);
        // D378 WPUSH.2: the public values for a browser come only when every one of them is on the server
        $web = ['api_key' => 'pub-1', 'app_id' => 'pub-2', 'sender_id' => '3', 'vapid_key' => 'pub-4'];
        config(['services.fcm.web' => ['vapid_key' => ''] + $web]);
        $this->api('GET', $this->host, 'push-preference', $u)->assertJsonPath('data.web', null);
        config(['services.fcm.web' => $web]);
        $this->api('GET', $this->host, 'push-preference', $u)->assertJsonPath('data.web', ['project_id' => 'demo'] + $web);
        $this->api('GET', $this->host, 'push-preference')->assertUnauthorized();
        $this->api('PUT', $this->hostOf($this->makeInstitution('push-z')), 'push-preference', $u, ['on' => false])->assertForbidden();
        $this->setPush(['enabled' => false]);
        $this->api('GET', $this->host, 'push-preference', $u)->assertJsonPath('data.offered', false);
    }
}
