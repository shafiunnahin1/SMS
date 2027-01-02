<?php

namespace App\Services\Analytics;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, Attendance, Batch, BatchTeacher, Enrollment, Exam, FeePayment, Result, RiskFlag, Student, Teacher};
use App\Services\FeeService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// D248 ANL.1 (docs/modules/advanced-features.md section 2): read-only analytics from existing data - no table of its own.
// A period is a month (series by day) or an academic year (series by month, compared with the previous year).
// Results: published exams only, dated by end date, else start date, else creation; an absent subject counts as 0 %.
// Attendance rate = (present + late) / (present + late + absent); leave days are not counted (as the D216 risk rules).
class AnalyticsService
{
    public const WEAK_BELOW = 40.0;   // DECISIONS 2026-12-07: a subject is weak when its average is below 40 %

    public function __construct(private FeeService $fees) {}

    /** ['type','from','to','label','previous' => ['from','to','label'] | null] */
    public function period(array $f): array
    {
        if (($f['period'] ?? 'month') === 'year') {
            $year = isset($f['academic_year_id']) ? AcademicYear::findOrFail($f['academic_year_id']) : AcademicYear::where('is_current', true)->first();
            if ($year) {
                $from = $year->start_date->copy()->startOfDay(); $to = $year->end_date->copy()->endOfDay();
                $prev = AcademicYear::where('end_date', '<', $year->start_date->toDateString())->orderByDesc('end_date')->first();
                $previous = $prev ? ['from' => $prev->start_date->copy()->startOfDay(), 'to' => $prev->end_date->copy()->endOfDay(), 'label' => $prev->name]
                    : ['from' => $from->copy()->subYear(), 'to' => $to->copy()->subYear(), 'label' => null];
                return ['type' => 'year', 'from' => $from, 'to' => $to, 'label' => $year->name, 'academic_year_id' => $year->id, 'previous' => $previous];
            }
            $from = now()->startOfYear(); $to = now()->endOfYear();   // no academic year yet: the calendar year
            return ['type' => 'year', 'from' => $from, 'to' => $to, 'label' => $from->format('Y'), 'academic_year_id' => null,
                'previous' => ['from' => $from->copy()->subYear(), 'to' => $to->copy()->subYear(), 'label' => $from->copy()->subYear()->format('Y')]];
        }
        $from = Carbon::createFromFormat('Y-m-d', ($f['month'] ?? now()->format('Y-m')) . '-01')->startOfDay();
        return ['type' => 'month', 'from' => $from, 'to' => $from->copy()->endOfMonth(), 'label' => $from->format('Y-m'), 'academic_year_id' => null, 'previous' => null];
    }

    public function teacherBatchIds(Teacher $t): array
    {
        return Batch::where('teacher_id', $t->id)->pluck('id')->merge(BatchTeacher::where('teacher_id', $t->id)->pluck('batch_id'))->unique()->map(fn ($x) => (int) $x)->values()->all();
    }

    public function teacherHasStudent(Teacher $t, int $studentId): bool
    {
        return Enrollment::where('student_id', $studentId)->where('status', 'active')->whereIn('batch_id', $this->teacherBatchIds($t) ?: [0])->exists();
    }

