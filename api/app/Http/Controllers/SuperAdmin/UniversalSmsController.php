<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution, PlatformSetting, SmsLog};
use App\Services\Billing\BkashService;
use App\Services\Sms\SmsBalance;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

// D56/D57 (owner, 2026-10-10): the universal BulkSMSBD API every institution's wallet pays for - its key (stored encrypted,
// write-only; only the last 4 characters come back), its sender ID and the price of one SMS part. Empty values fall back to
// the server config (BULKSMSBD_*, SMS_RATE). D267: `?balance=1` reads the BulkSMSBD account balance (SmsBalance).
// The owner (2026-10-10) also sets the platform's bKash merchant for wallet recharge here (D58): address, sandbox switch and the
// four credentials - each secret stored encrypted, never returned (last 4 only); `bkash_test` asks bKash for a token.
// `callback_base` (owner, 2026-10-10): the public https address bKash sends the payer back to, when APP_URL is a local one
// bKash's firewall refuses (sandbox create answered "Request Rejected" for http://admin.lvh.me). Its host must be a central domain.
// D265 (owner, 2026-12-10): two complete merchant sets, live and sandbox, side by side; `bkash.mode` names the set a change is for
// (default: the set the toggle points to after this change), the toggle `bkash.sandbox` picks the one in use, and `bkash.enabled`
// switches bKash off entirely. `bkash.clear` empties the named set only; `bkash_test_mode` tests either set.
class UniversalSmsController extends Controller
{
    public function __construct(private SmsService $sms, private BkashService $bkash) {}

