<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\{AcademicYear, AuditLog, FeeCategory, FeeStructure, Program};
use App\Support\{Money, Tenancy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// D304 FCS.1: a fee head's amount per class (fee_structures, batch_id = 0) for one academic year or for every year (0);
// one amount for several ticked classes at once. 0 = the head does not apply to that class. Nothing is deleted.
class ClassAmountController extends Controller
{
    /** GET /fees/categories/{id}/class-amounts?academic_year_id= */
    public function index(Request $request, int $id)
    {
        $category = FeeCategory::findOrFail($id);
        $year = $this->year($request);
        $rows = FeeStructure::where('fee_category_id', $category->id)->where('batch_id', 0)->where('academic_year_id', $year)->pluck('amount', 'program_id');
        $data = Program::orderBy('sort_order')->orderBy('numeric_name')->orderBy('id')->get(['id', 'name'])
            ->map(fn ($p) => ['program_id' => $p->id, 'name' => $p->name, 'amount' => isset($rows[$p->id]) ? Money::format(Money::toPaisa((string) $rows[$p->id])) : null]);
        return response()->json(['success' => true, 'data' => ['category' => ['id' => $category->id, 'name' => $category->name, 'amount' => $category->amount],
            'academic_year_id' => $year, 'classes' => $data->values()]]);
    }

    /** PUT /fees/categories/{id}/class-amounts {academic_year_id, program_ids[], amount} */
    public function update(Request $request, int $id)
    {
        $category = FeeCategory::findOrFail($id);   // a foreign id is a 404 before the input is checked
        $own = fn (string $t) => Rule::exists($t, 'id')->where('institution_id', Tenancy::current()->id);
        $d = $request->validate(['academic_year_id' => ['nullable', 'integer', function ($a, $v, $fail) use ($own) { if ((int) $v !== 0 && !AcademicYear::whereKey($v)->exists()) $fail(__('validation.exists', ['attribute' => $a])); }],
            'program_ids' => 'required|array|min:1|max:100', 'program_ids.*' => ['integer', $own('programs')],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999', 'regex:/^\d+(\.\d{1,2})?$/']]);
        $year = (int) ($d['academic_year_id'] ?? 0);
        $amount = Money::format(Money::toPaisa((string) $d['amount']));
        DB::transaction(function () use ($category, $year, $d, $amount) {
            foreach (array_unique($d['program_ids']) as $pid) {
                FeeStructure::updateOrCreate(['program_id' => (int) $pid, 'batch_id' => 0, 'fee_category_id' => $category->id, 'academic_year_id' => $year], ['amount' => $amount]);
            }
            AuditLog::record('fee_structure.class_amounts', $category);
        });
        return $this->index($request->merge(['academic_year_id' => $year]), $id);
    }

    private function year(Request $request): int
    {
        $request->validate(['academic_year_id' => 'nullable|integer']);
        return (int) $request->input('academic_year_id', 0);
    }
}
