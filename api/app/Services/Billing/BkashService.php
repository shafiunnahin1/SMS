<?php

namespace App\Services\Billing;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\{Cache, Crypt, Http, Log};

// docs/modules/payment-gateways.md "BkashService" for the PLATFORM's own merchant (D58: SMS-wallet recharge). Amounts are
// strings with two decimals, never floats (G9). Nothing about the payer or the amount is logged - only the step and status.
// Only the calls the spec gives (token/grant, checkout/create, checkout/execute); create also sends mode '0011' and payerReference
// as in the owner's tokenized-checkout sample (bkash_2, 2026-10-10); response fields read: paymentID, bkashURL, transactionStatus
// ('Completed'), amount, trxID, merchantInvoiceNumber - as in the owner's samples.
// D265: two complete sets (live, sandbox) side by side, the toggle picks the one in use, `bkash_enabled` switches bKash off; a
// started payment is executed with the set it began with (kept for two days under bkash_mode:{paymentID}).
class BkashService
{
    public const SECRET_FIELDS = ['app_key', 'app_secret', 'username', 'password'];

    /** Why the last call failed, for the log and the Super Admin's "Test connection" - bKash's own code/message or the network error, never a secret */
    private ?string $lastError = null;

    public function lastError(): ?string { return $this->lastError; }
    public const SANDBOX_URL = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized';
    public const LIVE_URL = 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized';

    public const MODES = ['live', 'sandbox'];

    /** D265 (3): the set a started payment is executed with, whatever the toggle says by the time the payer returns */
    private ?string $pinned = null;

    /** D265 (1): the platform's bKash can be switched off entirely (missing setting = on); both sets stay saved */
    public function enabled(): bool
    {
        return (bool) (PlatformSetting::read('bkash_enabled') ?? true);
    }

    /** D265 (1): the toggle `bkash_sandbox` (or the server's .env) chooses the set in use */
    public function activeMode(): string
    {
        $sandbox = PlatformSetting::read('bkash_sandbox');
        return ($sandbox === null ? (bool) config('services.bkash.sandbox') : (bool) $sandbox) ? 'sandbox' : 'live';
    }

    /**
     * One merchant set - live or sandbox (D265; default: the pinned set, else the one in use). The Super Admin's panel values
     * (`bkash_{mode}_*`, secrets stored encrypted) win; the server's settings (services.bkash.*) fills only the mode its own
     * `sandbox` flag names (D265 (2)).
     */
    public function credentials(?string $mode = null): array
    {
        $mode ??= $this->pinned ?? $this->activeMode();
        $envMode = config('services.bkash.sandbox') ? 'sandbox' : 'live';
        $fromServer = fn (string $k) => $mode === $envMode ? (string) config("services.bkash.{$k}") : '';
        $c = [];
        foreach (self::SECRET_FIELDS as $f) {
            $stored = PlatformSetting::read("bkash_{$mode}_{$f}");
            $c[$f] = $stored ? Crypt::decryptString($stored) : $fromServer($f);
        }
        $c['mode'] = $mode;
        $c['sandbox'] = $mode === 'sandbox';
        // default addresses from the owner's bKash sample (bKash-HSL/Checkout-URL-PHP, 2026-10-10): sandbox and live never mix
        $c['base_url'] = (string) (PlatformSetting::read("bkash_{$mode}_base_url") ?: $fromServer('base_url')
            ?: ($c['sandbox'] ? self::SANDBOX_URL : self::LIVE_URL));
        return $c;
    }

    /** Is this set complete, with an address that fits its mode? (switched on or not) */
    public function ready(?string $mode = null): bool
    {
        $c = $this->credentials($mode);
        return collect(self::SECRET_FIELDS)->every(fn ($f) => filled($c[$f])) && filled($c['base_url']) && self::modeMatches($c['base_url'], $c['sandbox']);
    }

    /** May a new bKash payment start? On, and the set in use is ready */
    public function configured(): bool
    {
        return $this->enabled() && $this->ready();
    }

    /** Sandbox never talks to the live merchant and live never to the sandbox (owner, 2026-10-10: pay.bka.sh is production only) */
    public static function modeMatches(string $baseUrl, bool $sandbox): bool
    {
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $isSandboxHost = str_contains($host, 'sandbox');
        $isLiveHost = str_ends_with($host, 'pay.bka.sh');
        return $sandbox ? !$isLiveHost : !$isSandboxHost;
    }

    /** Super Admin "Test connection": can we get a token with this set (default: the one in use)? Works while switched off too */
    public function test(?string $mode = null): bool
    {
        $mode ??= $this->activeMode();
        if (!$this->ready($mode)) return false;
        return $this->withMode($mode, function () {
            Cache::forget($this->tokenKey());
            return (bool) $this->token();
        });
    }

    private function withMode(string $mode, callable $fn): mixed
    {
        $before = $this->pinned;
        $this->pinned = $mode;
        try { return $fn(); } finally { $this->pinned = $before; }
    }

