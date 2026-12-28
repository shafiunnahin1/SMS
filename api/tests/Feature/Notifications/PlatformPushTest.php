<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendPlatformPushJob;
use App\Models\{MobileDevice, PlatformPushDevice, User};
use App\Services\Notifications\CentralAnnouncer;
use App\Services\Push\{FcmClient, PlatformPush, PushPhones};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Log, Queue};
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// D378 (5) WPUSH.3: push to the browsers of the platform's own people on the central host. Google is always a fake.
class PlatformPushTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f';

    private string $central;
    /** @var array<string,User> */
    private array $u = [];
    /** what Google was given: [token, title, body, data, link] */
    private array $sent = [];
    /** push token => FcmClient's answer */
    private array $answers = [];
    private bool $ready = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central = 'admin.' . config('tenancy.base_domain');
        foreach (User::PLATFORM_ROLES as $n => $role) $this->u[$role] = User::create(['institution_id' => null, 'name' => "N{$n}", 'role' => $role, 'phone' => "0170000009{$n}", 'password' => 'Platform-pass-26', 'is_active' => true, 'locale' => 'en']);
        $this->mock(FcmClient::class, function ($m) {
            $m->shouldReceive('configured')->andReturnUsing(fn () => $this->ready);
            $m->shouldReceive('web')->andReturnUsing(fn () => $this->ready ? ['project_id' => 'p'] : null);
            $m->shouldReceive('send')->andReturnUsing(function (...$a) { $this->sent[] = $a; return $this->answers[$a[0]] ?? FcmClient::SENT; });
        });
    }

    private function register(User $u, ?string $token, string $uuid = self::BROWSER, string $platform = 'web'): TestResponse
    {
        return $this->api('PUT', $this->central, 'writer/push-device', $u, ['device_uuid' => $uuid, 'platform' => $platform, 'app_version' => 'web', 'push_token' => $token]);
    }

    private function token(User $u): ?string { return PlatformPushDevice::where('user_id', $u->id)->value('push_token'); }

    private function bell(User $u, string $key = 'k', string $type = 'qb_rates'): void
    {
        app(CentralAnnouncer::class)->tell([$u->id], $type, 'bell.central_rates', [], [], $key);
    }

    public function test_each_platform_role_registers_the_own_browser_and_gets_the_fixed_text_of_a_bell_message(): void
    {
        $log = Log::spy();
        foreach ($this->u as $role => $u) {
            $res = $this->register($u, "secret-{$role}")->assertOk()->assertJsonPath('data.registered', true);
            $this->assertStringNotContainsString('secret-', $res->getContent());
        }
        $this->assertSame(0, MobileDevice::anyInstitution()->count(), 'never in a tenant\'s rows');
        $writer = $this->u['content_writer'];
        $this->bell($writer);
        $this->bell($writer);                                          // the same message again: no second row, no second push
        $id = $writer->notifications()->value('id');
        $host = array_values(config('tenancy.central_domains'))[0];
        $this->assertSame([['secret-content_writer', "Writers' earnings", 'The rules of earnings changed.', ['notification_id' => $id, 'type' => 'qb_rates'], "https://{$host}/notifications/open/{$id}"]], $this->sent);
        $log->shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'platform push' && array_keys($c) === ['type', 'device_id', 'result', 'try'])->once();
        $this->register($writer, 'x', self::BROWSER, 'android')->assertStatus(422);
    }

    public function test_an_institutions_people_have_nothing_here(): void
    {
        $i = $this->makeInstitution('plat-a');
        $admin = $this->makeUser($i, 'admin');
        $this->assertContains($this->api('PUT', $this->hostOf($i), 'writer/push-device', $admin, ['device_uuid' => self::BROWSER, 'platform' => 'web', 'app_version' => 'web', 'push_token' => 't'])->status(), [401, 403, 404]);
        $this->assertContains($this->api('PUT', $this->central, 'writer/push-device', $admin, ['device_uuid' => self::BROWSER, 'platform' => 'web', 'app_version' => 'web', 'push_token' => 't'])->status(), [401, 403, 404]);
        PlatformPushDevice::create(['user_id' => $admin->id, 'device_uuid' => self::BROWSER, 'app_version' => 'web'])->forceFill(['push_token' => 't'])->save();
        app(PlatformPush::class)->tell($admin, 'qb_rates', self::BROWSER);
        SendPlatformPushJob::dispatchSync($admin->id, 'qb_rates', self::BROWSER);
        $this->assertSame([], $this->sent);
        // a message the platform's person gets while an institution is bound (an urgent ticket) still reaches the browser
        $super = $this->u['super_admin'];
        $this->register($super, 'tok-super');
        Tenancy::as($i, fn () => $super->notify(new \App\Notifications\GeneralNotification('SECRET NAME', 'SECRET SUBJECT', 'support_urgent', [])));
        $this->assertSame(['tok-super', 'Urgent support ticket', 'An urgent support ticket came in.'], array_slice($this->sent[0], 0, 3));
    }

    public function test_the_token_goes_with_the_next_person_the_logout_a_password_change_and_a_closed_account(): void
    {
        ['content_writer' => $a, 'content_moderator' => $b] = $this->u;
        $this->register($a, 'tok');
        $this->register($b, 'tok');
        $this->assertSame([null, 'tok'], [$this->token($a), $this->token($b)]);
        $this->api('DELETE', $this->central, 'writer/push-device', $a, ['device_uuid' => self::BROWSER])->assertOk();
        $this->assertSame('tok', $this->token($b), 'only the own row');
        $this->api('DELETE', $this->central, 'writer/push-device', $b, ['device_uuid' => self::BROWSER])->assertOk();
        $this->assertNull($this->token($b));
        foreach ([['password' => 'Another-pass-27'], ['is_active' => false]] as $change) {
            $a->forceFill(['is_active' => true])->save();
            $this->register($a->fresh(), 'tok-a')->assertOk();
            $a->forceFill($change)->save();
            $this->assertNull($this->token($a), key($change));
        }
        PlatformPushDevice::where('user_id', $b->id)->update(['revoked_at' => now()]);
        $this->register($b, 'tok-b')->assertStatus(409)->assertJsonPath('error', 'device_revoked');
        $this->assertNull($this->token($b));
    }

    public function test_a_site_logout_forgets_the_browser_also_without_its_own_call(): void
    {
        $u = $this->u['content_writer'];
        $this->register($u, 'tok');
        $request = \Illuminate\Http\Request::create('/x', 'POST');
        $request->setLaravelSession($this->app['session.store']);
        $request->session()->put(\App\Http\Controllers\Push\PushDeviceController::SESSION_KEY, self::BROWSER);
        $u->withAccessToken($u->createToken('web')->accessToken);
        $request->setUserResolver(fn () => $u);
        app(\App\Http\Controllers\Auth\LoginController::class)->logout($request);
        $this->assertNull($this->token($u));
    }

    public function test_the_own_choice_missing_values_a_dead_token_a_busy_answer_and_idle_days(): void
    {
        $u = $this->u['content_writer'];
        $this->api('GET', $this->central, 'writer/push-preference', $u)->assertExactJson(['success' => true, 'data' => ['offered' => true, 'on' => true, 'web' => ['project_id' => 'p']]]);
        $this->register($u, 'tok');
        $this->api('PUT', $this->central, 'writer/push-preference', $u, ['on' => false])->assertOk()->assertJsonPath('data.on', false);
        $this->bell($u->fresh(), 'off');
        $this->api('PUT', $this->central, 'writer/push-preference', $u, ['on' => true])->assertOk();
        $this->bell($u->fresh(), 'other', 'no_such_type');
        $this->ready = false;
        $this->api('GET', $this->central, 'writer/push-preference', $u)->assertJsonPath('data.offered', false)->assertJsonPath('data.web', null);
        $this->bell($u->fresh(), 'unset');
        $this->ready = true;
        $this->assertSame([], $this->sent);
        $this->assertSame(3, $u->notifications()->count(), 'the bell has them all the same');

        $this->answers = ['tok' => FcmClient::RETRY];
        $this->bell($u->fresh(), 'busy');
        $this->assertCount(3, $this->sent, 'three tries and no more');
        $this->answers = ['tok' => FcmClient::GONE];
        $this->bell($u->fresh(), 'dead');
        $this->assertNull($this->token($u));
        Queue::fake();
        $this->bell($u->fresh(), 'none');
        Queue::assertNothingPushed();

        $this->register($u, 'tok-2');
        $this->travel(91)->days();
        $this->assertSame(1, app(PushPhones::class)->forgetIdle(90));
        $this->assertNull($this->token($u));
    }

    public function test_every_message_of_the_central_host_has_its_fixed_text(): void
    {
        $pages = explode("\n}\n", explode('export const CENTRAL_PAGES = {', file_get_contents(base_path('../frontend/src/features/notifications/target.js')))[1])[0];
        preg_match_all('/\b([a-z]+(?:_[a-z]+)+): /', $pages, $m);
        $this->assertSame([], array_values(array_diff($m[1], PlatformPush::EVENTS)));
        foreach (['bn', 'en'] as $l) {
            $texts = require lang_path("{$l}/push_platform.php");
            $this->assertEqualsCanonicalizing(array_merge(...array_map(fn ($e) => ["{$e}_title", "{$e}_body"], PlatformPush::EVENTS)), array_keys($texts));
            foreach ($texts as $key => $text) $this->assertDoesNotMatchRegularExpression('/[0-9০-৯:]/u', $text, "{$l} {$key}: no number and no placeholder");
        }
    }
}
