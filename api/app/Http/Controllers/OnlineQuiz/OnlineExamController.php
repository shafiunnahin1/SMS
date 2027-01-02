<?php

namespace App\Http\Controllers\OnlineQuiz;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Batch, BatchTeacher, ExamAttempt, OnlineExam, Program, Subject, Teacher};
use App\Services\Homework\HomeworkService;
use App\Services\OnlineQuiz\OnlineExamService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// D247 OQZ.1 (extended-features.md section 4): the admin, the teacher of the program / batch and subject (own exams only) and staff
// with staff.online_quiz.manage (staff.online_quiz.read to see) keep online exams: settings (timed scoring, pages, auto advance, no
// way back, full screen, camera mode), publish (the camera fee from the central wallet), all results with ranks, and marking short
// answers by hand. Only a draft is deleted; settings change only until the first student starts.
class OnlineExamController extends Controller
{
    public function __construct(private OnlineExamService $svc) {}

    /** GET /online-exams/options - what the caller may target */
    public function options(Request $request)
    {
        $teacher = $this->teacher($request);
        if (!$teacher) return response()->json(['success' => true, 'data' => ['programs' => Program::classOrder()->get(['id', 'name']),
            'batches' => \App\Support\Examinees::withMarks(Batch::orderBy('name')->get(['id', 'name', 'program_id', 'academic_year_id'])), 'subjects' => Subject::orderBy('name')->get(['id', 'name', 'program_id'])]]);
        $pairs = BatchTeacher::where('teacher_id', $teacher->id)->whereNotNull('subject_id')->get(['batch_id', 'subject_id']);
        $subjects = Subject::where(fn ($q) => $q->where('teacher_id', $teacher->id)->orWhereIn('id', $pairs->pluck('subject_id')))->orderBy('name')->get(['id', 'name', 'program_id']);
        $batches = Batch::whereIn('id', $pairs->pluck('batch_id'))->orWhereIn('program_id', $subjects->where('teacher_id', $teacher->id)->pluck('program_id'))->orderBy('name')->get(['id', 'name', 'program_id', 'academic_year_id']);
        return response()->json(['success' => true, 'data' => ['programs' => Program::whereIn('id', $subjects->pluck('program_id'))->classOrder()->get(['id', 'name']),
            'batches' => \App\Support\Examinees::withMarks($batches), 'subjects' => $subjects]]);
    }

