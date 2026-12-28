<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendPushJob;
use App\Models\{Institution, MobileDevice, SmsLog, User};
use App\Services\Push\Push;
use App\Services\Sms\SmsEventPolicy;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Cache, DB, Http, Log, Queue};
use Tests\TestCase;

// D273 RM.5 / D365 (1), (5)-(7), docs/modules/notifications.md P.2-P.6. Every call to Google is a fake; the service account below is made up here.
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const ROW = '0b8f3c1e-0000-4000-8000-000000000001';

    private Institution $i;
    private User $parent;
    private static ?string $file = null;
    /** push token => FCM's answer: [status, errorCode, field] ; missing = accepted */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        if (!self::$file) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
            self::$file = tempnam(sys_get_temp_dir(), 'fcm');
            file_put_contents(self::$file, json_encode(['client_email' => 'push@example.test', 'private_key' => $key]));
        }
        config(['services.fcm.project_id' => 'demo-project', 'services.fcm.credentials' => self::$file]);
        Cache::flush();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function (Request $r) {
                [$status, $code, $field] = ($this->answers[$r['message']['token']] ?? null) ?? [200, null, null];
                return $status === 200 ? Http::response(['name' => 'projects/demo-project/messages/1'])
                    : Http::response(['error' => ['status' => 'X', 'details' => [['errorCode' => $code], ['fieldViolations' => $field ? [['field' => $field]] : []]]]], $status);
            },
        ]);
        $this->i = $this->makeInstitution('push-a');
        $this->settings(['enabled' => true]);
        $this->parent = $this->makeUser($this->i, 'parent');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$file) @unlink(self::$file);
        self::$file = null;
        parent::tearDownAfterClass();
    }

    private function settings(array $push): void
    {
        $this->i->forceFill(['settings' => array_replace($this->i->fresh()->settings ?? [], ['push' => $push])])->save();
    }

    private function phone(User $u, string $token, array $more = []): MobileDevice
    {
        return Tenancy::as(Institution::find($u->institution_id), fn () => tap((new MobileDevice)->forceFill($more + ['institution_id' => $u->institution_id, 'user_id' => $u->id,
            'device_uuid' => fake()->uuid(), 'platform' => 'android', 'app_version' => '1.1.0', 'push_token' => $token]))->save());
    }

    private function tell(string $type = 'fee_paid', ?array $sms = null, ?User $u = null): void
    {
        Tenancy::as($this->i->fresh(), fn () => app(Push::class)->tell(($u ?? $this->parent)->fresh(), $type, self::ROW, $sms));
    }

    /** the messages that reached Google, by push token */
    private function pushed(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'messages:send'))->map(fn ($p) => $p[0]['message']['token'])->values()->all();
    }

    private function smsCount(): int
    {
        return Tenancy::as($this->i, fn () => SmsLog::count());
    }

    private const SMS = ['event' => 'fee_paid', 'phone' => '01711111111', 'message' => 'SMS 500', 'transactional' => true];

    public function test_two_active_phones_get_one_message_each_and_a_revoked_one_none(): void
    {
        $this->phone($this->parent, 'tok-1');
        $this->phone($this->parent, 'tok-2');
        $this->phone($this->parent, 'tok-old', ['revoked_at' => now()]);
        $this->tell();
        $this->assertSame(['tok-1', 'tok-2'], $this->pushed());

        $sent = Http::recorded(fn (Request $r) => str_contains($r->url(), 'messages:send'))->first()[0];
        $this->assertSame('https://fcm.googleapis.com/v1/projects/demo-project/messages:send', $sent->url());
        $this->assertSame(['Bearer access-1'], $sent->header('Authorization'));
        $this->assertSame(['notification_id' => self::ROW, 'type' => 'fee_paid'], $sent['message']['data']);
        $this->assertSame(['channel_id' => 'ips_general', 'tag' => self::ROW], $sent['message']['android']['notification']);
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'oauth2')), 'the access token is kept, not asked for each phone');
    }

    // D386 (3) SND.1: sound and vibration only where the app has the channel for it
    public function test_a_new_app_gets_the_channel_with_sound_and_an_older_one_the_old_channel(): void
    {
        foreach (['1.1.0' => 'old', '1.2.0' => 'new', '1.10.1' => 'newer', '1.2.0-beta' => 'beta', 'x' => 'odd'] as $version => $token) $this->phone($this->parent, $token, ['app_version' => $version]);
        $this->phone($this->parent, 'web', ['platform' => 'web', 'app_version' => '9.0.0']);
        $this->phone($this->parent, 'ios', ['platform' => 'ios', 'app_version' => '9.0.0']);
        $this->tell();
        $sent = Http::recorded(fn (Request $r) => str_contains($r->url(), 'messages:send'))->mapWithKeys(fn ($p) => [$p[0]['message']['token'] => $p[0]['message']]);
        $general = ['channel_id' => 'ips_general', 'tag' => self::ROW];
        foreach (['old', 'beta', 'odd', 'ios'] as $t) $this->assertSame($general, $sent[$t]['android']['notification'], $t);
        foreach (['new', 'newer'] as $t) {
            $this->assertSame(['channel_id' => 'ips_alerts', 'tag' => self::ROW, 'sound' => 'default', 'default_vibrate_timings' => true, 'notification_priority' => 'PRIORITY_HIGH'], $sent[$t]['android']['notification'], $t);
        }
        $this->assertArrayNotHasKey('android', $sent['web']);
    }

    public function test_the_text_is_the_fixed_one_in_the_persons_language_and_holds_no_value(): void
    {
        $this->phone($this->parent, 'tok-1');
        $this->tell('fee_paid', self::SMS);
        $body = Http::recorded(fn (Request $r) => str_contains($r->url(), 'messages:send'))->first()[0]['message']['notification'];
        $loc = Tenancy::as($this->i, fn () => app(\App\Services\SmsService::class)->localeFor($this->parent, $this->i));
        $this->assertSame(['title' => __('push.fee_paid_title', [], $loc), 'body' => __('push.fee_paid_body', [], $loc)], $body);
        foreach (['bn', 'en'] as $l) {
            foreach (require lang_path("{$l}/push.php") as $key => $text) $this->assertDoesNotMatchRegularExpression('/[0-9০-৯:]/u', $text, "{$l} {$key}: no number and no placeholder");
        }
    }

    public function test_a_dead_token_is_forgotten_and_not_tried_again(): void
    {
        $dead = $this->phone($this->parent, 'tok-dead');
        $bad = $this->phone($this->parent, 'tok-bad');
        $ours = $this->phone($this->parent, 'tok-ok');
        $this->answers = ['tok-dead' => [404, 'UNREGISTERED', null], 'tok-bad' => [400, 'INVALID_ARGUMENT', 'message.token'], 'tok-ok' => [400, 'INVALID_ARGUMENT', 'message.data[0].value']];
        $this->tell();
        $tokens = fn () => Tenancy::as($this->i, fn () => [$dead->fresh()->push_token, $bad->fresh()->push_token, $ours->fresh()->push_token]);
        $this->assertSame([null, null, 'tok-ok'], $tokens(), 'a mistake in the message does not cost a phone its token');
        $this->answers = [];
        $this->tell();
        $this->assertSame(['tok-dead', 'tok-bad', 'tok-ok', 'tok-ok'], $this->pushed());
    }

    public function test_a_busy_answer_is_tried_again_for_that_phone_only_and_not_for_ever(): void
    {
        $this->phone($this->parent, 'tok-1');
        $busy = $this->phone($this->parent, 'tok-busy');
        $this->answers = ['tok-busy' => [503, 'UNAVAILABLE', null]];
        $this->tell();
        $this->assertSame(['tok-1', 'tok-busy', 'tok-busy', 'tok-busy'], $this->pushed());
        $this->assertSame('tok-busy', Tenancy::as($this->i, fn () => $busy->fresh()->push_token));

        Queue::fake();
        $job = new SendPushJob($this->parent->id, 'fee_paid', self::ROW, $this->i->id);
        Tenancy::as($this->i->fresh(), fn () => $this->app->call([$job, 'handle']));
        Queue::assertPushed(SendPushJob::class, fn ($j) => $j->delay === 60 && $j->deviceIds === [$busy->id] && $j->try === 2 && $j->queue === 'notifications');
    }

    public function test_nobody_gets_a_push_when_it_is_off_or_not_set_up(): void
    {
        $this->phone($this->parent, 'tok-1');
        $this->tell('no_such_type');                                                               // no fixed text: no push
        $this->settings(['enabled' => false]);
        $this->tell();
        $this->settings(['enabled' => true]);
        $this->parent->forceFill(['notification_preferences' => ['push' => false]])->save();        // the person's own choice
        $this->tell();
        $this->parent->forceFill(['notification_preferences' => null, 'is_active' => false])->save();
        $this->tell();
        $this->parent->forceFill(['is_active' => true])->save();
        $this->phone($this->parent, 'tok-1');                                                      // D365 (3) PUSH.1: switching the account off forgot the phone; the app registers it again
        config(['services.fcm.credentials' => null]);
        $this->tell();
        Http::assertNothingSent();
        config(['services.fcm.credentials' => self::$file]);
        $this->tell();
        $this->assertSame(['tok-1'], $this->pushed());
    }

    public function test_never_a_person_of_another_institution(): void
    {
        $b = $this->makeInstitution('push-b');
        $b->forceFill(['settings' => ['push' => ['enabled' => true]]])->save();
        $theirs = $this->makeUser($b, 'parent');
        $this->phone($theirs, 'tok-b');
        $this->tell('fee_paid', null, $theirs);
        Tenancy::as($this->i->fresh(), fn () => SendPushJob::dispatchSync($theirs->id, 'fee_paid', self::ROW, $this->i->id));
        Http::assertNothingSent();
    }

    public function test_push_is_extra_to_the_sms_unless_the_institution_chose_push_instead(): void
    {
        $this->i->forceFill(['sms_balance' => '100.00', 'sms_universal_enabled' => true])->save();
        $phone = $this->phone($this->parent, 'tok-1');
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([1, 1], [count($this->pushed()), $this->smsCount()], 'by default both');

        $this->settings(['enabled' => true, 'instead_of_sms' => ['fee_paid']]);
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([2, 1], [count($this->pushed()), $this->smsCount()], 'reached: no SMS');

        $this->answers = ['tok-1' => [503, 'UNAVAILABLE', null]];
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([5, 2], [count($this->pushed()), $this->smsCount()], 'every try failed: one SMS');

        Tenancy::as($this->i, fn () => $phone->forceFill(['push_token' => null])->save());
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([5, 3], [count($this->pushed()), $this->smsCount()], 'no phone: the SMS');

        $this->parent->forceFill(['notification_preferences' => ['push' => false]])->save();
        $this->tell('fee_paid', self::SMS);
        $this->assertSame(4, $this->smsCount(), 'push off by the person: the SMS');

        $job = new SendPushJob($this->parent->id, 'fee_paid', self::ROW, $this->i->id, self::SMS);
        $job->failed(new \RuntimeException('x'));
        $this->assertSame(5, $this->smsCount(), 'the job broke: the SMS');
    }

    /** the message sent to one push token */
    private function messageTo(string $token): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'messages:send') && $r['message']['token'] === $token)->last()[0]['message'];
    }

    public function test_a_browser_gets_the_same_text_with_a_link_on_the_own_institutions_address(): void
    {
        $this->phone($this->parent, 'tok-phone');
        $this->phone($this->parent, 'tok-web', ['platform' => 'web']);
        $this->tell();
        [$phone, $web] = [$this->messageTo('tok-phone'), $this->messageTo('tok-web')];
        $this->assertSame([$phone['notification'], $phone['data']], [$web['notification'], $web['data']]);
        $this->assertSame([true, false, false, true], [isset($phone['android']), isset($phone['webpush']), isset($web['android']), isset($web['webpush'])]);
        $own = 'https://push-a.' . config('tenancy.base_domain');
        $this->assertSame(['notification' => ['tag' => self::ROW], 'fcm_options' => ['link' => "{$own}/notifications/open/" . self::ROW]], $web['webpush']);

        Tenancy::as($this->i, fn () => (new \App\Models\InstitutionDomain)->forceFill(['institution_id' => $this->i->id, 'domain' => 'www.own-school.test', 'status' => 'active', 'is_primary' => 1])->save());
        $this->tell();
        $this->assertSame('https://www.own-school.test/notifications/open/' . self::ROW, $this->messageTo('tok-web')['webpush']['fcm_options']['link']);
    }

    public function test_a_browser_alone_does_not_replace_the_sms(): void
    {
        $this->i->forceFill(['sms_balance' => '100.00', 'sms_universal_enabled' => true])->save();
        $this->settings(['enabled' => true, 'instead_of_sms' => ['fee_paid']]);
        $this->phone($this->parent, 'tok-web', ['platform' => 'web']);
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([1, 1], [count($this->pushed()), $this->smsCount()], 'only the browser: the SMS goes too');

        $this->answers = ['tok-web' => [503, 'UNAVAILABLE', null]];
        $this->tell('fee_paid', self::SMS);
        $this->assertSame([4, 2], [count($this->pushed()), $this->smsCount()], 'a busy browser is tried again, the SMS goes once');

        $this->phone($this->parent, 'tok-phone');
        $this->tell('fee_paid', self::SMS);
        $this->assertSame(2, $this->smsCount(), 'the phone was reached');

        $this->answers = ['tok-web' => null, 'tok-phone' => [503, 'UNAVAILABLE', null]];
        $this->tell('fee_paid', self::SMS);
        $this->assertSame(3, $this->smsCount(), 'the browser was reached, the phone never: one SMS');
    }

    public function test_otp_and_password_reset_can_never_be_push_instead_of_sms(): void
    {
        $this->settings(['enabled' => true, 'instead_of_sms' => ['otp', 'password_reset', 'login', 'fee_paid']]);
        $push = app(Push::class);
        $this->assertSame([false, false, false, true], array_map(fn ($e) => $push->insteadOfSms($this->i->fresh(), $e), ['otp', 'password_reset', 'login', 'fee_paid']));
        $this->assertSame([], preg_grep('/otp|password|login/', SmsEventPolicy::keys()));
    }

    public function test_nothing_goes_out_when_the_event_is_rolled_back(): void
    {
        $this->i->forceFill(['sms_balance' => '100.00', 'sms_universal_enabled' => true])->save();
        $this->phone($this->parent, 'tok-1');
        try {
            DB::transaction(function () {
                $this->tell('fee_paid', self::SMS);
                throw new \RuntimeException('undone');
            });
        } catch (\RuntimeException) {
        }
        Http::assertNothingSent();
        $this->assertSame(0, $this->smsCount());

        DB::transaction(function () {
            $this->tell('fee_paid', self::SMS);
            Http::assertNothingSent();   // not before the commit
        });
        $this->assertSame([1, 1], [count($this->pushed()), $this->smsCount()]);
    }

    public function test_google_down_or_a_broken_key_stops_nothing_and_the_log_holds_no_secret(): void
    {
        $log = Log::spy();
        $this->phone($this->parent, 'tok-1');
        $this->tell('fee_paid', self::SMS);
        $log->shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'push' && array_keys($c) === ['type', 'device_id', 'result', 'try'] && $c['result'] === 'sent')->once();

        $broken = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($broken, '{"client_email":"x@example.test","private_key":"nonsense"}');
        config(['services.fcm.credentials' => $broken]);
        $this->tell();
        @unlink($broken);
        $this->assertSame(['tok-1'], $this->pushed());
        $log->shouldNotHaveReceived('error');
    }

    public function test_the_old_fcm_address_and_server_key_are_nowhere_in_the_code(): void
    {
        $files = [base_path('.env.example')];
        foreach (['app', 'config', 'routes', 'lang'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $f) $files[] = $f->getPathname();
        }
        foreach ($files as $f) $this->assertDoesNotMatchRegularExpression('~fcm/send|fcm_server_key|fcm\.server_key~i', file_get_contents($f), $f);
    }

    public function test_the_key_check_asks_google_and_sends_nothing(): void
    {
        $this->artisan('push:check')->expectsOutputToContain('ok')->assertSuccessful();
        $this->assertSame([], $this->pushed());
        config(['services.fcm.credentials' => __FILE__]);
        $this->artisan('push:check')->expectsOutputToContain('refused')->assertFailed();
        config(['services.fcm.credentials' => '/nowhere.json']);
        $this->artisan('push:check')->expectsOutputToContain('not set')->assertFailed();
    }
}
