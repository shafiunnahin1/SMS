<?php

namespace App\Http\Controllers\Push;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Push\Push;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D365 (4b), (7) PUSH.1: the institution's push switch (off until switched on) and one switch per event; institutions.settings.push
class PushSettingController extends Controller
{
    public function __construct(private Push $push) {}

    /** GET /admin/settings/push */
    public function show()
    {
        return response()->json(['success' => true, 'data' => $this->state()]);
    }

    /** PUT /admin/settings/push {enabled?, events?: {type: bool}} - only the keys sent change */
    public function update(Request $request)
    {
        $f = $request->validate(['enabled' => 'required_without:events|boolean', 'events' => 'required_without:enabled|array|min:1', 'events.*' => 'boolean']);
        if (array_diff(array_keys($f['events'] ?? []), Push::EVENTS)) throw ValidationException::withMessages(['events' => __('validation.in', ['attribute' => 'events'])]);

        $i = app('currentInstitution');
        $settings = $i->settings ?? [];
        $push = (array) ($settings['push'] ?? []);
        if (isset($f['enabled'])) $push['enabled'] = (bool) $f['enabled'];
        if (isset($f['events'])) $push['events'] = array_merge((array) ($push['events'] ?? []), array_map(fn ($on) => (bool) $on, $f['events']));
        $changed = $push !== (array) ($settings['push'] ?? []);
        $settings['push'] = $push;
        if ($changed) DB::transaction(function () use ($i, $settings, $f) {
            $i->forceFill(['settings' => $settings])->save();
            AuditLog::record('push_settings.updated', $i, $f);
        });
        return response()->json(['success' => true, 'data' => $this->state(), 'message' => __('messages.saved')]);
    }

    private function state(): array
    {
        $i = app('currentInstitution')->fresh();
        return ['enabled' => $this->push->switchedOn($i), 'ready' => $this->push->ready(), 'events' => $this->push->events($i)];
    }
}
