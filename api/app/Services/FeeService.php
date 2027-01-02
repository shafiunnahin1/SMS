<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\{Batch, Enrollment, FeeCategory, FeePayment, FeeStructure, Institution, Student};
use App\Support\Money;
use App\Support\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// docs/templates/laravel-core-files.md "FeeService" - Release 1 part. A due = enrollment x fee category x period
// (YYYY-MM monthly, YYYY yearly, `once`); its key "{enrollment_id}:{fee_category_id}:{period}" is what the counter collects.
// Not in R1: waivers / sibling discount (fees-advanced), online payment, platform-mode fees - discountFor() is their hook.
// Amounts are decimal strings computed in paisa (G9).
class FeeService
{
    /** Amount for one enrollment x category; null = the category does not apply.
     *  Order: fee_override (monthly only) > batch.monthly_fee (monthly only) > fee_structures(batch) > fee_structures(program) > category.amount */
    public function resolveAmount(Enrollment $e, FeeCategory $c): ?string
    {
        $isTuition = $c->frequency === 'monthly';
        // fee_structures rows are per academic year (0 = any year): the enrollment's year beats the year-less row
        $year = (int) ($e->academic_year_id ?? 0);
        // D324 FEE.1: the student's own gender row beats the `all` row of the same year
        $g = self::genderOf($e->student);
        $byYear = fn ($q) => $q->whereIn('academic_year_id', array_unique([$year, 0]))->whereIn('gender', array_unique([$g, 'all']))
            ->orderByDesc('academic_year_id')->orderByRaw("gender = 'all'");

        $amount = ($isTuition ? $e->fee_override : null)
            ?? ($isTuition ? $e->batch->monthly_fee : null)
            ?? $byYear(FeeStructure::where('batch_id', $e->batch_id)->where('fee_category_id', $c->id))->value('amount')
            ?? $byYear(FeeStructure::where('batch_id', 0)->where('program_id', $e->program_id)->where('fee_category_id', $c->id))->value('amount');

        if ($amount === null) {
            if ($c->applicable_to === 'program_specific') return null;      // needs an explicit fee_structures row
            $amount = $c->amount;
        }
        return Money::toPaisa($amount) > 0 ? Money::format(Money::toPaisa($amount)) : null;
    }

    /** D324 FEE.1: `male` / `female` picks a gender amount; anything else (other, not given) pays the `all` amount */
    public static function genderOf(?Student $s): string
    {
        return in_array($s?->gender, ['male', 'female'], true) ? $s->gender : 'all';
    }

    /** Monthly tuition of an enrollment (the institution's first monthly category) */
    public function resolveMonthlyAmount(Enrollment $e): ?string
    {
        $tuition = FeeCategory::where('frequency', 'monthly')->orderBy('id')->first();
        return $tuition ? $this->resolveAmount($e, $tuition) : null;
    }

    /** D324 FEE.3: the class amount of a section's monthly fee for everyone / boys / girls (no student's own fee), to fill
     *  "মাসিক বেতন" on the admission and promotion forms */
    public function classMonthly(Batch $b): array
    {
        $out = [];
        foreach (['all', 'male', 'female'] as $g) {
            $e = new Enrollment(['batch_id' => $b->id, 'program_id' => $b->program_id, 'academic_year_id' => $b->academic_year_id]);
            $e->setRelation('batch', $b)->setRelation('student', new Student(['gender' => $g === 'all' ? null : $g]));
            $out[$g] = $this->resolveMonthlyAmount($e);
        }
        return $out;
    }

    private ?\App\Services\Scholarship\ScholarshipService $scholarships = null;

    /** D236 SCH.1: a percentage scholarship lowers one month of the tuition. D275 ADF.3: plus every approved, running discount of
     *  that due (amount or percent of the gross); the total never exceeds the gross, so a due never goes negative. */
    public function discountFor(Student $s, FeeCategory $c, string $gross, ?string $period = null, ?Collection $approved = null): string
    {
        if ($period === null) return '0.00';
        $this->scholarships ??= app(\App\Services\Scholarship\ScholarshipService::class);
        $g = Money::toPaisa($gross);
        $total = $this->scholarships->tuitionDiscount($s, $c, $g, $period) + app(\App\Services\Fees\FeeWaiverService::class)->discountPaisa($s, $c, $g, $period, $approved);
        return Money::format(max(0, min($total, $g)));
    }

    /** Monthly: from the enrollment month (at most 12 months back) to now */
    private function periodsFor(FeeCategory $c, Enrollment $e): array
    {
        return match ($c->frequency) {
            'once'   => ['once'],
            'yearly' => [now()->format('Y')],
            default  => collect(range(0, 11))
                ->map(fn ($i) => now()->subMonthsNoOverflow($i)->startOfMonth())
                ->filter(fn ($m) => $m->gte($e->enrolled_at->copy()->startOfMonth()))
                ->map(fn ($m) => $m->format('Y-m'))->sort()->values()->all(),
        };
    }

