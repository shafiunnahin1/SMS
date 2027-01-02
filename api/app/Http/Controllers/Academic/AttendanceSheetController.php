<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\AttendanceService;
use App\Services\Attendance\MonthSheet;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D403 ATS.1: the monthly attendance sheet on paper, for a classroom without phone or computer. Printed by whoever may take the
// attendance of that section.
class AttendanceSheetController extends Controller
{
    use ReachesAttendanceBatches;

    public function __construct(private AttendanceService $attendance, private MonthSheet $sheets) {}

    /** GET /attendance/sheet?batch_id=&month=YYYY-MM&filled=0|1&whole=0|1 - PDF; filled = with the days already saved, whole = every section of the class */
    public function show(Request $request, PdfService $pdf)
    {
        $months = array_map(fn ($n) => now()->startOfMonth()->addMonths($n)->format('Y-m'), [-1, 0, 1]);
        $d = $request->validate(['batch_id' => 'required|integer', 'month' => ['required', 'date_format:Y-m', Rule::in($months)], 'filled' => 'nullable|boolean', 'whole' => 'nullable|boolean']);
        $batch = Batch::findOrFail($d['batch_id']);
        $this->authorizeBatch($request, $batch);
        $batches = $request->boolean('whole') ? $this->reachable($request, $batch, $this->sheets->sections($batch)) : collect([$batch]);
        $sheets = $this->sheets->sheets($batches, $d['month'], $request->boolean('filled'));
        return response($pdf->render('pdf.attendance-sheet', ['bare' => true, 'sheets' => $sheets], 'a4', 'landscape'), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="attendance-sheet-' . $batch->id . '-' . $d['month'] . '.pdf"',
        ]);
    }
}
