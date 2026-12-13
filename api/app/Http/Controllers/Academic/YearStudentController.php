<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\{AcademicYear, YearStudent};
use App\Services\Academic\YearStudentService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D300 (2)(3) AY.2: who is in which class of a coming academic year; admission (staff) and promotion (principal) are independent.
class YearStudentController extends Controller
{
    public function __construct(private YearStudentService $places) {}

    /** GET /academic/years/{id}/students?program_id= */
    public function index(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $request->validate(['program_id' => 'nullable|integer']);
        return response()->json(['success' => true, 'data' => $this->places->list($year, $request->integer('program_id') ?: null)]);
    }

    /** POST /academic/years/{id}/students - admission into a class of that year */
    public function store(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);   // another institution's year is a 404 before any validation
        $d = $request->validate(['student_id' => ['required', 'integer', $this->own('students')], 'program_id' => ['required', 'integer', $this->own('programs')],
            'group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'source' => 'sometimes|in:admission,repeat']);   // D317: repeat = the same class again
        $row = $this->places->place($year, $d['student_id'], $d['program_id'], $d['group_id'] ?? null, $d['source'] ?? 'admission', $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->places->row($row)], 201);
    }

    /** POST /academic/years/{id}/promote - the principal promotes students without admission */
    public function promote(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['required', 'integer', $this->own('programs')], 'group_id' => ['nullable', 'integer', $this->own('academic_groups')],
            'student_ids' => 'required|array|min:1|max:500', 'student_ids.*' => 'integer']);
        $out = $this->places->promote($year, $d['program_id'], $d['group_id'] ?? null, $d['student_ids'], $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $out]);
    }

    /** DELETE /academic/years/{id}/students/{studentId} - take back a student's place; D317 (C)(b): answers the receipts to refund */
    public function destroy(int $id, int $studentId)
    {
        $row = YearStudent::where('academic_year_id', AcademicYear::findOrFail($id)->id)->where('student_id', $studentId)->firstOrFail();
        $this->places->cancel($row);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['receipts' => $this->places->receipts($row)]]);
    }

    /** D317 (C)(a): POST /academic/years/{id}/students/{studentId}/special-promote {reason} */
    public function specialPromote(Request $request, int $id, int $studentId)
    {
        $row = YearStudent::where('academic_year_id', AcademicYear::findOrFail($id)->id)->where('student_id', $studentId)->firstOrFail();
        $d = $request->validate(['reason' => 'required|string|min:3|max:500']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->places->row($this->places->specialPromote($row, $d['reason'], $request->user()->id))]);
    }

    private function own(string $table)
    {
        return Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
    }
}
