<?php

namespace App\Services\Academic;

use App\Models\{AcademicGroup, Batch, Program};
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

// D296: the institution's group list and the class -> group -> section rules
class AcademicGroupService
{
    /** D296 (1): every institution starts with বিজ্ঞান / ব্যবসায় শিক্ষা / মানবিক; created once, on first use */
    public function ensureDefaults(): void
    {
        if (AcademicGroup::exists()) return;
        $i = 0;
        foreach (AcademicGroup::DEFAULTS as $code => $name) AcademicGroup::create(['code' => $code, 'name' => $name, 'sort_order' => ++$i]);
    }

    public function list(bool $activeOnly = false): Collection
    {
        $this->ensureDefaults();
        return AcademicGroup::when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * D296 (3): a section of a class with groups needs a group; a class without groups refuses one;
     * the same section name twice in one class + group is refused. D401 (2): a school's or college's section may have no name, at most
     * one in a year, class and group (the list without sections counts: it has no name to show either).
     */
    public function assertSection(Program $program, ?int $groupId, ?string $name, ?int $exceptBatchId = null, bool $requireGroup = true, ?int $yearId = null): void
    {
        if (!$program->has_groups && $groupId) {
            throw ValidationException::withMessages(['group_id' => __('messages.group_not_allowed')]);
        }
        if ($program->has_groups && !$groupId && $requireGroup) {
            throw ValidationException::withMessages(['group_id' => __('messages.group_required')]);
        }
        $name = trim((string) $name);
        $school = \App\Support\SectionName::applies();
        $fresh = $name === '' && !($exceptBatchId && (string) Batch::whereKey($exceptBatchId)->value('name') === '');   // an unnamed section stays editable
        $dup = Batch::where('program_id', $program->id)
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId), fn ($q) => $q->whereNull('group_id'))
            ->where(fn ($q) => $q->where('name', $name)->when($school && $fresh, fn ($w) => $w->orWhere('whole_class', true)))->where('academic_year_id', $yearId)   // D300 (1): the same section name may come back next year
            ->when($exceptBatchId, fn ($q) => $q->whereKeyNot($exceptBatchId))->exists();
        if ($dup) throw ValidationException::withMessages(['name' => __($name === '' ? 'messages.section_unnamed_taken' : 'messages.section_name_taken')]);
        if ($name === '' && !$groupId && !$school) throw ValidationException::withMessages(['name' => __('validation.required', ['attribute' => 'name'])]);
    }

    /** Words that name a group inside an old section name (D296 (6)) */
    public const WORDS = [
        'science'    => ['বিজ্ঞান', 'science'],
        'business'   => ['ব্যবসায় শিক্ষা', 'ব্যবসায়', 'বাণিজ্য', 'business', 'business studies', 'commerce'],
        'humanities' => ['মানবিক', 'humanities', 'arts'],
    ];

    /** The group code an old section name points to, and what is left of the name ('' when the name was only the group) */
    public static function splitName(string $name): ?array
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $name));
        foreach (self::WORDS as $code => $words) {
            usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            foreach ($words as $w) {
                if (mb_strtolower($clean) === mb_strtolower($w)) return [$code, ''];
                if (preg_match('/^' . preg_quote($w, '/') . '\s*[-—–:]?\s*(.+)$/iu', $clean, $m)) return [$code, trim($m[1])];
            }
        }
        return null;
    }
}
