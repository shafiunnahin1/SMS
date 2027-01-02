<?php

namespace App\Services\Calendar;

use App\Models\{Institution, Program};
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

// D386 (2) HRS.2: the hours of the institution. One regular set and special ones by date (winter, Ramadan ...), in institutions.settings.hours;
// the regular start of teachers and staff stays where D383 (2) put it (settings.presence), so there is only one of each. A field left empty
// in a special set is the regular one. The end time is only shown.
class Hours
{
    public const KINDS = ['teacher', 'staff', 'student'];
    public const FIELDS = ['teacher_start', 'teacher_end', 'staff_start', 'staff_end', 'student_start', 'student_end'];

    /** @return array{regular: array, special: array[]} */
    public function all(?Institution $i = null): array
    {
        $s = ($i ?? Tenancy::current())->settings ?? [];
        $regular = $this->set((array) data_get($s, 'hours.regular', []));
        foreach (['teacher_start', 'staff_start'] as $k) $regular[$k] = data_get($s, "presence.{$k}");
        $special = array_map(fn ($x) => ['name' => $x['name'], 'from' => $x['from'], 'to' => $x['to']] + $this->set($x), array_values((array) data_get($s, 'hours.special', [])));
        return ['regular' => $regular, 'special' => $special];
    }

    /** the special set of a date; null = the regular hours */
    public function special(string $date, ?array $all = null): ?array
    {
        foreach (($all ?? $this->all())['special'] as $x) if ($x['from'] <= $date && $date <= $x['to']) return $x;
        return null;
    }

    /** @return array{name: ?string, start: ?string, end: ?string} the times of a teacher, a staff member or a student (of a class) on a date */
    public function on(string $kind, string $date, ?int $programId = null, ?array $all = null): array
    {
        $all ??= $this->all();
        $special = $this->special($date, $all);
        return ['name' => $special['name'] ?? null] + $this->times($kind, $programId, $all['regular'], $special);
    }

    /**
     * What a month shows to its reader, for each kind (or class): the regular hours and the special ones that touch the month.
     * @param  array<int, array{0: string, 1: ?int, 2: ?string}>  $who  kind, class id, class name
     */
    public function month(string $from, string $to, array $who): array
    {
        $all = $this->all();
        $rows = [];
        foreach ($who as [$kind, $program, $label]) {
            foreach ([null, ...array_filter($all['special'], fn ($x) => $x['from'] <= $to && $x['to'] >= $from)] as $x) {
                $t = $this->times($kind, $program, $all['regular'], $x);
                if ($t['start'] || $t['end']) $rows[] = ['class' => $label, 'name' => $x['name'] ?? null, 'from' => $x['from'] ?? null, 'to' => $x['to'] ?? null] + $t;
            }
        }
        return $rows;
    }

    /** the most particular one first: the class in the special set, the special set, the class in the regular set, the regular set */
    private function times(string $kind, ?int $programId, array $regular, ?array $special): array
    {
        $out = [];
        foreach (['start', 'end'] as $edge) {
            $out[$edge] = null;
            foreach (array_filter([$special, $regular]) as $set) {
                $out[$edge] ??= ($kind === 'student' && $programId ? ($set['programs'][$programId][$edge] ?? null) : null) ?? $set["{$kind}_{$edge}"];
            }
        }
        return $out;
    }

    private function set(array $x): array
    {
        return array_replace(array_fill_keys(self::FIELDS, null), array_intersect_key($x, array_flip(self::FIELDS))) + ['programs' => (array) ($x['programs'] ?? [])];
    }

    /** for the admin's page: a class that is gone is left out, `active` marks the set of today */
    public function forPage(?Institution $i = null): array
    {
        $all = $this->all($i);
        $known = Program::pluck('id')->flip();
        $today = $this->special(CarbonImmutable::now('Asia/Dhaka')->toDateString(), $all);
        $out = function (array $x) use ($known) {
            $x['programs'] = collect($x['programs'])->filter(fn ($t, $id) => $known->has($id))->map(fn ($t, $id) => ['program_id' => (int) $id, 'start' => $t['start'] ?? null, 'end' => $t['end'] ?? null])->values()->all();
            return $x;
        };
        return ['regular' => $out($all['regular']), 'special' => array_map(fn ($x) => $out($x) + ['active' => $x === $today], $all['special'])];
    }
}
