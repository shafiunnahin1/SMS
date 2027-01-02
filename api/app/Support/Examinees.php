<?php

namespace App\Support;

use App\Models\{AcademicYear, Batch, Enrollment, Program, YearStudent};
use App\Services\Academic\YearService;
use Illuminate\Support\Collection;

// D397 BRD.1: who is an SSC / HSC examinee. School and college only: an active enrollment in a final-stage class (10 / 12) whose academic
// year has ended, and no place in a later year (a repeater has one). The enrollment stays active until the admin archives it.
class Examinees
{
    private const FINAL = ['ssc_final', 'hsc_final'];

    /** the ended academic year of an examinee's enrollment; null = not an examinee */
    public static function year(Enrollment $e): ?AcademicYear
    {
        if ($e->status !== 'active' || !self::applies() || !in_array($e->program?->board_stage, self::FINAL, true)) return null;
        $year = self::yearOf($e);
        if (!$year || !self::over($year)) return null;
        // enrolled after the last day of a year that is still the current one: the school has not started the new year yet, so this is
        // an ordinary student whose dues go on, not an examinee
        if ($year->is_current && $e->enrolled_at->gt($year->end_date)) return null;
        $later = fn ($q) => $q->where('start_date', '>', $year->start_date);
        if (YearStudent::where('student_id', $e->student_id)->where('status', '!=', 'cancelled')->whereHas('year', $later)->exists()) return null;
        // moved to a section of a later year without a place row
        if (Enrollment::where('student_id', $e->student_id)->whereIn('status', ['active', 'pending'])->where('id', '!=', $e->id)
            ->whereIn('academic_year_id', AcademicYear::where('start_date', '>', $year->start_date)->select('id'))->exists()) return null;
        return $year;
    }

    /** its last day has passed, or the institution has already switched to a later year */
    public static function over(AcademicYear $year): bool
    {
        return $year->end_date->lt(today()) || (!$year->is_current && AcademicYear::where('is_current', true)->where('start_date', '>', $year->start_date)->exists());
    }

    public static function yearOf(Enrollment $e): ?AcademicYear
    {
        $id = $e->academic_year_id ?? $e->batch?->academic_year_id;
        return $id ? AcademicYear::find($id) : null;
    }

    /** every examinee's enrollment, in section and roll order; $exam 'ssc' or 'hsc' = of that exam only */
    public static function all(?string $exam = null): Collection
    {
        if (!self::applies()) return collect();
        return Enrollment::where('status', 'active')->whereIn('program_id', Program::whereIn('board_stage', $exam ? ["{$exam}_final"] : self::FINAL)->select('id'))
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->with(['program', 'batch', 'student.user:id,name'])->orderBy('program_id')->orderBy('batch_id')->orderBy('roll_no')->orderBy('id')->get()
            ->filter(fn ($e) => self::year($e) !== null)->values();
    }

    /** the latest class 9 / 11 enrollment of the same exam, with its ended year; null = none */
    public static function firstStage(Enrollment $e): ?array
    {
        $exam = self::exam($e);
        $first = Enrollment::where('student_id', $e->student_id)->where('id', '!=', $e->id)->whereIn('status', ['promoted', 'completed'])
            ->whereIn('program_id', Program::where('board_stage', "{$exam}_first")->select('id'))->with(['batch', 'program', 'student'])->orderByDesc('enrolled_at')->orderByDesc('id')->first();
        $year = $first ? self::yearOf($first) : null;
        return $year && self::over($year) ? ['enrollment' => $first, 'year' => $year] : null;
    }

    /**
     * What a section picker writes beside the name of a section of an earlier academic year: its year and, for a final-stage class, the exam.
     * null = this year's, a coming year's or no year at all. $batches => [batch id => ['year' => '2026', 'exam' => 'ssc'|'hsc'|null]]
     */
    public static function marks(iterable $batches): array
    {
        $batches = collect($batches)->filter(fn ($b) => $b->academic_year_id);
        if ($batches->isEmpty() || !self::applies()) return [];
        $current = AcademicYear::where('is_current', true)->first();
        if (!$current) return [];
        $old = AcademicYear::where('start_date', '<', $current->start_date)->pluck('name', 'id');
        $batches = $batches->filter(fn ($b) => isset($old[$b->academic_year_id]));
        if ($batches->isEmpty()) return [];
        $final = Program::whereIn('board_stage', self::FINAL)->pluck('board_stage', 'id');
        return $batches->mapWithKeys(fn ($b) => [$b->id => ['year' => $old[$b->academic_year_id], 'exam' => isset($final[$b->program_id]) ? explode('_', $final[$b->program_id])[0] : null]])->all();
    }

    public static function mark(?Batch $b): ?array { return $b ? (self::marks([$b])[$b->id] ?? null) : null; }

    /** id, name, program_id and the mark - for the `options` lists of the forms */
    public static function withMarks(Collection $batches): array
    {
        $marks = self::marks($batches);
        return $batches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, ...SectionName::shown($b), 'program_id' => $b->program_id, 'mark' => $marks[$b->id] ?? null])->values()->all();
    }

    /** the exam of an examinee's enrollment: 'ssc' or 'hsc' */
    public static function exam(Enrollment $e): string { return explode('_', (string) $e->program?->board_stage)[0]; }

    /** the exams there are examinees of now @return string[] 'ssc', 'hsc' */
    public static function exams(): array { return self::all()->map(fn ($e) => self::exam($e))->unique()->values()->all(); }

    private static function applies(): bool { return in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true); }
}
