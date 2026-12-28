<?php

namespace App\Http\Controllers\Calendar;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution, Program};
use App\Services\Calendar\Hours;
use App\Services\Presence\PresenceSettings;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D386 (2) HRS.2: the regular hours and the special ones by date
class InstitutionHoursController extends Controller
{
    public function __construct(private Hours $hours, private PresenceSettings $presence) {}

    /** GET /institution-hours */
    public function show() { return response()->json(['success' => true, 'data' => $this->hours->forPage(Tenancy::current()->fresh())]); }

    /** PUT /institution-hours {regular: {teacher_start, ..., programs: [{program_id, start, end}]}, special: [{name, from, to, ...}]} - replaces all */
    public function update(Request $request)
    {
        $times = fn (string $at) => array_fill_keys(array_map(fn ($k) => "{$at}.{$k}", Hours::FIELDS), 'nullable|date_format:H:i')
            + ["{$at}.programs" => 'sometimes|array|list|max:60', "{$at}.programs.*.program_id" => 'required|integer', "{$at}.programs.*.start" => 'nullable|date_format:H:i', "{$at}.programs.*.end" => 'nullable|date_format:H:i'];
        $f = $request->validate(['regular' => 'required|array', 'special' => 'present|array|list|max:24', 'special.*.name' => 'required|string|max:60',
            'special.*.from' => 'required|date_format:Y-m-d', 'special.*.to' => 'required|date_format:Y-m-d'] + $times('regular') + $times('special.*'));
        $errors = [];
        $programs = Program::pluck('id')->flip();
        $regular = $this->read($f['regular'], 'regular', $programs, $errors);
        $special = [];
        foreach ($f['special'] as $n => $x) {
            $set = $this->read($x, "special.{$n}", $programs, $errors);
            if ($x['to'] < $x['from']) $errors["special.{$n}.to"] = __('errors.hours_dates');
            foreach ($special as $o) if ($x['from'] <= $o['to'] && $o['from'] <= $x['to']) $errors["special.{$n}.from"] = __('errors.hours_overlap', ['name' => $o['name']]);
            if (!array_filter($set)) $errors["special.{$n}.name"] = __('errors.hours_empty');
            $special[] = ['name' => $x['name'], 'from' => $x['from'], 'to' => $x['to']] + $set;
        }
        if ($errors) throw ValidationException::withMessages($errors);
        usort($special, fn ($a, $b) => $a['from'] <=> $b['from']);

        DB::transaction(function () use ($regular, $special) {
            $i = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $was = $this->hours->all($i);
            $all = $i->settings ?? [];
            $starts = array_intersect_key($regular, ['teacher_start' => 1, 'staff_start' => 1]) + ['teacher_start' => null, 'staff_start' => null];
            $presence = array_replace($this->presence->all($i), $starts);
            // attendance by the router needs the start times (D383)
            if ($presence['mode'] === 'on') {
                $gone = array_intersect(['teacher_start', 'staff_start'], $this->presence->missing($presence, [1]));
                if ($gone) throw ValidationException::withMessages(array_combine(array_map(fn ($k) => "regular.{$k}", $gone), array_map(fn ($k) => __("errors.presence_missing_{$k}"), $gone)));
            }
            $all['presence'] = array_replace((array) ($all['presence'] ?? []), $starts);
            $all['hours'] = ['regular' => array_diff_key($regular, $starts), 'special' => $special];
            $i->forceFill(['settings' => $all]);
            if ($this->hours->all($i) == $was) return;
            $i->save();
            AuditLog::record('hours.updated', $i, ['old' => $was, 'new' => $this->hours->all($i)]);
        });
        return response()->json(['success' => true, 'data' => $this->hours->forPage(Tenancy::current()->fresh()), 'message' => __('messages.saved')]);
    }

    /** the times that are filled in, with the classes by id */
    private function read(array $x, string $at, $programs, array &$errors): array
    {
        $out = array_filter(array_intersect_key($x, array_flip(Hours::FIELDS)));
        foreach (Hours::KINDS as $k) if (isset($out["{$k}_start"], $out["{$k}_end"]) && $out["{$k}_end"] <= $out["{$k}_start"]) $errors["{$at}.{$k}_end"] = __('errors.hours_end');
        foreach ($x['programs'] ?? [] as $n => $p) {
            $id = (int) $p['program_id'];
            if (!$programs->has($id) || isset($out['programs'][$id])) $errors["{$at}.programs.{$n}.program_id"] = __('errors.hours_class');
            if (empty($p['start']) && empty($p['end'])) $errors["{$at}.programs.{$n}.start"] = __('errors.hours_empty');
            if (!empty($p['start']) && !empty($p['end']) && $p['end'] <= $p['start']) $errors["{$at}.programs.{$n}.end"] = __('errors.hours_end');
            $out['programs'][$id] = ['start' => $p['start'] ?? null, 'end' => $p['end'] ?? null];
        }
        return $out;
    }
}
