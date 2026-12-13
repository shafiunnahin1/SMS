<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\SubjectRequest;
use App\Http\Resources\SubjectResource;
use App\Models\Subject;
use App\Services\AcademicStructureService;
use App\Services\{DepartmentAcademicReadService, DepartmentRequestContextService};
use App\Http\Resources\StaffSubjectResource;
use Illuminate\Http\Request;

// Step 4.1: subjects belong to a program (schema.sql `subjects`)
class SubjectController extends Controller
{
    public function __construct(private AcademicStructureService $academic, private DepartmentRequestContextService $contexts, private DepartmentAcademicReadService $staffAcademic) {}

    public function index(Request $request)
    {
        if ($request->user()->role === 'institution_staff') {
            $departmentId = $this->contexts->forRoute($request);
            $filters = $request->validate(['program_id' => 'nullable|integer']);
            return StaffSubjectResource::collection($this->staffAcademic->listSubjects($request->user(), $departmentId, $filters))
                ->additional(['success' => true]);
        }
        $request->validate(['program_id' => 'nullable|integer', 'group_id' => 'nullable|integer']);
        $subjects = Subject::with(['program:id,name', 'teacher.user:id,name', 'groupLinks'])
            ->when($request->input('program_id'), fn ($q, $p) => $q->where('program_id', $p))
            ->when($request->input('group_id'), fn ($q, $g) => $q->where(fn ($w) => $w->where(fn ($n) => $n->whereDoesntHave('groupLinks')->where(fn ($c) => $c->whereNull('group_id')->orWhere('group_id', $g)))->orWhereHas('groupLinks', fn ($l) => $l->where('group_id', $g))))   // D296 GRP.3, D308: the class's common subjects + this group's
            ->orderBy('program_id')->orderBy('name')->get();
        return SubjectResource::collection($subjects)->additional(['success' => true]);
    }

    public function store(SubjectRequest $request)
    {
        $subject = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $subject = Subject::create(collect($request->validated())->except('group_ids')->all());
            $subject->syncGroups($request->groupIds() ?? []);   // D308
            return $subject;
        });
        return (new SubjectResource($subject->load(['program:id,name', 'teacher.user:id,name', 'groupLinks'])))
            ->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id)
    {
        if ($request->user()->role === 'institution_staff') {
            return (new StaffSubjectResource($this->staffAcademic->showSubject($request->user(), $this->contexts->forRoute($request), $id)))
                ->additional(['success' => true]);
        }
        return (new SubjectResource(Subject::with(['program:id,name', 'teacher.user:id,name', 'groupLinks'])->findOrFail($id)))->additional(['success' => true]);
    }

    public function update(SubjectRequest $request, int $id)
    {
        // D200 SUBL.2: institution lock; moving a subject to another program invalidates the cover slots of its routine periods
        $subject = app(\App\Services\Substitution\InstitutionLock::class)->run(function () use ($request, $id) {
            $subject = Subject::findOrFail($id);
            $subject->fill(collect($request->validated())->except('group_ids')->all());
            if ($subject->isDirty('program_id')) {
                app(\App\Services\Substitution\SlotInvalidator::class)->sourceChanged(\App\Models\Routine::where('subject_id', $subject->id)->pluck('id')->all(), 'routine_changed', 'subject', $subject->id);
            }
            $subject->save();
            if (($ids = $request->groupIds()) !== null) $subject->syncGroups($ids);   // D308
            return $subject;
        });
        return (new SubjectResource($subject->load(['program:id,name', 'teacher.user:id,name', 'groupLinks'])))->additional(['success' => true, 'message' => __('messages.saved')]);
    }

    public function destroy(int $id)
    {
        $this->academic->deleteSubject(Subject::findOrFail($id));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }
}
