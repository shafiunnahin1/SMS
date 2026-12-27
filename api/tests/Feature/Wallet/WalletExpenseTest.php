<?php

namespace Tests\Feature\Wallet;

use App\Jobs\SendWalletRequestSmsJob;
use App\Models\{Expense, PlatformSetting, SmsLog, User, WalletRechargeRequest};
use App\Services\Sms\SmsGateway;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Crypt, Hash, Http, Log, Storage};
use Tests\Feature\Sms\FakeGateway;
use Tests\TestCase;

// D380 WEX.1: a recharge of the institution's wallet is its expense, once - at once from the gateway, on approval for a manual request;
// and the Super Admin gets an SMS about each new manual request.
class WalletExpenseTest extends TestCase
{
    use RefreshDatabase;

    private FakeGateway $sms;
    private string $central;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->central = config('tenancy.central_domains')[0];
        $this->app->instance(SmsGateway::class, $this->sms = new FakeGateway());
    }

    private function realSms(): void
    {
        config(['services.sms.driver' => 'bulksmsbd']);
        PlatformSetting::write('sms_universal_api_key', Crypt::encryptString('platform-key'), null);
        PlatformSetting::write('sms_universal_sender_id', 'SNLMS', null);
    }

    private function superAdmin(string $phone, bool $active = true): User
    {
        return User::create(['name' => 'Root', 'email' => "root{$phone}@example.test", 'phone' => $phone, 'password' => Hash::make('x'), 'role' => 'super_admin', 'institution_id' => null, 'is_active' => $active]);
    }

    private function file(string $path, $i, User $by, array $body)
    {
        $this->app['auth']->forgetGuards();
        return $this->post('http://' . $this->hostOf($i) . "/api/v1/{$path}", $body + ['receipt' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf')],
            ['Authorization' => 'Bearer ' . $by->createToken('t')->plainTextToken, 'Accept' => 'application/json']);
    }

    private function expenses($i) { return Tenancy::as($i, fn () => Expense::orderBy('id')->get()); }

    public function test_a_manual_request_is_an_expense_only_when_approved_and_only_once(): void
    {
        [$i, $other] = [$this->makeInstitution('wex'), $this->makeInstitution('wexb')];
        $admin = $this->makeUser($i, 'admin');
        $super = $this->superAdmin('01711111111');
        $ids = [];
        foreach ([['bkash', '1200.50', 'A1234'], ['upay', '10', 'B1234'], ['bank', '99', 'C1234']] as [$m, $a, $ref]) {
            $ids[] = $this->file('wallet/recharge-requests', $i, $admin, ['amount' => $a, 'method' => $m, 'trx_reference' => $ref])->assertCreated()->json('data.id');
        }
        $this->assertCount(0, $this->expenses($i), 'a pending request writes nothing');
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$ids[0]}/approve", $super)->assertOk();
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$ids[0]}/approve", $super)->assertStatus(422);
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$ids[1]}/approve", $super)->assertOk();
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$ids[2]}/reject", $super, ['reason' => 'no'])->assertOk();

        $rows = $this->expenses($i);
        $this->assertSame([['SN-LMS Software Bill', '1200.50', 'bkash', 'wallet', $admin->id, "manual:{$ids[0]}"], ['SN-LMS Software Bill', '10.00', 'other', 'wallet', $admin->id, "manual:{$ids[1]}"]],
            $rows->map(fn ($e) => [$e->category, $e->amount, $e->payment_method, $e->source, $e->added_by, $e->note])->all());
        $this->assertSame(now()->toDateString(), $rows[0]->expense_date->toDateString());
        $this->assertCount(0, $this->expenses($other));

        // shown in the list; not cancelled from the page; the Super Admin's own adjustment is no expense
        $this->assertSame('SN-LMS Software Bill', $this->api('GET', $this->hostOf($i), 'expenses', $admin)->assertOk()->json('data.0.category'));
        $this->api('DELETE', $this->hostOf($i), "expenses/{$rows[0]->id}", $admin)->assertStatus(409)->assertJsonPath('error', 'expense_not_active');
        $this->api('POST', $this->central, "super/institutions/{$i->id}/sms-credits", $super, ['amount' => 50, 'note' => 'gift'])->assertSuccessful();
        $this->assertCount(2, $this->expenses($i));
    }

    public function test_a_bangla_qr_request_without_an_amount_takes_the_approved_one(): void
    {
        $i = $this->makeInstitution('wexqr');
        $id = $this->file('wallet/recharge-requests', $i, $this->makeUser($i, 'admin'), ['method' => 'bangla_qr'])->assertCreated()->json('data.id');
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$id}/approve", $this->superAdmin('01711111111'), ['amount' => '75.25'])->assertOk();
        $this->assertSame([['75.25', 'other']], $this->expenses($i)->map(fn ($e) => [$e->amount, $e->payment_method])->all());
    }

    public function test_a_gateway_recharge_is_an_expense_at_once_without_approval_or_sms(): void
    {
        $this->realSms();
        $this->superAdmin('01711111111');
        config(['services.bkash' => ['base_url' => 'https://bkash.sandbox.test/v1', 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p', 'sandbox' => true], 'app.url' => 'https://' . $this->central]);
        Http::fake(['*/token/grant' => Http::response(['id_token' => 'tok']),
            '*/checkout/create' => fn ($r) => Http::response(['paymentID' => 'PAY1', 'bkashURL' => 'https://pay.test/1', 'amount' => $r['amount'], 'merchantInvoiceNumber' => $r['merchantInvoiceNumber']]),
            '*/checkout/execute' => fn () => Http::response(['paymentID' => 'PAY1', 'trxID' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => '500', 'merchantInvoiceNumber' => Cache::get('last_ref')])]);
        $i = $this->makeInstitution('wexgw');
        $admin = $this->makeUser($i, 'admin');
        $ref = $this->api('POST', $this->hostOf($i), 'subscription/sms-credits', $admin, ['amount' => 500])->assertOk()->json('data.ref');
        Cache::put('last_ref', $ref);
        $this->get("http://{$this->central}/api/v1/billing/bkash/callback?ref={$ref}&paymentID=PAY1&status=cancel");
        $this->assertCount(0, $this->expenses($i));
        foreach ([1, 2] as $_) $this->get("http://{$this->central}/api/v1/billing/bkash/callback?ref={$ref}&paymentID=PAY1&status=success")->assertRedirect();
        $this->assertSame([['500.00', 'bkash', $admin->id, "bkash:{$ref}"]], $this->expenses($i)->map(fn ($e) => [$e->amount, $e->payment_method, $e->added_by, $e->note])->all());
        $this->assertSame([], $this->sms->sent);
    }

    public function test_every_active_super_admin_gets_one_sms_from_the_platform_account(): void
    {
        $this->realSms();
        Log::spy();
        $this->superAdmin('01711111111');
        $this->superAdmin('01722222222');
        $this->superAdmin('01733333333', active: false);
        $i = $this->makeInstitution('wexsms');
        $i->forceFill(['sms_balance' => '7.00'])->save();
        $this->file('wallet/recharge-requests', $i, $this->makeUser($i, 'admin'), ['amount' => '640', 'method' => 'nagad', 'trx_reference' => 'SECRET77'])->assertCreated();
        $this->assertSame(['01711111111', '01722222222'], array_column($this->sms->sent, 'phone'));
        $this->assertSame(['SNLMS', 'platform-key'], [$this->sms->sent[0]['senderId'], $this->sms->sent[0]['apiKey']]);
        $text = $this->sms->sent[0]['text'];
        $this->assertStringContainsString($i->name, $text);
        $this->assertStringContainsString('640.00', $text);
        $this->assertStringNotContainsString('SECRET77', $text);
        $this->assertSame('7.00', (string) $i->fresh()->sms_balance, 'the institution pays nothing');
        $this->assertSame(0, Tenancy::as($i, fn () => SmsLog::count()));
        Log::shouldNotHaveReceived('info', fn ($m, $c = []) => str_contains($m . json_encode($c), '640') || str_contains($m . json_encode($c), '01711111111'));
    }

    public function test_a_student_request_sends_the_sms_but_is_no_expense(): void
    {
        $this->realSms();
        $super = $this->superAdmin('01711111111');
        $i = $this->makeInstitution('wexst');
        $id = $this->file('student/wallet/recharge-requests', $i, $this->makeUser($i, 'student'), ['amount' => '30', 'method' => 'bkash', 'trx_reference' => 'S1234'])->assertCreated()->json('data.id');
        $this->assertCount(1, $this->sms->sent);
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$id}/approve", $super)->assertOk();
        $this->assertCount(0, $this->expenses($i));
    }

    public function test_a_day_has_at_most_ten_and_a_failing_provider_never_stops_the_request(): void
    {
        $this->realSms();
        $this->superAdmin('01711111111');
        $i = $this->makeInstitution('wexcap');
        $admin = $this->makeUser($i, 'admin');
        $job = function () use ($i, $admin) {
            $r = Tenancy::as($i, fn () => WalletRechargeRequest::create(['amount' => '5.00', 'method' => 'bkash', 'status' => 'pending', 'requested_by' => $admin->id]));
            SendWalletRequestSmsJob::dispatchSync($i->id, $r->id);
        };
        for ($n = 0; $n < SendWalletRequestSmsJob::DAILY + 2; $n++) $job();
        $this->assertCount(SendWalletRequestSmsJob::DAILY, $this->sms->sent);
        $this->travel(1)->days();
        $job();
        $this->assertCount(SendWalletRequestSmsJob::DAILY + 1, $this->sms->sent);

        $this->app->instance(SmsGateway::class, new class implements SmsGateway {
            public function send(string $phone, string $text, string $senderId, ?string $apiKey = null): bool { throw new \RuntimeException('down'); }
        });
        $this->file('wallet/recharge-requests', $i, $admin, ['amount' => '5', 'method' => 'bkash', 'trx_reference' => 'Z1234'])->assertCreated();
    }

    public function test_without_a_real_provider_nothing_is_sent(): void
    {
        $this->superAdmin('01711111111');
        $i = $this->makeInstitution('wexlog');
        $this->file('wallet/recharge-requests', $i, $this->makeUser($i, 'admin'), ['amount' => '5', 'method' => 'bkash', 'trx_reference' => 'Q1234'])->assertCreated();
        $this->assertSame([], $this->sms->sent);
    }
}
