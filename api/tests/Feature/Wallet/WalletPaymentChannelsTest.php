<?php

namespace Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Tests\TestCase;

// D264 WQR.3: the Super Admin sets an account number, a label and a QR for each manual top-up method; the institution's wallet
// page lists only the methods that have a number or a QR and can open each QR; the Bangla QR of D263 is the bangla_qr method's QR.
class WalletPaymentChannelsTest extends TestCase
{
    use RefreshDatabase;

    private function upload(string $host, User $as, string $path, UploadedFile $file)
    {
        $this->app['auth']->forgetGuards();
        return $this->post("http://{$host}/api/v1/{$path}", ['qr' => $file], ['Authorization' => 'Bearer ' . $as->createToken('t')->plainTextToken, 'Accept' => 'application/json']);
    }

    public function test_channels_numbers_and_qrs(): void
    {
        Storage::fake('private');
        $i = $this->makeInstitution('chan');
        $h = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $super = User::create(['name' => 'Root', 'email' => 'root@example.test', 'password' => Hash::make('x'), 'role' => 'super_admin', 'institution_id' => null]);
        $c = config('tenancy.central_domains')[0] ?? ('www.' . config('tenancy.base_domain'));

        // nothing set: every method listed for the Super Admin, none on the wallet page
        $all = $this->api('GET', $c, 'super/wallet/channels', $super)->assertOk()->json('data');
        $this->assertSame(['bkash', 'nagad', 'rocket', 'upay', 'bank', 'other', 'bangla_qr'], array_column($all, 'method'));
        $this->assertSame([], $this->api('GET', $h, 'wallet/recharge-requests', $admin)->json('data.channels'));
        $this->api('GET', $c, 'super/wallet/channels', $admin)->assertForbidden();

        // a number and a label; validation; unknown methods are not routes
        $this->api('PUT', $c, 'super/wallet/channels/bkash', $admin, ['account' => '01700000000', 'label' => 'x'])->assertForbidden();
        $this->api('PUT', $c, 'super/wallet/channels/bkash', $super, ['account' => str_repeat('1', 101), 'label' => null])->assertStatus(422);
        $this->api('PUT', $c, 'super/wallet/channels/paypal', $super, ['account' => '1', 'label' => null])->assertNotFound();
        $this->api('PUT', $c, 'super/wallet/channels/bkash', $super, ['account' => '01700000000', 'label' => 'Personal - Send Money'])->assertOk();

        // a QR for Nagad: images only; replacing removes the old file
        $this->upload($c, $super, 'super/wallet/channels/nagad/qr', UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf'))->assertStatus(422);
        $this->upload($c, $super, 'super/wallet/channels/nagad/qr', UploadedFile::fake()->image('qr.png', 300, 300))->assertOk();
        $first = DB::table('platform_settings')->where('setting_key', 'wallet_payment_channels')->value('value');
        $firstPath = json_decode($first, true)['v']['nagad']['qr_path'];
        $this->upload($c, $super, 'super/wallet/channels/nagad/qr', UploadedFile::fake()->image('qr2.png', 300, 300))->assertOk();
        Storage::disk('private')->assertMissing($firstPath);

        // the Bangla QR channel is the D263 image
        $this->upload($c, $super, 'super/wallet/channels/bangla_qr/qr', UploadedFile::fake()->image('bq.png', 300, 300))->assertOk();
        $this->api('GET', $h, 'wallet/bangla-qr', $admin)->assertOk();

        $page = $this->api('GET', $h, 'wallet/recharge-requests', $admin)->json('data.channels');
        $this->assertSame([['bkash', '01700000000', 'Personal - Send Money', false], ['nagad', null, null, true], ['bangla_qr', null, null, true]],
            array_map(fn ($r) => [$r['method'], $r['account'], $r['label'], $r['has_qr']], $page));
        $this->assertSame('image/png', $this->api('GET', $h, 'wallet/channels/nagad/qr', $admin)->assertOk()->headers->get('Content-Type'));
        $this->api('GET', $h, 'wallet/channels/bangla_qr/qr', $admin)->assertOk();
        $this->api('GET', $h, 'wallet/channels/bkash/qr', $admin)->assertNotFound();
        $this->api('GET', $c, 'super/wallet/channels/nagad/qr', $super)->assertOk();
        $this->api('GET', $h, 'wallet/channels/nagad/qr', $this->makeUser($i, 'accountant'))->assertForbidden();

        // removing the QR keeps the number; clearing the number hides the method
        $this->api('DELETE', $c, 'super/wallet/channels/nagad/qr', $super)->assertOk();
        $this->api('GET', $h, 'wallet/channels/nagad/qr', $admin)->assertNotFound();
        $this->api('PUT', $c, 'super/wallet/channels/bkash', $super, ['account' => null, 'label' => null])->assertOk();
        $this->assertSame(['bangla_qr'], array_column($this->api('GET', $h, 'wallet/recharge-requests', $admin)->json('data.channels'), 'method'));
        $this->assertSame(5, DB::table('audit_logs')->whereIn('action', ['wallet.channel_set', 'wallet.channel_qr_set'])->whereNull('institution_id')->count());
    }
}
