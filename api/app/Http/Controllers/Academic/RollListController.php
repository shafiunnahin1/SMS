<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\{AcademicYear, Program};
use App\Services\Academic\RollListService;
use App\Services\PdfService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D307 AY.6: the new roll list (json or PDF) and publishing it (app + SMS) - principal, every teacher, staff
class RollListController extends Controller
{
    public function __construct(private RollListService $lists) {}

    /** GET /academic/years/{id}/roll-list?program_id=&format=pdf */
    public function show(Request $request, int $id, PdfService $pdf)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', Tenancy::current()->id)], 'program_id' => ['required', 'integer', $this->own()], 'format' => 'nullable|in:json,pdf']);
        $rows = $this->lists->rows($year, (int) $d['program_id'], isset($d['group_id']) ? (int) $d['group_id'] : null);
        if (($d['format'] ?? null) !== 'pdf') return response()->json(['success' => true, 'data' => $rows]);
        return response($pdf->render('pdf.roll-list', ['year' => $year, 'program' => Program::findOrFail($d['program_id']), 'rows' => $rows]), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="roll-list-' . $year->id . '-' . $d['program_id'] . '.pdf"',
        ]);
    }

    /** POST /academic/years/{id}/roll-list/publish - {program_id} */
    public function publish(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', Tenancy::current()->id)], 'program_id' => ['required', 'integer', $this->own()]]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->lists->publish($year, (int) $d['program_id'], $request->user()->id, isset($d['group_id']) ? (int) $d['group_id'] : null)]);
    }

    private function own()
    {
        return Rule::exists('programs', 'id')->where('institution_id', Tenancy::current()->id);
    }
}
