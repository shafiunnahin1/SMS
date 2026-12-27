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
    /** D294 SAF.1 (replaces D287 TSA.1's five fields): the admission form a teacher or staff member may fill for any student;
     *  status, admission date, class, deletion and fees stay with the admin */
    private const FORM_FIELDS = ['name', 'name_alt', 'photo', 'address', 'date_of_birth', 'guardian_phone', 'father_name', 'mother_name',
        'gender', 'blood_group', 'religion', 'studying_at'];
    private const DETAIL = ['user:id,name,name_alt', 'program:id,name', 'batch:id,name', 'activeEnrollments.batch', 'activeEnrollments.program'];

    public function __construct(private StudentService $students, private ConsentService $consents) {}

    public function index(Request $request)
    {
        $this->staffContext($request);   // D169 STW.2: staff only with the key in the selected department (D91)
        $request->validate(['q' => 'nullable|string|max:50', 'batch_id' => 'nullable|integer', 'program_id' => 'nullable|integer', 'group_id' => 'nullable|integer', 'per_page' => 'nullable|integer|min:1|max:100', 'admission' => 'nullable|in:incomplete', 'mine' => 'nullable|boolean'] + self::addressRules());
        // D287 TSA.1: `mine=1` narrows a teacher's list to their own classes/sections (the screen's default; any filter may be chosen)
        $mine = $request->boolean('mine') && $request->user()->role === 'teacher' ? $this->ownBatchIds($request) : null;
        $page = Student::with(['user:id,name,name_alt', 'program:id,name', 'batch:id,name,academic_year_id,group_id', 'batch.academicYear:id,name', 'batch.group:id,name'])
            ->when($mine !== null, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('status', 'active')->whereIn('batch_id', $mine ?: [0])))
            ->withExists(['enrollments as admission_pending' => fn ($q) => $q->where('status', 'pending'), 'enrollments as admission_active' => fn ($q) => $q->where('status', 'active')])
            ->when($request->input('batch_id'), fn ($q, $b) => $q->inBatch((int) $b))
            ->when($request->input('program_id'), fn ($q, $p) => $q->inProgram((int) $p))
            ->tap(fn ($q) => self::byAddress($q, $request->input('addr', [])))   // D318 AFL.1: the present address, district > ... > area
            ->when($request->input('group_id'), fn ($q, $g) => $q->inGroup((int) $g))   // D296 (4): class -> group -> section   // owner 2026-12-10: filter the list by class too
            // D275 ADF.2: students whose admission waits for its fee (a pending enrollment and no active one)
            ->when($request->input('admission') === 'incomplete', fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('status', 'pending'))
                ->whereDoesntHave('enrollments', fn ($e) => $e->where('status', 'active')))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('student_id', 'like', "{$s}%")
                ->orWhere('guardian_phone', 'like', "%{$s}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('name_alt', 'like', "%{$s}%"))))
            ->orderByDesc('id')->paginate((int) $request->input('per_page', 20));

        // D315 (2): how many students still miss gender or religion (filled the next time their form is saved)
        $missing = Student::where(fn ($w) => $w->whereNull('gender')->orWhere('gender', '')->orWhereNull('religion')->orWhere('religion', ''))->count();
        return StudentResource::collection($page)->additional(['success' => true, 'missing_required' => $missing]);
    }

    public function store(StoreStudentRequest $request)
    {
        $staff = $request->user()?->role === 'institution_staff';
        $this->staffContext($request);   // D169 STW.3: staff.student.store in the selected department (D91)
        // D169 (2): staff may not set a fee override (only the head / admin) and record no guardian consent (it stays not recorded)
        if ($staff && $request->filled('fee_override')) throw new \App\Exceptions\BusinessException(__('errors.forbidden'), 'forbidden', 403);
        $data = $request->validated();
        if ($staff) unset($data['consent_data'], $data['consent_sms'], $data['consent_guardian_name']);
        // D275 ADF.3 as amended by D317 (H): a discount with the admission by whoever may collect fees; anyone else requests one afterwards
        if (!empty($data['waivers']) && !app(\App\Services\Fees\FeeWaiverService::class)->mayGive($request->user(), \App\Http\Controllers\Fees\FeeWaiverController::department($request))) throw new \App\Exceptions\BusinessException('a discount needs the principal', 'discount_needs_approval', 403);
        $batch = isset($data['batch_id']) ? Batch::findOrFail($data['batch_id']) : null;
        $enrollment = array_filter(['roll_no' => $data['roll_no'] ?? null, 'fee_override' => $data['fee_override'] ?? null], fn ($v) => $v !== null);
        $profile = collect($data)->except(['batch_id', 'roll_no', 'fee_override', 'photo', 'consent_data', 'consent_sms', 'consent_guardian_name', 'waivers', 'permanent_same', 'sibling_of', 'sibling_index'])->all();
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
                app(\App\Services\Fees\FeeWaiverService::class)->create($w + ['student_id' => $student->id], $request->user(), \App\Http\Controllers\Fees\FeeWaiverController::department($request));
            }
            // D318 UPC.1: the elder's younger-sibling row is marked admitted, so its reminder turns off
            if (isset($data['sibling_of'])) app(\App\Services\UpcomingSiblingService::class)->markAdmitted(Student::findOrFail($data['sibling_of']), (int) $data['sibling_index'], $student);
            return $student->fresh();
        });

        return (new StudentResource($student->load(self::DETAIL)))->additional(['success' => true, 'message' => __('messages.admitted')])->response()->setStatusCode(201);
    }

    /** D318 AFL.1: the present-address levels, widest first */
    public const ADDRESS_LEVELS = ['district', 'upazila', 'union', 'village', 'area'];

    private static function addressRules(): array
    {
        return ['addr' => 'nullable|array:' . implode(',', self::ADDRESS_LEVELS)] + array_fill_keys(array_map(fn ($l) => "addr.$l", self::ADDRESS_LEVELS), 'nullable|string|max:100');
    }

    private static function byAddress($query, array $addr): void
    {
        foreach (self::ADDRESS_LEVELS as $level) if (filled($addr[$level] ?? null)) $query->where("present_address->$level", $addr[$level]);
    }

    /** D318 AFL.1: the stored values of one present-address level (under the levels already picked), for the searchable dropdowns */
    public function addressOptions(Request $request)
    {
        $this->staffContext($request);   // staff: staff.student.index in the selected department (D91), as the list
        $request->validate(['level' => 'required|in:' . implode(',', self::ADDRESS_LEVELS)] + self::addressRules());
        $level = $request->input('level');
        $parents = array_slice(self::ADDRESS_LEVELS, 0, array_search($level, self::ADDRESS_LEVELS, true));
        $query = Student::whereNotNull("present_address->$level");
        self::byAddress($query, array_intersect_key($request->input('addr', []), array_flip($parents)));
        $values = $query->pluck('present_address')->map(fn ($a) => trim((string) ($a[$level] ?? '')))->filter()->unique()->sort(\SORT_STRING)->values();
        return response()->json(['success' => true, 'data' => $values]);
    }

    /** D318 UPC.1: younger siblings to admit (age 4-5) and class-6 reminders (class 5 elsewhere, or age 10-12), for every institution user */
    public function upcomingSiblings()
    {
        return response()->json(['success' => true, 'data' => app(\App\Services\UpcomingSiblingService::class)->list()]);
    }

    public function show(Request $request, int $id)
    {
        $this->staffContext($request);
        $student = Student::with(self::DETAIL)->findOrFail($id);
        // D381 (4) STPW.1: a teacher has the password buttons for the own classes only (the staff and view-only sides are known to the screen)
        $password = $request->user()->role !== 'teacher' || StudentPasswordController::teaches($request, $student);
        return (new StudentResource($student))->additional(['success' => true, 'can_manage_password' => $password]);
    }

    /** D287 TSA.1: the batches (classes/sections) a teacher teaches or is class teacher of */
    private function ownBatchIds(Request $request): array
    {
        $teacher = \App\Models\Teacher::where('user_id', $request->user()->id)->first();
        return $teacher ? app(\App\Services\AcademicStructureService::class)->batchesOf($teacher)->pluck('id')->all() : [];
    }

    /** D169 STW.2 (D91): a staff request must name a selected department holding this route's exact key; the head is unaffected */
    private function staffContext(Request $request): void
    {
        if ($request->user()?->role === 'institution_staff') app(\App\Services\DepartmentRequestContextService::class)->forRoute($request);
    }

    public function update(UpdateStudentRequest $request, int $id)
    {
        $student = Student::findOrFail($id);
        $data = collect($request->validated())->except(['photo', 'permanent_same'])->all();   // D315 (6): the tick is not stored
        $role = $request->user()->role;
        if ($role === 'teacher' || $role === 'institution_staff') {
            $this->staffContext($request);   // staff: staff.student.update in the selected department (D91)
            $allowed = array_merge(self::FORM_FIELDS, \App\Support\StudentAdmissionForm::columns(), ['permanent_same']);
            $extra = array_diff(array_keys($request->except(['_method'])), $allowed);
            if ($extra) throw new \App\Exceptions\BusinessException(__('errors.forbidden'), 'forbidden', 403);
            $before = $student->only(array_keys($data)) + ['name' => $student->user?->name, 'name_alt' => $student->user?->name_alt];
            $student = $this->students->update($student, $data, $request->file('photo'));
            // the audit row names the changed fields only (no values: personal data, D27)
            $changed = array_keys(array_filter($data, fn ($v, $k) => json_encode($before[$k] ?? null) !== json_encode($v), ARRAY_FILTER_USE_BOTH));
            if ($request->hasFile('photo')) $changed[] = 'photo';
            \App\Models\AuditLog::record($role === 'teacher' ? 'student.updated_by_teacher' : 'student.updated_by_staff', $student, ['changed' => array_values($changed)]);
            return (new StudentResource($student->load(self::DETAIL)))->additional(['success' => true, 'message' => __('messages.saved')]);
        }
        $student = $this->students->update($student, $data, $request->file('photo'));
        return (new StudentResource($student->load(self::DETAIL)))->additional(['success' => true, 'message' => __('messages.saved')]);
    }

    public function destroy(int $id)
    {
        $this->students->delete(Student::findOrFail($id));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }
}
