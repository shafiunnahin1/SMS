<?php

namespace App\Http\Controllers\QuestionBank;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{QbQuestionRead, QbStudentList, QbStudentListItem, User};
use App\Services\Learner\{ListReminder, StudentPackService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// D387 (1) QBL.1 (student/qb/lists, student/qb/reads): a student's own named lists of questions, bought or not, and the questions marked read.
// Everything is found through the signed-in student; only questions this student may see can be added or counted. Nothing here opens an answer.
class QbStudentListController extends Controller
{
    public const LISTS = 50;
    public const QUESTIONS = 500;
    private const FAVOURITE = 'favourites';     // the page writes its name in the reader's language

    public function __construct(private StudentPackService $packs) {}

    /** GET /student/qb/lists: the favourites first; how many questions each holds and how many of them are read */
    public function index(Request $request)
    {
        $user = $request->user();
        $this->own($user)->createOrFirst(['student_user_id' => $user->id, 'name' => self::FAVOURITE], ['is_favourite' => true]);
        $visible = $this->packs->visible($user)->select('qb_questions.id');
        $read = QbQuestionRead::where('student_user_id', $user->id)->select('qb_question_id');
        $rows = $this->own($user)->withCount(['items as total' => fn ($q) => $q->whereIn('qb_question_id', clone $visible),
            'items as read' => fn ($q) => $q->whereIn('qb_question_id', clone $visible)->whereIn('qb_question_id', $read)])
            ->orderByDesc('is_favourite')->orderBy('id')->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($l) => $this->row($l) + ['total' => (int) $l->total, 'read' => (int) $l->read])->values()]);
    }

    /** POST /student/qb/lists {name} */
    public function store(Request $request)
    {
        $user = $request->user();
        $name = $this->name($request);
        $list = DB::transaction(function () use ($user, $name) {
            User::whereKey($user->id)->lockForUpdate()->first();       // two requests at once never pass the limit
            if ($this->own($user)->where('is_favourite', false)->count() >= self::LISTS - 1) throw new BusinessException(__('errors.qb_lists_full', ['n' => self::LISTS]), 'qb_lists_full', 422);
            return QbStudentList::create(['student_user_id' => $user->id, 'name' => $name]);
        });
        return response()->json(['success' => true, 'data' => $this->row($list->refresh()) + ['total' => 0, 'read' => 0]], 201);
    }

    /** PUT /student/qb/lists/{id} {name} */
    public function update(Request $request, int $id)
    {
        $list = $this->changeable($request->user(), $id);
        $list->update(['name' => $this->name($request, $list->id)]);
        return response()->json(['success' => true, 'data' => $this->row($list)]);
    }

    /** DELETE /student/qb/lists/{id}: the list goes, the questions' read marks stay */
    public function destroy(Request $request, int $id)
    {
        $this->changeable($request->user(), $id)->delete();
        return response()->json(['success' => true]);
    }

    /** PUT /student/qb/lists/{id}/reminder {at: 'YYYY-MM-DDTHH:MM'} once, or {days: [1..7], time: 'HH:MM'} on weekdays; Bangladesh time (D387 (2) QBL.2) */
    public function remind(Request $request, int $id)
    {
        $list = $this->own($request->user())->findOrFail($id);
        $f = $request->validate(['at' => 'required_without:days|prohibits:days,time|date_format:Y-m-d\TH:i', 'days' => 'required_without:at|array|min:1|max:7',
            'days.*' => 'integer|between:1,7|distinct', 'time' => 'required_with:days|date_format:H:i']);
        $days = isset($f['days']) ? collect($f['days'])->map(fn ($d) => (int) $d)->sort()->values()->all() : null;
        $at = $days ? ListReminder::next($days, $f['time']) : ListReminder::stored(CarbonImmutable::createFromFormat('Y-m-d\TH:i', $f['at'], ListReminder::ZONE)->startOfMinute());
        if ($at->lte(now())) throw \Illuminate\Validation\ValidationException::withMessages(['at' => __('errors.qb_list_time_past')]);
        if ($at->gt(now()->addYear())) throw \Illuminate\Validation\ValidationException::withMessages(['at' => __('errors.qb_list_time_far')]);
        $list->update(['remind_at' => $at, 'remind_days' => $days]);
        return response()->json(['success' => true, 'data' => $this->row($list)]);
    }

    /** DELETE /student/qb/lists/{id}/reminder */
    public function forget(Request $request, int $id)
    {
        $this->own($request->user())->findOrFail($id)->update(['remind_at' => null, 'remind_days' => null]);
        return response()->json(['success' => true]);
    }

    /** PUT /student/qb/lists/{id}/questions/{questionId} */
    public function add(Request $request, int $id, int $questionId)
    {
        $user = $request->user();
        $question = $this->packs->visible($user)->findOrFail($questionId);
        DB::transaction(function () use ($user, $id, $question) {
            $list = $this->own($user)->lockForUpdate()->findOrFail($id);
            if ($list->items()->where('qb_question_id', $question->id)->exists()) return;
            if ($list->items()->count() >= self::QUESTIONS) throw new BusinessException(__('errors.qb_list_full', ['n' => self::QUESTIONS]), 'qb_list_full', 422);
            $list->items()->create(['qb_question_id' => $question->id]);
        });
        return response()->json(['success' => true]);
    }

    /** DELETE /student/qb/lists/{id}/questions/{questionId} */
    public function remove(Request $request, int $id, int $questionId)
    {
        $this->own($request->user())->findOrFail($id)->items()->where('qb_question_id', $questionId)->delete();
        return response()->json(['success' => true]);
    }

    /** PUT /student/qb/reads/{questionId} */
    public function read(Request $request, int $questionId)
    {
        $user = $request->user();
        QbQuestionRead::createOrFirst(['student_user_id' => $user->id, 'qb_question_id' => $this->packs->visible($user)->findOrFail($questionId)->id]);
        return response()->json(['success' => true]);
    }

    /** DELETE /student/qb/reads/{questionId} */
    public function unread(Request $request, int $questionId)
    {
        QbQuestionRead::where('student_user_id', $request->user()->id)->where('qb_question_id', $questionId)->delete();
        return response()->json(['success' => true]);
    }

    /** POST /student/qb/lists/{id}/read: the whole list; `marked` = the questions that were not read before, so that the press can be taken back */
    public function readAll(Request $request, int $id)
    {
        $user = $request->user();
        $list = $this->own($user)->findOrFail($id);
        $new = $this->packs->visible($user)->whereIn('qb_questions.id', $list->items()->select('qb_question_id'))
            ->whereNotIn('qb_questions.id', QbQuestionRead::where('student_user_id', $user->id)->select('qb_question_id'))->pluck('qb_questions.id')->map(fn ($v) => (int) $v)->all();
        foreach ($new as $q) QbQuestionRead::createOrFirst(['student_user_id' => $user->id, 'qb_question_id' => $q]);
        return response()->json(['success' => true, 'data' => ['marked' => $new]]);
    }

    /** POST /student/qb/reads/undo {question_ids}: takes back the marks of one press */
    public function undo(Request $request)
    {
        $f = $request->validate(['question_ids' => 'required|array|min:1|max:' . self::QUESTIONS, 'question_ids.*' => 'integer']);
        QbQuestionRead::where('student_user_id', $request->user()->id)->whereIn('qb_question_id', $f['question_ids'])->delete();
        return response()->json(['success' => true]);
    }

    private function own(User $user) { return QbStudentList::where('student_user_id', $user->id); }

    private function changeable(User $user, int $id): QbStudentList
    {
        $list = $this->own($user)->findOrFail($id);
        if ($list->is_favourite) throw new BusinessException(__('errors.qb_list_fixed'), 'qb_list_fixed', 422);
        return $list;
    }

    private function name(Request $request, ?int $except = null): string
    {
        $request->merge(['name' => is_string($request->input('name')) ? trim(preg_replace('/\s+/u', ' ', $request->input('name'))) : $request->input('name')]);
        return $request->validate(['name' => ['required', 'string', 'max:60', 'not_in:' . self::FAVOURITE,
            Rule::unique('qb_student_lists', 'name')->where('student_user_id', $request->user()->id)->ignore($except)]], ['name.unique' => __('errors.qb_list_name_taken')])['name'];
    }

    private function row(QbStudentList $l): array
    {
        return ['id' => $l->id, 'name' => $l->is_favourite ? null : $l->name, 'is_favourite' => $l->is_favourite,
            'reminder' => $l->remind_at ? ['at' => $l->remind_at->toIso8601String(), 'days' => $l->remind_days] : null];
    }
}
