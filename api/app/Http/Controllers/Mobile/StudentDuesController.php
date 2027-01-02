<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\{Batch, Student};
use App\Services\{DepartmentDutyPermissionService, FeeService};
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * D279 (RM.2, mobile-app.md sections 4 and 16): GET /students/{id}/dues - one student's open dues on the admin's / accountant's
 * phone, loaded when the student is opened (the institution's dues are never bulk-synced). Read only: the web's /fees/dues answer
 * (FeeService::dueLines) plus `as_of` and a content `hash`; amounts as strings (G9), no guardian number.
 * Roles: admin and accountant; institution_staff as on the web's /fees/dues (D101): one `X-Department-Id` header naming an active
 * department in which they hold `staff.fee.dues` today, else 403. Another institution's id: 404.
 */
class StudentDuesController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function show(Request $request, int $id)
    {
        $user = $request->user();
        if (!in_array($user->role, ['admin', 'accountant'], true) && !($user->role === 'institution_staff' && $this->staffMayRead($request))) {
            return response()->json(['success' => false, 'error' => 'forbidden', 'message' => __('errors.forbidden')], 403);
        }
        $student = Student::with('user:id,name')->findOrFail($id);   // tenant scope: another institution's student is 404
        $lines = $this->fees->dueLines($student)->values();
        $data = [
            'student' => ['id' => $student->id, 'student_id' => $student->student_id, 'name' => $student->user?->name],
            'lines'   => $lines,
            'batches' => Batch::whereIn('id', $lines->pluck('batch_id')->unique())->pluck('id', 'id')->map(fn ($b) => \App\Support\SectionName::title($b)),
            'total'   => Money::format($lines->sum(fn ($l) => Money::toPaisa($l['amount']))),
        ];
        $data['hash'] = substr(hash('sha256', json_encode($data)), 0, 32);
        $data['as_of'] = now()->toIso8601String();
        return response()->json(['success' => true, 'data' => $data]);
    }

    /** the web's DepartmentRequestContextService rule: exactly one numeric X-Department-Id and the exact key in that department */
    private function staffMayRead(Request $request): bool
    {
        $values = $request->headers->all('x-department-id');
        if (count($values) !== 1 || !is_string($values[0]) || !preg_match('/\A[0-9]{1,18}\z/', $values[0])) return false;
        $id = (int) $values[0];
        return $id > 0 && app(DepartmentDutyPermissionService::class)->has($request->user(), $id, 'staff.fee.dues');
    }
}
