<?php

namespace App\Services\Learner;

use App\Models\{QbChapter, QbClassLevel, QbClassLevelSubject, QbConcept, QbQuestion, QbQuestionClassLevel, QbResource, QbStudentScopeAccess, QbStudentUnlock, QbSubject, QbTopic, User};
use App\Services\QbPricingService;
use Illuminate\Database\Eloquent\Builder;

/**
 * D165 (2) ST.3: a student's whole-class, class-subject and chapter purchases.
 *  - chapter pack: every published question of the chapter and every concept of its topics;
 *  - subject pack (class C, subject S): questions of S taught in C (or linked to no class) and the concepts of S's chapters;
 *  - class pack (C): questions linked to C, or linked to no class but of a subject taught in C; concepts of C's subjects.
 * D382: of the questions only those from a source open to students now or when the pack was bought.
 * Content added later is included while the purchase is valid (the check runs on the content, not on a frozen list).
 */
class StudentPackService
{
    public const TYPES = ['class_pack' => 'class', 'subject_pack' => 'subject', 'chapter_pack' => 'chapter'];

    public function __construct(private QbPricingService $pricing, private StudentSourceService $sources) {}

    /** @return \Illuminate\Support\Collection<QbStudentScopeAccess> the caller's valid packs */
    public function active(User $user)
    {
        return QbStudentScopeAccess::active()->where('student_user_id', $user->id)->get();
    }

    /** the ids among $ids that one of the user's valid packs opens */
    public function opened(User $user, string $type, array $ids): array
    {
        $packs = $ids ? $this->active($user) : collect();
        if ($packs->isEmpty()) return [];
        return match ($type) { 'question' => $this->openQuestions($packs, $ids), 'concept' => $this->openConcepts($packs, $ids), 'resource' => $this->openResources($packs, $ids), default => [] };
    }

    /** the three packs a student can buy at a place in the tree, each with its price and how long a valid one of theirs still runs */
    public function offers(User $user, ?int $classId, ?int $subjectId, ?int $chapterId, array $buyer): array
    {
        $packs = $this->active($user);
        $out = [];
        $add = function (string $type, $item, array $key) use (&$out, $packs, $buyer) {
            if (!$item) return;
            $own = $packs->filter(fn ($p) => $p->scope === self::TYPES[$type] && collect($key)->every(fn ($v, $k) => (int) $p->{$k} === (int) $v))->max('expires_at');
            $q = $this->pricing->quote('student', $type, $item, $buyer);
            $out[] = ['item_type' => $type, 'item_id' => $item->id, 'qb_class_level_id' => $key['qb_class_level_id'] ?? null, 'name_bn' => $item->name_bn, 'name_en' => $item->name_en,
                'price' => $q['price'], 'owned_until' => $own ? \Illuminate\Support\Carbon::parse($own)->toIso8601String() : null];
        };
        if ($classId) $add('class_pack', QbClassLevel::find($classId), ['qb_class_level_id' => $classId]);
        if ($subjectId && $classId) $add('subject_pack', QbSubject::find($subjectId), ['qb_class_level_id' => $classId, 'qb_subject_id' => $subjectId]);
        if ($chapterId) $add('chapter_pack', QbChapter::find($chapterId), ['qb_chapter_id' => $chapterId]);
        return $out;
    }

    /** the model a pack is priced on, and the scope row's keys; the class of a subject pack is the student's own */
    public function resolve(string $type, int $id, ?int $classId): array
    {
        return match ($type) {
            'class_pack' => [QbClassLevel::findOrFail($id), ['qb_class_level_id' => $id]],
            'subject_pack' => [QbSubject::findOrFail($id), ['qb_class_level_id' => $classId ?? abort(422, 'choose your class first'), 'qb_subject_id' => $id]],
            'chapter_pack' => [QbChapter::findOrFail($id), ['qb_chapter_id' => $id]],
        };
    }

    public function owns(User $user, string $type, array $key): bool
    {
        return QbStudentScopeAccess::active()->where('student_user_id', $user->id)->where('scope', self::TYPES[$type])->where($key)->exists();
    }

    private function openQuestions($packs, array $ids): array
    {
        return QbQuestion::whereIn('qb_questions.id', $ids)->where(fn ($w) => $this->inPacks($w, $packs))->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
    }

    /**
     * D382 (4), (6) QBSRC.1: the questions of the bank this student gets: those with an open source, and those already theirs (a single purchase,
     * or in a valid pack). Every student read of the bank starts here.
     */
    public function visible(User $user, ?Builder $questions = null): Builder
    {
        $packs = $this->active($user);
        return ($questions ?? QbQuestion::query())->where(function ($w) use ($user, $packs) {
            $w->where(fn ($q) => $this->sources->open($q, [$this->sources->current()]))
                ->orWhereIn('qb_questions.id', QbStudentUnlock::active()->where('student_user_id', $user->id)->where('item_type', 'question')->select('item_id'));
            if ($packs->isNotEmpty()) $w->orWhere(fn ($q) => $this->inPacks($q, $packs));
        });
    }

