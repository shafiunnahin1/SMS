<?php

namespace App\Services\Sms;

use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

// D267 (owner, 2026-12-10): the BulkSMSBD account balance for a key - the institution's own key (D59) or the universal one (D57).
// POST api_key to services.bulksmsbd.balance_url (TLS verification on, 5 s). Success = HTTP success, response_code 202 and a
// numeric balance; the number is cut from the raw answer as text and rounded half up to 2 decimals in paisa - never a float (G9).
// Anything else is { error_code } with the provider's code only. Read only: nothing is stored in the database, nothing is charged,
// no audit row. The answer is cached 5 minutes under a hash of the key (never the key); `refresh` skips the cache, at most 6 times
// a minute per `throttleKey` - beyond that the cached answer is served.
class SmsBalance
{
    public const CACHE_SECONDS = 300;
    public const REFRESH_PER_MINUTE = 6;

    /** @return array{amount: string, checked_at: string}|array{error_code: string, checked_at: string} */
    public function forKey(string $key, bool $refresh, string $throttleKey): array
    {
        $cacheKey = 'sms_balance:' . hash('sha256', $key);
        if ($refresh && RateLimiter::attempt('sms_balance_refresh:' . $throttleKey, self::REFRESH_PER_MINUTE, fn () => true, 60)) {
            Cache::forget($cacheKey);
        }
        return Cache::remember($cacheKey, self::CACHE_SECONDS, fn () => $this->ask($key) + ['checked_at' => now()->toIso8601String()]);
    }

    private function ask(string $key): array
    {
        try {
            $r = Http::asForm()->timeout(5)->post((string) config('services.bulksmsbd.balance_url'), ['api_key' => $key]);
        } catch (\Throwable $e) {
            Log::warning('bulksmsbd balance unreachable', ['error' => class_basename($e)]);
            return ['error_code' => 'unreachable'];
        }
        $code = $r->json('response_code');
        // the balance as written in the raw JSON (json() would turn 107.9500000000000028 into a float)
        // (a number in exponent form, or anything else, is not read)
        $amount = preg_match('/"balance"\s*:\s*"?(\d+(?:\.\d+)?)"?\s*[,}]/', $r->body(), $m) ? $m[1] : null;
        if ($r->successful() && (int) $code === 202 && $amount !== null) {
            return ['amount' => Money::format(Money::toPaisa($amount))];
        }
        if ($r->successful() && (int) $code === 202) {                                   // accepted, but no readable number
            Log::warning('bulksmsbd balance unreadable', ['http' => $r->status()]);
            return ['error_code' => 'invalid_answer'];
        }
        $err = is_scalar($code) && preg_match('/^\d{1,6}$/', (string) $code) ? (string) $code : 'http_' . $r->status();
        Log::warning('bulksmsbd balance refused', ['http' => $r->status(), 'code' => $err]);
        return ['error_code' => $err];
    }
}
