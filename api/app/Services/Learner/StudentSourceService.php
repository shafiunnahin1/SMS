<?php

namespace App\Services\Learner;

use App\Models\{AuditLog, PlatformSetting, QbQuestion, QbQuestionOccurrence, User};
use App\Support\QbSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * D382 / D384 QBSRC.1: from which sources students get questions of the bank. The choice is one platform setting:
 *   versions: [{at: unix time, whole: [source types open as a whole], names: {type: [open names]}}], oldest first; the last one is in force;
 *   known:    {type: [names the Super Admin has seen]} - any other name is marked new.
 * Older versions stay, because a pack keeps the sources that were open when it was bought (D382 (6)); a pack bought before the first version
 * keeps every question it had. What a source row is: App\Support\QbSource.
 */
class StudentSourceService
{
    public const KEY = 'qb_student_sources';
    public const WHOLE_AT_START = ['board', 'admission'];
    private const NEVER_STARTED = ['versions' => [['at' => 0, 'whole' => self::WHOLE_AT_START, 'names' => []]], 'known' => []];

    /**
     * The first choice (D382 (3), D384 (3)), written once when the rule starts. A bank without a question needs none: there the types open as a
     * whole are open and every name that comes is new.
     */
    public function start(): void
    {
        if (PlatformSetting::where('setting_key', self::KEY)->exists() || !$this->published()->exists()) return;
        PlatformSetting::write(self::KEY, $this->initial());
    }

    private function initial(): array
    {
        $names = $known = [];
        foreach ($this->found() as $r) {
            $known[$r->type][] = $r->name;
            if (!in_array($r->type, self::WHOLE_AT_START, true) && QbSource::isSelectionTest($r->name)) $names[$r->type][] = $r->name;
        }
        return ['versions' => [['at' => now()->getTimestamp(), 'whole' => self::WHOLE_AT_START, 'names' => $names]], 'known' => $known];
    }

    private function state(): array
    {
        return PlatformSetting::read(self::KEY) ?? self::NEVER_STARTED;
    }

    /** the choice in force now */
    public function current(): array
    {
        return collect($this->state()['versions'])->last();
    }

    /**
     * The choices a pack bought at this moment keeps; null = bought before there was a choice: every question. Times are whole seconds, so when
     * the choice was changed in the very second of the purchase both choices count.
     * @return array<int, array>|null
     */
    public function choicesAt(\DateTimeInterface $bought): ?array
    {
        $versions = array_values($this->state()['versions']);
        $at = $bought->getTimestamp();
        if ($at < $versions[0]['at']) return null;
        return array_values(array_filter($versions, fn ($v, $i) => $v['at'] <= $at && (!isset($versions[$i + 1]) || $versions[$i + 1]['at'] >= $at), ARRAY_FILTER_USE_BOTH));
    }

    /** Keeps the questions with at least one source open by one of these choices; a question without a source never fits */
    public function open(Builder $questions, array $choices): Builder
    {
        return $questions->whereIn('qb_questions.id', QbQuestionOccurrence::query()->select('qb_question_id')->where(function ($w) use ($choices) {
            $w->whereRaw('1 = 0');
            foreach ($choices as $c) {
                if ($c['whole']) $w->orWhere(fn ($q) => $q->whereIn(DB::raw(QbSource::typeSql()), $c['whole']));
                foreach ($c['names'] as $type => $names) {
                    if ($names) $w->orWhere(fn ($q) => $q->where(DB::raw(QbSource::typeSql()), $type)->whereIn(DB::raw(QbSource::nameSql()), $names));
                }
            }
        }));
    }

    /** Keeps the questions with a source of this type, and of this name when one is given ('' = the rows without a name) */
    public function ofSource(Builder $questions, string $type, ?string $name): Builder
    {
        return $questions->whereIn('qb_questions.id', QbQuestionOccurrence::query()->select('qb_question_id')->where(DB::raw(QbSource::typeSql()), $type)
            ->when($name !== null, fn ($q) => $q->where(DB::raw(QbSource::nameSql()), QbSource::key($name))));
    }

    /** @return Collection<int, Collection> question id => its sources as the student sees them */
    public function labels(array $ids): Collection
    {
        if (!$ids) return collect();
        return QbQuestionOccurrence::whereIn('qb_question_id', $ids)->orderBy('id')
            ->selectRaw('qb_question_id, board, institution_name, year, ' . QbSource::typeSql() . ' as type, ' . QbSource::labelSql() . ' as label')->toBase()->get()
            ->groupBy('qb_question_id')->map(fn ($g) => $g->map(fn ($o) => ['type' => $o->type, 'name' => $o->label === '' ? null : $o->label, 'board' => $o->board,
                'institution_name' => $o->institution_name, 'year' => $o->year === null ? null : (int) $o->year])->values());
    }

