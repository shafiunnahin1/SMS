<?php

namespace App\Support;

use App\Models\{Batch, Enrollment, Student};
use App\Services\Academic\YearService;

// D401 NAM.1: the one place that names a section. Schools and colleges: "class — group — section — session", leaving out what is missing;
// coaching centres and private batches keep their batch name. Display only: batches.name stays what the institution wrote.
// Session = the academic year of the section; in a class with a board stage (9-12) the board session worked out from that year.
// One instance per request or job (scoped); a saved batch, class, group or year empties it (AppServiceProvider).
class SectionName
{
    /** @var array<int, array<int, array{program: ?string, group: ?string, name: string, session: ?string}>> institution => batch => parts */
    private array $parts = [];

    public function forget(): void { $this->parts = []; }

    /** every screen without a class beside it: a school's whole name, another institution's batch name */
    public static function title(Batch|int|null $b, ?string $session = null): ?string
    {
        return self::write($b, $session, self::applies() ? ['program', 'group', 'name', 'session'] : ['name']);
    }

    /** where the class is written beside it already */
    public static function short(Batch|int|null $b, ?string $session = null): ?string
    {
        return self::write($b, $session, self::applies() ? ['group', 'name', 'session'] : ['name']);
    }

    /** D296 (4): with the class in every institution (pickers) */
    public static function label(Batch|int|null $b, ?string $session = null): ?string
    {
        return self::write($b, $session, self::applies() ? ['program', 'group', 'name', 'session'] : ['program', 'group', 'name']);
    }

    /** the section alone, where class, group and year stand beside it already; the list without sections has none */
    public static function own(Batch|int|null $b): ?string { return self::write($b, null, ['name']); }

    /** D401 (3) NAM.2: in an SMS, with plain spaces and without the session, so that it does not grow */
    public static function sms(Batch|int|null $b, bool $class = true): ?string
    {
        $keys = self::applies() ? ['group', 'name'] : ['name'];
        return self::write($b, null, $class ? ['program', ...$keys] : $keys, ' ');
    }

    /** the section an import file names: its own name or any name shown (in Bangla or English digits), with or without the class */
    public static function matches(Batch $b, string $v): bool
    {
        $plain = fn (?string $x) => mb_strtolower(trim(str_replace(' - ', ' — ', strtr((string) $x, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))))));
        return self::applies() && in_array($plain($v), array_map($plain, [self::short($b), self::label($b)]), true);
    }

    /** what a screen needs of a section: `name` = as written (forms, matching), `short` / `title` = to show */
    public static function of(Batch|int|null $b, ?string $session = null): ?array
    {
        if (!$b) return null;
        $id = $b instanceof Batch ? $b->id : $b;
        return ['id' => $id, 'name' => $b instanceof Batch ? $b->name : (app(self::class)->find($id)['name'] ?? null)] + self::shown($b, $session);
    }

    public static function shown(Batch|int $b, ?string $session = null): array
    {
        return ['short' => self::short($b, $session), 'title' => self::title($b, $session)];
    }

    /** the student's own board session (D349), which an irregular student may have different from the section's; null = the section's */
    public static function sessionOf(Student|Enrollment|null $who): ?string
    {
        if (!$who || !self::applies()) return null;
        return $who instanceof Student ? (SessionLabel::forStudent($who)['label'] ?? null) : ($who->session_label ?: null);
    }

    public static function applies(): bool { return in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true); }

    /** null = no section, or a section of which nothing is known to write */
    private static function write(Batch|int|null $b, ?string $session, array $keys, string $glue = ' — '): ?string
    {
        if (!$b) return null;
        $p = app(self::class)->find($b instanceof Batch ? (int) $b->id : $b) ?? ['name' => $b instanceof Batch ? $b->name : null];
        // the student's own session stands only where the section has one of the board kind
        if ($session !== null && str_contains((string) ($p['session'] ?? ''), '-')) $p['session'] = $session;
        if (isset($p['session']) && app()->getLocale() === 'bn') $p['session'] = BanglaFormat::digits($p['session']);
        $out = array_filter(array_map(fn ($k) => trim((string) ($p[$k] ?? '')), $keys), fn ($v) => $v !== '');
        return $out ? implode($glue, $out) : null;
    }

    private function find(int $id): ?array
    {
        $inst = (int) Tenancy::current()?->id;
        if (!isset($this->parts[$inst][$id])) $this->parts[$inst] = $this->load();   // all sections at once: a list asks for many
        return $this->parts[$inst][$id] ?? null;
    }

    private function load(): array
    {
        $school = self::applies();
        return Batch::with(['program:id,name,board_stage', 'group:id,name', 'academicYear:id,name,start_date'])->get(['id', 'name', 'program_id', 'group_id', 'academic_year_id', 'whole_class'])
            ->mapWithKeys(fn (Batch $b) => [(int) $b->id => ['program' => $b->program?->name, 'group' => $b->group?->name,
                'name' => $school && $b->whole_class ? '' : (string) $b->name, 'session' => $school ? self::session($b) : null]])->all();
    }

    private static function session(Batch $b): ?string
    {
        if (!$b->academicYear) return null;
        $stage = $b->program?->board_stage;
        if (!$stage) return (string) $b->academicYear->name;
        $y = $b->academicYear->start_date->year - (str_ends_with($stage, '_final') ? 1 : 0);
        return $y . '-' . substr((string) ($y + 1), -2);
    }
}