    public function student(Student $s, array $p): array
    {
        $s->loadMissing(['user:id,name', 'batch:id,name']);
        $results = $this->results(Result::where('student_id', $s->id), $p['from'], $p['to']);
        $exams = $results->groupBy('exam_id')->map(fn ($rows) => [
            'id' => $rows->first()->exam_id, 'name' => $rows->first()->exam_name, 'date' => $rows->first()->exam_date,
            'avg_percentage' => $this->avg($rows->map(fn ($r) => $this->pct($r))),
            'gpa' => $this->avg($rows->filter(fn ($r) => $r->grade_point !== null)->map(fn ($r) => (float) $r->grade_point)),
            'passed' => $rows->every(fn ($r) => !$r->is_absent && $r->is_pass !== 0 && $r->is_pass !== false),
        ])->sortBy('date')->values();
        $subjects = $results->groupBy('subject_id')->map(function ($rows) {
            $pcts = $rows->map(fn ($r) => $this->pct($r));
            $avg = $this->avg($pcts);
            return ['id' => $rows->first()->subject_id, 'name' => $rows->first()->subject_name, 'avg_percentage' => $avg,
                'highest' => round($pcts->max(), 2), 'lowest' => round($pcts->min(), 2), 'exams' => $rows->count(), 'weak' => $avg !== null && $avg < self::WEAK_BELOW];
        })->sortBy('name')->values();
        $att = Attendance::where('student_id', $s->id);

        $out = ['student' => ['id' => $s->id, 'name' => $s->user?->name, 'student_id' => $s->student_id, 'batch' => \App\Support\SectionName::title($s->batch, \App\Support\SectionName::sessionOf($s))],
            'period' => $this->periodOut($p),
            'results' => ['exams' => $exams, 'subjects' => $subjects, 'weak_subjects' => $subjects->where('weak', true)->pluck('name')->values(),
                'avg_percentage' => $this->avg($results->map(fn ($r) => $this->pct($r)))],
            'attendance' => $this->attendance(clone $att, $p)];
        if ($p['previous']) {
            $prev = $this->results(Result::where('student_id', $s->id), $p['previous']['from'], $p['previous']['to']);
            $out['previous'] = ['avg_percentage' => $this->avg($prev->map(fn ($r) => $this->pct($r))),
                'attendance_rate' => $this->attendance(clone $att, ['type' => 'year'] + $p['previous'], false)['rate']];
        }
        return $out;
    }

    public function batch(Batch $b, array $p): array
    {
        $b->loadMissing('program:id,name');
        $studentIds = Enrollment::where('batch_id', $b->id)->where('status', 'active')->pluck('student_id');
        $exams = $this->batchExams($b, $studentIds, $p['from'], $p['to']);
        $att = Attendance::where('batch_id', $b->id);
        $list = Enrollment::with('student.user:id,name')->where('batch_id', $b->id)->where('status', 'active')->orderByRaw('roll_no IS NULL')->orderBy('roll_no')->get()
            ->map(fn ($e) => ['id' => $e->student_id, 'name' => $e->student?->user?->name, 'roll_no' => $e->roll_no])->values();   // ANL.2: the drill-down list
        $out = ['batch' => ['id' => $b->id, 'name' => $b->name, 'program' => $b->program?->name], 'students' => $studentIds->count(), 'student_list' => $list,
            'period' => $this->periodOut($p),
            'results' => ['exams' => $exams['exams'], 'avg_percentage' => $exams['avg_percentage'], 'pass_rate' => $exams['pass_rate']],
            'attendance' => $this->attendance(clone $att, $p)];
        if ($p['previous']) {
            $prev = $this->batchExams($b, $studentIds, $p['previous']['from'], $p['previous']['to']);
            $out['previous'] = ['avg_percentage' => $prev['avg_percentage'], 'pass_rate' => $prev['pass_rate'],
                'attendance_rate' => $this->attendance(clone $att, ['type' => 'year'] + $p['previous'], false)['rate']];
        }
        return $out;
    }

    /** $withAcademic: everything but fees (admin); $withFees: the fee figures (admin and accountant only, D248) */
    public function institution(array $p, bool $withAcademic, bool $withFees): array
    {
        $out = ['period' => $this->periodOut($p)];
        if ($withAcademic) {
            $active = Enrollment::where('status', 'active')->distinct()->count('student_id');
            $results = $this->results(Result::query(), $p['from'], $p['to']);
            $out += [
                'students' => ['active' => $active, 'admissions' => $this->admissions($p['from'], $p['to']),
                    'admission_series' => $this->series(Student::whereBetween('admission_date', [$p['from']->toDateString(), $p['to']->toDateString()])->pluck('admission_date'), $p, fn ($g) => $g->count())],
                'attendance' => $this->attendance(Attendance::query(), $p),
                'results' => ['avg_percentage' => $this->avg($results->map(fn ($r) => $this->pct($r))), 'pass_rate' => $this->passRate($results)],
                'risk' => $this->risk($p),
            ];
        }
        if ($withFees) $out['fees'] = $this->feeFigures($p['from'], $p['to'], $p);
        if ($p['previous']) {
            $prev = ['type' => 'year'] + $p['previous'];
            $out['previous'] = [];
            if ($withAcademic) {
                $results = $this->results(Result::query(), $prev['from'], $prev['to']);
                $out['previous'] += ['admissions' => $this->admissions($prev['from'], $prev['to']),
                    'attendance_rate' => $this->attendance(Attendance::query(), $prev, false)['rate'],
                    'avg_percentage' => $this->avg($results->map(fn ($r) => $this->pct($r))), 'pass_rate' => $this->passRate($results)];
            }
            if ($withFees) $out['previous']['collected'] = $this->collected($prev['from'], $prev['to']);
        }
        return $out;
    }

