<?php

namespace App\Http\Controllers\Presence;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution, PresenceNetwork, StaffMember};
use App\Services\Presence\PresenceSettings;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D383 (2), (4), (13) WIFI.1: the admin's routers and the settings of the router attendance
class PresenceNetworkController extends Controller
{
    public function __construct(private PresenceSettings $settings, private \App\Services\Calendar\Hours $hours, private \App\Services\Presence\PresenceBrowser $browser) {}

    /** GET /presence/settings */
    public function settings() { return response()->json(['success' => true, 'data' => $this->state()]); }

    /** PUT /presence/settings - only the fields sent change; `weekly_holidays` (ISO days, 1 = Monday) is the one all HR pages use */
    public function saveSettings(Request $request)
    {
        $f = $request->validate([
            'mode' => 'sometimes|in:off,trial,on', 'teacher_start' => 'sometimes|nullable|date_format:H:i', 'staff_start' => 'sometimes|nullable|date_format:H:i',
            'late_minutes' => 'sometimes|integer|between:0,240', 'away_minutes' => 'sometimes|integer|between:5,120', 'browser' => 'sometimes|boolean',
            'weekly_holidays' => 'sometimes|array|list|max:6', 'weekly_holidays.*' => 'integer|between:1,7|distinct',
        ]);
        DB::transaction(function () use ($f) {
            $i = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $all = $i->settings ?? [];
            $new = array_replace($this->settings->all($i), array_diff_key($f, ['weekly_holidays' => 1]));
            foreach (['late_minutes', 'away_minutes'] as $k) $new[$k] = (int) $new[$k];
            $new['browser'] = (bool) $new['browser'];
            $weekly = array_map('intval', $f['weekly_holidays'] ?? (array) data_get($all, 'hr.weekly_holidays', []));
            sort($weekly);
            if ($new['mode'] === 'on' && $missing = $this->settings->missing($new, $weekly)) {
                throw ValidationException::withMessages(['mode' => array_map(fn ($m) => __("errors.presence_missing_{$m}"), $missing)]);
            }
            $was = $all;
            $all['presence'] = $new;
            if (isset($f['weekly_holidays'])) data_set($all, 'hr.weekly_holidays', $weekly);
            if ($all === $was) return;
            $i->forceFill(['settings' => $all])->save();
            AuditLog::record('presence.settings', $i, ['old' => ($was['presence'] ?? []) + ['weekly_holidays' => data_get($was, 'hr.weekly_holidays')], 'new' => $new + ['weekly_holidays' => data_get($all, 'hr.weekly_holidays')]]);
        });
        return response()->json(['success' => true, 'data' => $this->state(), 'message' => __('messages.saved')]);
    }

    /** GET /presence/networks */
    public function index()
    {
        return response()->json(['success' => true, 'data' => PresenceNetwork::orderBy('id')->get()->map(fn ($n) => self::row($n))->values()]);
    }

    /** POST /presence/networks {bssid, ssid?, label?} */
    public function store(Request $request)
    {
        $request->merge(['bssid' => strtolower(str_replace('-', ':', trim((string) (is_scalar($request->input('bssid')) ? $request->input('bssid') : ''))))]);
        // 02:00:00:00:00:00 is what Android gives when the permission is missing
        $f = $request->validate(['bssid' => ['required', 'regex:/^[0-9a-f]{2}(:[0-9a-f]{2}){5}$/', 'not_in:02:00:00:00:00:00,00:00:00:00:00:00,ff:ff:ff:ff:ff:ff'], 'ssid' => 'nullable|string|max:64', 'label' => 'nullable|string|max:100'],
            ['bssid.*' => __('errors.presence_bad_address')]);
        $n = DB::transaction(function () use ($f, $request) {
            Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->first();
            $n = PresenceNetwork::firstOrNew(['bssid' => $f['bssid']]);
            if ($n->exists && $n->revoked_at === null) throw ValidationException::withMessages(['bssid' => __('errors.presence_router_known')]);
            $n->forceFill(['ssid' => $f['ssid'] ?? null, 'label' => $f['label'] ?? null, 'registered_by' => $request->user()->id, 'registered_at' => now(), 'revoked_at' => null, 'revoked_by' => null])->save();
            AuditLog::record('presence.network_saved', $n, ['label' => $n->label]);
            return $n;
        });
        return response()->json(['success' => true, 'data' => self::row($n), 'message' => __('messages.saved')], 201);
    }

    /** POST /presence/networks/{id}/revoke */
    public function revoke(Request $request, int $id)
    {
        $n = PresenceNetwork::findOrFail($id);
        if ($n->revoked_at === null) {
            $n->forceFill(['revoked_at' => now(), 'revoked_by' => $request->user()->id, 'last_ipv4' => null, 'last_ipv4_at' => null, 'last_ipv6' => null, 'last_ipv6_at' => null])->save();
            AuditLog::record('presence.network_revoked', $n, ['label' => $n->label]);
        }
        return response()->json(['success' => true, 'data' => self::row($n), 'message' => __('messages.saved')]);
    }

    private function state(): array
    {
        $i = Tenancy::current()->fresh();
        $s = $this->settings->all($i);
        $today = \Carbon\CarbonImmutable::now(\App\Services\Presence\PresencePeople::ZONE)->toDateString();
        $hours = $this->hours->all($i);
        $start = fn (string $type) => $this->hours->on($type, $today, null, $hours)['start'] ?? data_get($i->settings, 'devices.staff_start');
        $weekly = (array) data_get($i->settings, 'hr.weekly_holidays', []);
        return $s + ['weekly_holidays' => $weekly, 'fallback_start' => data_get($i->settings, 'devices.staff_start'),
            // D386 (2): the start times that count today
            'today' => ['name' => $this->hours->special($today, $hours)['name'] ?? null, 'teacher_start' => $start('teacher'), 'staff_start' => $start('staff')],
            'missing' => $this->settings->missing($s, $weekly),
            // WIFI.3: would a browser on the admin's present network be taken? The addresses themselves are never shown
            'browser_check' => ['here' => $this->browser->router(request()->ip()) !== null, 'known_at' => PresenceNetwork::active()->get()->flatMap(fn ($n) => [$n->last_ipv4_at, $n->last_ipv6_at])->filter()->max()?->toIso8601String()],
            // WIFI.2: attendance needs a record with a login
            'staff' => StaffMember::where('status', '!=', 'inactive')->count(), 'staff_without_login' => StaffMember::where('status', '!=', 'inactive')->whereNull('user_id')->count()];
    }

    private static function row(PresenceNetwork $n): array
    {
        return ['id' => $n->id, 'bssid' => $n->bssid, 'ssid' => $n->ssid, 'label' => $n->label, 'registered_at' => $n->registered_at?->toIso8601String(), 'revoked_at' => $n->revoked_at?->toIso8601String()];
    }
}