    /** Every unpaid due of a student across ALL active enrollments (a coaching student in two batches has two tuition dues) */
    public function dueLines(Student $s): Collection
    {
        $categories = FeeCategory::orderBy('id')->get();
        $lines = collect();

        $enrollments = $s->activeEnrollments()->with(['batch', 'program'])->orderBy('id')->get();
        // D275 ADF.2: an incomplete admission owes only its admission-completing fees (no monthly fee yet)
        $pending = $s->enrollments()->where('status', 'pending')->with(['batch', 'program'])->orderBy('id')->get();
        // D229 TRN.1: the transport fee is the student's route fee per month, once per student, never a per-enrollment due
        $transport = $categories->firstWhere('name', \App\Services\Transport\TransportService::FEE_CATEGORY);
        $hostel = $categories->firstWhere('name', \App\Services\Hostel\HostelService::FEE_CATEGORY);   // D233 HST.1: the same rule for the room fee
        $mess = $categories->firstWhere('name', \App\Services\Hostel\MessService::FEE_CATEGORY);   // D233 HST.3: closed mess bills
        // D397 BRD.1: an SSC / HSC examinee owes the own academic year; after it only what the institution switched on
        $exam = app(\App\Services\Fees\ExamineeFees::class);
        $open = \App\Models\YearStudent::where('student_id', $s->id)->whereIn('status', \App\Models\YearStudent::OPEN)->whereNull('enrollment_id')->with('year')->get();
        $ended = $enrollments->mapWithKeys(fn ($e) => [$e->id => \App\Support\Examinees::year($e)])->filter();
        $examinee = $enrollments->first(fn ($e) => $ended->has($e->id));
        if ($examinee && $exam->firstStageOn($examinee)) $lines = $lines->concat($this->firstStageLines($s, $examinee));
        foreach ($enrollments->concat($pending) as $e) {
            $isPending = $e->status === 'pending';
            $periods = match (true) {
                $isPending => fn ($c) => $c->frequency === 'yearly' ? [$e->enrolled_at->format('Y')] : $this->periodsFor($c, $e),
                $ended->has($e->id) => fn ($c) => $exam->periods($c, $e, $ended[$e->id], $categories),
                default => fn ($c) => $this->periodsFor($c, $e),
            };
            // D399 YR.1 (follow-up): the new year's admission fee is asked once - for the place, not for the class of the year before too
            if (!$isPending && $open->isNotEmpty()) {
                $asked = $periods;
                $periods = fn ($c) => !$c->completes_admission || $c->frequency !== 'yearly' ? $asked($c)
                    : array_values(array_filter($asked($c), fn ($p) => !$open->contains(fn ($y) => $this->isNextYears($e, $y->year, (string) $p))));
            }
            $lines = $lines->concat($this->enrollmentLines($s, $e, $isPending ? $categories->where('completes_admission', true) : $categories, $periods));
        }
        $lines = $lines->concat($this->pastYearLines($s)['lines']);   // D399 YR.3
        $lines = $lines->concat($this->placeDueLines($s, $categories->where('completes_admission', true)));
        $months = fn (FeeCategory $c) => $examinee ? $exam->serviceMonths($c, $examinee, $ended[$examinee->id]) : null;
        if ($transport) $lines = $lines->concat(app(\App\Services\Transport\TransportService::class)->dueLines($s, $enrollments->first(), $transport, $months($transport)))->values();
        if ($hostel) $lines = $lines->concat(app(\App\Services\Hostel\HostelService::class)->dueLines($s, $enrollments->first(), $hostel, $months($hostel)))->values();
        if ($mess) $lines = $lines->concat(app(\App\Services\Hostel\MessService::class)->dueLines($s, $enrollments->first(), $mess, $months($mess)))->values();
        return $lines;
    }

    /** D397 BRD.1: the unpaid dues of an examinee's class 9 / 11, whether they are listed or not */
    public function firstStageLines(Student $s, Enrollment $examinee): Collection
    {
        $first = \App\Support\Examinees::firstStage($examinee);
        if (!$first) return collect();
        return $this->enrollmentLines($s, $first['enrollment'], FeeCategory::orderBy('id')->get(), fn ($c) => app(\App\Services\Fees\ExamineeFees::class)->ownPeriods($c, $first['enrollment'], $first['year']));
    }

    /**
     * D399 YR.3: the unpaid dues of the classes the student has left, for the ended years the admin switched on ($years null) or for those asked:
     * ['left' => the classes, 'lines' => the dues that no other part of dueLines lists]
     */
    public function pastYearLines(Student $s, ?array $years = null): array
    {
        $past = app(\App\Services\Fees\PastYearDues::class);
        $exam = app(\App\Services\Fees\ExamineeFees::class);
        $active = $s->activeEnrollments()->with(['batch', 'program'])->orderBy('id')->get();
        $examinee = $active->first(fn ($e) => \App\Support\Examinees::year($e) !== null);
        $left = $past->enrollments($s, $examinee, $years);
        $lines = collect();
        if ($left->isEmpty()) return compact('left', 'lines');
        $categories = FeeCategory::orderBy('id')->get();
        foreach ($left as $r) $lines = $lines->concat($this->enrollmentLines($s, $r['enrollment'], $categories, fn ($c) => $past->periods($c, $r)));
        // transport, hostel and mess follow the student and are listed for twelve months anyway: here only the older months of those years
        $services = [\App\Services\Transport\TransportService::class, \App\Services\Hostel\HostelService::class, \App\Services\Hostel\MessService::class];
        $recent = array_map(fn ($back) => now()->subMonthsNoOverflow($back)->startOfMonth()->format('Y-m'), range(0, 11));
        foreach ($services as $service) {
            $c = $categories->firstWhere('name', $service::FEE_CATEGORY);
            if (!$c) continue;
            $listed = $examinee ? $exam->serviceMonths($c, $examinee, \App\Support\Examinees::year($examinee)) : $recent;
            $months = array_values(array_diff($past->months($left), $listed));
            if ($months) $lines = $lines->concat(app($service)->dueLines($s, $active->first(), $c, $months));
        }
        return ['left' => $left, 'lines' => $lines->values()];
    }