    /** GET /online-exams - teacher: own; admin / staff: all */
    public function index(Request $request)
    {
        $rows = OnlineExam::with(['program:id,name', 'batch:id,name', 'subject:id,name', 'creator:id,name'])->withCount(['questions', 'attempts'])
            ->when($this->teacher($request), fn ($q) => $q->where('created_by', $request->user()->id))
            ->orderByDesc('start_time')->orderByDesc('id')->limit(300)->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($e) => self::row($e) + ['questions_count' => (int) $e->questions_count, 'attempts_count' => (int) $e->attempts_count])->values()]);
    }

    public function show(Request $request, int $id)
    {
        $e = $this->owned($request, $id)->load(['program:id,name', 'batch:id,name', 'subject:id,name', 'creator:id,name']);
        return response()->json(['success' => true, 'data' => self::row($e) + ['questions_count' => $e->questions()->count(), 'attempts_count' => $e->attempts()->count()]]);
    }

    public function store(Request $request)
    {
        $f = $this->validated($request, true);
        $this->checkTarget($request, $f);
        $e = OnlineExam::create($f + ['created_by' => $request->user()->id, 'status' => 'draft', 'total_marks' => 0]);
        AuditLog::record('online_exam.created', $e);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($e->fresh(['program:id,name', 'batch:id,name', 'subject:id,name']))], 201);
    }

    /** PUT /online-exams/{id} - until the first student starts; the camera mode only while a draft (it decides the fee) */
    public function update(Request $request, int $id)
    {
        $e = $this->owned($request, $id);
        if ($e->attempts()->exists()) throw new BusinessException('a student has started', 'oe_started', 422);
        $f = $this->validated($request, false, $e);
        if ($e->status !== 'draft' && array_key_exists('proctor_mode', $f) && $f['proctor_mode'] !== $e->proctor_mode) throw new BusinessException('the camera mode is fixed once published', 'oe_proctor_fixed', 422);
        $this->checkTarget($request, $f + $e->only(['program_id', 'batch_id', 'subject_id']));
        $when = fn () => [$e->start_time?->getTimestamp(), $e->end_time?->getTimestamp(), (int) $e->duration_minutes];
        $before = $when();
        $e->update($f);
        if ($e->status === 'published' && $when() !== $before) app(\App\Services\Notifications\StudentAnnouncer::class)->onlineExamRetimed($e);   // D365 PUSH.3
        AuditLog::record('online_exam.updated', $e, ['fields' => array_keys($f)]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($e->fresh(['program:id,name', 'batch:id,name', 'subject:id,name']))]);
    }

    /** DELETE /online-exams/{id} - a draft only */
    public function destroy(Request $request, int $id)
    {
        $e = $this->owned($request, $id);
        if ($e->status !== 'draft') throw new BusinessException('only a draft can be deleted', 'oe_not_draft', 422);
        AuditLog::record('online_exam.deleted', $e, ['title' => $e->title]);
        $e->questions()->delete();
        $e->delete();
        return response()->json(['success' => true, 'message' => __('online_quiz.deleted')]);
    }

    /** POST /online-exams/{id}/publish */
    public function publish(Request $request, int $id)
    {
        $e = $this->svc->publish($this->owned($request, $id), $request->user());
        return response()->json(['success' => true, 'message' => __('online_quiz.published'), 'data' => self::row($e->load(['program:id,name', 'batch:id,name', 'subject:id,name']))]);
    }

    /** GET /online-exams/{id}/results - every student of the target, with the attempt, rank and answers */
    public function results(Request $request, int $id)
    {
        $e = $this->owned($request, $id);
        $this->svc->closeExpired($e);
        $questions = $e->questions()->get();
        $ranked = $this->svc->ranked($e);
        $rank = $ranked->pluck('id')->flip();
        $attempts = ExamAttempt::where('online_exam_id', $e->id)->get()->keyBy('student_id');
        $rows = $e->audience()->with('user:id,name')->get()->map(function ($s) use ($attempts, $rank, $questions, $e) {
            $a = $attempts[$s->id] ?? null;
            return ['student_id' => $s->id, 'name' => $s->user?->name, 'roll' => $s->student_id, 'attempt_id' => $a?->id, 'status' => $a?->status ?? 'absent',
                'score' => $a && $a->status !== 'in_progress' ? $a->score : null, 'percentage' => $a && $a->status !== 'in_progress' ? $a->percentage : null,
                'passed' => $a && $a->status === 'graded' ? $a->score >= (int) $e->pass_marks : null, 'time_taken_seconds' => $a?->time_taken_seconds,
                'rank' => $a && isset($rank[$a->id]) ? $rank[$a->id] + 1 : null, 'exits' => count($a?->proctor_events ?? []),
                'to_mark' => $a ? $questions->where('type', 'short_answer')->filter(fn ($q) => !isset(($a->answers['q'][(string) $q->id] ?? [])['marks']) && (($a->answers['q'][(string) $q->id] ?? [])['a'] ?? '') !== '')->count() : 0];
        })->sortBy(fn ($r) => [$r['rank'] ?? PHP_INT_MAX, $r['name']])->values();
        foreach ($attempts as $sid => $a) if (!$rows->contains('student_id', $sid)) $rows->push(['student_id' => $sid, 'name' => $a->student?->user?->name, 'attempt_id' => $a->id, 'status' => $a->status, 'score' => $a->score, 'rank' => isset($rank[$a->id]) ? $rank[$a->id] + 1 : null]);
        return response()->json(['success' => true, 'data' => ['exam' => self::row($e), 'total_marks' => (int) $questions->sum('marks'), 'sat' => $ranked->count(), 'students' => $rows]]);
    }

    /** GET /online-exams/{id}/leaderboard - the full ranking, teacher / admin / staff only */
    public function leaderboard(Request $request, int $id)
    {
        $e = $this->owned($request, $id);
        $this->svc->closeExpired($e);
        return response()->json(['success' => true, 'data' => $this->svc->ranked($e)->values()->map(fn ($a, $i) => ['rank' => $i + 1, 'student_id' => $a->student_id,
            'name' => $a->student?->user?->name, 'score' => $a->score, 'percentage' => $a->percentage, 'time_taken_seconds' => $a->time_taken_seconds])]);
    }

    /** GET /exam-attempts/{id} - one student's answers with the right ones (for marking and checking) */
    public function attempt(Request $request, int $id)
    {
        $a = ExamAttempt::with('student.user:id,name')->findOrFail($id);
        $e = $this->owned($request, $a->online_exam_id);
        $this->svc->closeExpired($e);
        $a->refresh();
        return response()->json(['success' => true, 'data' => ['id' => $a->id, 'name' => $a->student?->user?->name, 'status' => $a->status, 'score' => $a->score,
            'percentage' => $a->percentage, 'proctor_events' => $a->proctor_events ?? [], 'cancel_reason' => $a->cancel_reason, 'cancelled_at' => $a->cancelled_at?->toIso8601String(),
            'proctor_mode' => $e->proctor_mode, 'recordings_count' => $a->recordings()->count(), 'answers' => OnlineExamQuestionController::review($e, $a, $this->svc)]]);
    }

    /** PATCH /exam-attempts/{id}/grade {marks: {question id: whole marks}} - short answers only */
    public function grade(Request $request, int $id)
    {
        $a = ExamAttempt::findOrFail($id);
        $e = $this->owned($request, $a->online_exam_id);
        if (!in_array($a->status, ['submitted', 'graded'], true)) throw new BusinessException('not submitted yet', 'oe_not_submitted', 422);
        $f = $request->validate(['marks' => 'required|array|min:1', 'marks.*' => 'integer|min:0']);
        $short = $e->questions()->where('type', 'short_answer')->get()->keyBy('id');
        $answers = $a->answers ?? [];
        foreach ($f['marks'] as $qid => $m) {
            $q = $short[(int) $qid] ?? null;
            if (!$q || $m > $q->marks) throw ValidationException::withMessages(["marks.{$qid}" => __('online_quiz.bad_marks')]);
            $answers['q'][(string) $qid] ??= ['a' => ''];
            $answers['q'][(string) $qid]['marks'] = (int) $m;
        }
        $a->answers = $answers;
        $before = [$a->status, (string) $a->score];
        $done = $short->every(fn ($q) => isset($answers['q'][(string) $q->id]['marks']) || (($answers['q'][(string) $q->id]['a'] ?? '') === ''));
        $a->forceFill($this->svc->score($a, $e) + ['status' => $done ? 'graded' : 'submitted'])->save();
        AuditLog::record('online_exam.graded', $a, ['questions' => array_keys($f['marks'])]);
        if ($done && $before !== ['graded', (string) $a->score]) app(\App\Services\Notifications\StudentAnnouncer::class)->onlineExamGraded($a, $e);   // D365 PUSH.3
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['status' => $a->status, 'score' => $a->score, 'percentage' => $a->percentage]]);
    }

    // ---- helpers ----

    private function teacher(Request $request): ?Teacher
    {
        return $request->user()->role === 'teacher' ? Teacher::where('user_id', $request->user()->id)->firstOrFail() : null;
    }

    /** a teacher sees only the exams they made */
    private function owned(Request $request, int $id): OnlineExam
    {
        $e = OnlineExam::findOrFail($id);
        if ($request->user()->role === 'teacher' && (int) $e->created_by !== $request->user()->id) abort(404);
        return $e;
    }

    private function checkTarget(Request $request, array $f): void
    {
        if (!empty($f['batch_id']) && (int) Batch::whereKey($f['batch_id'])->value('program_id') !== (int) $f['program_id']) throw ValidationException::withMessages(['batch_id' => __('online_quiz.batch_program')]);
        $subject = Subject::findOrFail($f['subject_id']);
        if ($subject->program_id && (int) $subject->program_id !== (int) $f['program_id']) throw ValidationException::withMessages(['subject_id' => __('online_quiz.subject_program')]);
        $teacher = $this->teacher($request);
        if ($teacher && !app(HomeworkService::class)->teaches($teacher, $subject, $f['batch_id'] ?? null)) throw ValidationException::withMessages(['subject_id' => __('online_quiz.not_your_subject')]);
    }

    private function validated(Request $request, bool $create, ?OnlineExam $e = null): array
    {
        $t = \App\Support\Tenancy::current()->id;
        $r = $create ? 'required' : 'sometimes';
        $f = $request->validate([
            'program_id' => [$r, 'integer', Rule::exists('programs', 'id')->where('institution_id', $t)],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')->where('institution_id', $t)],
            'subject_id' => [$r, 'integer', Rule::exists('subjects', 'id')->where('institution_id', $t)],
            'title' => [$r, 'string', 'max:150'], 'description' => 'nullable|string|max:5000',
            'duration_minutes' => [$r, 'integer', 'min:1', 'max:600'], 'pass_marks' => 'nullable|integer|min:0|max:100000',
            'start_time' => [$r, 'date'], 'end_time' => [$r, 'date'],
            'shuffle_questions' => 'sometimes|boolean', 'show_result_instantly' => 'sometimes|boolean', 'timed_scoring' => 'sometimes|boolean',
            'questions_per_page' => 'nullable|integer|min:1|max:500', 'auto_advance' => 'sometimes|boolean', 'no_back' => 'sometimes|boolean',
            'require_fullscreen' => 'sometimes|boolean', 'proctor_mode' => 'sometimes|in:none,photo,video',
        ]);
        $start = $f['start_time'] ?? $e?->start_time; $end = $f['end_time'] ?? $e?->end_time;
        if ($start && $end && strtotime((string) $end) <= strtotime((string) $start)) throw ValidationException::withMessages(['end_time' => __('online_quiz.end_before_start')]);
        return $f;
    }

    public static function row(OnlineExam $e): array
    {
        return ['id' => $e->id, 'title' => $e->title, 'description' => $e->description, 'program_id' => $e->program_id, 'program' => $e->program?->name,
            'batch_id' => $e->batch_id, 'batch' => \App\Support\SectionName::title($e->batch), 'subject_id' => $e->subject_id, 'subject' => $e->subject?->name,
            'duration_minutes' => $e->duration_minutes, 'total_marks' => $e->total_marks, 'pass_marks' => $e->pass_marks,
            'start_time' => $e->start_time?->toIso8601String(), 'end_time' => $e->end_time?->toIso8601String(), 'status' => $e->status, 'state' => OnlineExamService::state($e),
            'shuffle_questions' => (bool) $e->shuffle_questions, 'show_result_instantly' => (bool) $e->show_result_instantly, 'timed_scoring' => (bool) $e->timed_scoring,
            'questions_per_page' => $e->questions_per_page, 'auto_advance' => (bool) $e->auto_advance, 'no_back' => (bool) $e->no_back,
            'require_fullscreen' => (bool) $e->require_fullscreen, 'proctor_mode' => $e->proctor_mode ?? 'none', 'charged_amount' => $e->charged_amount !== null ? (string) $e->charged_amount : null,
            'created_by' => $e->creator?->name, 'created_by_id' => $e->created_by];
    }
}
