<?php

namespace App\Services\Fees;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, Enrollment, FeeCategory, FeeStructure, Student};
use App\Services\{FeeService, InstitutionSettings};
use App\Services\Hostel\{HostelService, MessService};
use App\Services\Transport\TransportService;
use App\Support\{Examinees, Money, Tenancy};
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * D397 BRD.1: what an SSC / HSC examinee owes. The dues of the own academic year stay until paid or waived; tuition stops with that year;
 * every other regular fee goes on only while the institution has it switched on. Kept in institutions.settings.examinee_fees:
 * heads => [fee category id => [ssc|hsc => [{from: Y-m-d, to: Y-m-d|null}]]], first_stage => [ssc|hsc => bool] (the unpaid class 9 / 11 dues).
 * D402 BRD.5: each switch is apart for the SSC and the HSC examinees; what was saved before that (one list, one bool) counts for both.
 * Nothing paid is touched (D32).
 */
class ExamineeFees
{
    private const SERVICES = [TransportService::FEE_CATEGORY, HostelService::FEE_CATEGORY, MessService::FEE_CATEGORY];

    public const EXAMS = ['ssc', 'hsc'];

    private function settings(): array
    {
        $s = (Tenancy::current()->settings ?? [])['examinee_fees'] ?? [];
        return $this->apart($s);
    }

    /** the saved switches, each by exam */
    private function apart(array $s): array
    {
        $first = $s['first_stage'] ?? false;
        return ['heads' => array_map(fn ($r) => array_is_list($r) ? ['ssc' => $r, 'hsc' => $r] : $r + ['ssc' => [], 'hsc' => []], (array) ($s['heads'] ?? [])),
            'first_stage' => is_array($first) ? $first + ['ssc' => false, 'hsc' => false] : ['ssc' => (bool) $first, 'hsc' => (bool) $first]] + $s;
    }

    /** the unpaid first-stage dues of this examinee are in the list */
    public function firstStageOn(Enrollment $e): bool { return $this->settings()['first_stage'][Examinees::exam($e)] ?? false; }

    /** the institution's tuition: its first monthly head that is not a transport / hostel / mess fee (as ScholarshipService) */
    private function tuitionId(Collection $categories): ?int
    {
        return $categories->where('frequency', 'monthly')->whereNotIn('name', self::SERVICES)->sortBy('id')->first()?->id;
    }

    /** the months / years / `once` of one head that an examinee's enrollment may owe; $year = its ended academic year */
    public function periods(FeeCategory $c, Enrollment $e, AcademicYear $year, Collection $categories): array
    {
        if ($c->frequency === 'once') return ['once'];
        $own = $this->ownPeriods($c, $e, $year);
        if ($c->id === $this->tuitionId($categories)) return $own;
        return array_values(array_unique([...$own, ...$this->laterPeriods($c, $year, Examinees::exam($e), $e)]));
    }

    /** the periods inside the enrollment's own academic year, from the enrollment on; an ended enrollment owes nothing after it was left */
    public function ownPeriods(FeeCategory $c, Enrollment $e, AcademicYear $year): array
    {
        if ($c->frequency === 'once') return ['once'];
        $from = $e->enrolled_at->gt($year->start_date) ? $e->enrolled_at : $year->start_date;
        $to = $e->left_at && $e->left_at->lt($year->end_date) ? $e->left_at : $year->end_date;
        return $this->span($c, $from, $to);
    }

    /** the months a transport / hostel / mess due may belong to (student wide) */
    public function serviceMonths(FeeCategory $c, Enrollment $e, AcademicYear $year): array
    {
        return array_values(array_unique([...$this->span($c, $year->start_date, $year->end_date), ...$this->laterPeriods($c, $year, Examinees::exam($e))]));
    }

    /** every period of an academic year up to today */
    public function yearPeriods(FeeCategory $c, AcademicYear $year): array { return $this->span($c, $year->start_date, $year->end_date); }

    /** after the academic year: while the head is switched on, or from when an amount was set for the examinees' own section */
    private function laterPeriods(FeeCategory $c, AcademicYear $year, string $exam, ?Enrollment $e = null): array
    {
        $after = $year->end_date->copy()->addDay();
        $out = [];
        $ranges = $this->settings()['heads'][$c->id][$exam] ?? [];
        if ($e && ($set = FeeStructure::where('batch_id', $e->batch_id)->where('fee_category_id', $c->id)->max('updated_at')) && \Carbon\Carbon::parse($set)->gte($after)) {
            $ranges[] = ['from' => \Carbon\Carbon::parse($set)->toDateString(), 'to' => null];
        }
        foreach ($ranges as $r) {
            $from = \Carbon\Carbon::parse($r['from']);
            $to = $r['to'] ? \Carbon\Carbon::parse($r['to']) : today();
            $out = [...$out, ...$this->span($c, $from->gt($after) ? $from : $after, $to)];
        }
        return $out;
    }

    private function span(FeeCategory $c, CarbonInterface $from, CarbonInterface $to): array
    {
        if ($to->gt(today())) $to = today();
        $yearly = $c->frequency === 'yearly';
        $out = [];
        for ($d = $yearly ? $from->copy()->startOfYear() : $from->copy()->startOfMonth(); $d->lte($to); $d = $yearly ? $d->copy()->addYear() : $d->copy()->addMonth()) $out[] = $d->format($yearly ? 'Y' : 'Y-m');
        return $out;
    }

