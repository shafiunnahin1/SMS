<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\FeeCategory;
use App\Services\Fees\ExamineeFees;
use App\Support\AdminPanel;
use Illuminate\Http\Request;

// D397 BRD.1: what the SSC / HSC examinees pay after their academic year - a card on the fee heads page; only the admin changes it
class ExamineeFeeController extends Controller
{
    public function __construct(private ExamineeFees $fees) {}

    /** GET /fees/examinees */
    public function index() { return response()->json(['success' => true, 'data' => $this->fees->view()]); }

    /** PUT /fees/examinees/heads/{id} {on} */
    public function head(Request $request, int $id)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        $c = FeeCategory::findOrFail($id);
        $request->validate(['on' => 'required|boolean']);
        $this->fees->setHead($c, $request->boolean('on'));
        return $this->index();
    }

    /** GET /fees/examinees/first-stage: the unpaid class 9 / 11 dues, by name, with the total */
    public function firstStage(Request $request)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        return response()->json(['success' => true, 'data' => $this->fees->firstStage()]);
    }

    /** PUT /fees/examinees/first-stage {on, students?, total?}: on only with the numbers just seen */
    public function saveFirstStage(Request $request)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        $d = $request->validate(['on' => 'required|boolean', 'students' => 'required_if:on,true,1|integer|min:0', 'total' => ['required_if:on,true,1', 'regex:/^\d{1,10}(\.\d{1,2})?$/']]);
        $this->fees->setFirstStage($request->boolean('on'), isset($d['students']) ? (int) $d['students'] : null, $d['total'] ?? null);
        return $this->index();
    }
}