    /** the questions these packs open: in the pack's class / subject / chapter, and from a source open now or when the pack was bought */
    private function inPacks(Builder $w, $packs): Builder
    {
        $taught = $this->subjectsTaught($packs->where('scope', 'class')->pluck('qb_class_level_id')->all());
        $linked = fn (?int $class = null) => QbQuestionClassLevel::query()->select('qb_question_id')->when($class, fn ($q, $c) => $q->where('qb_class_level_id', $c));
        foreach ($packs as $p) {
            $w->orWhere(function ($q) use ($p, $taught, $linked) {
                $class = (int) $p->qb_class_level_id;
                match ($p->scope) {
                    'chapter' => $q->where('qb_chapter_id', $p->qb_chapter_id),
                    'subject' => $q->where('qb_subject_id', $p->qb_subject_id)->where(fn ($c) => $c->whereNotIn('qb_questions.id', $linked())->orWhereIn('qb_questions.id', $linked($class))),
                    'class' => $q->where(fn ($c) => $c->whereIn('qb_questions.id', $linked($class))
                        ->orWhere(fn ($n) => $n->whereNotIn('qb_questions.id', $linked())->whereIn('qb_subject_id', $taught[$class] ?? []))),
                };
                $kept = $this->sources->choicesAt($p->starts_at);
                if ($kept !== null) $this->sources->open($q, [...$kept, $this->sources->current()]);
            });
        }
        return $w;
    }

    private function openConcepts($packs, array $ids): array
    {
        $concepts = QbConcept::whereIn('id', $ids)->get(['id', 'qb_topic_id']);
        $chapterOf = QbTopic::whereIn('id', $concepts->pluck('qb_topic_id')->filter()->unique())->pluck('qb_chapter_id', 'id');
        $subjectOf = QbChapter::whereIn('id', $chapterOf->values()->unique())->pluck('qb_subject_id', 'id');
        $taught = $this->subjectsTaught($packs->whereIn('scope', ['class', 'subject'])->pluck('qb_class_level_id')->filter()->all());
        return $concepts->filter(function ($c) use ($packs, $chapterOf, $subjectOf, $taught) {
            $chapter = (int) ($chapterOf[$c->qb_topic_id] ?? 0);
            $subject = (int) ($subjectOf[$chapter] ?? 0);
            return $chapter && $packs->contains(fn ($p) => match ($p->scope) {
                'chapter' => (int) $p->qb_chapter_id === $chapter,
                'subject' => (int) $p->qb_subject_id === $subject,
                'class' => in_array($subject, $taught[(int) $p->qb_class_level_id] ?? [], true),
            });
        })->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
    }

    /** ST.4: a PDF / book filed at a topic, chapter or subject - its chapter and subject decide */
    private function openResources($packs, array $ids): array
    {
        $rows = QbResource::whereIn('id', $ids)->get(['id', 'qb_subject_id', 'qb_chapter_id', 'qb_topic_id']);
        $taught = $this->subjectsTaught($packs->where('scope', 'class')->pluck('qb_class_level_id')->all());
        return $rows->filter(function ($r) use ($packs, $taught) {
            $chapter = (int) ($r->qb_chapter_id ?: ($r->qb_topic_id ? QbTopic::whereKey($r->qb_topic_id)->value('qb_chapter_id') : 0));
            $subject = (int) ($r->qb_subject_id ?: ($chapter ? QbChapter::whereKey($chapter)->value('qb_subject_id') : 0));
            return $packs->contains(fn ($p) => match ($p->scope) {
                'chapter' => $chapter && (int) $p->qb_chapter_id === $chapter,
                'subject' => $subject && (int) $p->qb_subject_id === $subject,
                'class' => in_array($subject, $taught[(int) $p->qb_class_level_id] ?? [], true),
            });
        })->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
    }

    /** class id => the subject ids taught in it (qb_class_level_subject) */
    private function subjectsTaught(array $classIds): array
    {
        if (!$classIds) return [];
        return QbClassLevelSubject::whereIn('qb_class_level_id', array_unique($classIds))->get(['qb_class_level_id', 'qb_subject_id'])->groupBy('qb_class_level_id')
            ->map(fn ($g) => $g->pluck('qb_subject_id')->map(fn ($v) => (int) $v)->all())->all();
    }
}
