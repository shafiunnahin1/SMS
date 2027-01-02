<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ExamGroupRequest;
use App\Http\Resources\ExamResource;
use App\Models\{Exam, ExamGroup};
use App\Services\Exams\ExamGroupService;
use Illuminate\Http\Request;

// D297 (1)(2) EXG.1: exam groups -> their classes -> each class's exams; exams without a group are "old exams"
class ExamGroupController extends Controller
{
    public function __construct(private ExamGroupService $groups, private \App\Services\Exams\ExamScopeService $scope) {}

    public function index(Request $request)
    {
        $f = $request->validate(['academic_year' => 'nullable|integer']);
        $groups = ExamGroup::with('programs:id,name')->withCount('exams')
            ->when($f['academic_year'] ?? null, fn ($q, $v) => $q->where('academic_year', $v))
            ->orderByDesc('academic_year')->orderByDesc('id')->get();
        return response()->json(['success' => true, 'data' => $groups->map(fn ($g) => $this->row($g))->values(),
            'old_exams' => Exam::whereNull('exam_group_id')->count(), 'unset_batches' => app(\App\Services\Exams\ExamYears::class)->unsetCount(), 'suggestions' => ExamGroup::SUGGESTIONS]);
    }

    public function store(ExamGroupRequest $request)
    {
        $data = $request->validated();
        if ($sc = $this->scope->of($request->user())) foreach ($data['program_ids'] ?? [] as $pid) $this->scope->assertProgram($sc, (int) $pid);   // D297 EXG.2
        $g = $this->groups->save(null, $data);
        return response()->json(['success' => true, 'data' => $this->row($g->load('programs:id,name')->loadCount('exams')), 'message' => __('messages.saved')], 201);
    }

    public function show(Request $request, int $id)
    {
        $g = ExamGroup::with('programs:id,name')->withCount('exams')->findOrFail($id);
        $sc = $this->scope->of($request->user());                                // D297 EXG.2: a teacher sees the group's exams of own classes
        $exams = Exam::where('exam_group_id', $g->id)->when($sc, fn ($q) => $q->whereIn('program_id', $sc['programs']))->with(['program:id,name', 'batch:id,name', 'studentsYear'])->withCount('subjects')->withExists('results')
            ->orderBy('start_date')->orderBy('start_time')->orderBy('id')->get();
        return response()->json(['success' => true, 'data' => $this->row($g) + ['exams' => ExamResource::collection($exams)->resolve()]]);
    }

    public function update(int $id)
    {
        $g = ExamGroup::findOrFail($id);                                          // another tenant's id is a 404 before validation
        $g = $this->groups->save($g, app(ExamGroupRequest::class)->validated());
        return response()->json(['success' => true, 'data' => $this->row($g->load('programs:id,name')->loadCount('exams')), 'message' => __('messages.saved')]);
    }

    public function destroy(int $id)
    {
        $this->groups->delete(ExamGroup::findOrFail($id));
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    private function row(ExamGroup $g): array
    {
        return ['id' => $g->id, 'name' => $g->name, 'academic_year' => $g->academic_year, 'kind' => $g->kind ?? 'main', 'note' => $g->note,
            'programs' => $g->programs->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(), 'exams_count' => (int) ($g->exams_count ?? 0)];
    }
}