    /** The sources of these questions with the number of questions of each: rows of type, name, label, questions */
    public function found(?Builder $questions = null): Collection
    {
        return QbQuestionOccurrence::query()->whereIn('qb_question_id', ($questions ?? $this->published())->select('qb_questions.id'))
            ->selectRaw(QbSource::typeSql() . ' as type, ' . QbSource::nameSql() . ' as name, MIN(' . QbSource::labelSql() . ') as label, COUNT(DISTINCT qb_question_id) as questions')
            ->groupBy('type', 'name')->orderByDesc('questions')->orderBy('name')->toBase()->get();
    }

    private function published(): Builder
    {
        return QbQuestion::query()->where('qb_questions.status', 'published');
    }

    /** What the Super Admin's page shows */
    public function page(): array
    {
        $state = $this->state();
        $now = collect($state['versions'])->last();
        $found = $this->found()->groupBy('type');
        $perType = QbQuestionOccurrence::query()->whereIn('qb_question_id', $this->published()->select('qb_questions.id'))
            ->selectRaw(QbSource::typeSql() . ' as type, COUNT(DISTINCT qb_question_id) as questions')->groupBy('type')->toBase()->pluck('questions', 'type');
        $row = PlatformSetting::where('setting_key', self::KEY)->first();
        return [
            'types' => array_map(function (string $type) use ($found, $perType, $now, $state) {
                $whole = in_array($type, $now['whole'], true);
                return ['type' => $type, 'whole' => $whole, 'questions' => (int) ($perType[$type] ?? 0), 'names' => collect($found[$type] ?? [])->map(fn ($r) => [
                    'name' => $r->name, 'label' => $r->label, 'questions' => (int) $r->questions,
                    'open' => $whole || in_array($r->name, $now['names'][$type] ?? [], true), 'is_new' => !in_array($r->name, $state['known'][$type] ?? [], true)])->values()->all()];
            }, QbSource::TYPES),
            'published' => $this->published()->count(),
            'open_to_students' => $this->open($this->published(), [$now])->count(),
            'without_source' => $this->published()->whereNotIn('qb_questions.id', QbQuestionOccurrence::query()->select('qb_question_id'))->count(),
            'updated_at' => $row?->updated_at?->toIso8601String(),
            'updated_by' => $row?->updated_by ? User::whereKey($row->updated_by)->value('name') : null,
        ];
    }

    /**
     * Saves the whole page.
     * @param array<int, string> $whole the types open as a whole
     * @param array<int, array{type: string, name: ?string}> $open the single names that are open
     */
    public function save(array $whole, array $open, User $by): void
    {
        PlatformSetting::firstOrCreate(['setting_key' => self::KEY], ['value' => ['v' => self::NEVER_STARTED]]);
        DB::transaction(function () use ($whole, $open, $by) {
            $row = PlatformSetting::where('setting_key', self::KEY)->lockForUpdate()->firstOrFail();
            $state = $row->value['v'];
            $now = collect($state['versions'])->last();
            $found = $this->found()->groupBy('type')->map(fn ($g) => $g->pluck('name')->all())->all();
            $new = ['at' => now()->getTimestamp(), 'whole' => array_values(array_intersect(QbSource::TYPES, $whole)), 'names' => []];
            foreach (QbSource::TYPES as $type) {
                $asked = collect($open)->where('type', $type)->map(fn ($o) => QbSource::key($o['name'] ?? ''))->all();
                $gone = array_diff($now['names'][$type] ?? [], $found[$type] ?? []);   // open, but no published question has it now: not on the page, stays as it is
                $names = array_values(array_unique([...array_intersect($asked, $found[$type] ?? []), ...$gone]));
                sort($names, SORT_STRING);
                if ($names) $new['names'][$type] = $names;
                $state['known'][$type] = array_values(array_unique([...($state['known'][$type] ?? []), ...($found[$type] ?? [])]));
            }
            $flat = fn (array $v) => collect($v['names'])->flatMap(fn ($names, $type) => array_map(fn ($n) => "{$type}: {$n}", $names))->merge(array_map(fn ($t) => "{$t}: *", $v['whole']))->all();
            $opened = array_values(array_diff($flat($new), $flat($now)));
            $closed = array_values(array_diff($flat($now), $flat($new)));
            if ($opened || $closed) $state['versions'][] = $new;
            PlatformSetting::write(self::KEY, $state, $by->id);
            if ($opened || $closed) AuditLog::record('qb.student_sources', $row, ['opened' => $opened, 'closed' => $closed]);
        });
    }
}
