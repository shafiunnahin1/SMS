<?php

namespace App\Http\Controllers\Cpd;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Teacher, TeacherTraining, TrainingProgram};
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// D244 CPD.1 (advanced-features.md section 10): the admin and staff with staff.cpd.manage keep training programmes (staff.cpd.read to
// see); teachers are enrolled as planned (one in-app notice each), then each is marked completed (date, hours - the programme's by
// default - optional certificate on the private disk) or cancelled. The cost is recorded only, never posted to expenses or the cash
// book. Nothing is deleted.
class TrainingProgramController extends Controller
{
    public const TYPES = ['workshop', 'seminar', 'online', 'conference', 'certification'];

    /** GET /training-programs?q= - newest first, with counts per status */
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string|max:100']);
        $rows = TrainingProgram::withCount(['trainings as planned_count' => fn ($q) => $q->where('status', 'planned'), 'trainings as completed_count' => fn ($q) => $q->where('status', 'completed')])
            ->when(trim($f['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%' . trim($f['q']) . '%')->orWhere('provider', 'like', '%' . trim($f['q']) . '%')))
            ->orderByDesc('start_date')->orderByDesc('id')->limit(500)->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($p) => self::row($p) + ['planned_count' => (int) $p->planned_count, 'completed_count' => (int) $p->completed_count])->values()]);
    }

    /** GET /training-programs/{id} - with the enrolled teachers */
    public function show(int $id)
    {
        $p = TrainingProgram::findOrFail($id);
        $people = TeacherTraining::with('teacher.user:id,name')->where('program_id', $p->id)->orderBy('id')->get();
        return response()->json(['success' => true, 'data' => self::row($p) + ['trainings' => $people->map(fn ($t) => TeacherTrainingController::row($t))->values()]]);
    }

    public function store(Request $request)
    {
        $f = $request->validate($this->fields(true));
        $p = TrainingProgram::create($f);
        AuditLog::record('cpd.program_created', $p);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($p->fresh())], 201);
    }

    public function update(Request $request, int $id)
    {
        $p = TrainingProgram::findOrFail($id);
        $f = $request->validate($this->fields(false));
        $start = $f['start_date'] ?? $p->start_date->toDateString();
        $end = $f['end_date'] ?? $p->end_date->toDateString();
        if ($end < $start) throw ValidationException::withMessages(['end_date' => __('cpd.end_before_start')]);
        $p->update($f);
        AuditLog::record('cpd.program_updated', $p, ['fields' => array_keys($f)]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($p->fresh())]);
    }

    /** POST /training-programs/{id}/enroll {teacher_ids[]} - planned; a teacher already in (not cancelled) is skipped */
    public function enroll(Request $request, int $id, NotificationService $notifier)
    {
        $p = TrainingProgram::findOrFail($id);
        $f = $request->validate(['teacher_ids' => 'required|array|min:1|max:200', 'teacher_ids.*' => 'integer|distinct']);
        $teachers = Teacher::with('user')->whereIn('id', $f['teacher_ids'])->where('status', 'active')->get();
        if ($teachers->count() !== count($f['teacher_ids'])) throw ValidationException::withMessages(['teacher_ids' => __('cpd.teacher_not_found')]);
        $already = TeacherTraining::where('program_id', $p->id)->where('status', '!=', 'cancelled')->pluck('teacher_id')->all();
        $added = 0;
        foreach ($teachers as $teacher) {
            if (in_array($teacher->id, $already, true)) continue;
            $t = TeacherTraining::create(['teacher_id' => $teacher->id, 'program_id' => $p->id, 'title' => $p->title, 'type' => $p->type, 'status' => 'planned']);
            AuditLog::record('cpd.enrolled', $t);
            if ($teacher->user) $notifier->notify($teacher->user, 'cpd_enrolled', __('cpd.enrolled_title'), __('cpd.enrolled_body', ['title' => $p->title, 'date' => $p->start_date->toDateString()]), ['training_program_id' => $p->id]);
            $added++;
        }
        return response()->json(['success' => true, 'message' => __('cpd.enrolled', ['count' => $added]), 'data' => ['enrolled' => $added, 'skipped' => $teachers->count() - $added]]);
    }

    /** PATCH /training-programs/{id}/complete {teacher_id, completed_date?, duration_hours?, certificate?} (multipart for the certificate) */
    public function complete(Request $request, int $id)
    {
        $p = TrainingProgram::findOrFail($id);
        $f = $request->validate(['teacher_id' => 'required|integer', 'completed_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'duration_hours' => 'nullable|integer|min:0|max:2000', 'notes' => 'nullable|string|max:1000'] + TeacherTrainingController::certificateRule());
        $t = TeacherTraining::where('program_id', $p->id)->where('teacher_id', $f['teacher_id'])->where('status', 'planned')->first();
        if (!$t) throw ValidationException::withMessages(['teacher_id' => __('cpd.not_planned')]);
        $t->fill(['status' => 'completed', 'completed_date' => $f['completed_date'] ?? min($p->end_date->toDateString(), today()->toDateString()),
            'duration_hours' => $f['duration_hours'] ?? $p->duration_hours] + (array_key_exists('notes', $f) ? ['notes' => $f['notes']] : []))->save();
        TeacherTrainingController::storeCertificate($request, $t);
        AuditLog::record('cpd.completed', $t);
        return response()->json(['success' => true, 'message' => __('cpd.completed'), 'data' => TeacherTrainingController::row($t->fresh(['teacher.user:id,name', 'program']))]);
    }

    /** GET /hr/cpd-report?from=&to= - completed hours and count per teacher (every active teacher listed); at most 366 days */
    public function report(Request $request)
    {
        $f = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        if (Carbon::parse($f['from'])->diffInDays(Carbon::parse($f['to'])) > 366) throw ValidationException::withMessages(['to' => __('cpd.range_too_long')]);
        $done = TeacherTraining::where('status', 'completed')->whereBetween('completed_date', [$f['from'], $f['to']])
            ->selectRaw('teacher_id, COUNT(*) as trainings, COALESCE(SUM(duration_hours), 0) as hours')->groupBy('teacher_id')->get()->keyBy('teacher_id');
        $teachers = Teacher::with('user:id,name')->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $done->keys()))->orderBy('id')->get();
        $rows = $teachers->map(fn ($t) => ['teacher_id' => $t->id, 'name' => $t->user?->name, 'employee_id' => $t->employee_id, 'designation' => $t->designation,
            'trainings' => (int) ($done[$t->id]->trainings ?? 0), 'hours' => (int) ($done[$t->id]->hours ?? 0)])->sortByDesc('hours')->values();
        return response()->json(['success' => true, 'data' => ['from' => $f['from'], 'to' => $f['to'], 'teachers' => $rows,
            'total_hours' => $rows->sum('hours'), 'total_trainings' => $rows->sum('trainings')]]);
    }

    // ---- helpers ----

    private function fields(bool $create): array
    {
        $r = $create ? 'required' : 'sometimes';
        return ['title' => [$r, 'string', 'max:150'], 'provider' => 'nullable|string|max:150', 'type' => 'nullable|in:' . implode(',', self::TYPES),
            'start_date' => [$r, 'date_format:Y-m-d'], 'end_date' => [$r, 'date_format:Y-m-d', ...($create ? ['after_or_equal:start_date'] : [])],
            'duration_hours' => 'nullable|integer|min:0|max:2000', 'venue' => 'nullable|string|max:150',
            'cost' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/'], 'funded_by' => 'nullable|in:institution,teacher,external'];
    }

    public static function row(TrainingProgram $p): array
    {
        return ['id' => $p->id, 'title' => $p->title, 'provider' => $p->provider, 'type' => $p->type, 'start_date' => $p->start_date?->toDateString(),
            'end_date' => $p->end_date?->toDateString(), 'duration_hours' => $p->duration_hours, 'venue' => $p->venue,
            'cost' => (string) ($p->cost ?? '0.00'), 'funded_by' => $p->funded_by];
    }
}