    /** the unpaid dues of ONE enrollment; $periods = fn (FeeCategory): the periods a head is asked for. Transport, hostel and mess are student wide. */
    private function enrollmentLines(Student $s, Enrollment $e, Collection $categories, callable $periods): Collection
    {
        $prorate = ((Tenancy::current()->settings ?? [])['fee_proration'] ?? 'none') === 'half_after_15';
        $placed = \App\Models\YearStudent::where('student_id', $s->id)->where('enrollment_id', $e->id)->get()->keyBy('enrollment_id');
        // D399 YR.1 (follow-up): moved by hand while the place is still open - the same admission, so its payments count here already
        if ($placed->isEmpty() && $e->status === 'active' && $e->academic_year_id) {
            $place = \App\Models\YearStudent::where('student_id', $s->id)->where('academic_year_id', $e->academic_year_id)->whereIn('status', \App\Models\YearStudent::OPEN)->whereNull('enrollment_id')->first();
            if ($place) $placed = collect([$e->id => $place]);
        }
        $lines = collect();
        $waivers = app(\App\Services\Fees\FeeWaiverService::class)->approvedOf($s);
        $own = FeePayment::where('enrollment_id', $e->id)->orderBy('id')->get()->groupBy(fn ($p) => "{$p->fee_category_id}:{$p->month}");
        foreach ($categories as $c) {
            if (in_array($c->name, [\App\Services\Transport\TransportService::FEE_CATEGORY, \App\Services\Hostel\HostelService::FEE_CATEGORY, \App\Services\Hostel\MessService::FEE_CATEGORY], true)) continue;
            $gross = $this->resolveAmount($e, $c);
            if ($gross === null) continue;
            foreach ($periods($c) as $period) {
                $paid = $own["{$c->id}:{$period}"] ?? collect();
                // D305 (5): admission fees paid for the place in this year (before it became this enrollment) settle the same due
                if ($c->completes_admission && ($ys = $placed[$e->id] ?? null)) {
                    $paid = $paid->concat($this->placePayments($s, $c, $period, $ys));
                }
                // D399 YR.1: promoted after the year started - a month of this year already paid in the earlier class counts here
                if ($c->frequency === 'monthly' && isset($placed[$e->id]) && $period >= $e->enrolled_at->format('Y-m')) {
                    $paid = $paid->concat(FeePayment::where('student_id', $s->id)->where('fee_category_id', $c->id)->where('month', $period)
                        ->whereIn('enrollment_id', Enrollment::where('student_id', $s->id)->where('id', '!=', $e->id)->where('status', 'promoted')
                            ->where(fn ($q) => $q->where('academic_year_id', '!=', $e->academic_year_id)->orWhereNull('academic_year_id'))->select('id'))->get());
                }
                if ($paid->where('status', 'waived')->isNotEmpty()) continue;
                // settled by the NET paid amount: reversal lines carry a negative paid_amount (D32)
                $g = Money::toPaisa($gross);
                if ($prorate && $c->frequency === 'monthly' && $period === $e->enrolled_at->format('Y-m') && $e->enrolled_at->day > 15) {
                    $g = Money::ratio($g, 1, 2);
                }
                $disc = Money::toPaisa($this->discountFor($s, $c, Money::format($g), $period, $waivers));
                $payable = $g - $disc - $paid->sum(fn ($p) => Money::toPaisa($p->paid_amount));
                if ($payable <= 0) continue;

                $lines->push([
                    'key' => "{$e->id}:{$c->id}:{$period}", 'enrollment_id' => $e->id, 'batch_id' => $e->batch_id,
                    'fee_category_id' => $c->id, 'category' => $c->name, 'period' => $period, 'frequency' => $c->frequency,
                    'gross' => Money::format($g), 'discount' => Money::format($disc), 'amount' => Money::format($payable),
                    'receipt_no' => self::lastReceipt($paid),   // D324 FEE.2: the balance of this earlier receipt
                ]);
            }
        }
        return $lines;
    }

