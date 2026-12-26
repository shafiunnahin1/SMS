<?php

namespace App\Http\Controllers\OnlineQuiz;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, ExamAttempt, ExamQuestion, OnlineExam};
use App\Services\OnlineQuiz\OnlineExamService;
use App\Support\Pdf\PdfQuestionSplitter;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// D247 OQZ.1: an online exam's questions - mcq (options A-H, the answer is the option's letter), true / false and short answer; with
// timed scoring each has highest / lowest marks and its own time. Bulk add from pasted text through the PDF-import splitter (D124):
// a preview first, then saved. Questions change only until the first student starts.
class OnlineExamQuestionController extends Controller
{
    private const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    /** GET /online-exams/{id}/questions */
    public function index(Request $request, int $id)
    {
        $e = $this->exam($request, $id, false);
        return response()->json(['success' => true, 'data' => $e->questions()->get()->map(fn ($q) => self::row($q))->values()]);
    }

    public function store(Request $request, int $id)
    {
        $e = $this->exam($request, $id, true);
        $q = ExamQuestion::create($this->validated($request, $e) + ['online_exam_id' => $e->id]);
        AuditLog::record('online_exam.question_added', $q);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($q)], 201);
    }

    /** PUT /online-exam-questions/{id} */
    public function update(Request $request, int $id)
    {
        $q = ExamQuestion::findOrFail($id);
        $e = $this->exam($request, $q->online_exam_id, true);
        $q->update($this->validated($request, $e));
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($q->fresh())]);
    }

    /** DELETE /online-exam-questions/{id} */
    public function destroy(Request $request, int $id)
    {
        $q = ExamQuestion::findOrFail($id);
        $this->exam($request, $q->online_exam_id, true);
        AuditLog::record('online_exam.question_removed', $q);
        $q->delete();
        return response()->json(['success' => true, 'message' => __('online_quiz.question_removed')]);
    }

    /** POST /online-exams/{id}/questions/bulk {text, save?, marks?} - without save: the split questions to review; with save: those that are complete */
    public function bulk(Request $request, int $id)
    {
        $e = $this->exam($request, $id, true);
        $f = $request->validate(['text' => 'required|string|max:100000', 'save' => 'sometimes|boolean', 'marks' => 'nullable|integer|min:0|max:1000']);
        $found = [];
        foreach (app(PdfQuestionSplitter::class)->split([['page_number' => 1, 'text' => $f['text'], 'readable' => true]]) as $r) {
            $type = $r['question_type'] ?? null;
            if ($type === 'mcq') {
                $opts = array_slice($r['options'], 0, 8);
                $right = array_values(array_keys(array_filter($opts, fn ($o) => $o['is_correct'])));
                $found[] = ['question' => $r['question_text'], 'type' => 'mcq', 'options' => array_map(fn ($o) => $o['text'], $opts),
                    'correct_answer' => count($right) === 1 ? self::LETTERS[$right[0]] : null, 'explanation' => $r['explanation_text'] ?? null];
            } elseif ($type === 'short') {
                $found[] = ['question' => $r['question_text'], 'type' => 'short_answer', 'options' => null, 'correct_answer' => $r['answer_text'] ?? null, 'explanation' => $r['explanation_text'] ?? null];
            } elseif (isset($r['question_text'])) {
                $found[] = ['question' => $r['question_text'], 'type' => null, 'options' => null, 'correct_answer' => null, 'explanation' => $r['explanation_text'] ?? null];
            }
        }
        $ready = array_values(array_filter($found, fn ($q) => $q['type'] !== null && $q['correct_answer'] !== null && !($e->timed_scoring && $q['type'] === 'short_answer')));
        if (!($f['save'] ?? false)) return response()->json(['success' => true, 'data' => ['questions' => $found, 'ready' => count($ready)]]);
        if (!$ready) throw new BusinessException('nothing complete to add', 'oe_bulk_empty', 422);
        foreach ($ready as $q) ExamQuestion::create($q + ['online_exam_id' => $e->id, 'marks' => $f['marks'] ?? 1]);
        AuditLog::record('online_exam.questions_bulk', $e, ['count' => count($ready)]);
        return response()->json(['success' => true, 'message' => __('online_quiz.bulk_added', ['count' => count($ready)]), 'data' => ['added' => count($ready), 'skipped' => count($found) - count($ready)]], 201);
    }

    // ---- helpers ----

    private function exam(Request $request, int $id, bool $change): OnlineExam
    {
        $e = OnlineExam::findOrFail($id);
        if ($request->user()->role === 'teacher' && (int) $e->created_by !== $request->user()->id) abort(404);
        if ($change && $e->attempts()->exists()) throw new BusinessException('a student has started', 'oe_started', 422);
        return $e;
    }

    private function validated(Request $request, OnlineExam $e): array
    {
        $f = $request->validate(['question' => 'required|string|max:5000', 'type' => 'required|in:mcq,true_false,short_answer',
            'options' => 'required_if:type,mcq|nullable|array|min:2|max:8', 'options.*' => 'string|max:500', 'correct_answer' => 'required|string|max:255',
            'marks' => 'required|integer|min:0|max:1000', 'explanation' => 'nullable|string|max:5000',
            'min_marks' => 'nullable|integer|min:0|lte:marks', 'time_limit_seconds' => 'nullable|integer|min:5|max:7200']);
        if ($f['type'] === 'mcq') {
            $f['correct_answer'] = strtoupper(trim($f['correct_answer']));
            if (!in_array($f['correct_answer'], array_slice(self::LETTERS, 0, count($f['options'])), true)) throw ValidationException::withMessages(['correct_answer' => __('online_quiz.bad_correct')]);
        } else {
            $f['options'] = null;
            if ($f['type'] === 'true_false') {
                $f['correct_answer'] = strtolower(trim($f['correct_answer']));
                if (!in_array($f['correct_answer'], ['true', 'false'], true)) throw ValidationException::withMessages(['correct_answer' => __('online_quiz.bad_correct')]);
            }
        }
        if ($e->timed_scoring) {
            if ($f['type'] === 'short_answer') throw ValidationException::withMessages(['type' => __('online_quiz.timed_no_short')]);
            if (!isset($f['min_marks'], $f['time_limit_seconds'])) throw ValidationException::withMessages(['time_limit_seconds' => __('online_quiz.timed_needs')]);
        }
        if ($e->auto_advance && empty($f['time_limit_seconds'])) throw ValidationException::withMessages(['time_limit_seconds' => __('online_quiz.time_needed')]);
        return $f;
    }

    public static function row(ExamQuestion $q): array
    {
        return ['id' => $q->id, 'question' => $q->question, 'type' => $q->type, 'options' => $q->options, 'correct_answer' => $q->correct_answer, 'marks' => $q->marks,
            'min_marks' => $q->min_marks, 'time_limit_seconds' => $q->time_limit_seconds, 'explanation' => $q->explanation];
    }

    /** one attempt's answers next to the right ones, in the attempt's own order, with the marks each got */
    public static function review(OnlineExam $e, ExamAttempt $a, OnlineExamService $svc): array
    {
        $questions = $e->questions()->get();
        $byId = $questions->keyBy('id');
        $out = [];
        foreach ($svc->pages($e, $a, $questions) as $i => $ids) foreach ($ids as $id) {
            $q = $byId[$id];
            $entry = $a->answers['q'][(string) $id] ?? null;
            $out[] = self::row($q) + ['page' => $i + 1, 'answer' => $entry['a'] ?? null, 'answered_at' => $entry['at'] ?? null,
                'got' => $svc->marksFor($e, $q, $entry, $a->answers['served'][(string) ($i + 1)] ?? null), 'marked' => $q->type !== 'short_answer' || isset($entry['marks'])];
        }
        return $out;
    }
}
