<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Batch};
use Illuminate\Support\Facades\DB;

// D300 (1): academic years for classes and sections. Classes (programs) are not tied to a year - they exist every year;
// sections (batches) are. "Create next year" adds the year after the latest one; the sections of the new class are made
// later, after its roll (D300 (6)).
class YearService
{
    /** institution types whose sections belong to an academic year */
    public const YEAR_TYPES = ['school', 'college'];

    public function list(): array
    {
        return AcademicYear::orderByDesc('start_date')->get()->map(fn ($y) => $this->row($y))->values()->all();
    }

    public function createNext(): AcademicYear
    {
        $last = AcademicYear::orderByDesc('start_date')->first();
        if (!$last) throw new BusinessException('no academic year yet', 'no_academic_year', 422);
        $name = preg_replace_callback('/\d{4}/', fn ($m) => (string) ((int) $m[0] + 1), $last->name);
        if ($name === $last->name) $name = (string) $last->start_date->copy()->addYear()->year;
        if (AcademicYear::where('name', $name)->exists()) throw new BusinessException('next year exists', 'academic_year_exists', 422);
        return DB::transaction(function () use ($last, $name) {
            $y = AcademicYear::create(['name' => $name, 'start_date' => $last->start_date->copy()->addYear()->toDateString(),
                'end_date' => $last->end_date->copy()->addYear()->toDateString(), 'is_current' => false]);
            AuditLog::record('academic_year.created', $y);
            return $y->refresh();
        });
    }

    public function row(AcademicYear $y): array
    {
        return ['id' => $y->id, 'name' => $y->name, 'start_date' => $y->start_date->toDateString(), 'end_date' => $y->end_date->toDateString(),
            'is_current' => (bool) $y->is_current, 'sections_count' => Batch::where('academic_year_id', $y->id)->where('whole_class', false)->count(),
            'promotions_due' => $y->is_current && in_array(\App\Support\Tenancy::current()->institution_type, self::YEAR_TYPES, true) && YearSwitchService::unpromoted($y)->exists()];   // D399 YR.1
    }
}