    /** D305 FCS.2: admission fees of a waiting place in a coming academic year (no enrollment yet, so no batch and no monthly fee) */
    private function placeDueLines(Student $s, Collection $categories): Collection
    {
        $lines = collect();
        if ($categories->isEmpty()) return $lines;
        $places = \App\Models\YearStudent::where('student_id', $s->id)->whereIn('status', \App\Models\YearStudent::OPEN)->whereNull('enrollment_id')   // D317: every open state
            ->with('year')->orderBy('id')->get();
        foreach ($places as $ys) {
            if (!$ys->year || $ys->year->end_date->lt(today())) continue;
            if (Enrollment::where('student_id', $s->id)->where('academic_year_id', $ys->academic_year_id)->where('status', 'active')->exists()) continue;   // asked with that enrollment
            foreach ($categories as $c) {
                $gross = $this->placeAmount($ys, $c);
                if ($gross === null) continue;
                $period = $c->frequency === 'once' ? 'once' : $ys->year->start_date->format('Y');
                $paid = $this->placePayments($s, $c, $period, $ys);
                if ($paid->where('status', 'waived')->isNotEmpty()) continue;
                $g = Money::toPaisa($gross);
                $disc = Money::toPaisa($this->discountFor($s, $c, Money::format($g), $period));
                $payable = $g - $disc - $paid->sum(fn ($p) => Money::toPaisa($p->paid_amount));
                if ($payable <= 0) continue;
                $lines->push([
                    'key' => "y{$ys->id}:{$c->id}:{$period}", 'enrollment_id' => null, 'batch_id' => null,
                    'fee_category_id' => $c->id, 'category' => $c->name, 'period' => $period, 'academic_year' => $ys->year->name, 'frequency' => $c->frequency,
                    'gross' => Money::format($g), 'discount' => Money::format($disc), 'amount' => Money::format($payable),
                    'receipt_no' => self::lastReceipt($paid),
                ]);
            }
        }
        return $lines;
    }

    /**
     * D347 YE.1: the admission-completing lines a place in that class of that year would owe (the place is not saved; key "new:<head>:<period>",
     * the fee counter sends them with next_year and FeeController turns them into the new place's keys)
     */
    public function nextYearLines(Student $s, \App\Models\AcademicYear $year, int $programId): Collection
    {
        $ys = (new \App\Models\YearStudent())->forceFill(['academic_year_id' => $year->id, 'program_id' => $programId, 'student_id' => $s->id]);
        $ys->setRelation('student', $s);
        $lines = collect();
        foreach (FeeCategory::where('completes_admission', true)->orderBy('id')->get() as $c) {
            $gross = $this->placeAmount($ys, $c);
            if ($gross === null) continue;
            $period = $c->frequency === 'once' ? 'once' : $year->start_date->format('Y');
            $g = Money::toPaisa($gross);
            $disc = Money::toPaisa($this->discountFor($s, $c, Money::format($g), $period));
            if ($g - $disc <= 0) continue;
            $lines->push(['key' => "new:{$c->id}:{$period}", 'enrollment_id' => null, 'batch_id' => null, 'fee_category_id' => $c->id, 'category' => $c->name,
                'period' => $period, 'academic_year' => $year->name, 'frequency' => $c->frequency,
                'gross' => Money::format($g), 'discount' => Money::format($disc), 'amount' => Money::format($g - $disc), 'receipt_no' => null]);
        }
        return $lines;
    }

    /** D317 NYA.1: a place's admission payment - required (the class has an admission fee due), paid (any amount, or nothing left due), due left */
    public function placeAdmission(\App\Models\YearStudent $ys): array
    {
        $s = $ys->student ?? Student::findOrFail($ys->student_id);
        $year = $ys->year;
        $required = false; $paid = false; $due = 0;
        foreach (FeeCategory::where('completes_admission', true)->orderBy('id')->get() as $c) {
            $gross = $this->placeAmount($ys, $c);
            if ($gross === null || !$year) continue;
            $required = true;
            $period = $c->frequency === 'once' ? 'once' : $year->start_date->format('Y');
            $pays = $this->placePayments($s, $c, $period, $ys);
            if ($pays->where('status', 'waived')->isNotEmpty()) { $paid = true; continue; }
            $got = $pays->sum(fn ($p) => Money::toPaisa($p->paid_amount));
            $left = Money::toPaisa($gross) - Money::toPaisa($this->discountFor($s, $c, $gross, $period)) - $got;
            if ($got > 0 || $left <= 0) $paid = true;
            $due += max(0, $left);
        }
        return ['required' => $required, 'paid' => !$required || $paid, 'due' => Money::format($due)];
    }

    /** D305 (2): the class amount of that year (or every year), else the head's own amount; 0 or nothing for a program-specific head = not due */
    private function placeAmount(\App\Models\YearStudent $ys, FeeCategory $c): ?string
    {
        $g = self::genderOf($ys->student);
        $amount = FeeStructure::where('batch_id', 0)->where('program_id', $ys->program_id)->where('fee_category_id', $c->id)
            ->whereIn('academic_year_id', array_unique([(int) $ys->academic_year_id, 0]))->whereIn('gender', array_unique([$g, 'all']))
            ->orderByDesc('academic_year_id')->orderByRaw("gender = 'all'")->value('amount');
        if ($amount === null) {
            if ($c->applicable_to === 'program_specific') return null;
            $amount = $c->amount;
        }
        return Money::toPaisa($amount) > 0 ? Money::format(Money::toPaisa($amount)) : null;
    }

