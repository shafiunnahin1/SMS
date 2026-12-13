<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Academic\RollSetupService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D300 (5) AY.3: roll setup of a class in a coming year - teachers and all staff
class RollSetupController extends Controller
{
    public function __construct(private RollSetupService $rolls) {}

    /** GET /academic/years/{id}/roll-setup?program_id= - the setup, exam groups to choose from and the ranked preview */
    public function show(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['required', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'data' => $this->rolls->show($year, (int) $d['program_id'])]);
    }

    /** PUT /academic/years/{id}/roll-setup - {program_id, weights: [{exam_group_id, percent}]} */
    public function update(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['required', 'integer', $this->own('programs')], 'weights' => 'required|array|min:1|max:20',
            'weights.*.exam_group_id' => ['required', 'integer', $this->own('exam_groups')], 'weights.*.percent' => 'required|integer|min:1|max:100']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rolls->save($year, (int) $d['program_id'], $d['weights'], $request->user()->id)]);
    }

    /** POST /academic/years/{id}/roll-setup/apply - {program_id}: writes the rolls */
    public function apply(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['required', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rolls->apply($year, (int) $d['program_id'], $request->user()->id)]);
    }

    private function own(string $table)
    {
        return Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
    }
}