    private static function on(array $ranges): ?string
    {
        $last = $ranges ? $ranges[array_key_last($ranges)] : null;
        return $last && $last['to'] === null ? $last['from'] : null;
    }

    /** the card on the fee heads page; `exams` = the groups it shows: with examinees, or with a switch still on */
    public function view(): array
    {
        $s = $this->settings();
        $all = FeeCategory::orderBy('id')->get();
        $tuition = $this->tuitionId($all);
        $students = Examinees::all()->countBy(fn ($e) => Examinees::exam($e));
        $heads = $all->filter(fn ($c) => $c->frequency !== 'once' && $c->id !== $tuition)->map(function ($c) use ($s) {
            $since = array_map(fn ($exam) => self::on($s['heads'][$c->id][$exam] ?? []), array_combine(self::EXAMS, self::EXAMS));
            return ['id' => $c->id, 'name' => $c->name, 'frequency' => $c->frequency, 'on' => (bool) array_filter($since), 'since' => $since];
        })->values();
        $exams = array_values(array_filter(self::EXAMS, fn ($x) => ($students[$x] ?? 0) || $s['first_stage'][$x] || $heads->contains(fn ($h) => $h['since'][$x] !== null)));
        return ['students' => $students->sum(), 'first_stage' => in_array(true, $s['first_stage'], true), 'heads' => $heads->all(),
            'exams' => array_map(fn ($x) => ['exam' => $x, 'students' => $students[$x] ?? 0, 'first_stage' => $s['first_stage'][$x]], $exams)];
    }

    /** on: counts from this month. Off: this month is the last one; switched on by mistake and off the same day = never on. $exam null = both */
    public function setHead(FeeCategory $c, bool $on, ?string $exam = null): void
    {
        $all = FeeCategory::orderBy('id')->get();
        if ($c->frequency === 'once' || $c->id === $this->tuitionId($all)) throw new BusinessException('not a switchable fee', 'due_not_applicable', 422);
        app(InstitutionSettings::class)->change(Tenancy::current(), 'examinee_fees', function (array $s) use ($c, $on, $exam) {
            $s = $this->apart($s);
            foreach ($exam ? [$exam] : self::EXAMS as $x) $s['heads'][$c->id][$x] = $this->switched(array_values($s['heads'][$c->id][$x] ?? []), $on);
            $s['heads'][$c->id] += ['ssc' => [], 'hsc' => []];
            return $s;
        });
        AuditLog::record('examinee_fees.head', $c, ['on' => $on, 'exam' => $exam ?? 'all']);
    }

    private function switched(array $ranges, bool $on): array
    {
        if ($on === (self::on($ranges) !== null)) return $ranges;
        $i = array_key_last($ranges);
        $today = today()->toDateString();
        if (!$on) {
            if ($ranges[$i]['from'] === $today) array_pop($ranges);
            else $ranges[$i]['to'] = $today;
        } elseif ($i !== null && substr($ranges[$i]['to'], 0, 7) === substr($today, 0, 7)) {
            $ranges[$i]['to'] = null;      // off and on again inside one month: it was never off
        } else {
            $ranges[] = ['from' => $today, 'to' => null];
        }
        return $ranges;
    }

    /** the unpaid class 9 / 11 dues of the examinees, listed or not: who, what and the total; $exam null = both */
    public function firstStage(?string $exam = null): array
    {
        $fees = app(FeeService::class);
        $sum = 0;
        $rows = Examinees::all($exam)->map(function (Enrollment $e) use ($fees, &$sum) {
            $lines = $fees->firstStageLines($e->student, $e);
            if ($lines->isEmpty()) return null;
            $paisa = $lines->sum(fn ($l) => Money::toPaisa($l['amount']));
            $sum += $paisa;
            return ['id' => $e->student_id, 'student_id' => $e->student->student_id, 'name' => $e->student->user?->name, 'roll' => $e->roll_no, 'batch' => $e->batch?->label(),
                'items' => $lines->groupBy('category')->map(fn ($g, $name) => ['name' => $name, 'count' => $g->count()])->values()->all(), 'amount' => Money::format($paisa)];
        })->filter()->values();
        $on = $this->settings()['first_stage'];
        return ['on' => $exam ? $on[$exam] : in_array(true, $on, true), 'students' => $rows->count(), 'total' => Money::format($sum), 'rows' => $rows->all()];
    }

    /** on only with the number and the total the admin has just seen */
    public function setFirstStage(bool $on, ?int $students, ?string $total, ?string $exam = null): void
    {
        $now = $on ? $this->firstStage($exam) : null;
        if ($now && ($students !== $now['students'] || Money::toPaisa((string) $total) !== Money::toPaisa($now['total']))) throw new BusinessException('the dues changed meanwhile', 'examinee_dues_changed', 409);
        app(InstitutionSettings::class)->change(Tenancy::current(), 'examinee_fees', function (array $s) use ($on, $exam) {
            $s = $this->apart($s);
            $s['first_stage'] = ($exam ? [$exam => $on] : ['ssc' => $on, 'hsc' => $on]) + $s['first_stage'];
            return $s;
        });
        AuditLog::record('examinee_fees.first_stage', Tenancy::current(), ['on' => $on, 'exam' => $exam ?? 'all'] + ($now ? ['students' => $now['students']] : []));
    }
}
