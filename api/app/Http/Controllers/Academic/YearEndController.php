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
}
