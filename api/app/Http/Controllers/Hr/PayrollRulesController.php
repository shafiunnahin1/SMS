<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Institution};
use App\Services\Hr\{PayrollRunService, SalaryAccess};
use App\Support\{AdminPanel, Tenancy, WeeklyHoliday};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

// D400 (3) PRL.3: the institution's own rules for what is taken from a salary, kept in institutions.settings.payroll. Who prepares the pay sees
// them, only the admin changes them (the route). A run keeps the rules it was worked out with; an approved or paid one never changes.
class PayrollRulesController extends Controller
{
    /** GET /hr/payroll-rules */
    public function show(Request $request, SalaryAccess $access, PayrollRunService $runs): JsonResponse
    {
        $access->actor($request->user());

        return response()->json(['success' => true, 'data' => $this->rules($request, $runs)]);
    }

    /** PUT /hr/payroll-rules {lates_per_day: 0..31 (0 = late days take nothing), attendance_from: date|null} */
    public function update(Request $request, SalaryAccess $access, PayrollRunService $runs): JsonResponse
    {
        $access->actor($request->user());
        $f = $request->validate(['lates_per_day' => 'required|integer|between:0,31', 'attendance_from' => 'present|nullable|date_format:Y-m-d|after_or_equal:2000-01-01']);
        $new = ['lates_per_day' => (int) $f['lates_per_day'], 'attendance_from' => $f['attendance_from']];
        DB::transaction(function () use ($new) {
            $i = Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $all = $i->settings ?? [];
            $was = ['lates_per_day' => (int) data_get($all, 'payroll.late_policy.lates_per_day', 0), 'attendance_from' => data_get($all, 'payroll.attendance_from')];
            if ($was === $new) return;
            data_set($all, 'payroll.late_policy.lates_per_day', $new['lates_per_day']);
            data_set($all, 'payroll.attendance_from', $new['attendance_from']);
            $i->forceFill(['settings' => $all])->save();
            Tenancy::current()->setRawAttributes($i->getAttributes(), true);
            AuditLog::record('salary.rules', $i, ['old' => $was, 'new' => $new]);
        });

        return response()->json(['success' => true, 'data' => $this->rules($request, $runs), 'message' => __('messages.saved')]);
    }

    private function rules(Request $request, PayrollRunService $runs): array
    {
        $s = $runs->settings();

        return ['lates_per_day' => (int) $s['late_policy']['lates_per_day'], 'attendance_from' => $s['attendance_from'], 'weekly_holiday_set' => WeeklyHoliday::days() !== [],
            'may_edit' => $request->user()->role === 'admin' && !AdminPanel::active($request->user())];
    }
}
