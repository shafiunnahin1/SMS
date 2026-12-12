<?php

namespace Tests\Feature\Wallet;

use App\Models\{Institution, SmsCreditTransaction, User, WalletRechargeRequest};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

// D263 WQR.1: the Super Admin uploads one Bangla QR image (re-encoded, private disk, audited) that every institution's wallet page
// shows; a Bangla QR top-up is filed with account number + amount + transaction ID, or with the receipt alone; a request without an
// amount is approved only with the Super Admin's amount; other methods keep D218's rules; the student wallet does not offer it.
class WalletBanglaQrTest extends TestCase
{
    use RefreshDatabase;

    private function file(string $host, User $as, string $path, array $data)
    {
        $this->app['auth']->forgetGuards();
        return $this->post("http://{$host}/api/v1/{$path}", $data, ['Authorization' => 'Bearer ' . $as->createToken('t')->plainTextToken, 'Accept' => 'application/json']);
    }

    private function super(): User
    {
        return User::create(['name' => 'Root', 'email' => 'root@example.test', 'password' => Hash::make('x'), 'role' => 'super_admin', 'institution_id' => null]);
    }

    private function central(): string
    {
        return config('tenancy.central_domains')[0] ?? ('www.' . config('tenancy.base_domain'));
    }

    public function test_the_super_admin_uploads_the_qr_and_the_wallet_page_shows_it(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('qra');
        $h = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $super = $this->super();
        $c = $this->central();

        $this->assertFalse($this->api('GET', $h, 'wallet/recharge-requests', $admin)->assertOk()->json('data.bangla_qr'));
        $this->api('GET', $h, 'wallet/bangla-qr', $admin)->assertNotFound();
        $this->assertContains('bangla_qr', $this->api('GET', $h, 'wallet/recharge-requests', $admin)->json('data.methods'));

        // only the Super Admin; images only, size and dimensions checked
        $this->file($c, $admin, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->image('qr.png', 300, 300)])->assertForbidden();
        $this->file($c, $super, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->create('qr.svg', 5, 'image/svg+xml')])->assertStatus(422);
        $this->file($c, $super, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->image('qr.png', 2500, 300)])->assertStatus(422);
        $this->file($c, $super, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->file($c, $super, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->image('qr.jpg', 400, 400)])->assertOk()->assertJsonPath('data.bangla_qr', true);

        $png = $this->api('GET', $h, 'wallet/bangla-qr', $admin)->assertOk();
        $this->assertSame('image/png', $png->headers->get('Content-Type'));
        $this->assertTrue($this->api('GET', $h, 'wallet/recharge-requests', $admin)->json('data.bangla_qr'));
        $this->assertTrue($this->api('GET', $c, 'super/wallet/instructions', $super)->json('data.bangla_qr'));
        $this->api('GET', $c, 'super/wallet/bangla-qr', $super)->assertOk();
        $this->api('GET', $h, 'wallet/bangla-qr', $this->makeUser($i, 'accountant'))->assertForbidden();

        // replacing removes the old file; deleting removes it all
        $first = \App\Models\PlatformSetting::read('wallet_bangla_qr_path');
        $this->file($c, $super, 'super/wallet/bangla-qr', ['qr' => UploadedFile::fake()->image('qr2.png', 300, 300)])->assertOk();
        Storage::disk('private')->assertMissing($first);
        $this->api('DELETE', $c, 'super/wallet/bangla-qr', $admin)->assertForbidden();
        $this->api('DELETE', $c, 'super/wallet/bangla-qr', $super)->assertOk()->assertJsonPath('data.bangla_qr', false);
        $this->api('GET', $h, 'wallet/bangla-qr', $admin)->assertNotFound();
        $this->assertSame(3, \Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'wallet.bangla_qr_set')->whereNull('institution_id')->count());
    }

    public function test_bangla_qr_requests_with_the_three_fields_or_the_receipt_alone(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('qrb');
        $h = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $super = $this->super();
        $c = $this->central();
        $path = 'wallet/recharge-requests';

        // without a receipt all three are needed
        $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'amount' => '50'])->assertStatus(422)->assertJsonValidationErrors(['trx_reference', 'payer_account']);
        $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'amount' => '50', 'trx_reference' => 'QR7788', 'payer_account' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['payer_account']);
        $three = $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'amount' => '50', 'trx_reference' => 'qr 7788', 'payer_account' => '01700000000'])->assertCreated()->json('data');
        $this->assertSame(['50.00', 'QR7788', '01700000000', false], [$three['amount'], $three['trx_reference'], $three['payer_account'], $three['has_receipt']]);
        $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'amount' => '50', 'trx_reference' => 'QR7788', 'payer_account' => '01700000000'])->assertStatus(422)->assertJsonPath('error', 'wallet_reference_used');

        // the receipt alone stands in for the three
        $alone = $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'receipt' => UploadedFile::fake()->image('slip.png')])->assertCreated()->json('data');
        $this->assertSame([null, null, null, true], [$alone['amount'], $alone['trx_reference'], $alone['payer_account'], $alone['has_receipt']]);
        $this->file($h, $admin, $path, ['method' => 'bangla_qr', 'receipt' => UploadedFile::fake()->create('slip.docx', 10)])->assertStatus(422);

        // other methods keep D218: amount, reference and receipt are all required
        $this->file($h, $admin, $path, ['method' => 'bkash', 'amount' => '5', 'trx_reference' => 'BK5555'])->assertStatus(422)->assertJsonValidationErrors(['receipt']);
        $this->file($h, $admin, $path, ['method' => 'bkash', 'receipt' => UploadedFile::fake()->image('slip.png')])->assertStatus(422)->assertJsonValidationErrors(['amount', 'trx_reference']);

        // approving: the request without an amount needs the Super Admin's amount; one with an amount refuses another
        $this->api('POST', $c, "super/wallet/recharge-requests/{$alone['id']}/approve", $super)->assertStatus(422)->assertJsonPath('error', 'wallet_amount_required');
        $this->api('POST', $c, "super/wallet/recharge-requests/{$alone['id']}/approve", $super, ['amount' => '0.50'])->assertStatus(422)->assertJsonPath('error', 'wallet_amount_range');
        $this->api('POST', $c, "super/wallet/recharge-requests/{$alone['id']}/approve", $super, ['amount' => 'abc'])->assertStatus(422);
        $this->api('POST', $c, "super/wallet/recharge-requests/{$three['id']}/approve", $super, ['amount' => '60'])->assertStatus(422)->assertJsonPath('error', 'wallet_amount_set');
        $this->api('POST', $c, "super/wallet/recharge-requests/{$alone['id']}/approve", $super, ['amount' => '120.5'])->assertOk()->assertJsonPath('data.amount', '120.50');
        $this->api('POST', $c, "super/wallet/recharge-requests/{$three['id']}/approve", $super)->assertOk();

        $this->assertSame('170.50', (string) Institution::find($i->id)->sms_balance);
        Tenancy::as($i, fn () => $this->assertSame([['purchase', '120.50', '120.50', 'manual:' . $alone['id']], ['purchase', '50.00', '170.50', 'manual:' . $three['id']]],
            SmsCreditTransaction::orderBy('id')->get()->map(fn ($r) => [$r->type, (string) $r->amount, (string) $r->balance_after, $r->reference])->all()));
        $this->assertSame('120.50', (string) WalletRechargeRequest::anyInstitution()->find($alone['id'])->amount);
    }

    public function test_the_student_wallet_does_not_offer_bangla_qr(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('qrc');
        $student = $this->makeUser($i, 'student');
        $this->assertNotContains('bangla_qr', $this->api('GET', $this->hostOf($i), 'student/wallet', $student)->assertOk()->json('data.methods'));
        $this->file($this->hostOf($i), $student, 'student/wallet/recharge-requests', ['method' => 'bangla_qr', 'amount' => '5', 'trx_reference' => 'QR1234',
            'receipt' => UploadedFile::fake()->image('slip.png')])->assertStatus(422)->assertJsonValidationErrors(['method']);
    }
}
