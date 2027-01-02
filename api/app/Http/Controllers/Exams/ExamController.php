<?php

namespace App\Http\Controllers\Exams;

use App\Services\Exams\{ExamPaperService, ExamYears};
use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\{ExamRequest, ExamSubjectsRequest};
use App\Http\Resources\ExamResource;
use App\Models\Exam;
use App\Services\ExamService;
use Illuminate\Http\Request;

// Step 4.5 (admin): exams of a program or a single batch; their subjects (schedule, full/pass marks, parts); publish
class ExamController extends Controller
{
    public function __construct(private ExamService $exams, private \App\Services\Exams\ExamScopeService $scope) {}

    /** D297 (4) EXG.2: a teacher only for the classes / subjects they teach; admin and staff for all */
    private function own(Request $request, Exam $exam): Exam
    {
        $this->scope->assertExam($this->scope->of($request->user()), $exam);
        return $exam;
    }

    public function index(Request $request)
    {
        $f = $request->validate(['program_id' => 'nullable|integer', 'academic_year' => 'nullable|integer', 'status' => 'nullable|in:upcoming,ongoing,completed,published']);
        $f += $request->validate(['exam_group_id' => 'nullable|string']);   // D297: a group's id, or 'none' for the old exams
        $exams = Exam::with(['program:id,name', 'batch:id,name', 'group:id,name', 'studentsYear'])->withCount('subjects')->withExists('results')
            ->when($f['program_id'] ?? null, fn ($q, $v) => $q->where('program_id', $v))
            ->when($f['academic_year'] ?? null, fn ($q, $v) => $q->where('academic_year', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($this->scope->of($request->user()), fn ($q, $sc) => $q->whereIn('program_id', $sc['programs']))   // D297 EXG.2
            ->when($f['exam_group_id'] ?? null, fn ($q, $v) => $v === 'none' ? $q->whereNull('exam_group_id') : $q->where('exam_group_id', (int) $v))
            ->orderByDesc('academic_year')->orderByDesc('id')->get();
        return ExamResource::collection($exams)->additional(['success' => true]);
    }

    public function store(ExamRequest $request)
    {
        $data = $request->validated();
        if ($sc = $this->scope->of($request->user())) {                          // D297 EXG.2: a teacher's own class, own subjects only
            $this->scope->assertProgram($sc, (int) $data['program_id']);
            if (isset($data['subject_ids'])) $this->scope->assertSubjects($sc, $data['subject_ids']);
            else $data['subject_ids'] = \App\Models\Subject::where('program_id', $data['program_id'])->whereIn('id', $sc['subjects'])->pluck('id')->all();
        }
        if (isset($data['academic_year_id'])) app(ExamYears::class)->assertOffered((int) $data['program_id'], $data['batch_id'] ?? null, (int) $data['academic_year_id']);   // D397 BRD.2
        $exam = $this->exams->create($data);
        return (new ExamResource($this->load($exam)))->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }

    /** D397 BRD.2: GET /exams/batch-options?program_id=&exam_group_id= - whose students a new exam may be for, and the first choice */
    public function batchOptions(Request $request, ExamYears $years)
    {
        $f = $request->validate(['program_id' => 'required|integer', 'exam_group_id' => 'nullable|integer']);
        $p = \App\Models\Program::findOrFail($f['program_id']);
        return response()->json(['success' => true, 'data' => ['options' => $years->offered($p->id), 'first' => $years->forNew($p->id, $f['exam_group_id'] ?? null)]]);
    }

    /** D398 (2) BRD.2: GET /exams/batches - the exams whose batch is not known; ?exam_group_id= every exam of one group; ?exam_id= one exam */
    public function batches(Request $request, ExamYears $years)
    {
        $f = $request->validate(['exam_group_id' => 'nullable|integer', 'exam_id' => 'nullable|integer']);
        return response()->json(['success' => true, 'data' => $years->listed($f['exam_group_id'] ?? null, $f['exam_id'] ?? null)]);
    }

    /** D398 (2)(3) BRD.2: PUT /exams/batches {exam_ids, academic_year_id} - all of them or none */
    public function setBatches(Request $request, ExamYears $years)
    {
        $f = $request->validate(['exam_ids' => 'required|array|min:1|max:200', 'exam_ids.*' => 'integer|distinct', 'academic_year_id' => 'required|integer']);
        $years->set($f['exam_ids'], (int) $f['academic_year_id']);
        return response()->json(['success' => true, 'message' => __('messages.saved')]);
    }

    public function show(Request $request, int $id)
    {
        return (new ExamResource($this->load($this->own($request, Exam::findOrFail($id)))))->additional(['success' => true]);
    }

    public function update(Request $request, int $id)
    {
        $exam = $this->own($request, Exam::findOrFail($id));    // another tenant's id is a 404 before the input is checked
        $exam->update(app(ExamRequest::class)->validated());
        return (new ExamResource($this->load($exam)))->additional(['success' => true, 'message' => __('messages.saved')]);
    }

    /** D340: ?confirm=1 deletes an exam with marks (and, for admin, a published one) */
    public function destroy(Request $request, int $id)
    {
        $exam = $this->own($request, Exam::findOrFail($id));
        $this->exams->delete($exam, $request->user(), $request->boolean('confirm'));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    public function publish(int $id)
    {
        $exam = Exam::findOrFail($id);
        $unsubmitted = app(\App\Services\Exams\MarkSubmissionService::class)->unsubmitted($exam);   // D162 (4): a warning, never a block
        return (new ExamResource($this->load($this->exams->publish($exam))))->additional(['success' => true, 'message' => __('messages.saved'), 'unsubmitted' => $unsubmitted]);
    }

    public function subjects(Request $request, int $id)
    {
        $exam = $this->own($request, Exam::findOrFail($id));
        $links = app(ExamPaperService::class)->linksOf($exam);
        $flow = app(\App\Services\Exams\MarkSubmissionService::class);
        $subjects = $this->exams->subjectsOf($exam);
        // D341 EXF.2: each subject's departments (none = common to all) for the department folders
        $names = \App\Models\AcademicGroup::whereIn('id', $subjects->flatMap(fn ($es) => $es->subject?->groupIds() ?? [])->unique()->values())
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'sort_order']);
        return response()->json(['success' => true, 'data' => $subjects->map(fn ($es) => $this->subjectRow($es) + ['papers' => $links[$es->subject_id] ?? [], 'submission' => $flow->stateOf($es),
            'progress' => $this->exams->progressOf($exam, $es),   // D338 (1)
            'groups' => $names->whereIn('id', $es->subject?->groupIds() ?? [])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'sort_order' => (int) $g->sort_order])->values()])]);
    }

    /** D338 (4) EXF.1: GET /exams/part-kinds - the institution's own question kinds; DELETE with {name} takes one off the list */
    public function partKinds(Request $request, \App\Services\InstitutionSettings $settings)
    {
        $i = \App\Support\Tenancy::current();
        if ($request->isMethod('delete')) {
            $f = $request->validate(['name' => 'required|string|max:50']);
            $settings->forgetPartKind($i, $f['name']);
            $i->refresh();
        }
        return response()->json(['success' => true, 'data' => ['kinds' => $settings->partKinds($i)]]);
    }

    public function updateSubjects(Request $request, int $id)
    {
        $exam = $this->own($request, Exam::findOrFail($id));
        $rows = app(ExamSubjectsRequest::class)->validated()['subjects'];
        $this->scope->assertSubjects($this->scope->of($request->user()), array_column($rows, 'subject_id'));   // D297 EXG.2
        $rows = $this->exams->updateSubjects($exam, $rows);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $rows->map(fn ($es) => $this->subjectRow($es))]);
    }

    /** D297 (3) EXG.1: DELETE /exams/{id}/subjects/{subjectId} - only while the subject has no marks */
    public function removeSubject(Request $request, int $id, int $subjectId)
    {
        $exam = $this->own($request, Exam::findOrFail($id));
        $this->scope->assertSubjects($this->scope->of($request->user()), [$subjectId]);
        $this->exams->removeSubject($exam, $subjectId, $request->user(), $request->boolean('confirm'));   // D340
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    /** D158 (3): link a final question paper to one exam subject (its mark parts follow the paper) */
    public function linkPaper(Request $request, int $id, int $subjectId, ExamPaperService $papers)
    {
        $exam = Exam::findOrFail($id);                                           // another institution's exam is 404 before any validation
        $data = $request->validate(['qb_paper_id' => 'required|integer', 'qb_subject_id' => 'nullable|integer']);   // D159 (1): one block of a multi-subject paper
        $papers->link($exam, $subjectId, (int) $data['qb_paper_id'], isset($data['qb_subject_id']) ? (int) $data['qb_subject_id'] : null, $request->user());
        return $this->subjects($request, $id);
    }

    /** ?link_id= removes that one link (D159 (2): a subject may have several); without it every link of the subject */
    public function unlinkPaper(Request $request, int $id, int $subjectId, ExamPaperService $papers)
    {
        $exam = Exam::findOrFail($id);
        $linkId = $request->validate(['link_id' => 'nullable|integer'])['link_id'] ?? null;
        $papers->unlink($exam, $subjectId, $linkId ? (int) $linkId : null);
        return $this->subjects($request, $id);
    }

    /** GET /exams/{id}/merit-list?batch_id=&format=pdf - rank, student, total, percentage; a tie shares the rank; D161 (1): as a PDF */
    public function meritList(Request $request, int $id, \App\Services\PdfService $pdf)
    {
        $exam = Exam::with('program:id,name')->findOrFail($id);
        $f = $request->validate(['batch_id' => 'nullable|integer', 'group_id' => 'nullable|integer', 'format' => 'nullable|in:json,pdf']);
        $batchId = isset($f['batch_id']) ? (int) $f['batch_id'] : null;
        $groupId = isset($f['group_id']) ? (int) $f['group_id'] : null;   // D296 GRP.4: class + group
        $merit = $this->exams->meritList($exam, $batchId, $groupId);
        if (($f['format'] ?? null) !== 'pdf') return response()->json(['success' => true, 'data' => $merit]);
        $batchName = $batchId ? \App\Support\SectionName::short($batchId) : ($groupId ? \App\Models\AcademicGroup::whereKey($groupId)->value('name') : \App\Support\SectionName::short($exam->batch));
        return response($pdf->render('pdf.merit-list', ['issued' => app(\App\Services\InstitutionNames::class)->onExam(\App\Support\Tenancy::current(), $exam, 'results'), 'exam' => $exam, 'merit' => $merit, 'batchName' => $batchName]), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="merit-list-' . $exam->id . '.pdf"',
        ]);
    }

    /** D161 (2): the admin's "Send SMS" after publishing - queues once, then sends every pending / failed message; answers the report */
    public function sendResultSms(Request $request, int $id, \App\Services\Exams\ResultSmsService $sms)
    {
        return response()->json(['success' => true, 'data' => $sms->run(Exam::findOrFail($id), $request->user())]);
    }

    /** D161 (2): sent / total with pending, failed and skipped, for results and corrections */
    public function resultSmsReport(int $id, \App\Services\Exams\ResultSmsService $sms)
    {
        return response()->json(['success' => true, 'data' => $sms->report(Exam::findOrFail($id))]);
    }

    private function load(Exam $exam): Exam
    {
        return $exam->load(['program:id,name', 'batch:id,name', 'group:id,name', 'studentsYear'])->loadCount('subjects')->loadExists('results');
    }

    private function subjectRow($es): array
    {
        return ['subject_id' => $es->subject_id, 'name' => $es->subject?->name, 'is_optional' => (bool) $es->subject?->is_optional,
            'full_marks' => $es->full_marks, 'pass_marks' => $es->pass_marks, 'components' => $es->components,
            'exam_date' => $es->exam_date?->toDateString(), 'start_time' => $es->start_time ? substr($es->start_time, 0, 5) : null,
            'end_time' => $es->end_time ? substr($es->end_time, 0, 5) : null, 'room' => $es->room, 'sort_order' => $es->sort_order,
            'entry_deadline' => $es->entry_deadline?->format('Y-m-d H:i')];   // D197 AAD.6
    }
}