    /**
     * What settles the admission fee of a place: the payments made for the place, and a payment for that same year taken in the class of the
     * year before (D399 YR.1 follow-up), both on any date.
     */
    private function placePayments(Student $s, FeeCategory $c, string $period, \App\Models\YearStudent $ys): Collection
    {
        $paid = $this->paymentsWithoutClass($s, $c, $period, $ys);
        if ($c->frequency !== 'yearly' || !$ys->year) return $paid;
        $before = Enrollment::where('student_id', $s->id)->whereIn('status', ['active', 'promoted', 'completed'])->with('batch')->get()
            ->filter(fn ($e) => $e->id !== $ys->enrollment_id && $this->isNextYears($e, $ys->year, $period))->pluck('id');
        return $before->isEmpty() ? $paid : $paid->concat(FeePayment::where('student_id', $s->id)->whereIn('enrollment_id', $before)->where('fee_category_id', $c->id)->where('month', $period)->get());
    }

    /** The payments of a place that have no class. A yearly fee names its year; `once` does not, so beside a place in another year only what was paid since this one was given. */
    public function paymentsWithoutClass(Student $s, FeeCategory $c, string $period, \App\Models\YearStudent $ys): Collection
    {
        $since = $c->frequency !== 'yearly' && \App\Models\YearStudent::where('student_id', $s->id)->where('id', '!=', $ys->id)->exists();
        return FeePayment::where('student_id', $s->id)->whereNull('enrollment_id')->where('fee_category_id', $c->id)->where('month', $period)
            ->when($since, fn ($q) => $q->where('paid_at', '>=', $ys->admitted_at->copy()->startOfDay()))->get();
    }

    /** the yearly period belongs to $year, and the class $e is of a year that ended before that period began */
    private function isNextYears(Enrollment $e, ?\App\Models\AcademicYear $year, string $period): bool
    {
        if (!$year || $period !== $year->start_date->format('Y')) return false;
        $own = \App\Support\Examinees::yearOf($e);
        return $own ? $own->end_date->format('Y') < $period : $year->start_date->lte(today());
    }

    /** Counter collection: several dues -> ONE receipt. $lines = [['key' => ..., 'paid_amount' => ? (<= due)], ...] */
    /** D325 RCT.4: the payment date (default today; a past day for receipts written offline; never a future or closed day) */
    private function paidAt(?string $paidOn): \Illuminate\Support\Carbon
    {
        if (!$paidOn || $paidOn === now()->toDateString()) return now();
        if ($paidOn > now()->toDateString()) throw ValidationException::withMessages(['paid_on' => __('errors.cashbook_future')]);
        if (app(CashBookService::class)->latest($paidOn)?->status === 'closed') throw ValidationException::withMessages(['paid_on' => __('errors.day_closed')]);
        return \Illuminate\Support\Carbon::parse($paidOn)->setTimeFrom(now());
    }

    public function collect(Student $s, array $lines, string $method = 'cash', array $opts = []): Collection
    {
        return DB::transaction(function () use ($s, $lines, $method, $opts) {
            $cashbook = app(CashBookService::class);
            $cashbook->lockInstitution();
            $paidAt = $this->paidAt($opts['paid_on'] ?? null);
            $cashbook->assertCashWrite($paidAt->toDateString(), $method);
            $dues = $this->dueLines($s)->keyBy('key');
            // D275 ADF.3 / D317 (H): a collector's counter discount becomes an approved discount of that one due, then the dues are read again
            $discounted = collect($lines)->filter(fn ($l) => Money::toPaisa((string) ($l['discount'] ?? '0')) > 0);
            foreach ($discounted as $l) {
                $d = $dues[$l['key'] ?? ''] ?? throw ValidationException::withMessages(['lines' => __('errors.due_not_applicable')]);
                // a counter discount leaves something to collect; a full discount is given as a discount (POST /fees/waivers)
                if (Money::toPaisa((string) $l['discount']) >= Money::toPaisa($d['amount'])) throw ValidationException::withMessages(['lines' => __('validation.lt.numeric', ['attribute' => 'discount', 'value' => $d['amount']])]);
                app(\App\Services\Fees\FeeWaiverService::class)->create(['student_id' => $s->id, 'fee_category_id' => $d['fee_category_id'], 'basis' => 'amount',
                    'value' => (string) $l['discount'], 'period' => $d['period'], 'reason' => 'counter'], auth()->user(), null, true);   // D317 (H): FeeController::collect checked the collector
            }
            if ($discounted->isNotEmpty()) {
                $before = $dues;
                $dues = $this->dueLines($s)->keyBy('key');
                foreach ($discounted as $l) {   // a due this discount cannot lower (transport / hostel / mess) is refused, nothing is saved
                    if (!$dues->has($l['key']) || Money::toPaisa($dues[$l['key']]['amount']) !== Money::toPaisa($before[$l['key']]['amount']) - Money::toPaisa((string) $l['discount'])) {
                        throw ValidationException::withMessages(['lines' => __('errors.due_not_applicable')]);
                    }
                }
            }
            $receipt = $this->nextReceiptNo();
            $n = 0;
            $rows = collect($lines)->map(function ($l) use ($s, $dues, $method, $receipt, $paidAt, &$n) {
                if (!$dues->has($l['key'] ?? '')) throw ValidationException::withMessages(['lines' => __('errors.due_not_applicable')]);
                $d = $dues[$l['key']];
                $due = Money::toPaisa($d['amount']);
                $paid = min(Money::toPaisa($l['paid_amount'] ?? $d['amount']), $due);
                if ($paid <= 0) throw ValidationException::withMessages(['lines' => __('errors.amount_positive')]);
                return FeePayment::create([
                    'student_id' => $s->id, 'enrollment_id' => $d['enrollment_id'], 'batch_id' => $d['batch_id'],
                    'fee_category_id' => $d['fee_category_id'], 'amount' => $d['gross'], 'discount' => $d['discount'],
                    'paid_amount' => Money::format($paid), 'month' => $d['period'], 'payment_method' => $method,
                    'receipt_no' => $receipt, 'line_no' => ++$n, 'paid_at' => $paidAt, 'collected_by' => auth()->id(),
                    'status' => $paid >= $due ? 'paid' : 'partial',
                ]);
            });
            app(\App\Services\Admission\AdmissionCompletionService::class)->completeSettled($s);   // D275 ADF.2: settled admission fees complete the admission
            $total = Money::format($rows->sum(fn ($r) => Money::toPaisa($r->paid_amount)));
            $this->tellPaid($s, $total, $receipt, auth()->id());
            return $rows;
        });
    }

