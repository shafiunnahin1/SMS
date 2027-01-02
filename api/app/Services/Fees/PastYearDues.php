<?php

namespace App\Services\Fees;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Enrollment, FeeCategory, Student};
use App\Services\{FeeService, InstitutionSettings};
use App\Services\Academic\YearService;
use App\Support\{Examinees, Money, Tenancy};
use Illuminate\Support\Collection;

/**
 * D399 YR.3: the unpaid dues of an academic year that has ended stay listed after the student moved to the next class, until paid or waived.
 * Each year by itself, off at first, on only with the names and the total the admin has just seen. Kept in
 * institutions.settings.past_year_dues: years => [academic year id => bool]. School and college only. Nothing paid is touched (D32).
 */
class PastYearDues
{
    private const MOVED = ['promoted', 'completed'];

    private function years(): array
    {
        if (!in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true)) return [];
        return array_map('boolval', (array) (((Tenancy::current()->settings ?? [])['past_year_dues'] ?? [])['years'] ?? []));
    }

    /** @return int[] the academic years switched on */
    private function on(): array { return array_keys(array_filter($this->years())); }

    /** the years that can be switched: ended within the last twelve months, or decided about before */
    private function offered(): Collection
    {
        if (!in_array(Tenancy::current()?->institution_type, YearService::YEAR_TYPES, true)) return collect();
        $known = $this->years();
        return AcademicYear::orderByDesc('start_date')->get()
            ->filter(fn ($y) => isset($known[$y->id]) || (Examinees::over($y) && $y->end_date->gt(today()->subYear())))->values();
    }

    public function year(int $id): AcademicYear
    {
        return $this->offered()->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * The classes the student has left whose dues are kept, each with its year and the enrollment that followed it. $years null = those switched on.
     * The class 9 / 11 of an SSC / HSC examinee has the own switch of D397.
     */
    public function enrollments(Student $s, ?Enrollment $examinee, ?array $years = null): Collection
    {
        $years ??= $this->on();
        if (!$years) return collect();
        $all = Enrollment::where('student_id', $s->id)->whereIn('status', ['active', 'pending', ...self::MOVED])->with(['batch', 'program', 'student'])->get()
            ->map(fn ($e) => ['enrollment' => $e, 'year' => Examinees::yearOf($e)])
            ->sortBy(fn ($r) => [($r['year']?->start_date ?? $r['enrollment']->enrolled_at)->toDateString(), in_array($r['enrollment']->status, self::MOVED, true) ? 0 : 1, $r['enrollment']->enrolled_at->toDateString(), $r['enrollment']->id])->values();
        if (!$all->contains(fn ($r) => !in_array($r['enrollment']->status, self::MOVED, true))) return collect();      // left the school, not moved
        return $all->map(fn ($r, $i) => $r + ['next' => $all[$i + 1] ?? null])
            ->filter(fn ($r) => $r['next'] && $r['year'] && in_array($r['enrollment']->status, self::MOVED, true) && in_array($r['year']->id, $years, true)
                && !($examinee && str_ends_with((string) $r['enrollment']->program?->board_stage, '_first')))->values();
    }

    /** the periods of a head that only the left class owes: what the next class asks is never asked twice */
    public function periods(FeeCategory $c, array $left): array
    {
        $next = $left['next'];
        if ($c->frequency === 'once') return app(FeeService::class)->resolveAmount($next['enrollment'], $c) === null ? ['once'] : [];
        $from = $c->frequency === 'yearly' ? ($next['year']?->start_date ?? $next['enrollment']->enrolled_at)->format('Y') : $next['enrollment']->enrolled_at->format('Y-m');
        return array_values(array_filter(app(ExamineeFees::class)->ownPeriods($c, $left['enrollment'], $left['year']), fn ($p) => (string) $p < $from));
    }

    /** the months of the kept years, for the fees that belong to the student and not to a class (transport, hostel, mess) */
    public function months(Collection $left): array
    {
        $month = new FeeCategory(['frequency' => 'monthly']);
        return $left->flatMap(fn ($r) => app(ExamineeFees::class)->yearPeriods($month, $r['year']))->unique()->values()->all();
    }

    /** the card on the fee heads page */
    public function view(): array
    {
        $known = $this->years();
        return ['years' => $this->offered()->map(fn ($y) => ['id' => $y->id, 'name' => $y->name, 'on' => $known[$y->id] ?? false])->all()];
    }

    /** what one year adds to the list of dues: who, what and the total, in class and roll order */
    public function show(AcademicYear $year): array
    {
        $fees = app(FeeService::class);
        $sum = 0;
        $rows = Student::where('status', 'active')->with('user:id,name')
            ->whereIn('id', Enrollment::whereIn('status', self::MOVED)->where(fn ($q) => \App\Services\Academic\YearSwitchService::ofYear($q, $year))->select('student_id'))
            ->whereIn('id', Enrollment::whereIn('status', ['active', 'pending'])->select('student_id'))->orderBy('id')->get()
            ->map(function (Student $s) use ($fees, $year, &$sum) {
                $r = $fees->pastYearLines($s, [$year->id]);
                if ($r['lines']->isEmpty()) return null;
                $paisa = $r['lines']->sum(fn ($l) => Money::toPaisa($l['amount']));
                $sum += $paisa;
                $e = $r['left']->last()['enrollment'];
                return ['id' => $s->id, 'student_id' => $s->student_id, 'name' => $s->user?->name, 'roll' => $e->roll_no, 'batch' => $e->batch?->label(), 'sort' => [$e->program?->numeric_name ?? 99, $e->program_id, $e->batch_id, $e->roll_no ?? PHP_INT_MAX, $s->id],
                    'items' => $r['lines']->groupBy('category')->map(fn ($g, $name) => ['name' => $name, 'count' => $g->count()])->values()->all(), 'amount' => Money::format($paisa)];
            })->filter()->sortBy('sort')->map(fn ($r) => array_diff_key($r, ['sort' => 1]))->values();
        return ['id' => $year->id, 'name' => $year->name, 'on' => in_array($year->id, $this->on(), true), 'students' => $rows->count(), 'total' => Money::format($sum), 'rows' => $rows->all()];
    }

    /** on only with the number and the total the admin has just seen */
    public function set(AcademicYear $year, bool $on, ?int $students, ?string $total): void
    {
        $now = $on ? $this->show($year) : null;
        if ($now && ($students !== $now['students'] || Money::toPaisa((string) $total) !== Money::toPaisa($now['total']))) throw new BusinessException('the dues changed meanwhile', 'examinee_dues_changed', 409);
        app(InstitutionSettings::class)->change(Tenancy::current(), 'past_year_dues', function (array $s) use ($year, $on) {
            $s['years'] = [$year->id => $on] + (array) ($s['years'] ?? []);
            return $s;
        });
        AuditLog::record('past_year_dues.set', $year, ['on' => $on] + ($now ? ['students' => $now['students']] : []));
    }
}
