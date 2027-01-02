<?php

namespace App\Http\Controllers\Calendar;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution};
use App\Support\{Tenancy, WeeklyHoliday};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D386 (1) HRS.1: the weekly holiday of everybody, on the holidays tab of the academic calendar
class WeeklyHolidayController extends Controller
{
    /** GET /holidays/weekly */
    public function show()
    {
        return response()->json(['success' => true, 'data' => ['days' => WeeklyHoliday::days(Tenancy::current()->fresh())]]);
    }

    /** PUT /holidays/weekly {days: [5, 6]} - ISO days, 1 = Monday; [] = none */
    public function update(Request $request)
    {
        $f = $request->validate(['days' => 'present|array|list|max:6', 'days.*' => 'integer|between:1,7|distinct']);
        $days = array_map('intval', $f['days']);
        sort($days);
        DB::transaction(function () use ($days) {
            $i = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            // attendance by the router needs it (D383)
            if (!$days && data_get($i->settings, 'presence.mode') === 'on') throw ValidationException::withMessages(['days' => __('errors.presence_missing_weekly_holidays')]);
            $was = WeeklyHoliday::days($i);
            if ($was === $days) return;
            $all = $i->settings ?? [];
            data_set($all, 'hr.weekly_holidays', $days);
            $i->forceFill(['settings' => $all])->save();
            AuditLog::record('holiday.weekly', $i, ['old' => $was, 'new' => $days]);
        });
        return response()->json(['success' => true, 'data' => ['days' => $days], 'message' => __('messages.saved')]);
    }
}
