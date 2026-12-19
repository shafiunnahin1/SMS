<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Academic\YearSectionService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D300 (6), D306 AY.4: sections of a class in a coming year and dividing its students (every teacher, staff, principal)
class YearSectionController extends Controller
{
    public function __construct(private YearSectionService $sections) {}

    /** GET /academic/years/{id}/sections?program_id=&group_id= */
    public function index(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate($this->classRules());
        return response()->json(['success' => true, 'data' => $this->sections->show($year, (int) $d['program_id'], isset($d['group_id']) ? (int) $d['group_id'] : null)]);
    }

    /** POST /academic/years/{id}/sections - {program_id, group_id?, names[]} */
    public function store(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate($this->classRules() + ['names' => 'required|array|min:1|max:26', 'names.*' => 'required|string|max:50']);
        return response()->json(['success' => true, 'message' => __('messages.saved'),
            'data' => $this->sections->create($year, (int) $d['program_id'], isset($d['group_id']) ? (int) $d['group_id'] : null, $d['names'])], 201);
    }

    /** POST /academic/years/{id}/sections/divide - {program_id, group_id?, method, ranges | odd/even | male/female batch ids} */
    public function divide(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate($this->classRules() + [
            'method' => 'required|in:serial,odd_even,gender',
            'ranges' => 'required_if:method,serial|array|max:26', 'ranges.*.batch_id' => 'required|integer', 'ranges.*.from' => 'required|integer|min:1', 'ranges.*.to' => 'required|integer|gte:ranges.*.from',
            'odd_batch_id' => 'required_if:method,odd_even|integer', 'even_batch_id' => 'required_if:method,odd_even|integer|different:odd_batch_id',
            'male_batch_id' => 'required_if:method,gender|integer', 'female_batch_id' => 'required_if:method,gender|integer',
        ]);
        return response()->json(['success' => true, 'message' => __('messages.saved'),
            'data' => $this->sections->divide($year, (int) $d['program_id'], isset($d['group_id']) ? (int) $d['group_id'] : null, $d['method'], $d)]);
    }

    /** POST /academic/years/{id}/sections/transfer - {student_ids[], batch_id} */
    public function transfer(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['student_ids' => 'required|array|min:1|max:500', 'student_ids.*' => 'integer', 'batch_id' => ['required', 'integer', $this->own('batches')]]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['moved' => $this->sections->transfer($year, $d['student_ids'], (int) $d['batch_id'])]]);
    }

    private function classRules(): array
    {
        return ['program_id' => ['required', 'integer', $this->own('programs')], 'group_id' => ['nullable', 'integer', $this->own('academic_groups')]];
    }

    private function own(string $table)
    {
        return Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
    }
}
