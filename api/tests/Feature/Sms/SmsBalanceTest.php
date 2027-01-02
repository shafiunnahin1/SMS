<?php

namespace Tests\Feature\Sms;

use App\Models\{PlatformSetting, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Event, Http};
use Tests\TestCase;

// D267 SBAL.1: the BulkSMSBD balance. An institution with its own key sees its balance on GET /admin/settings/sms-sender?balance=1;
// the Super Admin sees the universal key's balance on GET /super/sms-settings?balance=1 while the driver is bulksmsbd. A long
// decimal becomes 2 decimals without a float; any other answer is { error_code } only; the key is never returned or logged;
// nothing is stored or audited; 5-minute cache, refresh throttled to 6 a minute.
class SmsBalanceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'balance.bulksmsbd.test/api/getBalanceApi';
    private array $logs = [];
    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.bulksmsbd.balance_url' => 'https://' . self::URL]);
        Cache::flush();
        Event::listen(MessageLogged::class, fn (MessageLogged $e) => $this->logs[] = $e->message . ' ' . json_encode($e->context));
    }

    /** answer with a raw JSON body (as BulkSMSBD writes it), counting the calls */
    private ?array $answer = null;

    private function provider(string $body, int $status = 200): void
    {
        $first = $this->answer === null;
        $this->answer = [$body, $status];
        if ($first) Http::fake([self::URL => function () { $this->calls++; return Http::response($this->answer[0], $this->answer[1], ['Content-Type' => 'application/json']); }]);
    }

    private function admin(?string $key): array
    {
        $i = $this->makeInstitution('bal' . substr(md5((string) $key . microtime()), 0, 6));
        $i->forceFill(['sms_api_key' => $key, 'sms_sender_id' => $key ? 'OWNID' : null, 'sms_own_enabled' => (bool) $key])->save();
        return [$this->hostOf($i), $this->makeUser($i, 'admin'), $i];
    }

    public function test_own_key_balance_is_two_decimals_without_a_float_and_the_key_never_leaves(): void
    {
        $this->provider('{"response_code":202,"balance":107.9500000000000028421709430404007434844970703125}');
        [$host, $admin] = $this->admin('own-secret-key-5678');
        $audits = DB::table('audit_logs')->count();

        $res = $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->assertOk();
        $this->assertSame('107.95', $res->json('data.balance.amount'), 'read from the raw text, half up, 2 decimals');
        $this->assertNotNull($res->json('data.balance.checked_at'));
        $this->assertNull($res->json('data.balance.error_code'));
        $this->assertStringNotContainsString('own-secret-key-5678', $res->getContent());
        Http::assertSent(fn ($r) => $r->url() === 'https://' . self::URL && $r['api_key'] === 'own-secret-key-5678' && $r->method() === 'POST');

        // rounding: the third decimal decides, half up
        Cache::flush();
        $this->provider('{"response_code":202,"balance":"12.345"}');
        $this->assertSame('12.35', $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->json('data.balance.amount'));

        // read only: no audit row, the key in no log line
        $this->assertSame($audits, DB::table('audit_logs')->count());
        $this->assertStringNotContainsString('own-secret-key-5678', implode("\n", $this->logs));
        $this->assertSame(0, DB::table('platform_settings')->where('setting_key', 'like', '%balance%')->count());
    }

    public function test_no_balance_without_the_flag_or_without_an_own_key(): void
    {
        $this->provider('{"response_code":202,"balance":5}');
        [$host, $admin] = $this->admin('own-secret-key-5678');
        $this->assertArrayNotHasKey('balance', $this->api('GET', $host, 'admin/settings/sms-sender', $admin)->assertOk()->json('data'));

        [$host2, $admin2] = $this->admin(null);
        $this->assertArrayNotHasKey('balance', $this->api('GET', $host2, 'admin/settings/sms-sender?balance=1', $admin2)->assertOk()->json('data'));
        $this->assertSame(0, $this->calls, 'nothing asked from the provider');
        Http::assertNothingSent();
    }

    public function test_a_refusal_gives_only_the_providers_code_and_logs_it_by_code(): void
    {
        $this->provider('{"response_code":1011,"error_message":"user id not found in this own-secret-key-5678 key"}');
        [$host, $admin] = $this->admin('own-secret-key-5678');

        $res = $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->assertOk();
        $this->assertSame('1011', $res->json('data.balance.error_code'));
        $this->assertNull($res->json('data.balance.amount'));
        $this->assertStringNotContainsString('own-secret-key-5678', $res->getContent(), 'the provider text (which echoes the key) is not passed on');
        $this->assertStringNotContainsString('own-secret-key-5678', implode("\n", $this->logs));
        $this->assertStringContainsString('1011', implode("\n", $this->logs));

        // HTTP failure and a 202 without a number
        Cache::flush();
        $this->provider('oops', 500);
        $this->assertSame('http_500', $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->json('data.balance.error_code'));
        Cache::flush();
        $this->provider('{"response_code":202,"balance":"n/a"}');
        $this->assertSame('invalid_answer', $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->json('data.balance.error_code'));
    }

    public function test_cached_five_minutes_by_key_hash_and_refresh_is_throttled(): void
    {
        $this->provider('{"response_code":202,"balance":50}');
        [$host, $admin] = $this->admin('own-secret-key-5678');

        $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->assertOk();
        $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->assertOk();
        $this->assertSame(1, $this->calls, 'the second view is served from the cache');
        $this->assertTrue(Cache::has('sms_balance:' . hash('sha256', 'own-secret-key-5678')), 'cached under the key hash, never the key');

        for ($n = 0; $n < 8; $n++) $this->api('GET', $host, 'admin/settings/sms-sender?balance=1&refresh=1', $admin)->assertOk();
        $this->assertSame(1 + 6, $this->calls, 'refresh skips the cache at most 6 times a minute');

        $this->travel(6)->minutes();
        $this->api('GET', $host, 'admin/settings/sms-sender?balance=1', $admin)->assertOk();
        $this->assertSame(8, $this->calls, 'after 5 minutes the cache is gone');
    }

    public function test_super_admin_sees_the_universal_balance_only_on_bulksmsbd(): void
    {
        $this->provider('{"response_code":202,"balance":107.95}');
        $super = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin']);
        $superHost = 'admin.' . config('tenancy.base_domain');
        PlatformSetting::write('sms_universal_api_key', Crypt::encryptString('panel-universal-key-4321'));

        config(['services.sms.driver' => 'log']);
        $this->assertArrayNotHasKey('universal_balance', $this->api('GET', $superHost, 'super/sms-settings?balance=1', $super)->assertOk()->json('data'));
        Http::assertNothingSent();

        config(['services.sms.driver' => 'bulksmsbd']);
        $this->assertArrayNotHasKey('universal_balance', $this->api('GET', $superHost, 'super/sms-settings', $super)->assertOk()->json('data'));
        $res = $this->api('GET', $superHost, 'super/sms-settings?balance=1', $super)->assertOk();
        $this->assertSame('107.95', $res->json('data.universal_balance.amount'), json_encode($res->json('data.universal_balance')));
        $this->assertStringNotContainsString('panel-universal-key-4321', $res->getContent());
        Http::assertSent(fn ($r) => $r['api_key'] === 'panel-universal-key-4321', 'the panel key wins over the server key');

        // no panel key: the server key; no key at all: nothing shown
        Cache::flush();
        PlatformSetting::write('sms_universal_api_key', null);
        config(['services.bulksmsbd.api_key' => 'server-universal-key-9999']);
        $this->api('GET', $superHost, 'super/sms-settings?balance=1&refresh=1', $super)->assertOk();
        Http::assertSent(fn ($r) => $r['api_key'] === 'server-universal-key-9999');
        config(['services.bulksmsbd.api_key' => null]);
        $this->assertArrayNotHasKey('universal_balance', $this->api('GET', $superHost, 'super/sms-settings?balance=1', $super)->assertOk()->json('data'));

        // institution admins cannot read it
        [$host, $admin] = $this->admin(null);
        $this->api('GET', $superHost, 'super/sms-settings?balance=1', $admin)->assertForbidden();
    }
}