    /** the guardian's SMS (D208; sender and institution suffix are added by SmsService::compose()) and each parent's bell row (D365) */
    private function tellPaid(Student $s, string $amount, string $receipt, ?int $by): void
    {
        $locale = app(SmsService::class)->localeFor($s->primaryParent(), Tenancy::current());
        app(\App\Services\Sms\SmsEventPolicy::class)->dispatch('fee_paid', $s->guardian_phone, app(\App\Services\Sms\SmsTemplates::class)->text('fee_receipt', ['amount' => $amount, 'receipt' => $receipt], $locale), $by, true);
        app(\App\Services\Notifications\Bell::class)->later($s->parents()->pluck('users.id')->all(), 'fee_paid', 'bell.fee_paid',
            ['name' => $s->user?->name ?? $s->student_id, 'amount' => $amount, 'receipt' => $receipt], ['receipt_no' => $receipt, 'student_id' => $s->id], "fee_paid:{$receipt}");
    }

    /** D324 FEE.2: the newest receipt that touched a due (null = nothing paid on it yet) */
    private static function lastReceipt(Collection $paid): ?string
    {
        return $paid->sortByDesc('id')->first()?->receipt_no;
    }

    /**
     * D324 FEE.2: counter collection by totals. The ticked dues ($keys), ONE "জমা" amount and ONE "ছাড়" amount: paid + discount
     * never above the ticked total. The paid amount fills the dues oldest first (a balance of an earlier receipt, then the oldest
     * period); the discount then lowers what is left, oldest first. Every ticked due becomes a line of ONE new receipt (a due left
     * unpaid keeps its balance on it), and each earlier receipt whose balance came in is closed by a carry record. Nothing old is edited (D32).
     */
    public function collectTotals(Student $s, array $keys, string $paidAmount, string $discountAmount, string $method = 'cash', array $opts = []): Collection
    {
        return DB::transaction(function () use ($s, $keys, $paidAmount, $discountAmount, $method, $opts) {
            $cashbook = app(CashBookService::class);
            $cashbook->lockInstitution();
            $paidAt = $this->paidAt($opts['paid_on'] ?? null);
            $cashbook->assertCashWrite($paidAt->toDateString(), $method);
            $dues = $this->dueLines($s)->keyBy('key');
            $picked = collect(array_values(array_unique($keys)))->map(fn ($k) => $dues[$k] ?? throw ValidationException::withMessages(['keys' => __('errors.due_not_applicable')]));
            $picked = self::oldestFirst($picked);
            $total = $picked->sum(fn ($d) => Money::toPaisa($d['amount']));
            $pay = Money::toPaisa($paidAmount); $off = Money::toPaisa($discountAmount);
            if ($pay < 0 || $off < 0 || $pay + $off <= 0) throw ValidationException::withMessages(['paid' => __('errors.amount_positive')]);
            if ($pay + $off > $total) throw ValidationException::withMessages(['paid' => __('validation.lte.numeric', ['attribute' => 'paid + discount', 'value' => Money::format($total)])]);

            // oldest first: the payment, then the discount on what is left
            $plan = [];
            foreach ($picked as $d) {
                $due = Money::toPaisa($d['amount']);
                $p = min($pay, $due); $pay -= $p;
                $plan[$d['key']] = ['paid' => $p, 'off' => 0, 'due' => $due];
            }
            foreach ($picked as $d) {
                if (!isset($d['frequency'])) continue;   // transport / hostel / mess dues are not lowered by a fee discount
                $left = $plan[$d['key']]['due'] - $plan[$d['key']]['paid'];
                $o = min($off, $left); $off -= $o;
                $plan[$d['key']]['off'] = $o;
            }
            if ($off > 0) throw ValidationException::withMessages(['discount' => __('errors.due_not_applicable')]);
            // the discount is an approved discount of that one due (as the counter's D275 ADF.3 discount), recorded before the lines
            foreach ($picked as $d) {
                if ($plan[$d['key']]['off'] <= 0) continue;
                app(\App\Services\Fees\FeeWaiverService::class)->create(['student_id' => $s->id, 'fee_category_id' => $d['fee_category_id'], 'basis' => 'amount',
                    'value' => Money::format($plan[$d['key']]['off']), 'period' => $d['period'], 'reason' => 'counter'], auth()->user(), null, true);
            }

            $receipt = $this->nextReceiptNo();
            $carries = [];
            $n = 0;
            // D325 RCT.4: the next due date only when a balance is left (null = any time), after the payment date; the same on every line
            $anyLeft = $picked->contains(fn ($d) => $plan[$d['key']]['due'] - $plan[$d['key']]['paid'] - $plan[$d['key']]['off'] > 0);
            $next = $anyLeft ? ($opts['next_due_date'] ?? null) : null;
            if ($next && $next <= $paidAt->toDateString()) throw ValidationException::withMessages(['next_due_date' => __('errors.next_due_after_payment')]);
            $rows = $picked->map(function ($d) use ($s, $plan, $method, $receipt, $paidAt, $next, &$n, &$carries) {
                $x = $plan[$d['key']];
                $left = $x['due'] - $x['paid'] - $x['off'];
                if ($d['receipt_no'] ?? null) $carries[$d['receipt_no']] = ($carries[$d['receipt_no']] ?? 0) + $x['due'];
                return FeePayment::create([
                    'student_id' => $s->id, 'enrollment_id' => $d['enrollment_id'], 'batch_id' => $d['batch_id'],
                    'fee_category_id' => $d['fee_category_id'], 'amount' => $d['gross'],
                    'discount' => Money::format(Money::toPaisa($d['discount']) + $x['off']),
                    'paid_amount' => Money::format($x['paid']), 'month' => $d['period'], 'payment_method' => $method,
                    'receipt_no' => $receipt, 'line_no' => ++$n, 'paid_at' => $paidAt, 'collected_by' => auth()->id(), 'next_due_date' => $next,
                    // a due fully discounted with nothing paid is settled as waived; anything left keeps the line partial
                    'status' => $left > 0 ? 'partial' : ($x['paid'] > 0 ? 'paid' : 'waived'),
                ]);
            })->values();
            foreach ($carries as $from => $amount) {
                \App\Models\FeeReceiptCarry::create(['student_id' => $s->id, 'from_receipt_no' => $from, 'to_receipt_no' => $receipt, 'amount' => Money::format($amount)]);
            }
            app(\App\Services\Admission\AdmissionCompletionService::class)->completeSettled($s);   // D275 ADF.2: any amount paid completes it
            $got = $rows->sum(fn ($r) => Money::toPaisa($r->paid_amount));
            if ($got > 0) {
                $this->tellPaid($s, Money::format($got), $receipt, auth()->id());
            }
            return $rows;
        });
    }

