<?php

namespace Tests\Feature\Sms;

use App\Models\{PlatformSetting, User};
use App\Services\Billing\BkashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Crypt, Http};
use Tests\TestCase;

// D265 BKM.1: the platform's bKash merchant keeps a live set and a sandbox set side by side; the toggle picks the one in use,
// an on/off switch stops new bKash payments everywhere, a started payment is executed with the set it began with, and the
// single pre-D265 set moves once to the mode its toggle showed.
class BkashLiveSandboxTest extends TestCase
{
    use RefreshDatabase;

    private string $central;
    private string $superHost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central = config('tenancy.central_domains')[0];
        $this->superHost = 'admin.' . config('tenancy.base_domain');
        config(['services.bkash' => ['base_url' => null, 'app_key' => null, 'app_secret' => null, 'username' => null, 'password' => null, 'sandbox' => true],
            'app.url' => 'https://' . $this->central]);
        foreach (['live' => 'bkash.live.test', 'sandbox' => 'bkash.sandbox.test'] as $mode => $host) {
            Http::fake([
                "{$host}/v1/tokenized/checkout/token/grant" => Http::response(['id_token' => "tok-{$mode}"]),
                "{$host}/v1/tokenized/checkout/create" => fn ($req) => Http::response(['paymentID' => "PAY-{$mode}", 'bkashURL' => "https://pay.test/{$mode}",
                    'amount' => $req['amount'], 'merchantInvoiceNumber' => $req['merchantInvoiceNumber']]),
                "{$host}/v1/tokenized/checkout/execute" => fn ($req) => Http::response(['paymentID' => $req['paymentID'], 'trxID' => 'TRX1',
                    'transactionStatus' => 'Completed', 'amount' => '100.00', 'merchantInvoiceNumber' => Cache::get('last_ref')]),
            ]);
        }
    }

    private function super(): User
    {
        return User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin']);
    }

    private function saveBoth(User $super): void
    {
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'live', 'base_url' => 'https://bkash.live.test/v1',
            'app_key' => 'live-key-1111', 'app_secret' => 'live-secret-2222', 'username' => 'live-user-3333', 'password' => 'live-pass-4444']])->assertOk();
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'sandbox', 'base_url' => 'https://bkash.sandbox.test/v1',
            'app_key' => 'sb-key-5555', 'app_secret' => 'sb-secret-6666', 'username' => 'sb-user-7777', 'password' => 'sb-pass-8888']])->assertOk();
    }

    public function test_both_sets_are_kept_and_the_toggle_picks_the_one_in_use(): void
    {
        $super = $this->super();
        $this->saveBoth($super);
        $res = $this->api('GET', $this->superHost, 'super/sms-settings', $super)->assertOk();
        $this->assertSame(['sandbox', true, true, '••••8888', '••••4444', true, true, 'https://bkash.live.test/v1'], [$res->json('data.bkash.active'),
            $res->json('data.bkash.enabled'), $res->json('data.bkash.configured'), $res->json('data.bkash.password.hint'),
            $res->json('data.bkash.sets.live.password.hint'), $res->json('data.bkash.sets.live.ready'), $res->json('data.bkash.sets.sandbox.ready'),
            $res->json('data.bkash.sets.live.base_url')]);
        foreach (['live-secret-2222', 'sb-secret-6666'] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent());
            $this->assertStringNotContainsString($secret, (string) PlatformSetting::pluck('value')->toJson(), 'stored encrypted');
        }

        $i = $this->makeInstitution('bkm');
        $admin = $this->makeUser($i, 'admin');
        $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 100])->assertOk()->assertJsonPath('data.bkash_url', 'https://pay.test/sandbox');

        // switching to live erases nothing: the sandbox set is still there, and payments now go to the live merchant
        $res = $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['sandbox' => false]])->assertOk();
        $this->assertSame(['live', '••••4444', '••••8888'], [$res->json('data.bkash.active'), $res->json('data.bkash.password.hint'), $res->json('data.bkash.sets.sandbox.password.hint')]);
        $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 100])->assertOk()->assertJsonPath('data.bkash_url', 'https://pay.test/live');
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://bkash.live.test/') && str_ends_with($r->url(), '/token/grant') && $r->header('username')[0] === 'live-user-3333');

        // each set is tested on its own; removing keys empties only the named set
        $res = $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash_test' => true, 'bkash_test_mode' => 'sandbox'])->assertOk();
        $this->assertSame(['sandbox', true], [$res->json('data.bkash.test_mode'), $res->json('data.bkash.test_ok')]);
        $res = $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'sandbox', 'clear' => true]])->assertOk();
        $this->assertSame(['live', true, false, null], [$res->json('data.bkash.active'), $res->json('data.bkash.configured'),
            $res->json('data.bkash.sets.sandbox.ready'), $res->json('data.bkash.sets.sandbox.app_key.hint')]);

        // each set's address must fit its own mode
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'sandbox', 'base_url' => BkashService::LIVE_URL]])
            ->assertStatus(422)->assertJsonValidationErrors('bkash.base_url');
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'live', 'base_url' => BkashService::SANDBOX_URL]])
            ->assertStatus(422)->assertJsonValidationErrors('bkash.base_url');
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['mode' => 'test']])->assertStatus(422)->assertJsonValidationErrors('bkash.mode');
        $this->api('PUT', $this->superHost, 'super/sms-settings', $admin, ['bkash' => ['enabled' => false]])->assertForbidden();
    }

    public function test_switched_off_no_bkash_payment_starts_and_both_sets_stay(): void
    {
        $super = $this->super();
        $this->saveBoth($super);
        $i = $this->makeInstitution('bkoff');
        $admin = $this->makeUser($i, 'admin');
        $this->assertTrue($this->api('GET', $this->hostOf($i), 'wallet/recharge-requests', $admin)->json('data.bkash_enabled'));

        $res = $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['enabled' => false]])->assertOk();
        $this->assertSame([false, false, true, true], [$res->json('data.bkash.enabled'), $res->json('data.bkash.configured'),
            $res->json('data.bkash.sets.live.ready'), $res->json('data.bkash.sets.sandbox.ready')]);
        $wallet = $this->api('GET', $this->hostOf($i), 'wallet/recharge-requests', $admin)->assertOk();
        $this->assertSame([false, false], [$wallet->json('data.bkash_enabled'), $wallet->json('data.bkash')]);
        $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 100])->assertStatus(503)->assertJsonPath('error', 'recharge_unavailable');
        Http::assertNothingSent();
        // the connection can still be tested while switched off
        $this->assertTrue($this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash_test' => true])->json('data.bkash.test_ok'));

        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['enabled' => true]])->assertOk();
        $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 100])->assertOk();
    }

    public function test_a_started_payment_is_executed_with_its_own_set(): void
    {
        $super = $this->super();
        $this->saveBoth($super);
        $i = $this->makeInstitution('bkpin');
        $i->forceFill(['sms_balance' => '0.00'])->save();
        $admin = $this->makeUser($i, 'admin');
        $ref = $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 100])->assertOk()->json('data.ref');   // sandbox
        Cache::put('last_ref', $ref);

        // the Super Admin moves to live and switches bKash off before the payer returns
        $this->api('PUT', $this->superHost, 'super/sms-settings', $super, ['bkash' => ['sandbox' => false, 'enabled' => false]])->assertOk();
        $this->get("http://{$this->central}/api/v1/billing/bkash/callback?ref={$ref}&paymentID=PAY-sandbox&status=success")
            ->assertRedirect('http://' . $this->hostOf($i) . '/admin/wallet?recharge=success');
        $this->assertSame('100.00', $i->fresh()->sms_balance);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://bkash.sandbox.test/') && str_ends_with($r->url(), '/checkout/execute')
            && $r->header('X-APP-Key')[0] === 'sb-key-5555');
        Http::assertNotSent(fn ($r) => str_starts_with($r->url(), 'https://bkash.live.test/'));
    }

    public function test_the_single_old_set_moves_to_the_mode_its_toggle_shows(): void
    {
        PlatformSetting::write('bkash_sandbox', false);
        PlatformSetting::write('bkash_base_url', 'https://bkash.live.test/v1');
        foreach (BkashService::SECRET_FIELDS as $f) PlatformSetting::write("bkash_{$f}", Crypt::encryptString("old-{$f}-9999"));
        PlatformSetting::write('bkash_sandbox_app_key', Crypt::encryptString('kept-0000'));                 // a set already saved is kept
        $migration = require base_path('database/migrations/2026_12_22_000001_bkash_live_and_sandbox_settings.php');
        $migration->up();

        $c = app(BkashService::class)->credentials('live');
        $this->assertSame(['old-app_key-9999', 'old-password-9999', 'https://bkash.live.test/v1', 'live'], [$c['app_key'], $c['password'], $c['base_url'], $c['mode']]);
        $this->assertNull(PlatformSetting::read('bkash_app_key'));
        $this->assertSame('', app(BkashService::class)->credentials('sandbox')['password'], 'the other set is not filled from the old one');

        PlatformSetting::write('bkash_sandbox', true);                                                      // the sandbox toggle moves its own keys
        foreach (BkashService::SECRET_FIELDS as $f) PlatformSetting::write("bkash_{$f}", Crypt::encryptString("again-{$f}"));
        $migration->up();
        $this->assertSame(['kept-0000', 'again-password'], [app(BkashService::class)->credentials('sandbox')['app_key'], app(BkashService::class)->credentials('sandbox')['password']]);
    }
}
