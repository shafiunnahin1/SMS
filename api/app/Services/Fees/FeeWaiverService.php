<?php

namespace App\Services\Fees;

use App\Exceptions\BusinessException;
use App\Models\{AcademicYear, AuditLog, FeeCategory, FeeWaiver, Student, User};
use App\Services\Admission\AdmissionCompletionService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D275 ADF.3 (docs/modules/fees-advanced.md "Admission fee and discounts (D275)" §3): the principal (admin) gives a discount
// directly; anyone else only requests one, which changes nothing until the principal approves it (at most the requested value).
// A discount never makes a due negative (FeeService::discountFor caps it); rows are never deleted (D32).
class FeeWaiverService
{
    /** $d: student_id, fee_category_id, basis (amount|percent), value, period?, validity? (year|until|always), valid_until?, reason? */
    /** D317 (H) WVR.1: whoever may collect fees gives a discount directly - admin, accountant, or staff with staff.fee.collect in the selected department */
    public function mayGive(User $by, ?int $departmentId): bool
    {
        if (in_array($by->role, ['admin', 'accountant'], true)) return true;
        return $departmentId !== null && $departmentId > 0 && app(\App\Services\DepartmentDutyPermissionService::class)->has($by, $departmentId, 'staff.fee.collect');
    }

    public function create(array $d, User $by, ?int $departmentId = null, bool $checked = false): FeeWaiver
    {
        return DB::transaction(function () use ($d, $by, $departmentId, $checked) {
            $student = Student::findOrFail($d['student_id']);
            $c = FeeCategory::findOrFail($d['fee_category_id']);
            $period = $d['period'] ?? null;
            if ($period === null && $c->frequency !== 'monthly') throw new BusinessException('a one-time or yearly fee needs its period', 'waiver_period_required', 422);
            $pattern = ['once' => '/^once$/', 'yearly' => '/^\d{4}$/', 'monthly' => '/^\d{4}-(0[1-9]|1[0-2])$/'][$c->frequency];
            if ($period !== null && !preg_match($pattern, $period)) throw ValidationException::withMessages(['period' => __('validation.regex', ['attribute' => 'period'])]);

            [$from, $until] = [null, null];
            if ($period === null) {   // a monthly discount for every month in its validity, chosen when it is given
                $from = today()->toDateString();
                $until = match ($d['validity'] ?? 'always') {
                    'year'  => AcademicYear::where('is_current', true)->value('end_date') ?? today()->endOfYear()->toDateString(),
                    'until' => Carbon::parse($d['valid_until'])->toDateString(),
                    default => null,
                };
                if ($until !== null && Carbon::parse($until)->lt(today())) throw ValidationException::withMessages(['valid_until' => __('validation.after_or_equal', ['attribute' => 'valid_until', 'date' => today()->toDateString()])]);
            }
            $direct = $checked || $this->mayGive($by, $departmentId);   // $checked: the counter, whose caller already checked mayGive   // D317 (H): no head-teacher step for a collector; others still request
            $w = FeeWaiver::create($this->value($d['basis'], (string) $d['value']) + [
                'student_id' => $student->id, 'fee_category_id' => $c->id, 'reason' => $d['reason'] ?? null, 'period' => $period,
                'valid_from' => $from, 'valid_until' => $until, 'requested_by' => $by->id,
                'status' => $direct ? 'approved' : 'pending', 'approved_by' => $direct ? $by->id : null, 'approved_at' => $direct ? now() : null,
            ]);
            AuditLog::record('fee_waiver.created', $w, ['status' => $w->status]);   // ids only: no names or amounts (G9)
            if ($direct) app(AdmissionCompletionService::class)->completeSettled($student);
            else app(\App\Services\Notifications\Announcer::class)->waiverRequested($w);   // D365 PUSH.3
            return $w;
        });
    }

