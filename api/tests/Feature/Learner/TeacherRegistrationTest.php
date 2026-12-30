<?php

namespace Tests\Feature\Learner;

use App\Models\{Institution, User, UserWallet, WalletWelcomeOffer};
use App\Services\Auth\OtpService;
use App\Services\Learner\{LearnerRegistrationService, TeacherRegistrationService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Http, Route, Storage};
use Tests\TestCase;

// D390 (4) TCH.1: a teacher outside every institution registers on the central host with a mobile code and gets an own wallet at once;
// the wallet works as a student's; nothing else of a tenant opens for them, and a teacher inside an institution has no wallet.
class TeacherRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private string $central;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central = config('tenancy.central_domains')[0];
    }

    private function register(array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("http://{$this->central}/api/v1/public/teacher-accounts", array_replace(['name' => 'Karim', 'phone' => '01712345678',
            'password' => 'Boipora2026', 'password_confirmation' => 'Boipora2026', 'accept_terms' => true], $over));
    }

    private function code(int $id): string
    {
        return Tenancy::as(TeacherRegistrationService::institution(), fn () => app(OtpService::class)->issue(User::inTenant()->findOrFail($id), TeacherRegistrationService::OTP)[1]);
    }

    private function teacher(string $phone = '01712345678'): User
    {
        $id = $this->register(['phone' => $phone])->assertCreated()->json('data.id');
        $this->postJson("http://{$this->central}/api/v1/public/teacher-accounts/{$id}/verify", ['code' => $this->code($id)])->assertOk();
        return Tenancy::as(TeacherRegistrationService::institution(), fn () => User::inTenant()->findOrFail($id));
    }

    public function test_register_verify_wallet_with_the_opening_balance_and_login(): void
    {
        WalletWelcomeOffer::create(['audience' => 'teacher', 'amount' => '25', 'budget' => '100', 'first_day' => today(), 'last_day' => today(), 'is_active' => true]);
        $r = $this->register()->assertCreated()->json('data');
        $this->assertSame('017******78', $r['phone']);
        $home = Institution::where('institution_type', 'teachers')->sole();
        $host = TeacherRegistrationService::host();
        $this->assertSame(['teach', "teach." . config('tenancy.base_domain')], [$home->slug, $host]);
        $login = ['login' => '01712345678', 'password' => 'Boipora2026'];
        $this->postJson("http://{$host}/api/v1/auth/login", $login)->assertStatus(401);
        $this->postJson("http://{$this->central}/api/v1/public/teacher-accounts/{$r['id']}/verify", ['code' => 'x'])->assertStatus(422);
        $this->assertSame(0, UserWallet::anyInstitution()->where('user_id', $r['id'])->count());
        $this->postJson("http://{$this->central}/api/v1/public/teacher-accounts/{$r['id']}/verify", ['code' => $this->code($r['id'])])->assertOk()->assertJsonPath('data.login_host', $host);
        $this->assertSame('25.00', (string) UserWallet::anyInstitution()->where('user_id', $r['id'])->sole()->gift_balance, 'as soon as the account opens');
        $this->postJson("http://{$host}/api/v1/auth/login", $login)->assertOk()->assertJsonPath('data.user.role', 'teacher');
        $this->assertSame('25.00', (string) UserWallet::anyInstitution()->where('user_id', $r['id'])->sole()->gift_balance, 'once');
        $this->register(['name' => 'Other'])->assertStatus(422)->assertJsonPath('error', 'learner_phone_taken');
        // the same mobile may have a student's account too: the two hosts are apart
        $this->assertNotSame(LearnerRegistrationService::institution()->id, $home->id);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach ([['password' => 'abc12', 'password_confirmation' => 'abc12'], ['password' => 'onlyletters', 'password_confirmation' => 'onlyletters'], ['password' => 'x01712345679', 'password_confirmation' => 'x01712345679'], ['phone' => '123'], ['accept_terms' => false]] as $bad) {
            $this->register($bad + ['phone' => '01712345679'])->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad));
        }
    }

    public function test_the_wallet_takes_bkash_a_receipt_a_coupon_and_cash(): void
    {
        Storage::fake('private');
        config(['services.bkash' => ['base_url' => 'https://bkash.sandbox.test/v1', 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p', 'sandbox' => true], 'app.url' => 'https://' . $this->central]);
        Http::fake(['bkash.sandbox.test/v1/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok']),
            'bkash.sandbox.test/v1/tokenized/checkout/create' => fn ($q) => tap(Http::response(['paymentID' => 'PAY7', 'bkashURL' => 'https://sandbox.bkash.test/pay/PAY7']), fn () => Cache::put('t_ref', $q['merchantInvoiceNumber'])),
            'bkash.sandbox.test/v1/tokenized/checkout/execute' => fn () => Http::response(['paymentID' => 'PAY7', 'trxID' => 'TRX7', 'transactionStatus' => 'Completed', 'amount' => '120', 'merchantInvoiceNumber' => Cache::get('t_ref')])]);
        $u = $this->teacher();
        $host = TeacherRegistrationService::host();
        $super = $this->makeUser(null, 'super_admin');

        $ref = $this->api('POST', $host, 'teacher/wallet/bkash', $u, ['amount' => '120'])->assertOk()->json('data.ref');
        $back = $this->get("http://{$this->central}/api/v1/wallet/student/bkash/callback?ref={$ref}&paymentID=PAY7&status=success")->assertRedirect()->headers->get('Location');
        $this->assertStringEndsWith('/teacher/wallet?recharge=success', $back);

        $this->app['auth']->forgetGuards();
        $id = $this->post("http://{$host}/api/v1/teacher/wallet/recharge-requests", ['amount' => '30', 'method' => 'bkash', 'trx_reference' => 'TBK1', 'receipt' => UploadedFile::fake()->image('r.jpg')],
            ['Authorization' => 'Bearer ' . $u->createToken('t')->plainTextToken, 'Accept' => 'application/json'])->assertCreated()->json('data.id');
        $row = collect($this->api('GET', $this->central, 'super/wallet/recharge-requests', $super)->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertSame([true, '01712345678'], [$row['student']['teacher'], $row['student']['username']]);
        $this->api('POST', $this->central, "super/wallet/recharge-requests/{$id}/approve", $super)->assertOk();

        foreach (['student' => 'STU', 'teacher' => 'TCH'] as $audience => $code) {
            $this->api('POST', $this->central, 'super/wallet/gift-coupons', $super, ['code' => "{$code}-10", 'amount' => '10', 'max_redemptions' => 5, 'last_day' => today()->toDateString(), 'audience' => $audience])->assertCreated();
        }
        $this->api('POST', $host, 'teacher/wallet/gift-coupon', $u, ['code' => 'STU-10'])->assertStatus(422)->assertJsonPath('error', 'gift_coupon_not_for_you');
        $this->api('POST', $host, 'teacher/wallet/gift-coupon', $u, ['code' => 'TCH-10'])->assertOk();

        $found = $this->api('GET', $this->central, 'super/wallet/cash/find?q=01712345678', $super)->assertOk()->json('data.rows');
        $this->assertSame([[$u->id, 'student', true]], array_map(fn ($r) => [$r['id'], $r['wallet'], $r['teacher']], $found));
        $this->api('POST', $this->central, 'super/wallet/cash', $super, ['key' => (string) \Illuminate\Support\Str::uuid(), 'wallet' => 'student', 'id' => $u->id, 'amount' => '50'])->assertSuccessful();
        $this->assertTrue($this->api('GET', $this->central, 'super/wallet/cash', $super)->json('data.0.teacher'));
        $w = $this->api('GET', $host, 'teacher/wallet', $u)->assertOk()->json('data');
        $this->assertSame(['200.00', '10.00'], [$w['balance'], $w['gift_balance']]);
    }

    public function test_nothing_else_of_a_tenant_opens_for_a_self_registered_teacher(): void
    {
        $u = $this->teacher();
        $this->teacher('01712345670');
        $host = TeacherRegistrationService::host();
        $token = $u->createToken('t')->plainTextToken;
        $open = [];
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach (Route::getRoutes()->getRoutes() as $r) {
            if (!in_array(\App\Http\Middleware\SelfTeacherBoundary::class, $r->gatherMiddleware(), true) || !in_array('GET', $r->methods(), true)) continue;
            $this->app['auth']->forgetGuards();
            $uri = preg_replace('/\{[^}]+\}/', '1', $r->uri());
            $s = $this->getJson("http://{$host}/{$uri}", ['Authorization' => "Bearer {$token}"]);
            if ($s->status() !== 404) $open[] = substr($r->uri(), 7) ;
            $this->assertLessThan(500, $s->status(), $uri);
            $this->assertStringNotContainsString('01712345670', (string) $s->getContent(), $uri);
        }
        sort($open);
        $this->assertSame(['alarm', 'auth/sessions', 'guide-dismissals', 'notifications', 'page-guides/{page}', 'profile', 'push-preference', 'question-bank/blueprints', 'question-bank/curriculum', 'question-bank/paper-folders', 'question-bank/papers', 'question-bank/questions', 'question-bank/quote', 'teacher/features', 'teacher/wallet'], $open);
        $this->api('POST', $host, 'students', $u, [])->assertNotFound();
        $this->postJson("http://{$host}/api/mobile/v1/auth/login", ['login' => '01712345678', 'password' => 'Boipora2026', 'device_uuid' => (string) \Illuminate\Support\Str::uuid(), 'app_version' => '9.0.0', 'platform' => 'android'])
            ->assertForbidden()->assertJsonPath('error', 'role_not_available_on_mobile');
        $this->getJson("http://{$host}/api/v1/bootstrap")->assertOk()->assertJsonPath('data.modules', ['question_bank'])->assertJsonPath('data.roles', ['teacher']);
    }

    public function test_a_teacher_inside_an_institution_has_no_wallet(): void
    {
        WalletWelcomeOffer::create(['audience' => 'teacher', 'amount' => '25', 'budget' => '100', 'first_day' => today(), 'last_day' => today(), 'is_active' => true]);
        $i = $this->makeInstitution('tcha');
        $t = $this->makeUser($i, 'teacher');
        $this->api('GET', $this->hostOf($i), 'teacher/wallet', $t)->assertNotFound();
        $this->postJson('http://' . $this->hostOf($i) . '/api/v1/auth/login', ['login' => $t->email, 'password' => 'Secret@1234'])->assertOk();
        $this->assertSame(0, UserWallet::anyInstitution()->count());
        $this->api('POST', $this->central, 'super/wallet/cash', $this->makeUser(null, 'super_admin'), ['key' => (string) \Illuminate\Support\Str::uuid(), 'wallet' => 'student', 'id' => $t->id, 'amount' => '50'])->assertNotFound();
        $this->api('GET', TeacherRegistrationService::host(), 'teacher/wallet', $t)->assertStatus(404);   // the host is not there before the first registration
        TeacherRegistrationService::institution();
        $this->api('GET', TeacherRegistrationService::host(), 'teacher/wallet', $t)->assertForbidden();
    }
}
