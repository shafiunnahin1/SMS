<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Services\Fees\PastYearDues;
use App\Support\AdminPanel;
use Illuminate\Http\Request;

// D399 YR.3: the unpaid dues of an ended academic year - a card on the fee heads page; only the admin sees the names and changes it
class PastYearDuesController extends Controller
{
    public function __construct(private PastYearDues $dues) {}

    /** GET /fees/past-years */
    public function index() { return response()->json(['success' => true, 'data' => $this->dues->view()]); }

    /** GET /fees/past-years/{id}: who owes what of that year, with the total */
    public function show(Request $request, int $id)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        return response()->json(['success' => true, 'data' => $this->dues->show($this->dues->year($id))]);
    }

    /** PUT /fees/past-years/{id} {on, students?, total?}: on only with the numbers just seen */
    public function save(Request $request, int $id)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        $year = $this->dues->year($id);
        $d = $request->validate(['on' => 'required|boolean', 'students' => 'required_if:on,true,1|integer|min:0', 'total' => ['required_if:on,true,1', 'regex:/^\d{1,10}(\.\d{1,2})?$/']]);
        $this->dues->set($year, $request->boolean('on'), isset($d['students']) ? (int) $d['students'] : null, $d['total'] ?? null);
        return $this->index();
    }
}