    /** The principal approves a request, optionally with a lower value of the same kind */
    public function approve(FeeWaiver $w, ?string $value, User $by): FeeWaiver
    {
        return DB::transaction(function () use ($w, $value, $by) {
            $w = FeeWaiver::lockForUpdate()->findOrFail($w->id);
            if ($w->status !== 'pending') throw new BusinessException('only a pending request can be decided', 'waiver_not_pending', 422);
            $fill = ['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()];
            if ($value !== null) {
                $basis = $w->waiver_percentage !== null ? 'percent' : 'amount';
                $requested = Money::toPaisa((string) ($basis === 'percent' ? $w->waiver_percentage : $w->waiver_amount));
                if (Money::toPaisa($value) > $requested) throw new BusinessException('more than requested', 'waiver_exceeds_request', 422);
                $fill += $this->value($basis, $value);
            }
            $w->update($fill);
            AuditLog::record('fee_waiver.approved', $w);
            app(\App\Services\Notifications\Announcer::class)->waiverDecided($w);   // D365 PUSH.3
            app(AdmissionCompletionService::class)->completeSettled($w->student);
            return $w;
        });
    }

    public function reject(FeeWaiver $w, string $reason, User $by): FeeWaiver
    {
        return DB::transaction(function () use ($w, $reason, $by) {
            $w = FeeWaiver::lockForUpdate()->findOrFail($w->id);
            if ($w->status !== 'pending') throw new BusinessException('only a pending request can be decided', 'waiver_not_pending', 422);
            $w->update(['status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => $by->id, 'approved_at' => now()]);
            AuditLog::record('fee_waiver.rejected', $w);
            app(\App\Services\Notifications\Announcer::class)->waiverDecided($w);   // D365 PUSH.3
            return $w;
        });
    }

    /** From now on: a monthly discount stops after this month, a single-due discount no longer applies to what is still unpaid */
    public function end(FeeWaiver $w, User $by): FeeWaiver
    {
        return DB::transaction(function () use ($w, $by) {
            $w = FeeWaiver::lockForUpdate()->findOrFail($w->id);
            if ($w->status !== 'approved' || $w->closed_at !== null) throw new BusinessException('only a running discount can be ended', 'waiver_not_active', 422);
            $fill = ['closed_at' => now(), 'closed_by' => $by->id];
            if ($w->period === null && ($w->valid_until === null || $w->valid_until->gt(today()))) $fill['valid_until'] = today()->toDateString();
            $w->update($fill);
            AuditLog::record('fee_waiver.ended', $w);
            return $w;
        });
    }

    /** The approved, running discounts of one due, in paisa (not yet capped: FeeService::discountFor caps at the gross) */
    public function discountPaisa(Student $s, FeeCategory $c, int $grossPaisa, string $period, ?\Illuminate\Support\Collection $approved = null): int   // $approved: approvedOf($s), when many dues of one student are worked out
    {
        if ($grossPaisa <= 0) return 0;
        $monthStart = preg_match('/^\d{4}-\d{2}$/', $period) ? Carbon::parse($period . '-01') : null;
        $rows = ($approved ?? $this->approvedOf($s))->filter(fn ($w) => (int) $w->fee_category_id === (int) $c->id && ($w->period !== null
            ? (string) $w->period === $period && $w->closed_at === null
            : $monthStart && $w->valid_from && $w->valid_from->toDateString() <= $monthStart->copy()->endOfMonth()->toDateString()
                && ($w->valid_until === null || $w->valid_until->toDateString() >= $monthStart->toDateString())));
        $total = 0;
        foreach ($rows as $w) {
            $total += $w->waiver_percentage !== null
                ? Money::ratio($grossPaisa, Money::toPaisa((string) $w->waiver_percentage), 10000)   // percent in hundredths, ROUND_HALF_UP
                : Money::toPaisa((string) $w->waiver_amount);
        }
        return $total;
    }

    public function approvedOf(Student $s): \Illuminate\Support\Collection { return FeeWaiver::where('student_id', $s->id)->where('status', 'approved')->orderBy('id')->get(); }

    private function value(string $basis, string $value): array
    {
        $p = Money::toPaisa($value);
        if ($basis === 'percent') {
            if ($p < 1 || $p > 10000) throw ValidationException::withMessages(['value' => __('validation.between.numeric', ['attribute' => 'value', 'min' => '0.01', 'max' => 100])]);
            return ['waiver_type' => $p === 10000 ? 'full' : 'partial', 'waiver_percentage' => Money::format($p), 'waiver_amount' => null];
        }
        if ($p < 1) throw ValidationException::withMessages(['value' => __('errors.amount_positive')]);
        return ['waiver_type' => 'partial', 'waiver_amount' => Money::format($p), 'waiver_percentage' => null];
    }
}
