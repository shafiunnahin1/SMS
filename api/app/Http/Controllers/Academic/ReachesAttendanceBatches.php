<?php

namespace App\Http\Controllers\Academic;

use App\Exceptions\BusinessException;
use App\Models\Batch;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

// Step 4.3, D101, D169: whose attendance a person may take or see - one rule for the daily sheet, the report and the printed sheet (D403)
trait ReachesAttendanceBatches
{
    private function authorizeBatch(Request $request, Batch $batch, bool $take = true): ?array
    {
        if ($request->user()?->role === 'institution_staff') {
            if ($take) {
                // D169 (4) STW.5 + D101 (owner 2026-10-27: both): the selected department's key (D91), then either the staff member's own
                // batch as its class / subject teacher (D101) or an active grant for this batch (D169)
                $department = app(\App\Services\DepartmentRequestContextService::class)->forRoute($request);
                try { $own = $this->staffBatches($request)->whereKey($batch->id)->exists(); }
                catch (BusinessException) { $own = false; }   // a staff member who teaches nothing has no D101 batches - only grants
                if ($own) return ['department_id' => $department, 'grant_id' => null];
                $grant = app(\App\Services\StaffAttendanceGrantService::class)->activeGrant($request->user(), $batch->id);
                if (!$grant) throw new BusinessException('no attendance grant for this batch', 'forbidden', 403);
                return ['department_id' => $department, 'grant_id' => $grant->id];
            }
            if (!$this->staffBatches($request)->whereKey($batch->id)->exists()) throw new BusinessException('not your batch', 'forbidden', 403);
            return null;
        }
        if (!$this->attendance->canTake($request->user(), $batch)) throw new BusinessException('not your batch', 'forbidden', 403);
        return null;
    }

    /** D403: of the sections of a class, the chosen one and those the person may take (or see) too */
    private function reachable(Request $request, Batch $chosen, Collection $sections, bool $take = true): Collection
    {
        return $sections->filter(function (Batch $b) use ($request, $chosen, $take) {
            if ($b->is($chosen)) return true;
            try { $this->authorizeBatch($request, $b, $take); return true; }
            catch (BusinessException) { return false; }
        })->values();
    }

    /** D101: department staff reach only their own (class or subject teacher) upcoming/running batches, via D91 context + the route's exact key */
    private function staffBatches(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $department = app(\App\Services\DepartmentRequestContextService::class)->forRoute($request);
        $permission = app(\App\Services\DepartmentRoutePermissionResolver::class)->resolve($request)['permission'];
        return app(\App\Services\DepartmentAcademicReadService::class)->ownBatchQuery($request->user(), $department, $permission);
    }
}
