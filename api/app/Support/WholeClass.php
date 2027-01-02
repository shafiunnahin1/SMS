<?php

namespace App\Support;

use App\Models\{AcademicYear, Batch};
use App\Services\Academic\YearService;
use Carbon\CarbonInterface;

// D397 (3) BRD.3: what is written for a whole class (no section) is for this year's students. Who is still in a section of an earlier
// academic year (the SSC / HSC examinees) is reached by that section. School and college only. What was written for the whole class before
// the current year began was for the students of then: it stays with everybody who has it now.
class WholeClass
{
    /** the first day of the current academic year; null = the rule does not apply here */
    public static function since(): ?CarbonInterface
    {
        if (!in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true)) return null;
        return AcademicYear::where('is_current', true)->first()?->start_date?->copy()->startOfDay();
    }

    /** @return int[] the sections that do not belong to the whole class; $at = the moment it was written for */
    public static function earlier(?CarbonInterface $at = null): array
    {
        $since = self::since();
        if (!$since || ($at && $at->lt($since))) return [];
        return Batch::whereIn('academic_year_id', AcademicYear::where('start_date', '<', $since->toDateString())->select('id'))->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** enrollments (or a query with their batch_id) without the earlier years' sections */
    public static function only($q, ?CarbonInterface $at = null)
    {
        $out = self::earlier($at);
        return $out ? $q->where(fn ($w) => $w->whereNull('batch_id')->orWhereNotIn('batch_id', $out)) : $q;
    }

    /**
     * Adds to an open where-group what these places ({program_id, batch_id}) may read: their own section's rows and the whole class's.
     * $date = the column that says when a row was written; without one an earlier year's section reads no row of the whole class.
     */
    public static function readable($q, iterable $places, ?string $date = null): void
    {
        $since = self::since();
        $out = array_flip(self::earlier());
        $any = false;
        foreach ($places as $p) {
            $any = true;
            if ($p->batch_id) $q->orWhere('batch_id', $p->batch_id);
            $left = $p->batch_id && isset($out[(int) $p->batch_id]);
            if (!$left || $date) $q->orWhere(fn ($w) => $w->whereNull('batch_id')->where('program_id', $p->program_id)->when($left, fn ($o) => $o->where($date, '<', $since)));
        }
        if (!$any) $q->whereRaw('1 = 0');
    }
}
