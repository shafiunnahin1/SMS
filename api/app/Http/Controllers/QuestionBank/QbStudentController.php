<?php

namespace App\Http\Controllers\QuestionBank;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Resources\{QbContentPublicResource, QbQuestionPublicResource};
use App\Models\{Program, QbConcept, QbQuestion, QbQuestionOccurrence, QbQuestionRead, QbQuestionType, QbQuizPackage, QbResource, QbStudentList, QbStudentListItem, QbStudentOrder, QbStudentPackageAccess, QbStudentScopeAccess, QbStudentUnlock, Student, User};
use App\Services\Billing\BkashService;
use App\Services\Learner\{StudentPackService, StudentSourceService, StudentValidityService};
use App\Services\{QbEarningService, QbPricingService};
use App\Support\{Money, QbSource};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// QB.9 (D65/D66, docs/modules/question-bank.md §1, §4.1, §4.2, §5): the student portal on the institution's host. Questions are free
// to read; an answer or a concept is bought by the STUDENT (their own unlock - another student never gets it, nor does the
// institution's purchase count) with bKash to the platform merchant (D58 BkashService). The server prices every item from the
// student price list and stores the order with its items and amount; the central callback (QbStudentOrderCallbackController)
// trusts only that record. A free item opens at once without a payment.
class QbStudentController extends Controller
{
    public const TYPES = ['question' => QbQuestion::class, 'concept' => QbConcept::class, 'resource' => QbResource::class];   // D165 ST.4: PDFs / books

    public function __construct(private QbPricingService $pricing, private StudentPackService $packs, private StudentSourceService $sources) {}

    /** GET /student/qb/curriculum: the tree, and the student's own platform class (their program's link) */
    public function curriculum(Request $request)
    {
        return response()->json(['success' => true, 'data' => QbCurriculumController::treeData() + ['my_class_level_id' => $this->myClass($request->user())]]);
    }