    /** D324 FEE.2 (owner): a balance of an earlier receipt first (oldest receipt), then the months oldest first, then the other fees, then the order the dues came in */
    public static function oldestFirst(Collection $dues): Collection
    {
        $rank = fn ($d) => [($d['receipt_no'] ?? null) ? 0 : 1, (string) ($d['receipt_no'] ?? ''), ($d['frequency'] ?? null) === 'monthly' ? 0 : 1, (string) $d['period']];
        return $dues->values()->map(fn ($d, $i) => [$d, $i])->sort(function ($a, $b) use ($rank) {
            return [$rank($a[0]), $a[1]] <=> [$rank($b[0]), $b[1]];
        })->map(fn ($x) => $x[0])->values();
    }

    /** D217 OPAY.1: the chosen dues of THIS student as payment items; every key must be one of the student's unpaid dues */
    public function outstandingItems(Student $s, array $dueKeys): array
    {
        $dues = $this->dueLines($s)->keyBy('key');
        $keys = array_values(array_unique($dueKeys));
        if (!$keys) throw ValidationException::withMessages(['dues' => __('errors.due_not_applicable')]);
        return array_map(function ($k) use ($dues) {
            if (!is_string($k) || !$dues->has($k)) throw ValidationException::withMessages(['dues' => __('errors.due_not_applicable')]);
            $d = $dues[$k];
            return ['key' => $d['key'], 'enrollment_id' => $d['enrollment_id'], 'batch_id' => $d['batch_id'], 'fee_category_id' => $d['fee_category_id'], 'category' => $d['category'],
                'month' => $d['period'], 'gross' => $d['gross'], 'discount' => $d['discount'], 'amount' => $d['amount']];
        }, $keys);
    }

    /** D217 OPAY.1: every item of the payment is still an unpaid due of exactly the amount that was charged */
    public function stillOutstanding(\App\Models\OnlinePayment $p): bool
    {
        $student = Student::find($p->student_id);
        if (!$student) return false;
        $dues = $this->dueLines($student)->keyBy('key');
        foreach ($p->items ?? [] as $i) {
            if (!$dues->has($i['key']) || Money::toPaisa($dues[$i['key']]['amount']) !== Money::toPaisa($i['amount'])) return false;
        }
        return true;
    }

