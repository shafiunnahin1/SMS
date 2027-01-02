<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\{EnrollmentActionRequest, StoreEnrollmentRequest};
use App\Models\{Batch, Enrollment, Student};
use App\Services\EnrollmentService;

// Step 4.2 (academic-structure.md "API Endpoints"): every membership change goes through EnrollmentService, the only writer of the
// students.program_id/batch_id/roll_no cache. Nothing is deleted: leaving a batch is a status (rule 5).
class EnrollmentController extends Controller
{
    public function __construct(private EnrollmentService $enrollments) {}

    public function store(StoreEnrollmentRequest $request)
    {
        $data = $request->validated();
        $e = $this->enrollments->enroll(Student::findOrFail($data['student_id']), Batch::findOrFail($data['batch_id']),
            array_filter(['roll_no' => $data['roll_no'] ?? null, 'fee_override' => $data['fee_override'] ?? null], fn ($v) => $v !== null));
        return response()->json(['success' => true, 'data' => $this->row($e->load(['batch:id,name,group_id', 'batch.group:id,name', 'program:id,name']))], 201);
    }

    /** GET /students/{id}/enrollments - the full history, newest first */
    public function forStudent(\Illuminate\Http\Request $request, int $id)
    {
        $staff = $request->user()?->role === 'institution_staff';
        if ($staff) app(\App\Services\DepartmentRequestContextService::class)->forRoute($request);   // D169 STW.2 (D91)
        $student = Student::findOrFail($id);
        $rows = Enrollment::with(['batch:id,name,group_id,program_id,academic_year_id,monthly_fee', 'batch.group:id,name', 'program:id,name'])->where('student_id', $student->id)
            ->orderByRaw("status = 'active' desc")->orderByDesc('enrolled_at')->orderByDesc('id')->get();
        // D169 (3): staff never see a fee override (nor the monthly fee history)
        if ($staff) return response()->json(['success' => true, 'data' => $rows->map(fn ($e) => collect($this->row($e))->except('fee_override')->all())->values()]);
        // D324 FEE.3: the monthly fee history - what each class/section charged this student (own fee or the class amount)
        $fees = app(\App\Services\FeeService::class);
        return response()->json(['success' => true, 'data' => $rows->map(fn ($e) => $this->row($e) + ['monthly_fee' => $fees->resolveMonthlyAmount($e->setRelation('student', $student)),
            'monthly_fee_own' => $e->fee_override !== null])->values()]);
    }

    public function update(EnrollmentActionRequest $request, int $id)
    {
        $e = $this->enrollments->updateDetails(Enrollment::findOrFail($id), $request->validated());
        return response()->json(['success' => true, 'data' => $this->row($e->load(['batch:id,name,group_id', 'batch.group:id,name', 'program:id,name'])), 'message' => __('messages.saved')]);
    }

    /** D295 (4) PUT /batches/{id}/rolls - one transaction for the whole section */
    public function saveRolls(EnrollmentActionRequest $request, int $id)
    {
        $n = $this->enrollments->saveRolls(Batch::findOrFail($id), $request->validated()['rolls']);
        return response()->json(['success' => true, 'data' => ['changed' => $n], 'message' => __('messages.saved')]);
    }

    public function end(EnrollmentActionRequest $request, int $id)
    {
        $e = Enrollment::findOrFail($id);
        // D275 ADF.2: an incomplete admission (pending) can only be cancelled (dropped)
        $cancel = $e->status === 'pending' && $request->input('status') === 'dropped';
        if ($e->status !== 'active' && !$cancel) throw new \App\Exceptions\BusinessException('enrollment not active', 'enrollment_not_active', 422);
        $this->enrollments->end($e, $request->input('status'), $request->input('note'));
        return response()->json(['success' => true, 'data' => $this->row($e->fresh(['batch:id,name,group_id', 'batch.group:id,name', 'program:id,name'])), 'message' => __('messages.saved')]);
    }

    public function transfer(EnrollmentActionRequest $request, int $id)
    {
        $e = Enrollment::findOrFail($id);
        if ($e->status !== 'active') throw new \App\Exceptions\BusinessException('enrollment not active', 'enrollment_not_active', 422);
        $new = $this->enrollments->transfer($e, Batch::findOrFail($request->input('batch_id')), array_filter(['roll_no' => $request->input('roll_no')], fn ($v) => $v !== null));
        return response()->json(['success' => true, 'data' => $this->row($new->load(['batch:id,name,group_id', 'batch.group:id,name', 'program:id,name'])), 'message' => __('messages.saved')], 201);
    }

    private function row(Enrollment $e): array
    {
        $own = \App\Support\SectionName::sessionOf($e);   // D401 (1): the student's own board session
        return ['id' => $e->id, 'student_id' => $e->student_id, 'batch' => $e->batch ? ['id' => $e->batch->id, 'name' => $e->batch->name, ...\App\Support\SectionName::shown($e->batch, $own)] : null,
            'program' => $e->program ? ['id' => $e->program->id, 'name' => $e->program->name] : null, 'roll_no' => $e->roll_no,
            'fee_override' => $e->fee_override, 'optional_subject_id' => $e->optional_subject_id, 'group_id' => $e->batch?->group_id, 'is_primary' => (bool) $e->is_primary,
            'label' => \App\Support\SectionName::label($e->batch, $own) ?? (string) $e->program?->name,   // D296 (4)
            'status' => $e->status, 'enrolled_at' => $e->enrolled_at?->toDateString(), 'left_at' => $e->left_at?->toDateString(), 'note' => $e->note];
    }
}
