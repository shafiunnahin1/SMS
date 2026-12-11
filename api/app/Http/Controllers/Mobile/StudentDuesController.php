<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\{Batch, Student};
use App\Services\FeeService;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * D279 (RM.2, mobile-app.md sections 4 and 16): GET /students/{id}/dues - one student's open dues on the admin's / accountant's
 * phone, loaded when the student is opened (the institution's dues are never bulk-synced). Read only: the web's /fees/dues answer
 * (FeeService::dueLines) plus `as_of` and a content `hash`; amounts as strings (G9), no guardian number.
 * Roles: admin and accountant. institution_staff needs the web's exact staff.fee.dues key in a department context, which the phone
 * API does not carry yet (the RM.2 staff part) - until then 403, the conservative reading of D279. Another institution's id: 404.
 */
class StudentDuesController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function show(Request $request, int $id)
    {
        if (!in_array($request->user()->role, ['admin', 'accountant'], true)) {
            return response()->json(['success' => false, 'error' => 'forbidden', 'message' => __('errors.forbidden')], 403);
        }
        $student = Student::with('user:id,name')->findOrFail($id);   // tenant scope: another institution's student is 404
        $lines = $this->fees->dueLines($student)->values();
        $data = [
            'student' => ['id' => $student->id, 'student_id' => $student->student_id, 'name' => $student->user?->name],
            'lines'   => $lines,
            'batches' => Batch::whereIn('id', $lines->pluck('batch_id')->unique())->pluck('name', 'id'),
            'total'   => Money::format($lines->sum(fn ($l) => Money::toPaisa($l['amount']))),
        ];
        $data['hash'] = substr(hash('sha256', json_encode($data)), 0, 32);
        $data['as_of'] = now()->toIso8601String();
        return response()->json(['success' => true, 'data' => $data]);
    }
}
