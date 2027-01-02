<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Academic\YearEndService;

// D348 YE.3: the "year end and new academic year" page - one summary row per class (read only)
class YearEndController extends Controller
{
    /** GET /academic/years/{id}/year-end ({id} = the coming academic year) */
    public function show(int $id, YearEndService $svc)
    {
        return response()->json(['success' => true, 'data' => $svc->summary(AcademicYear::findOrFail($id))]);
    }

    /** D399 YR.1 GET /academic/years/{id}/moves: who moved into the started year, who did not and why */
    public function moves(int $id, \App\Services\Academic\YearSwitchService $switch)
    {
        return response()->json(['success' => true, 'data' => $switch->report(AcademicYear::findOrFail($id))]);
    }

    /** D399 YR.1 POST /academic/years/{id}/moves {ready}: "apply now" - the first time the number just seen is needed, later it only tries again */
    public function applyMoves(\Illuminate\Http\Request $request, int $id, \App\Services\Academic\YearSwitchService $switch)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['ready' => 'required|integer|min:0']);
        $switch->confirm($year, (int) $d['ready']);
        return response()->json(['success' => true, 'message' => __('messages.saved')], 202);
    }
}
