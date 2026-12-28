<?php

namespace App\Http\Controllers\OnlineQuiz;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, ExamAttempt, ExamAttemptRecording, OnlineExam, Student};
use App\Notifications\GeneralNotification;
use App\Services\OnlineQuiz\OnlineExamService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

// D247 OQZ.4: the camera parts a student's browser uploads during the exam (private disk, at most 400 per attempt); only the examiner who
// made the exam and the admin see them, each view audited; the examiner (or the admin) cancels one attempt with a reason (score 0, answers
// and recordings kept, the student and parents told); the admin restores it. Recordings are deleted 30 days after the exam ends.
class OnlineExamProctorController extends Controller
{
    public const KEEP_DAYS = 30;
    private const MAX_PARTS = 400;

    public function __construct(private OnlineExamService $svc) {}

    /** POST /online-exams/{id}/recordings (multipart: file, sequence) - the student's own running attempt */
    public function upload(Request $request, int $id)
    {
        $s = Student::where('user_id', $request->user()->id)->firstOrFail();
        $e = OnlineExam::where('status', 'published')->findOrFail($id);
        if (!$e->audience()->whereKey($s->id)->exists()) abort(404);
        if ($e->proctor_mode === 'none') throw new BusinessException('no camera on this exam', 'oe_no_camera', 422);
        $a = ExamAttempt::where('online_exam_id', $e->id)->where('student_id', $s->id)->firstOrFail();
        if ($a->status !== 'in_progress' || now()->greaterThan($this->svc->deadline($a, $e)->addSeconds(OnlineExamService::EXAM_GRACE + 60))) throw new BusinessException('the exam is over', 'oe_time_over', 422);
        $rule = $e->proctor_mode === 'photo' ? 'mimes:jpeg,jpg,png,webp|max:1024' : 'mimetypes:video/webm,video/mp4,video/x-matroska,application/octet-stream|max:20480';
        $f = $request->validate(['file' => "required|file|{$rule}", 'sequence' => 'required|integer|min:1|max:' . self::MAX_PARTS]);
        $existing = ExamAttemptRecording::where('exam_attempt_id', $a->id)->where('sequence', $f['sequence'])->first();
        if ($existing) return response()->json(['success' => true, 'data' => ['sequence' => $existing->sequence]]);   // a retried part
        $file = $request->file('file');
        $ext = $e->proctor_mode === 'photo' ? ($file->extension() ?: 'jpg') : 'webm';
        $path = $file->storeAs("institutions/{$a->institution_id}/online-exams/{$e->id}", "attempt-{$a->id}-{$f['sequence']}.{$ext}", 'private');
        $r = ExamAttemptRecording::create(['exam_attempt_id' => $a->id, 'kind' => $e->proctor_mode, 'path' => $path, 'sequence' => $f['sequence'], 'size_bytes' => (int) $file->getSize()]);
        return response()->json(['success' => true, 'data' => ['sequence' => $r->sequence]], 201);
    }

    /** GET /exam-attempts/{id}/recordings - the examiner / admin; every view is audited */
    public function recordings(Request $request, int $id)
    {
        [$a] = $this->examiner($request, $id);
        $rows = $a->recordings()->orderBy('sequence')->get();
        AuditLog::record('online_exam.recordings_viewed', $a, ['count' => $rows->count()]);
        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'sequence' => $r->sequence, 'size_bytes' => $r->size_bytes,
            'created_at' => $r->created_at?->toIso8601String(), 'url' => Storage::disk('private')->temporaryUrl($r->path, now()->addMinutes(10))])->values()]);
    }

    /** PATCH /exam-attempts/{id}/cancel {reason} */
    public function cancel(Request $request, int $id)
    {
        [$a, $e] = $this->examiner($request, $id);
        $f = $request->validate(['reason' => 'required|string|min:3|max:500']);
        if ($a->status === 'cancelled') throw new BusinessException('already cancelled', 'oe_already_cancelled', 422);
        $a->forceFill(['status' => 'cancelled', 'score' => 0, 'percentage' => '0.00', 'cancel_reason' => $f['reason'], 'cancelled_by' => $request->user()->id,
            'cancelled_at' => now(), 'submitted_at' => $a->submitted_at ?? now()])->save();
        AuditLog::record('online_exam.attempt_cancelled', $a, ['reason' => $f['reason']]);
        $s = $a->student()->with(['user', 'parents'])->first();
        foreach (array_filter([$s?->user, ...($s?->parents ?? [])]) as $u)
            $u->notify(new GeneralNotification(__('online_quiz.cancelled_title'), __('online_quiz.cancelled_body', ['title' => $e->title, 'reason' => $f['reason']]), 'online_exam_cancelled', ['online_exam_id' => $e->id]));
        return response()->json(['success' => true, 'message' => __('online_quiz.attempt_cancelled'), 'data' => ['status' => $a->status, 'score' => $a->score]]);
    }

    /** PATCH /exam-attempts/{id}/restore - the admin only; the marks are worked out again */
    public function restore(Request $request, int $id)
    {
        $a = ExamAttempt::findOrFail($id);
        $e = OnlineExam::findOrFail($a->online_exam_id);
        if ($a->status !== 'cancelled') throw new BusinessException('not cancelled', 'oe_not_cancelled', 422);
        $questions = $e->questions()->get();
        $open = $questions->where('type', 'short_answer')->contains(fn ($q) => (($a->answers['q'][(string) $q->id] ?? [])['a'] ?? '') !== '' && !isset($a->answers['q'][(string) $q->id]['marks']));
        $a->forceFill($this->svc->score($a, $e, $questions) + ['status' => $open ? 'submitted' : 'graded', 'cancel_reason' => null, 'cancelled_by' => null, 'cancelled_at' => null])->save();
        AuditLog::record('online_exam.attempt_restored', $a);
        app(\App\Services\Notifications\StudentAnnouncer::class)->onlineExamRestored($a, $e);   // D365 PUSH.3
        return response()->json(['success' => true, 'message' => __('online_quiz.attempt_restored'), 'data' => ['status' => $a->status, 'score' => $a->score]]);
    }

    /** the attempt of an exam the caller made, or any for the admin */
    private function examiner(Request $request, int $id): array
    {
        $a = ExamAttempt::findOrFail($id);
        $e = OnlineExam::findOrFail($a->online_exam_id);
        if ($request->user()->role !== 'admin' && (int) $e->created_by !== $request->user()->id) abort(404);
        return [$a, $e];
    }
}