    /** D217 OPAY.1: a successful online payment - one fee line per item on ONE receipt, and the payment row marked success */
    public function recordOnlinePayment(\App\Models\OnlinePayment $p): void
    {
        $student = Student::findOrFail($p->student_id);
        app(CashBookService::class)->lockInstitution();
        $receipt = $this->nextReceiptNo();
        $paidAt = now();
        $n = 0;
        foreach ($p->items as $i) {
            FeePayment::create(['student_id' => $student->id, 'enrollment_id' => $i['enrollment_id'], 'batch_id' => $i['batch_id'], 'online_payment_id' => $p->id,
                'fee_category_id' => $i['fee_category_id'], 'amount' => $i['gross'], 'discount' => $i['discount'], 'paid_amount' => $i['amount'], 'month' => $i['month'],
                'payment_method' => $p->gateway, 'receipt_no' => $receipt, 'line_no' => ++$n, 'paid_at' => $paidAt, 'collected_by' => null, 'status' => 'paid']);
        }
        $p->update(['status' => 'success', 'receipt_no' => $receipt, 'paid_at' => $paidAt, 'failure_reason' => null]);
        app(\App\Services\Admission\AdmissionCompletionService::class)->completeSettled($student);   // D275 ADF.2
        $this->tellPaid($student, $p->amount, $receipt, null);
    }

    /** Create or update a fee category. Once money was collected under it, its frequency is fixed (the periods of paid dues
     *  would change meaning); the amount may change - it applies to dues not yet paid. */
    public function saveCategory(array $data, ?FeeCategory $c = null): FeeCategory
    {
        $data['applicable_to'] = $data['applicable_to'] ?? 'all';
        if ($c && $c->frequency !== $data['frequency'] && $c->payments()->exists()) {
            throw new BusinessException('frequency is fixed once collected', 'in_use', 422);
        }
        // D275: only a once / yearly fee (admission fee, session fee) can be required to complete an admission
        if (($data['completes_admission'] ?? $c?->completes_admission ?? false) && $data['frequency'] === 'monthly') {
            throw new BusinessException('a monthly fee cannot complete an admission', 'completes_admission_frequency', 422);
        }
        $c ??= new FeeCategory();
        $c->fill($data)->save();
        return $c;
    }

    /** Receipts (one row per receipt_no) newest first; filters: from, to (dates), payment_method, student_id */
    public function receipts(array $f, int $perPage = 20)
    {
        return FeePayment::query()
            ->selectRaw('receipt_no, MIN(id) AS id, student_id, payment_method, MAX(paid_at) AS paid_at, SUM(paid_amount) AS total, COUNT(*) AS line_count')
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('paid_at', '>=', $d . ' 00:00:00'))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('paid_at', '<=', $d . ' 23:59:59'))
            ->when($f['payment_method'] ?? null, fn ($q, $m) => $q->where('payment_method', $m))
            ->when($f['student_id'] ?? null, fn ($q, $s) => $q->where('student_id', $s))
            // D325 RCT.2: search by receipt no, or the student's ID or name
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('receipt_no', 'like', '%' . addcslashes($t, '%_\\') . '%')
                ->orWhereIn('student_id', Student::query()->where('student_id', 'like', '%' . addcslashes($t, '%_\\') . '%')
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%' . addcslashes($t, '%_\\') . '%'))->select('id'))))
            ->groupBy('receipt_no', 'student_id', 'payment_method')
            ->orderByDesc('paid_at')->orderByDesc('receipt_no')
            ->with('student.user:id,name')
            ->paginate($perPage);
    }

    /** Money collected in a month (by paid_at): total, receipts, per category, per method, per day. Optional program / category filter. */
    public function monthlyReport(string $month, ?int $programId = null, ?int $categoryId = null): array
    {
        $from = $month . '-01 00:00:00';
        $to = date('Y-m-t 23:59:59', strtotime($month . '-01'));
        $base = fn () => FeePayment::query()->whereBetween('paid_at', [$from, $to])
            ->when($programId, fn ($q) => $q->whereIn('batch_id', Batch::where('program_id', $programId)->select('id')))
            ->when($categoryId, fn ($q) => $q->where('fee_category_id', $categoryId));
        $fmt = fn ($v) => Money::format(Money::toPaisa($v ?? 0));
        $names = FeeCategory::pluck('name', 'id');

        return [
            'month' => $month,
            'total' => $fmt($base()->sum('paid_amount')),
            'receipts' => $base()->distinct()->count('receipt_no'),
            'by_category' => $base()->selectRaw('fee_category_id, SUM(paid_amount) AS total')->groupBy('fee_category_id')->get()
                ->map(fn ($r) => ['id' => $r->fee_category_id, 'name' => $names[$r->fee_category_id] ?? null, 'total' => $fmt($r->total)])->sortByDesc(fn ($r) => Money::toPaisa($r['total']))->values(),
            'by_method' => $base()->selectRaw('payment_method, SUM(paid_amount) AS total')->groupBy('payment_method')->get()
                ->map(fn ($r) => ['method' => $r->payment_method, 'total' => $fmt($r->total)])->values(),
            'by_day' => $base()->selectRaw('DATE(paid_at) AS day, SUM(paid_amount) AS total')->groupBy('day')->orderBy('day')->get()
                ->map(fn ($r) => ['date' => $r->day, 'total' => $fmt($r->total)])->values(),
        ];
    }

    /** Must run inside a transaction: the institution row lock serialises numbering per institution */
    public function nextReceiptNo(): string
    {
        Institution::whereKey(Tenancy::current()->id)->lockForUpdate()->value('id');
        $prefix = 'RCP-' . now()->format('Y') . '-';
        $last = FeePayment::where('receipt_no', 'like', $prefix . '%')->orderByDesc('receipt_no')->value('receipt_no');
        return $prefix . str_pad((string) ($last ? ((int) substr($last, -5)) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }
}
