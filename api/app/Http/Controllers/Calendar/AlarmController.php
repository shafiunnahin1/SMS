<?php

namespace App\Http\Controllers\Calendar;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution};
use App\Services\Calendar\Alarms;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// D386 (4) WAKE.1: the morning alarm - the own choice of everybody, and the institution's switch
class AlarmController extends Controller
{
    public function __construct(private Alarms $alarms) {}

    /** GET /alarm: the own choice and the moments of the next 14 days; the site inside the app hands them to the app */
    public function show(Request $request) { return response()->json(['success' => true, 'data' => $this->alarms->state($request->user())]); }

    /** PUT /alarm {on?, minutes?}: the person's other choices in the column stay */
    public function update(Request $request)
    {
        $f = $request->validate(['on' => 'required_without:minutes|boolean', 'minutes' => 'required_without:on|integer|between:' . Alarms::MIN . ',' . Alarms::MAX]);
        $u = $request->user();
        abort_if($u->headOfficeId !== null, 403);
        $choice = Alarms::choice($u);
        if (isset($f['on'])) $choice['on'] = (bool) $f['on'];
        if (isset($f['minutes'])) $choice['minutes'] = (int) $f['minutes'];
        $u->forceFill(['notification_preferences' => array_merge($u->notification_preferences ?? [], ['alarm' => $choice])])->save();
        $this->alarms->changed([(int) $u->id]);   // the person's other phones
        return response()->json(['success' => true, 'data' => $this->alarms->state($u), 'message' => __('messages.saved')]);
    }

    /** GET /admin/settings/alarm */
    public function settings() { return response()->json(['success' => true, 'data' => $this->institution()]); }

    /** PUT /admin/settings/alarm {enabled} */
    public function saveSettings(Request $request)
    {
        $on = (bool) $request->validate(['enabled' => 'required|boolean'])['enabled'];
        DB::transaction(function () use ($on) {
            $i = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            if ($this->alarms->enabled($i) === $on) return;
            $all = $i->settings ?? [];
            $all['alarm'] = ['enabled' => $on];
            $i->forceFill(['settings' => $all])->save();
            AuditLog::record('alarm.settings', $i, ['enabled' => $on]);
        });
        return response()->json(['success' => true, 'data' => $this->institution(), 'message' => __('messages.saved')]);
    }

    private function institution(): array
    {
        $i = Tenancy::current()->fresh();
        return ['enabled' => $this->alarms->enabled($i), 'weekly_set' => is_array(data_get($i->settings, 'hr.weekly_holidays'))];
    }
}
