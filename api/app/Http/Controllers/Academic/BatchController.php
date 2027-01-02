<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\BatchRequest;
use App\Http\Resources\BatchResource;
use App\Http\Resources\StaffBatchResource;
use App\Models\{Batch, Enrollment, Teacher};
use App\Services\AcademicStructureService;
use App\Services\{DepartmentAcademicReadService, DepartmentRequestContextService};
use Illuminate\Http\Request;

// Step 4.1 (docs/modules/academic-structure.md). index keeps the shape the admission form uses (Spike S4) and adds filters.
class BatchController extends Controller
{
    private const DETAIL = ['program:id,name', 'group:id,name', 'teacher.user:id,name', 'subjectTeachers.subject:id,name', 'subjectTeachers.teacher.user:id,name'];

    public function __construct(private AcademicStructureService $academic, private DepartmentRequestContextService $contexts, private DepartmentAcademicReadService $staffAcademic) {}

    public function index(Request $request)
    {
        $input = $request->validate(['program_id' => 'nullable|integer', 'group_id' => 'nullable|integer', 'status' => 'nullable|in:upcoming,running,completed,archived,all', 'academic_year_id' => ['nullable', 'regex:/^(\d+|none)$/']]);
        if ($request->user()->role === 'institution_staff') {
            return StaffBatchResource::collection($this->staffAcademic->listBatches($request->user(), $this->contexts->forRoute($request), $input))
                ->additional(['success' => true]);
        }
        $status = $request->input('status');
        $year = $request->input('academic_year_id');
        $batches = Batch::with(['program:id,name', 'group:id,name', 'teacher.user:id,name', 'academicYear:id,name'])->withCount('activeEnrollments')
            ->when($request->input('program_id'), fn ($q, $p) => $q->where('program_id', $p))
            ->when($request->input('group_id'), fn ($q, $g) => $q->where('group_id', $g))   // D296 (4): class -> group -> section
            ->when($year, fn ($q) => $year === 'none' ? $q->whereNull('academic_year_id') : $q->where('academic_year_id', (int) $year))   // D300 (1)
            ->when($status !== 'all', fn ($q) => $status ? $q->where('status', $status) : $q->whereIn('status', ['upcoming', 'running']))
            ->orderBy('program_id')->orderBy('name')->get();
        $marks = \App\Support\Examinees::marks($batches);   // D397: a section of an earlier year says so in every picker
        $batches = $batches->map(fn ($b) => ['mark' => $marks[$b->id] ?? null, 'id' => $b->id, 'name' => $b->name, ...\App\Support\SectionName::shown($b), 'label' => $b->label(), 'group' => $b->group ? ['id' => $b->group->id, 'name' => $b->group->name] : null, 'program' => $b->program ? ['id' => $b->program->id, 'name' => $b->program->name] : null,
                'monthly_fee' => $b->monthly_fee, 'max_capacity' => $b->max_capacity, 'status' => $b->status, 'shift' => $b->shift,
                'teacher' => $b->teacher ? ['id' => $b->teacher->id, 'name' => $b->teacher->user?->name] : null,
                'students_count' => $b->active_enrollments_count,
                'academic_year' => $b->academicYear ? ['id' => $b->academicYear->id, 'name' => $b->academicYear->name] : null]);

        return response()->json(['success' => true, 'data' => $batches]);
    }

    public function store(BatchRequest $request)
    {
        $batch = $this->academic->saveBatch($request->validated());
        return (new BatchResource($batch->load(self::DETAIL)->loadCount('activeEnrollments')))
            ->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id)
    {
        if ($request->user()->role === 'institution_staff') {
            return (new StaffBatchResource($this->staffAcademic->showBatch($request->user(), $this->contexts->forRoute($request), $id)))
                ->additional(['success' => true]);
        }
        $batch = Batch::with(self::DETAIL)->withCount('activeEnrollments')->findOrFail($id);
        // D324 FEE.3: the class's monthly fee fills "মাসিক বেতন" on the admission and promotion forms
        return (new BatchResource($batch))->additional(['success' => true, 'monthly_amounts' => app(\App\Services\FeeService::class)->classMonthly($batch)]);
    }

    public function update(BatchRequest $request, int $id)
    {
        $batch = $this->academic->saveBatch($request->validated(), Batch::findOrFail($id));
        return (new BatchResource($batch->load(self::DETAIL)->loadCount('activeEnrollments')))->additional(['success' => true, 'message' => __('messages.saved')]);
    }

    public function destroy(int $id)
    {
        $this->academic->deleteBatch(Batch::findOrFail($id));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    /** The batch's members = its ACTIVE enrollments (rule 1), ordered by roll */
    public function students(int $id)
    {
        $batch = Batch::findOrFail($id);
        $rows = Enrollment::with('student.user:id,name')->where('batch_id', $batch->id)->where('status', 'active')
            ->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->get()
            ->map(fn ($e) => ['enrollment_id' => $e->id, 'student_id' => $e->student_id, 'code' => $e->student?->student_id,
                'name' => $e->student?->user?->name, 'roll_no' => $e->roll_no, 'is_primary' => (bool) $e->is_primary, 'optional_subject_id' => $e->optional_subject_id, 'religion' => $e->student?->religion,   // D310, D316
                'guardian_phone' => $e->student?->guardian_phone, 'enrolled_at' => $e->enrolled_at?->toDateString()]);
        return response()->json(['success' => true, 'data' => $rows]);
    }

    /** GET /teacher/batches - the signed-in teacher's own batches (class teacher or subject teacher) */
    public function mine(Request $request)
    {
        $teacher = Teacher::where('user_id', $request->user()->id)->first();
        $staff = $request->user()->role === 'institution_staff';
        $batches = $staff
            ? $this->staffAcademic->ownBatches($request->user(), $this->contexts->forRoute($request))
            : ($teacher ? $this->academic->batchesOf($teacher) : collect());
        $marks = \App\Support\Examinees::marks($batches);
        return response()->json(['success' => true, 'data' => $batches->map(fn ($b) => ['id' => $b->id, ...($staff ? ['name' => \App\Support\SectionName::short($b) ?? $b->name] : ['name' => $b->name, ...\App\Support\SectionName::shown($b), 'label' => $b->label()]),
            ...(isset($marks[$b->id]) && (!$staff || $marks[$b->id]['exam']) ? ['mark' => $marks[$b->id]] : []),   // D401: as StaffBatchResource
            'program' => $b->program ? ['id' => $b->program->id, 'name' => $b->program->name] : null,
            'is_class_teacher' => $teacher && (int) $b->teacher_id === $teacher->id])->values()]);
    }
}