    // ── helpers ──

    private function periodOut(array $p): array
    {
        return ['type' => $p['type'], 'from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString(), 'label' => $p['label'], 'academic_year_id' => $p['academic_year_id'],
            'previous' => $p['previous'] ? ['from' => $p['previous']['from']->toDateString(), 'to' => $p['previous']['to']->toDateString(), 'label' => $p['previous']['label']] : null];
    }

    /** results of published exams dated inside the window, with exam / subject names */
    private function results($query, Carbon $from, Carbon $to): Collection
    {
        $date = 'COALESCE(exams.end_date, exams.start_date, DATE(exams.created_at))';
        return $query->join('exams', 'exams.id', '=', 'results.exam_id')->leftJoin('subjects', 'subjects.id', '=', 'results.subject_id')
            ->where('exams.status', 'published')->where('exams.institution_id', \App\Support\Tenancy::current()->id)
            ->whereRaw("$date BETWEEN ? AND ?", [$from->toDateString(), $to->toDateString()])
            ->select(['results.exam_id', 'results.student_id', 'results.subject_id', 'results.percentage', 'results.grade_point', 'results.is_absent', 'results.is_pass',
                'exams.name as exam_name', 'subjects.name as subject_name'])->selectRaw("$date as exam_date")->get();
    }

    private function batchExams(Batch $b, Collection $studentIds, Carbon $from, Carbon $to): array
    {
        $rows = $this->results(Result::whereIn('results.student_id', $studentIds->all() ?: [0])
            ->whereIn('results.exam_id', Exam::where('program_id', $b->program_id)->where(fn ($q) => $q->whereNull('batch_id')->orWhere('batch_id', $b->id))->select('id')), $from, $to);
        $exams = $rows->groupBy('exam_id')->map(fn ($r) => ['id' => $r->first()->exam_id, 'name' => $r->first()->exam_name, 'date' => $r->first()->exam_date,
            'avg_percentage' => $this->avg($r->map(fn ($x) => $this->pct($x))), 'pass_rate' => $this->passRate($r), 'students' => $r->pluck('student_id')->unique()->count()])->sortBy('date')->values();
        return ['exams' => $exams, 'avg_percentage' => $this->avg($rows->map(fn ($r) => $this->pct($r))), 'pass_rate' => $this->passRate($rows)];
    }

    private function pct($r): float
    {
        return $r->is_absent ? 0.0 : (float) ($r->percentage ?? 0);
    }

    private function avg(Collection $v): ?float
    {
        return $v->isEmpty() ? null : round($v->avg(), 2);
    }

    /** share of (exam, student) pairs that passed every subject of that exam */
    private function passRate(Collection $rows): ?float
    {
        $sheets = $rows->groupBy(fn ($r) => $r->exam_id . ':' . $r->student_id);
        if ($sheets->isEmpty()) return null;
        $passed = $sheets->filter(fn ($g) => $g->every(fn ($r) => !$r->is_absent && $r->is_pass !== 0 && $r->is_pass !== false))->count();
        return round($passed / $sheets->count() * 100, 2);
    }