    /**
     * GET /super/sms-settings
     * D267: `?balance=1` adds `universal_balance` (the universal key: the panel's, else the server's) while the SMS driver is
     * bulksmsbd and a key exists; `&refresh=1` skips the 5-minute cache.
     */
    public function show(Request $request, SmsBalance $balance)
    {
        $data = $this->state();
        $key = (string) ($this->sms->universalRoute()['key'] ?? config('services.bulksmsbd.api_key'));
        if ($request->boolean('balance') && config('services.sms.driver') === 'bulksmsbd' && $key !== '') {
            $data['universal_balance'] = $balance->forKey($key, $request->boolean('refresh'), 'super:' . $request->user()->id);
        }
        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * D261 SAP.1: GET /super/sms-senders - read-only overview of each institution's own SMS route (D59: no approval).
     * Whether an own key is stored is a yes/no; the key, or any part of it, never leaves the server.
     */
    public function senders(Request $request)
    {
        $f = $request->validate(['own' => ['sometimes', 'boolean'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $q = Institution::query()->select(['id', 'name', 'sms_sender_id', 'sms_own_enabled', 'sms_universal_enabled', 'sms_api_key']);
        if ($request->boolean('own')) $q->where('sms_own_enabled', true);
        $page = $q->orderBy('id')->cursorPaginate($f['per_page'] ?? 50);
        // institutions has no updated_at: the last change is the newest own-route audit row (SmsSenderController writes one each time)
        $changed = AuditLog::query()->whereIn('institution_id', collect($page->items())->pluck('id'))->whereIn('action', ['sms_sender.updated', 'sms_sender.removed'])
            ->groupBy('institution_id')->selectRaw('institution_id, MAX(created_at) AS at')->pluck('at', 'institution_id');
        return response()->json(['success' => true, 'data' => collect($page->items())->map(fn (Institution $i) => [
            'id' => $i->id, 'name' => $i->name, 'sender_id' => $i->sms_sender_id,
            'own_enabled' => (bool) $i->sms_own_enabled, 'universal_enabled' => (bool) $i->sms_universal_enabled,
            'has_api_key' => filled($i->getRawOriginal('sms_api_key')), 'changed_at' => isset($changed[$i->id]) ? \Illuminate\Support\Carbon::parse($changed[$i->id])->toIso8601String() : null,
        ])->values(), 'meta' => ['next_cursor' => $page->nextCursor()?->encode(), 'per_page' => $page->perPage()]]);
    }

    /** PUT /super/sms-settings {rate?, sender_id?, api_key?, clear_api_key?} */
    public function update(Request $request)
    {
        $f = $request->validate([
            'rate'          => ['sometimes', 'numeric', 'regex:/^\d{1,2}(\.\d{1,2})?$/', 'min:0.01', 'max:10'],
            'sender_id'     => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 ._-]+$/'],
            'api_key'       => ['sometimes', 'nullable', 'string', 'min:8', 'max:200'],
            'clear_api_key' => ['sometimes', 'boolean'],
            'bkash'                 => ['sometimes', 'array'],
            'bkash.base_url'        => ['sometimes', 'nullable', 'url:https', 'max:200'],
            'bkash.sandbox'         => ['sometimes', 'boolean'],
            'bkash.callback_base'   => ['sometimes', 'nullable', 'url:https', 'max:200'],
            'bkash.app_key'         => ['sometimes', 'nullable', 'string', 'max:200'],
            'bkash.app_secret'      => ['sometimes', 'nullable', 'string', 'max:200'],
            'bkash.username'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'bkash.password'        => ['sometimes', 'nullable', 'string', 'max:200'],
            'bkash.clear'           => ['sometimes', 'boolean'],
            'bkash.enabled'         => ['sometimes', 'boolean'],
            'bkash.mode'            => ['sometimes', 'in:live,sandbox'],
            'bkash_test'            => ['sometimes', 'boolean'],
            'bkash_test_mode'       => ['sometimes', 'in:live,sandbox'],
        ]);
        $by = $request->user()->id;
        $changed = [];
        if (array_key_exists('rate', $f)) { PlatformSetting::write('sms_rate', \App\Support\Money::format(\App\Support\Money::toPaisa((string) $f['rate'])), $by); $changed[] = 'rate'; }
        if (array_key_exists('sender_id', $f)) { PlatformSetting::write('sms_universal_sender_id', $f['sender_id'] ?: null, $by); $changed[] = 'sender_id'; }
        if (filled($f['api_key'] ?? null)) { PlatformSetting::write('sms_universal_api_key', Crypt::encryptString(trim($f['api_key'])), $by); $changed[] = 'api_key'; }
        elseif ($f['clear_api_key'] ?? false) { PlatformSetting::write('sms_universal_api_key', null, $by); $changed[] = 'api_key'; }
        $b = $f['bkash'] ?? [];
        // the set this change is for; its address must fit its own mode (D265: a sandbox set never pay.bka.sh, a live set never a sandbox host)
        $nextActive = array_key_exists('sandbox', $b) ? ($b['sandbox'] ? 'sandbox' : 'live') : $this->bkash->activeMode();
        $mode = $b['mode'] ?? $nextActive;
        $nextUrl = array_key_exists('base_url', $b) ? (string) $b['base_url'] : (string) (PlatformSetting::read("bkash_{$mode}_base_url") ?? '');
        if ($nextUrl !== '' && !BkashService::modeMatches($nextUrl, $mode === 'sandbox')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bkash.base_url' => __('errors.bkash_mode_mismatch')]);
        }
        // bKash sends the payer back to /billing/bkash/callback, a central-host route: another host would never reach it
        if (filled($b['callback_base'] ?? null) && !in_array(parse_url($b['callback_base'], PHP_URL_HOST), config('tenancy.central_domains'), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bkash.callback_base' => __('errors.bkash_callback_not_central')]);
        }
        if ($b['clear'] ?? false) {                                                       // this set only; the other set and the toggle stay
            foreach ([...BkashService::SECRET_FIELDS, 'base_url'] as $k) PlatformSetting::write("bkash_{$mode}_{$k}", null, $by);
            $changed[] = "bkash.{$mode}";
        }
        if (array_key_exists('base_url', $b)) { PlatformSetting::write("bkash_{$mode}_base_url", $b['base_url'] ?: null, $by); $changed[] = "bkash.{$mode}.base_url"; }
        if (array_key_exists('callback_base', $b)) { PlatformSetting::write('bkash_callback_base', $b['callback_base'] ? rtrim($b['callback_base'], '/') : null, $by); $changed[] = 'bkash.callback_base'; }
        if (array_key_exists('sandbox', $b)) { PlatformSetting::write('bkash_sandbox', (bool) $b['sandbox'], $by); $changed[] = 'bkash.sandbox'; }
        if (array_key_exists('enabled', $b)) { PlatformSetting::write('bkash_enabled', (bool) $b['enabled'], $by); $changed[] = 'bkash.enabled'; }
        foreach (BkashService::SECRET_FIELDS as $k) {
            if (filled($b[$k] ?? null)) { PlatformSetting::write("bkash_{$mode}_{$k}", Crypt::encryptString(trim($b[$k])), $by); $changed[] = "bkash.{$mode}.{$k}"; }
        }
        if ($changed) AuditLog::record('platform.sms_settings', PlatformSetting::where('setting_key', 'sms_rate')->first() ?? PlatformSetting::first(), ['changed' => $changed]);
        $data = $this->state();
        if ($f['bkash_test'] ?? false) {
            $data['bkash']['test_mode'] = $f['bkash_test_mode'] ?? $this->bkash->activeMode();
            $data['bkash']['test_ok'] = $this->bkash->test($data['bkash']['test_mode']);
            $data['bkash']['test_error'] = $data['bkash']['test_ok'] ? null : $this->bkash->lastError();   // e.g. "token: cURL error 60: SSL certificate problem ..."
        }
        return response()->json(['success' => true, 'data' => $data, 'message' => __('messages.saved')]);
    }

    private function state(): array
    {
        $stored = PlatformSetting::read('sms_universal_api_key');
        $key = $stored ? Crypt::decryptString($stored) : (string) config('services.bulksmsbd.api_key');
        $month = SmsLog::where('route', 'universal')->where('status', 'sent')->where('sent_at', '>=', now()->startOfMonth());
        return [
            'rate' => $this->sms->rate(),
            'sender_id' => PlatformSetting::read('sms_universal_sender_id'),
            'effective_sender' => $this->sms->universalRoute()['sid'] ?: null,
            'api_key_set' => $key !== '', 'api_key_source' => $stored ? 'panel' : ($key !== '' ? 'server' : null),
            'api_key_hint' => $key !== '' ? '••••' . substr($key, -4) : null,
            'driver' => config('services.sms.driver'),
            'sent_this_month' => (clone $month)->count(),
            'charged_this_month' => \App\Support\Money::format(\App\Support\Money::toPaisa((string) ((clone $month)->sum('cost') ?: '0'))),
            'bkash' => $this->bkashState(),
        ];
    }

    /** The set in use at the top level (as before D265), plus `enabled`, `active` and both sets under `sets` */
    private function bkashState(): array
    {
        $sets = [];
        foreach (BkashService::MODES as $m) $sets[$m] = $this->bkashSet($m);
        $active = $this->bkash->activeMode();
        return [...$sets[$active], 'sandbox' => $active === 'sandbox', 'active' => $active, 'enabled' => $this->bkash->enabled(),
            'configured' => $this->bkash->configured(), 'callback_base' => PlatformSetting::read('bkash_callback_base'),
            'callback_default' => rtrim((string) config('app.url'), '/'), 'sets' => $sets];
    }

    private function bkashSet(string $mode): array
    {
        $c = $this->bkash->credentials($mode);
        $hint = fn (string $v) => $v === '' ? null : '••••' . substr($v, -4);
        $out = ['base_url' => $c['base_url'] ?: null, 'ready' => $this->bkash->ready($mode)];
        foreach (BkashService::SECRET_FIELDS as $k) {
            $out[$k] = ['set' => $c[$k] !== '', 'hint' => $hint($c[$k]), 'source' => PlatformSetting::read("bkash_{$mode}_{$k}") ? 'panel' : ($c[$k] !== '' ? 'server' : null)];
        }
        return $out;
    }
}
