<?php

namespace App\Services\Fees;

use App\Exceptions\BusinessException;
use App\Models\{AcademicGroup, AcademicYear, FeePayment, Program, Student, YearStudent};
use App\Services\Academic\YearStudentService;
use App\Services\FeeService;
use Illuminate\Support\Facades\DB;

// D347 YE.1: a current student's admission into the next academic year from the fee counter - the place is created together with
// the receipt, and only when some money falls on its admission lines (any amount confirms, D317); an existing place is used as it is.
class NextYearAdmissionService
{
    public function __construct(private FeeService $fees, private YearStudentService $places) {}

    /** The open academic year after the current one (null = none created yet) */
    public function year(): ?AcademicYear
    {
        $cur = AcademicYear::where('is_current', true)->first();
        if (!$cur) return null;
        return AcademicYear::where('start_date', '>', $cur->start_date)->whereDate('end_date', '>=', today())->orderBy('start_date')->first();
    }

    /** GET /fees/next-year-preview: the year, the class list (the next class picked), and the chosen class's admission lines; writes nothing */
    public function preview(Student $s, ?int $programId, ?int $groupId): array
    {
        $year = $this->year();
        if (!$year) return ['academic_year' => null, 'reason' => 'no_next_year'];
        $placed = YearStudent::where('academic_year_id', $year->id)->where('student_id', $s->id)->where('status', '!=', 'cancelled')->exists();
        if ($placed) return ['academic_year' => ['id' => $year->id, 'name' => $year->name], 'reason' => 'placed'];
        if ($s->status !== 'active') return ['academic_year' => ['id' => $year->id, 'name' => $year->name], 'reason' => 'student_not_active'];
        $programs = Program::classOrder()->get(['id', 'name', 'has_groups']);
        $current = $s->activeEnrollments()->orderByDesc('is_primary')->orderBy('id')->value('program_id');
        $program = $programId ? Program::findOrFail($programId) : $programs->get(($programs->search(fn ($p) => $p->id === $current) ?? -1) + 1) ?? $programs->firstWhere('id', $current);
        if ($groupId) AcademicGroup::findOrFail($groupId);
        return [
            'academic_year' => ['id' => $year->id, 'name' => $year->name], 'reason' => null, 'current_program_id' => $current,
            'program_id' => $program?->id, 'group_id' => $program?->has_groups ? $groupId : null,
            'programs' => $programs->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'has_groups' => (bool) $p->has_groups])->values()->all(),
            'groups' => AcademicGroup::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name'])->toArray(),
            'lines' => $program ? $this->fees->nextYearLines($s, $year, $program->id)->values()->all() : [],
        ];
    }

    /**
     * POST /fees/collect with next_year: one transaction - the place (same class = repeat, another class = admission), the receipt
     * on its "new:" keys turned into the place's keys, and a refusal (nothing saved) when no money fell on the place's lines
     * @param callable(array $keys): \Illuminate\Support\Collection $collect the receipt rows
     */
    public function admitAndCollect(Student $s, array $next, array $keys, callable $collect, ?int $actorId)
    {
        return DB::transaction(function () use ($s, $next, $keys, $collect, $actorId) {
            $year = $this->year() ?? throw new BusinessException('no next academic year', 'next_year_missing', 422);
            $program = Program::findOrFail((int) $next['program_id']);
            $row = YearStudent::where('academic_year_id', $year->id)->where('student_id', $s->id)->where('status', '!=', 'cancelled')->first();
            if (!$row) {
                $current = $s->activeEnrollments()->orderByDesc('is_primary')->orderBy('id')->value('program_id');
                $row = $this->places->place($year, $s->id, $program->id, $next['group_id'] ?? null, (int) $current === $program->id ? 'repeat' : 'admission', $actorId);
            }
            $mapped = array_map(fn ($k) => str_starts_with((string) $k, 'new:') ? 'y' . $row->id . ':' . substr((string) $k, 4) : $k, $keys);
            $rows = $collect($mapped);
            $onPlace = $rows->filter(fn (FeePayment $p) => $p->enrollment_id === null && in_array("y{$row->id}:{$p->fee_category_id}:{$p->month}", $mapped, true))
                ->sum(fn ($p) => \App\Support\Money::toPaisa($p->paid_amount));
            if ($onPlace <= 0) throw new BusinessException('no money on the next-year admission', 'next_year_needs_payment', 422);
            $this->places->sync($row->refresh());
            return $rows;
        });
    }
}