    private function attendance($query, array $p, bool $withSeries = true): array
    {
        $rows = $query->whereBetween('date', [$p['from']->toDateString(), $p['to']->toDateString()])->get(['date', 'status']);
        $c = $rows->countBy('status');
        $out = ['present' => $c['present'] ?? 0, 'late' => $c['late'] ?? 0, 'absent' => $c['absent'] ?? 0, 'leave' => $c['leave'] ?? 0, 'rate' => $this->rate($rows)];
        if ($withSeries) $out['series'] = $this->series($rows, $p, fn ($g) => ['rate' => $this->rate($g), 'taken' => $g->whereIn('status', ['present', 'late', 'absent'])->count()], 'date');
        return $out;
    }

    private function rate(Collection $rows): ?float
    {
        $taken = $rows->whereIn('status', ['present', 'late', 'absent'])->count();
        return $taken ? round($rows->whereIn('status', ['present', 'late'])->count() / $taken * 100, 2) : null;
    }

    /** buckets: every day of a month view, every month of a year view - empty buckets included */
    private function series(Collection $items, array $p, callable $fn, ?string $dateKey = null): array
    {
        $fmt = $p['type'] === 'year' ? 'Y-m' : 'Y-m-d';
        $groups = $items->groupBy(fn ($i) => Carbon::parse($dateKey ? $i->{$dateKey} : $i)->format($fmt));
        $out = [];
        for ($d = $p['from']->copy(); $d->lte($p['to']); $p['type'] === 'year' ? $d->addMonthNoOverflow()->startOfMonth() : $d->addDay()) {
            $k = $d->format($fmt);
            $v = $fn($groups[$k] ?? collect());
            $out[] = ['bucket' => $k] + (is_array($v) ? $v : ['value' => $v]);
        }
        return $out;
    }

    private function admissions(Carbon $from, Carbon $to): int
    {
        return Student::whereBetween('admission_date', [$from->toDateString(), $to->toDateString()])->count();
    }

    /** flags still open or acknowledged now, per kind and level; and the flags first raised inside the window */
    private function risk(array $p): array
    {
        $open = RiskFlag::where('status', '!=', 'resolved')->selectRaw('kind, level, COUNT(*) AS n')->groupBy('kind', 'level')->get();
        $kinds = [];
        foreach (['attendance', 'marks_drop', 'dues', 'combined'] as $k) $kinds[$k] = ['watch' => 0, 'high' => 0];
        foreach ($open as $r) $kinds[$r->kind][$r->level] = (int) $r->n;
        return ['open' => $kinds, 'open_total' => (int) $open->sum('n'),
            'raised' => RiskFlag::whereBetween('computed_on', [$p['from']->toDateString(), $p['to']->toDateString()])->count()];
    }

    private function collected(Carbon $from, Carbon $to): string
    {
        return Money::format(Money::toPaisa((string) (FeePayment::whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->sum('paid_amount') ?: '0')));
    }

    /** collected (by paid_at, net of reversals) and still due today for the window's periods (monthly dues inside it, yearly dues of its years) */
    private function feeFigures(Carbon $from, Carbon $to, array $p): array
    {
        $payments = FeePayment::whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get(['paid_at', 'paid_amount']);
        $months = []; $years = [];
        for ($d = $from->copy()->startOfMonth(); $d->lte($to); $d->addMonthNoOverflow()) { $months[$d->format('Y-m')] = true; $years[$d->format('Y')] = true; }
        $due = 0; $students = 0;
        Student::whereHas('activeEnrollments')->orderBy('id')->chunkById(200, function ($chunk) use (&$due, &$students, $months, $years) {
            foreach ($chunk as $s) {
                $sum = $this->fees->dueLines($s)->filter(fn ($l) => isset($months[$l['period']]) || isset($years[$l['period']]))->sum(fn ($l) => Money::toPaisa($l['amount']));
                if ($sum > 0) { $due += $sum; $students++; }
            }
        });
        return ['collected' => Money::format($payments->sum(fn ($x) => Money::toPaisa((string) $x->paid_amount))),
            'due' => Money::format($due), 'students_with_due' => $students,
            'series' => $this->series($payments, $p, fn ($g) => ['collected' => Money::format($g->sum(fn ($x) => Money::toPaisa((string) $x->paid_amount)))], 'paid_at')];
    }
}