    /** GET /student/qb/questions?class_level_id=&qb_subject_id=&qb_chapter_id=&qb_topic_id=&q=&source_type=&source_name=&question_type_id=&year=&page=: D382 only from the sources open to
     *  students, and what is already theirs; ?facets=1 adds the sources, question types and years to choose from at this place */
    public function questions(Request $request)
    {
        $f = $request->validate(['qb_subject_id' => 'nullable|integer', 'qb_chapter_id' => 'nullable|integer', 'qb_topic_id' => 'nullable|integer',
            'q' => 'nullable|string|max:100', 'per_page' => 'nullable|integer|min:1|max:50',
            'source_type' => 'nullable|required_with:source_name|in:' . implode(',', QbSource::TYPES), 'source_name' => 'nullable|string|max:200', 'facets' => 'nullable|boolean',
            'class_level_id' => 'nullable|integer', 'question_type_id' => 'nullable|integer', 'year' => 'nullable|integer|min:1900|max:2100',
            'list_id' => 'nullable|integer', 'read' => 'nullable|boolean']);   // D387 QBL.1: an own list; read or not read
        $mine = QbStudentList::where('student_user_id', $request->user()->id);
        if ($f['list_id'] ?? null) (clone $mine)->findOrFail($f['list_id']);
        $marks = QbQuestionRead::where('student_user_id', $request->user()->id);
        $found = $this->packs->visible($request->user())
            ->when($f['class_level_id'] ?? null, fn ($q, $v) => $q->whereHas('classLevels', fn ($c) => $c->where('qb_class_levels.id', $v)))
            ->when($f['qb_subject_id'] ?? null, fn ($q, $v) => $q->where('qb_subject_id', $v))
            ->when($f['qb_chapter_id'] ?? null, fn ($q, $v) => $q->where('qb_chapter_id', $v))
            ->when($f['qb_topic_id'] ?? null, fn ($q, $v) => $q->where('qb_topic_id', $v))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where('question_text', 'like', '%' . addcslashes($s, '%_\\') . '%'));
        if ($f['list_id'] ?? null) $found->whereIn('qb_questions.id', QbStudentListItem::where('qb_student_list_id', $f['list_id'])->select('qb_question_id'));
        if (isset($f['read'])) $found->{$request->boolean('read') ? 'whereIn' : 'whereNotIn'}('qb_questions.id', (clone $marks)->select('qb_question_id'));
        $facets = $request->boolean('facets') ? $this->sources->found(clone $found)->map(fn ($r) => ['type' => $r->type, 'name' => $r->name === '' ? null : $r->name,
            'label' => $r->label === '' ? null : $r->label, 'questions' => (int) $r->questions])->values() : null;
        $choices = $facets === null ? [] : ['sources' => $facets,   // the filter's other choices at this place: only what this student may see
            'question_types' => QbQuestionType::whereIn('id', (clone $found)->select('qb_question_type_id'))->orderBy('sort_order')->orderBy('id')->get(['id', 'slug', 'name_bn', 'name_en']),
            'years' => QbQuestionOccurrence::whereIn('qb_question_id', (clone $found)->select('qb_questions.id'))->whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year')->values()];
        $page = $found->when($f['source_type'] ?? null, fn ($q, $v) => $this->sources->ofSource($q, $v, $f['source_name'] ?? null))
            ->when($f['question_type_id'] ?? null, fn ($q, $v) => $q->where('qb_question_type_id', $v))
            ->when($f['year'] ?? null, fn ($q, $v) => $q->whereHas('occurrences', fn ($o) => $o->where('year', $v)))
            ->with(['classLevels:id', 'type'])->orderByDesc('published_at')->orderByDesc('id')->paginate($f['per_page'] ?? 20);
        $labels = $this->sources->labels(collect($page->items())->pluck('id')->all());
        $ids = collect($page->items())->pluck('id')->all();
        $open = $this->owned($request->user(), 'question', $ids);
        $talk = app(\App\Services\Learner\QuestionComments::class)->counts($open);                     // D387 (3) QBL.3: only where the answer is open
        $read = (clone $marks)->whereIn('qb_question_id', $ids)->pluck('qb_question_id')->all();
        $kept = QbStudentListItem::whereIn('qb_question_id', $ids)->whereIn('qb_student_list_id', (clone $mine)->select('id'))->get(['qb_question_id', 'qb_student_list_id'])->groupBy('qb_question_id');
        return response()->json(['success' => true,
            'data' => collect($page->items())->map(fn ($q) => QbQuestionPublicResource::make($q, in_array($q->id, $open, true)) + ['sources' => $labels[$q->id] ?? [],
                'comments' => $talk[$q->id] ?? null, 'read' => in_array($q->id, $read), 'list_ids' => ($kept[$q->id] ?? collect())->pluck('qb_student_list_id')->values()->all(),
                'class_level_ids' => $q->classLevels->pluck('id')->values()->all(),
                'type' => $q->type ? $q->type->only(['id', 'slug', 'name_bn', 'name_en']) + ['structure' => $q->type->ui_config['structure'] ?? null] : null,   // how the page draws it
                'price' => in_array($q->id, $open, true) ? null : $this->quote($request->user(), 'question', $q)['price']])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()] + $choices]);
    }

    /** GET /student/qb/questions/{id}: the answer only once this student owns it; otherwise the student price */
    public function question(Request $request, int $id)
    {
        $q = $this->packs->visible($request->user())->findOrFail($id);
        $open = $this->owned($request->user(), 'question', [$q->id]) !== [];
        return response()->json(['success' => true, 'data' => QbQuestionPublicResource::make($q, $open) + ['sources' => $this->sources->labels([$q->id])[$q->id] ?? [], 'price' => $open ? null : $this->quote($request->user(), 'question', $q)['price']]]);
    }

    /** GET /student/qb/concepts?qb_topic_id= */
    public function concepts(Request $request)
    {
        $f = $request->validate(['qb_topic_id' => 'required|integer']);
        $rows = QbConcept::where('qb_topic_id', $f['qb_topic_id'])->orderBy('sort_order')->orderBy('id')->limit(500)->get();
        $open = $this->owned($request->user(), 'concept', $rows->pluck('id')->all());
        return response()->json(['success' => true, 'data' => $rows->map(fn ($c) => QbContentPublicResource::concept($c, in_array($c->id, $open, true), full: false))->values()]);
    }

    /** GET /student/qb/concepts/{id} */
    public function concept(Request $request, int $id)
    {
        $c = QbConcept::findOrFail($id);
        $open = $this->owned($request->user(), 'concept', [$c->id]) !== [];
        return response()->json(['success' => true, 'data' => QbContentPublicResource::concept($c, $open) + ['price' => $open ? null : $this->quote($request->user(), 'concept', $c)['price']]]);
    }

    /** GET /student/qb/resources?kind=&qb_subject_id=&qb_chapter_id=&qb_topic_id=: D165 ST.4 the published PDFs / books / slides at a place */
    public function resources(Request $request)
    {
        $f = $request->validate(['kind' => 'nullable|in:slide,book,pdf', 'qb_subject_id' => 'nullable|integer', 'qb_chapter_id' => 'nullable|integer', 'qb_topic_id' => 'nullable|integer']);
        $rows = QbResource::query()
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['qb_subject_id'] ?? null, fn ($q, $v) => $q->where('qb_subject_id', $v))
            ->when($f['qb_chapter_id'] ?? null, fn ($q, $v) => $q->where('qb_chapter_id', $v))
            ->when($f['qb_topic_id'] ?? null, fn ($q, $v) => $q->where('qb_topic_id', $v))
            ->orderByDesc('id')->limit(500)->get();
        $open = $this->owned($request->user(), 'resource', $rows->pluck('id')->all());
        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => QbContentPublicResource::resource($r, in_array($r->id, $open, true), full: false))->values()]);
    }

    /** GET /student/qb/resources/{id}: the preview pages always; the file only while this student owns it; otherwise the student price */
    public function resource(Request $request, int $id)
    {
        $r = QbResource::findOrFail($id);
        $open = $this->owned($request->user(), 'resource', [$r->id]) !== [];
        return response()->json(['success' => true, 'data' => QbContentPublicResource::resource($r, $open) + ['price' => $open ? null : $this->quote($request->user(), 'resource', $r)['price']]]);
    }

    /** POST /student/qb/orders {items: [{item_type, item_id}]}: free items open now; the rest become one bKash payment */
    public function order(Request $request, BkashService $bkash)
    {
        [$free, $paid] = $this->priceItems($request);
        if ($paid) throw new BusinessException('pay from the wallet', 'use_wallet', 410);                  // D218 (6): the direct bKash checkout is retired
        foreach ($free as $p) self::unlock($request->user(), $p, null);
        return response()->json(['success' => true, 'data' => ['paid' => true, 'opened' => count($free)]]);
    }

    /** The server's price of the requested items: [free items, paid items]; owned items are skipped. Shared with D218 WAL.4's wallet order. */
    public function priceItems(Request $request): array
    {
        $f = $request->validate(['items' => 'required|array|min:1|max:20', 'items.*.item_type' => 'required|in:question,concept,resource,class_pack,subject_pack,chapter_pack', 'items.*.item_id' => 'required|integer',
            'amount' => 'prohibited', 'price' => 'prohibited']);
        $user = $request->user();
        $priced = [];
        foreach ($f['items'] as $it) {
            if (isset(StudentPackService::TYPES[$it['item_type']])) {                           // D165 ST.3: a whole class / class subject / chapter
                [$model, $key] = $this->packs->resolve($it['item_type'], (int) $it['item_id'], $this->myClass($user));
                if ($this->packs->owns($user, $it['item_type'], $key)) continue;
                $q = $this->quote($user, $it['item_type'], $model);
                if ($q['price'] === null) throw new BusinessException('this item has no price yet', 'qb_not_for_sale', 422);
                $priced["{$it['item_type']}:{$model->id}"] = ['item_type' => $it['item_type'], 'item_id' => $model->id, 'scope_key' => $key, 'price' => $q['price'],
                    'reason' => Money::toPaisa($q['price']) === 0 ? 'free' : ($q['rule_id'] !== null ? 'partial_free' : 'paid')];
                continue;
            }
            $item = ($it['item_type'] === 'question' ? $this->packs->visible($user) : (self::TYPES[$it['item_type']])::query())->findOrFail($it['item_id']);   // the catalogue scope: published only; D382: a question only from an open source
            if ($this->owned($user, $it['item_type'], [$item->id]) !== []) continue;
            $q = $this->quote($user, $it['item_type'], $item);
            if ($q['price'] === null) throw new BusinessException('this item has no price yet', 'qb_not_for_sale', 422);
            $priced["{$it['item_type']}:{$item->id}"] = ['item_type' => $it['item_type'], 'item_id' => $item->id, 'price' => $q['price'],
                'reason' => Money::toPaisa($q['price']) === 0 ? 'free' : ($q['rule_id'] !== null ? 'partial_free' : 'paid')];
        }
        return [array_values(array_filter($priced, fn ($p) => $p['reason'] === 'free')), array_values(array_filter($priced, fn ($p) => $p['reason'] !== 'free'))];
    }

    /** Nothing to pay = done. D218 (6): a NEW bKash checkout is retired (410 use_wallet); one already started completes in its callback. */
    public function pay(Request $request, BkashService $bkash, array $paid, int $opened, string $page = '/student/question-bank')
    {
        if ($paid) throw new BusinessException('pay from the wallet', 'use_wallet', 410);
        return response()->json(['success' => true, 'data' => ['paid' => true, 'opened' => $opened]]);
    }

    /** GET /student/qb/orders/{ref}: the student's own order */
    public function orderStatus(Request $request, string $ref)
    {
        $o = QbStudentOrder::where('ref', $ref)->where('student_user_id', $request->user()->id)->firstOrFail();
        return response()->json(['success' => true, 'data' => $o->only(['ref', 'amount', 'status', 'items'])]);
    }

    /** GET /student/qb/validity: D165 (3) how long a purchase made now would last - shown before payment */
    public function validity(Request $request, StudentValidityService $validity)
    {
        $v = $validity->forUser($request->user());
        return response()->json(['success' => true, 'data' => ['expires_at' => $v['expires_at']->toIso8601String(), 'rule' => $v['rule'],
            'days_left' => (int) now()->diffInDays($v['expires_at'])]]);
    }

    /** One student unlock while one is valid (a second is ignored; D165 (3): after expiry it can be bought again, with a new validity). A quiz package (QB.10) grants access for its
     *  validity_days from now - or from the end of an access still running, so a renewal never loses days. */
    public static function unlock(User $user, array $p, ?int $orderId): void
    {
        if ($p['item_type'] === 'quiz_package') {
            DB::transaction(function () use ($user, $p, $orderId) {
                if ($orderId && QbStudentPackageAccess::where('qb_student_order_id', $orderId)->where('qb_quiz_package_id', $p['item_id'])->lockForUpdate()->exists()) return;
                $package = QbQuizPackage::findOrFail($p['item_id']);
                $running = QbStudentPackageAccess::where('student_user_id', $user->id)->where('qb_quiz_package_id', $package->id)->where('expires_at', '>', now())->max('expires_at');
                $from = $running ? \Illuminate\Support\Carbon::parse($running) : now();
                $access = QbStudentPackageAccess::create(['student_user_id' => $user->id, 'qb_quiz_package_id' => $package->id, 'starts_at' => now(),
                    'expires_at' => $from->copy()->addDays($package->validity_days), 'qb_student_order_id' => $orderId]);
                app(QbEarningService::class)->credit('quiz_package', $access->id, 'quiz_package', $package->id, self::realPart($p));   // QB.10b
            });
            return;
        }
        if (isset(StudentPackService::TYPES[$p['item_type']])) {                                // D165 ST.3: a pack - one scope row while valid
            DB::transaction(function () use ($user, $p, $orderId) {
                $type = StudentPackService::TYPES[$p['item_type']];
                if ($orderId && QbStudentScopeAccess::where('qb_student_order_id', $orderId)->where('scope', $type)->where($p['scope_key'])->lockForUpdate()->exists()) return;
                if (QbStudentScopeAccess::active()->where('student_user_id', $user->id)->where('scope', $type)->where($p['scope_key'])->lockForUpdate()->exists()) return;
                $valid = app(StudentValidityService::class)->forUser($user);
                QbStudentScopeAccess::create(['student_user_id' => $user->id, 'scope' => $type, 'price' => $p['price'], 'starts_at' => now(), 'expires_at' => $valid['expires_at'],
                    'qb_exam_batch_id' => $valid['qb_exam_batch_id'], 'qb_student_order_id' => $orderId] + $p['scope_key']);
                // writers' share of a pack: not yet - qb_writer_earnings has no pack source (owner question, docs/DECISIONS.md 2026-10-28)
            });
            return;
        }
        DB::transaction(function () use ($user, $p, $orderId) {
            if ($orderId && QbStudentUnlock::where('qb_student_order_id', $orderId)->where('item_type', $p['item_type'])->where('item_id', $p['item_id'])->lockForUpdate()->exists()) return;
            if (QbStudentUnlock::active()->where('student_user_id', $user->id)->where('item_type', $p['item_type'])->where('item_id', $p['item_id'])->lockForUpdate()->exists()) return;
            $valid = app(StudentValidityService::class)->forUser($user);      // D165 (3): fixed now; an exam batch's date may move it later
            $unlock = QbStudentUnlock::create(['student_user_id' => $user->id, 'item_type' => $p['item_type'], 'item_id' => $p['item_id'], 'price' => $p['price'],
                'reason' => $p['reason'], 'qb_student_order_id' => $orderId, 'expires_at' => $valid['expires_at'], 'qb_exam_batch_id' => $valid['qb_exam_batch_id']]);
            app(QbEarningService::class)->credit('student_unlock', $unlock->id, $p['item_type'], (int) $p['item_id'], self::realPart($p));   // QB.10b
        });
    }

    /** D390 (2): a writer's share is reckoned on the part paid with real money */
    private static function realPart(array $p): string
    {
        return Money::format(Money::toPaisa((string) $p['price']) - Money::toPaisa($p['gift'] ?? null));
    }

    public function owned(User $user, string $type, array $ids): array
    {
        if (!$ids) return [];
        $own = QbStudentUnlock::active()->where('student_user_id', $user->id)->where('item_type', $type)->whereIn('item_id', $ids)->pluck('item_id')->map(fn ($v) => (int) $v)->all();
        return array_values(array_unique([...$own, ...$this->packs->opened($user, $type, array_values(array_diff($ids, $own)))]));   // D165 ST.3: packs open their content
    }

    /** GET /student/qb/packs?qb_subject_id=&qb_chapter_id=: D165 ST.3 the whole class (own class), class subject and chapter packs here */
    public function packs(Request $request)
    {
        $f = $request->validate(['qb_subject_id' => 'nullable|integer', 'qb_chapter_id' => 'nullable|integer']);
        $user = $request->user();
        $class = $this->myClass($user);
        return response()->json(['success' => true, 'data' => $this->packs->offers($user, $class, $f['qb_subject_id'] ?? null, $f['qb_chapter_id'] ?? null,
            ['class_level_ids' => $class ? [$class] : []])]);
    }

    public function quote(User $user, string $type, $item): array
    {
        $class = $this->myClass($user);
        return $this->pricing->quote('student', $type, $item, ['class_level_ids' => $class ? [$class] : []]);
    }

    /** The self-registered student's own class (D165), else the platform class of the student's program (programs.qb_class_level_id), or null */
    public function myClass(User $user): ?int
    {
        if ($own = \App\Models\LearnerProfile::where('user_id', $user->id)->value('qb_class_level_id')) return (int) $own;
        $programId = Student::where('user_id', $user->id)->value('program_id');
        return $programId ? Program::whereKey($programId)->value('qb_class_level_id') : null;
    }
}
