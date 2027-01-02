<?php

namespace Tests\Feature\Auth;

use App\Models\PlatformSetting;
use App\Services\Auth\OtpService;
use App\Services\Sms\SmsGateway;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

// OTP delivery once a real SMS gateway is configured (DECISIONS 2026-12-09): the code goes through the platform's universal
// route; with the log driver only local/testing writes it to the log and anywhere else it stops. Synthetic phones only.
class OtpSmsGatewayTest extends AuthTestCase
{
    private function fakeGateway(bool $ok): object
    {
        $g = new class ($ok) implements SmsGateway {
            public array $sent = [];
            public function __construct(private bool $ok) {}
            public function send(string $phone, string $text, string $senderId, ?string $apiKey = null): bool
            { $this->sent[] = compact('phone', 'text', 'senderId', 'apiKey'); return $this->ok; }
        };
        $this->app->instance(SmsGateway::class, $g);
        return $g;
    }

    public function test_a_real_driver_sends_the_code_through_the_universal_route(): void
    {
        config(['services.sms.driver' => 'bulksmsbd']);
        PlatformSetting::write('sms_universal_api_key', Crypt::encryptString('platform-key-1234'));
        PlatformSetting::write('sms_universal_sender_id', 'EDUSAAS');
        $g = $this->fakeGateway(true);

        app(OtpService::class)->sms('01700000001', 'code 123456');

        $this->assertCount(1, $g->sent);
        $this->assertSame(['phone' => '01700000001', 'text' => 'code 123456', 'senderId' => 'EDUSAAS', 'apiKey' => 'platform-key-1234'], $g->sent[0]);
    }

    public function test_a_refused_code_is_an_error_not_a_silent_success(): void
    {
        config(['services.sms.driver' => 'bulksmsbd']);
        PlatformSetting::write('sms_universal_sender_id', 'EDUSAAS');
        $this->fakeGateway(false);

        $this->expectException(\RuntimeException::class);
        app(OtpService::class)->sms('01700000001', 'code 123456');
    }

    public function test_the_log_driver_writes_the_code_to_the_log_only_in_local_or_testing(): void
    {
        config(['services.sms.driver' => 'log']);
        $g = $this->fakeGateway(true);
        Log::spy();

        app(OtpService::class)->sms('01700000001', 'code 123456');

        $this->assertCount(0, $g->sent);
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_starts_with($m, '[dev sms] to 017******01'))->once();
    }

    public function test_the_log_driver_stops_outside_local_and_testing(): void
    {
        config(['services.sms.driver' => 'log']);
        $this->app['env'] = 'production';

        $this->expectExceptionMessage('SMS gateway not configured');
        try { app(OtpService::class)->sms('01700000001', 'code 123456'); } finally { $this->app['env'] = 'testing'; }
    }
}
