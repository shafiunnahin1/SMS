<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\{StoreStudentRequest, UpdateStudentRequest};
use App\Http\Resources\StudentResource;
use App\Models\{Batch, Student};
use App\Services\{ConsentService, StudentService};
use App\Support\StudentFiles;
use Illuminate\Http\Request;

// Step 4.2: student CRUD. Admission = student + login + parent link + first enrollment (+ photo, + the guardian's paper consent).
class StudentController extends Controller
{
    private const DETAIL = ['user:id,name,name_alt', 'program:id,name', 'batch:id,name', 'activeEnrollments.batch', 'activeEnrollments.program'];

    public function __construct(private StudentService $students, private ConsentService $consents) {}

    public function index(Request $request)
    {
        $this->staffContext($request);   // D169 STW.2: staff only with the key in the selected department (D91)
        $request->validate(['q' => 'nullable|string|max:50', 'batch_id' => 'nullable|integer', 'program_id' => 'nullable|integer', 'per_page' => 'nullable|integer|min:1|max:100', 'admission' => 'nullable|in:incomplete']);
        $page = Student::with(['user:id,name,name_alt', 'program:id,name', 'batch:id,name'])
            ->withExists(['enrollments as admission_pending' => fn ($q) => $q->where('status', 'pending'), 'enrollments as admission_active' => fn ($q) => $q->where('status', 'active')])
            ->when($request->input('batch_id'), fn ($q, $b) => $q->inBatch((int) $b))
            ->when($request->input('program_id'), fn ($q, $p) => $q->inProgram((int) $p))   // owner 2026-12-10: filter the list by class too
            // D275 ADF.2: students whose admission waits for its fee (a pending enrollment and no active one)
            ->when($request->input('admission') === 'incomplete', fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('status', 'pending'))
                ->whereDoesntHave('enrollments', fn ($e) => $e->where('status', 'active')))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('student_id', 'like', "{$s}%")
                ->orWhere('guardian_phone', 'like', "%{$s}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('name_alt', 'like', "%{$s}%"))))
            ->orderByDesc('id')->paginate((int) $request->input('per_page', 20));

        return StudentResource::collection($page)->additional(['success' => true]);
    }

    public function store(StoreStudentRequest $request)
    {
        $staff = $request->user()?->role === 'institution_staff';
        $this->staffContext($request);   // D169 STW.3: staff.student.store in the selected department (D91)
        // D169 (2): staff may not set a fee override (only the head / admin) and record no guardian consent (it stays not recorded)
        if ($staff && $request->filled('fee_override')) throw new \App\Exceptions\BusinessException(__('errors.forbidden'), 'forbidden', 403);
        $data = $request->validated();
        if ($staff) unset($data['consent_data'], $data['consent_sms'], $data['consent_guardian_name']);
        // D275 ADF.3: a discount with the admission is the principal's; anyone else requests one afterwards (POST /fees/waivers)
        if (!empty($data['waivers']) && $request->user()->role !== 'admin') throw new \App\Exceptions\BusinessException('a discount needs the principal', 'discount_needs_approval', 403);
        $batch = isset($data['batch_id']) ? Batch::findOrFail($data['batch_id']) : null;
        $enrollment = array_filter(['roll_no' => $data['roll_no'] ?? null, 'fee_override' => $data['fee_override'] ?? null], fn ($v) => $v !== null);
        $profile = collect($data)->except(['batch_id', 'roll_no', 'fee_override', 'photo', 'consent_data', 'consent_sms', 'consent_guardian_name', 'waivers'])->all();
        $student = \Illuminate\Support\Facades\DB::transaction(function () use ($profile, $batch, $enrollment, $data, $request) {
            $student = $this->students->create($profile, $batch, $enrollment);
            if ($request->hasFile('photo')) $student->forceFill(['photo' => StudentFiles::storePhoto($student, $request->file('photo'))])->save();
            $guardian = ['name' => $data['consent_guardian_name'] ?? $data['father_name'] ?? $data['mother_name'] ?? null];
            foreach (['consent_data' => 'data_processing', 'consent_sms' => 'sms'] as $field => $type) {
                if (!empty($data[$field])) $this->consents->record($student, $type, 'paper', $guardian, $request->user()->id);
            }
            // D275 ADF.3: approved discounts in the same transaction; a one-time fee's period is `once`, a yearly fee's the admission year.
            // 100% on every admission-completing fee completes the admission at once (FeeWaiverService -> AdmissionCompletionService)
            foreach ($data['waivers'] ?? [] as $w) {
                $c = \App\Models\FeeCategory::findOrFail($w['fee_category_id']);
                $w['period'] ??= ['once' => 'once', 'yearly' => today()->format('Y')][$c->frequency] ?? null;
                app(\App\Services\Fees\FeeWaiverService::class)->create($w + ['student_id' => $student->id], $request->user());
            }
            return $student->fresh();
        });

        return (new StudentResource($student->load(self::DETAIL)))->additional(['success' => true, 'message' => __('messages.admitted')])->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id)
    {
        $this->staffContext($request);
        return (new StudentResource(Student::with(self::DETAIL)->findOrFail($id)))->additional(['success' => true]);
    }

    /** D169 STW.2 (D91): a staff request must name a selected department holding this route's exact key; the head is unaffected */
    private function staffContext(Request $request): void
    {
        if ($request->user()?->role === 'institution_staff') app(\App\Services\DepartmentRequestContextService::class)->forRoute($request);
    }

    public function update(UpdateStudentRequest $request, int $id)
    {
        $student = $this->students->update(Student::findOrFail($id), collect($request->validated())->except('photo')->all(), $request->file('photo'));
        return (new StudentResource($student->load(self::DETAIL)))->additional(['success' => true, 'message' => __('messages.saved')]);
    }

    public function destroy(int $id)
    {
        $this->students->delete(Student::findOrFail($id));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }
}
