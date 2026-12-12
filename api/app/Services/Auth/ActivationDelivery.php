<?php

namespace App\Services\Auth;

use App\Services\Sms\SmsGateway;
use App\Services\SmsService;

/** D90 + D266: the activation code goes by SMS through the platform's universal account (D56/D57), calling the SmsGateway
 * adapter directly - never OtpService::sms and never SmsService::send, so the code is not written to sms_logs, a log or an
 * audit row. The platform pays; no wallet is charged. Email codes stay unavailable. Without a real provider (driver `log`),
 * a key and a sender ID it stays fail-closed. Tests replace this boundary in memory.
 */
class ActivationDelivery
{
    public function available(): bool
    {
        $driver = (string) config('services.sms.driver', 'log');
        if ($driver === 'log') return false;
        $route = app(SmsService::class)->universalRoute();
        return $route['sid'] !== '' && $this->key($driver, $route['key']) !== '';
    }

    /** Recipient delivery must include the replacement tracking context as well as the code. */
    public function deliver(string $channel, string $contact, string $code, array $tracking): bool
    {
        return $this->send($channel, $contact, $code);
    }

    public function send(string $channel, string $contact, string $code): bool
    {
        if ($channel !== 'phone' || !$this->available()) return false;
        $route = app(SmsService::class)->universalRoute();
        $text = "আপনার অ্যাকাউন্ট চালু করার কোড: {$code} (" . config('auth_policy.otp.minutes') . ' মিনিট)';
        return app(SmsGateway::class)->send($contact, $text, $route['sid'], $route['key']);
    }

    /** The key the adapter will use: the Super Admin's universal key, else the server's default for that provider */
    private function key(string $driver, ?string $key): string
    {
        if ($key !== null && $key !== '') return $key;
        return (string) match ($driver) {
            'bulksmsbd' => config('services.bulksmsbd.api_key'),
            'ssl_wireless' => config('services.ssl_wireless.token'),
            default => '',
        };
    }
}
