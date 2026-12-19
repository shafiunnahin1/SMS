<?php

namespace Tests\Feature\Auth;

use App\Models\{Institution, PlatformSetting, User};
use App\Services\Auth\ActivationDelivery;
use App\Services\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\{Crypt, DB, Event};
use Tests\TestCase;

// D266 (REG.1): the activation code goes by SMS through the platform's universal route, straight to the SmsGateway adapter.
// It is never written to sms_logs, a log line or an audit row. Synthetic names and phones only.
class ActivationSmsDeliveryTest extends TestCase
{
    use RefreshDatabase;
    private const CENTRAL = 'admin.schoolapp.com';
    private object $gateway;
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sms.driver' => 'bulksmsbd', 'services.bulksmsbd.api_key' => null, 'services.bulksmsbd.sender_id' => null,
            'auth_policy.activation.public_signup_enabled' => true]);
        $this->gateway = new class implements SmsGateway {
            public array $sent = [];
            public bool $ok = true;
            public function send(string $phone, string $text, string $senderId, ?string $apiKey = null): bool
            { $this->sent[] = compact('phone', 'text', 'senderId', 'apiKey'); return $this->ok; }
        };
        $this->app->instance(SmsGateway::class, $this->gateway);
        Event::listen(MessageLogged::class, fn (MessageLogged $e) => $this->logged[] = $e->message . json_encode($e->context));
    }

    private function universal(): void
    {
        PlatformSetting::write('sms_universal_api_key', Crypt::encryptString('platform-key-1234'));
        PlatformSetting::write('sms_universal_sender_id', 'EDUSAAS');
    }

    private function payload(string $slug, string $type = 'school'): array
    {
        return ['name' => 'Signup fixture', 'slug' => $slug, 'institution_type' => $type,
            'principal' => ['name' => 'Principal fixture', 'contact' => ['channel' => 'phone', 'value' => '+8801712345678'],
                'password' => 'Private-secret-42', 'password_confirmation' => 'Private-secret-42']];
    }

    private function codeOf(array $sms): string
    {
        $this->assertSame(1, preg_match('/(\d{4,8})/', $sms['text'], $m));
        return $m[1];
    }

    private function assertCodeNowhere(string $code): void
    {
        $this->assertSame(0, DB::table('sms_logs')->count());
        foreach ($this->logged as $line) $this->assertStringNotContainsString($code, $line);
        foreach (DB::table('audit_logs')->get() as $row) $this->assertStringNotContainsString($code, json_encode($row));
    }

    public function test_available_only_with_a_real_driver_a_key_and_a_sender(): void
    {
        $d = app(ActivationDelivery::class);
        $this->assertFalse($d->available());                                    // no key, no sender
        PlatformSetting::write('sms_universal_sender_id', 'EDUSAAS');
        $this->assertFalse($d->available());                                    // sender but no key
        config(['services.bulksmsbd.api_key' => 'server-key-5678']);
        $this->assertTrue($d->available());                                     // the server's key is enough
        config(['services.bulksmsbd.api_key' => null]);
        $this->universal();
        $this->assertTrue($d->available());
        config(['services.sms.driver' => 'log']);
        $this->assertFalse($d->available());                                    // the log driver never delivers
        $this->assertFalse($d->deliver('phone', '01712345678', '123456', []));
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_email_contacts_are_not_delivered(): void
    {
        $this->universal();
        $this->assertFalse(app(ActivationDelivery::class)->deliver('email', 'fixture@example.test', '123456', []));
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_public_signup_sends_the_code_by_sms_and_never_stores_or_logs_it(): void
    {
        $this->universal();
        foreach (['school', 'college', 'coaching', 'private_batch'] as $n => $type) {
            $state = $this->api('POST', self::CENTRAL, 'public/institutions', null, $this->payload('reg-sms-'.$n, $type))->assertCreated()->json('data');
            $sms = $this->gateway->sent[array_key_last($this->gateway->sent)];
            $this->assertSame(['01712345678', 'EDUSAAS', 'platform-key-1234'], [$sms['phone'], $sms['senderId'], $sms['apiKey']]);
            $code = $this->codeOf($sms);
            $this->assertCodeNowhere($code);
            $this->api('POST', self::CENTRAL, "public/institutions/{$state['institution_id']}/verify", null,
                ['public_id' => $state['public_id'], 'code' => $code])->assertOk()->assertJsonPath('data.status', 'verified');
            $this->travel(61)->seconds();
        }
        $this->assertCount(4, $this->gateway->sent);
        $this->assertSame(0, DB::table('sms_logs')->count());
    }

    public function test_signup_stays_closed_without_a_real_provider(): void
    {
        config(['services.sms.driver' => 'log']);
        $this->universal();
        $this->api('POST', self::CENTRAL, 'public/institutions', null, $this->payload('reg-closed'))->assertStatus(503);
        $this->assertSame(0, Institution::count());
        $this->assertSame([], $this->gateway->sent);
    }

    public function test_a_refused_message_leaves_the_request_pending_without_the_code_in_any_log(): void
    {
        $this->universal();
        $this->gateway->ok = false;
        $this->api('POST', self::CENTRAL, 'public/institutions', null, $this->payload('reg-refused'))->assertCreated()->assertJsonPath('data.delivery_pending', true);
        $this->assertCount(1, $this->gateway->sent);
        $this->assertCodeNowhere($this->codeOf($this->gateway->sent[0]));
    }

    public function test_staff_activation_codes_go_by_the_same_transport(): void
    {
        $this->universal();
        $i = $this->makeInstitution('reg-staff', 'school'); $admin = $this->makeUser($i, 'admin');
        $this->api('POST', $this->hostOf($i), 'admin/staff', $admin, ['name' => 'Staff display',
            'contact' => ['channel' => 'phone', 'value' => '+8801712345679']])->assertCreated();
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame('01712345679', $this->gateway->sent[0]['phone']);
        $this->assertCodeNowhere($this->codeOf($this->gateway->sent[0]));
        $this->assertFalse(User::where('institution_id', $i->id)->where('role', 'institution_staff')->sole()->is_active);
    }
}
