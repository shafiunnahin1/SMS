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
        $d = $request->validate(['group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'program_id' => ['required', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'data' => $this->rolls->show($year, (int) $d['program_id'], self::group($d))]);
    }

    /** PUT /academic/years/{id}/roll-setup - {program_id, weights: [{exam_group_id, percent}]} */
    public function update(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'program_id' => ['required', 'integer', $this->own('programs')], 'weights' => 'present|array|max:20',
            'result_sheet_id' => ['sometimes', 'nullable', 'integer', $this->own('result_sheets')],   // D345 FRR.2
            'weights.*.exam_group_id' => ['required', 'integer', $this->own('exam_groups')], 'weights.*.percent' => 'required|integer|min:1|max:100',
            'absent_rule' => 'sometimes|in:zero,last', 'tie_rule' => 'sometimes|in:old_roll,last_exam_then_old_roll']);   // D317
        return response()->json(['success' => true, 'message' => __('messages.saved'),
            'data' => $this->rolls->save($year, (int) $d['program_id'], $d['weights'], $request->user()->id, $d['absent_rule'] ?? null, $d['tie_rule'] ?? null,
                array_key_exists('result_sheet_id', $d) ? ($d['result_sheet_id'] === null ? null : (int) $d['result_sheet_id']) : false, self::group($d))]);
    }

    /** D345 FRR.2: GET /academic/years/{id}/result-sheets?program_id= - published result sheets of the previous year to pick from */
    public function sheets(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['nullable', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'data' => $this->rolls->sheets($year, isset($d['program_id']) ? (int) $d['program_id'] : null)]);
    }

    /** POST /academic/years/{id}/roll-setup/apply - {program_id}: writes the rolls */
    public function apply(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'program_id' => ['required', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rolls->apply($year, (int) $d['program_id'], $request->user()->id, self::group($d))]);
    }

    /** D317 RSU.1: POST /academic/years/{id}/roll-setup/manual - {program_id, rows: [{id, roll_no|null}]} */
    public function manual(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'program_id' => ['required', 'integer', $this->own('programs')], 'rows' => 'required|array|min:1|max:2000',
            'rows.*.id' => 'required|integer|distinct', 'rows.*.roll_no' => 'present|nullable|integer|min:1|max:99999']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rolls->manual($year, (int) $d['program_id'], $d['rows'], $request->user()->id, self::group($d))]);
    }

    /** D317 RSU.1: POST /academic/years/{id}/roll-setup/lock - {program_id} */
    public function lock(Request $request, int $id)
    {
        return $this->setLock($request, $id, true);
    }

    /** D317 RSU.1: POST /academic/years/{id}/roll-setup/unlock - {program_id} (anyone with the page, owner 2026-12-13) */
    public function unlock(Request $request, int $id)
    {
        return $this->setLock($request, $id, false);
    }

    private function setLock(Request $request, int $id, bool $locked)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'program_id' => ['required', 'integer', $this->own('programs')]]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rolls->lock($year, (int) $d['program_id'], $locked, $request->user()->id, self::group($d))]);
    }

    /** D351 RPG.1: a group of the class, or null for the whole class */
    private static function group(array $d): ?int
    {
        return isset($d['group_id']) ? (int) $d['group_id'] : null;
    }

    private function own(string $table)
    {
        return Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
    }
}