    /** POST /tokenized/checkout/create -> ['paymentID' => ..., 'bkashURL' => ...] or null */
    public function createPayment(string $amount, string $invoiceNo, string $callbackUrl): ?array
    {
        $r = $this->call('create', '/tokenized/checkout/create', ['mode' => '0011', 'payerReference' => $invoiceNo, 'amount' => $amount, 'currency' => 'BDT',
            'intent' => 'sale', 'merchantInvoiceNumber' => $invoiceNo, 'callbackURL' => $callbackUrl]);
        $r = self::normalise($r);
        if (($r['paymentID'] ?? null) && ($r['bkashURL'] ?? null)) {
            Cache::put('bkash_mode:' . $r['paymentID'], $this->credentials()['mode'], now()->addDays(2));   // D265 (3): executed with this set
            return $r;
        }
        // name the fields bKash did send (names only, never values) so the next fix needs no guessing
        if (!$this->lastError) $this->fail('create', 'no paymentID / bkashURL in the answer; fields: ' . (implode(', ', array_keys($r)) ?: 'none (not JSON?)')
            . (isset($r['statusCode']) ? "; statusCode {$r['statusCode']}" : '') . (isset($r['statusMessage']) ? " - {$r['statusMessage']}" : ''));
        return null;
    }

    /** Executed with the set the payment was started with (D265 (3)), even if the toggle moved or bKash was switched off since */
    public function executePayment(string $paymentId): array
    {
        $mode = Cache::get("bkash_mode:{$paymentId}");
        $mode = in_array($mode, self::MODES, true) ? $mode : $this->activeMode();
        return $this->withMode($mode, fn () => self::normalise($this->call('execute', '/tokenized/checkout/execute', ['paymentID' => $paymentId])));
    }

    /** bKash's samples spell some fields two ways (paymentID / paymentId, bkashURL / bkashUrl, trxID / trxId): one spelling here */
    private static function normalise(array $r): array
    {
        foreach (['paymentID' => 'paymentId', 'bkashURL' => 'bkashUrl', 'trxID' => 'trxId'] as $ours => $alt) {
            if (!isset($r[$ours]) && isset($r[$alt])) $r[$ours] = $r[$alt];
        }
        return $r;
    }

    private function token(): ?string
    {
        $c = $this->credentials();
        return Cache::remember($this->tokenKey(), 3500, function () use ($c) {
            try {
                $r = Http::timeout(20)->acceptJson()->withHeaders(['username' => $c['username'], 'password' => $c['password']])
                    ->post($this->url('/tokenized/checkout/token/grant'), ['app_key' => $c['app_key'], 'app_secret' => $c['app_secret']]);
            } catch (\Throwable $e) {                     // unreachable address: "refused", never a 500 for the caller
                $this->fail('token', self::networkReason($e));
                return null;
            }
            if (!$r->successful() || !$r->json('id_token')) {
                $this->fail('token', self::bkashReason($r->status(), (array) $r->json()));
                return null;
            }
            return $r->json('id_token');
        }) ?: tap(null, fn () => Cache::forget($this->tokenKey()));
    }

    /** One cached token per merchant + address: a changed setting never reuses the old token */
    private function tokenKey(): string
    {
        $c = $this->credentials();
        return 'bkash_token:' . hash('sha256', $c['base_url'] . '|' . $c['app_key'] . '|' . $c['username']);
    }

    private function call(string $step, string $path, array $body): array
    {
        try {
            $token = $this->token();
            if (!$token) return [];
            $r = Http::timeout(30)->acceptJson()->withHeaders(['Authorization' => $token, 'X-APP-Key' => $this->credentials()['app_key']])->post($this->url($path), $body);
            $json = (array) $r->json();
            if ($json === [] && $r->successful()) {
                // not JSON: say what came back (status, type, the first characters) - an answer never carries our keys
                $this->fail($step, "HTTP {$r->status()} " . ($r->header('Content-Type') ?: 'no content type') . ' - ' . (mb_substr(trim(strip_tags($r->body())), 0, 120) ?: 'empty body'));
                return [];
            }
            // bKash answers HTTP 200 with its own statusCode for refusals ("0000" = fine)
            if (!$r->successful() || (isset($json['statusCode']) && $json['statusCode'] !== '0000')) $this->fail($step, self::bkashReason($r->status(), $json));
            return $json;
        } catch (\Throwable $e) {
            $this->fail($step, self::networkReason($e));
            return [];
        }
    }

    private function fail(string $step, string $reason): void
    {
        $this->lastError = "{$step}: {$reason}";
        Log::warning('bkash refused', ['step' => $step, 'reason' => $reason]);          // no keys, no phone, no amount (G9)
    }

    private static function bkashReason(int $http, array $json): string
    {
        $code = $json['statusCode'] ?? $json['errorCode'] ?? null;
        $msg = $json['statusMessage'] ?? $json['errorMessage'] ?? $json['message'] ?? $json['msg'] ?? null;
        return trim("HTTP {$http}" . ($code ? " {$code}" : '') . ($msg ? ' - ' . mb_substr((string) $msg, 0, 160) : ''));
    }

    /** "cURL error 60: SSL certificate problem ..." without the URL tail */
    private static function networkReason(\Throwable $e): string
    {
        return mb_substr(trim(preg_replace('/\s*\(see https?:\S+\)|\s+for https?:\S+/', '', $e->getMessage())), 0, 200) ?: class_basename($e);
    }

    private function url(string $path): string
    {
        // accepts the base with or without its "/tokenized" end (the owner's sample keeps it in base_url)
        return preg_replace('#/tokenized$#', '', rtrim($this->credentials()['base_url'], '/')) . $path;
    }
}
