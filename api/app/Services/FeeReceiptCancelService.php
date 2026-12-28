<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, FeePayment, FeeReceiptCancellation, FeeReceiptCarry, User};
use App\Services\Accounting\AccountingService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// D325 RCT.3: cancel a receipt = reversing (negative) lines for every line of it (status reversed, reverses_id; D32: the original rows
// never change), so the money goes back to the student's dues; the cash book shows it as money out on the cancelling day and a posted
// accounting voucher is reversed. Correct = cancel, then a new receipt at the counter that names the cancelled one (`corrects`).
// Refused (409): already cancelled, partly or fully refunded, paid online, or its balance went to a receipt that is now fully paid.
class FeeReceiptCancelService
{
    public const PREFIX = 'CXL-';

    private function refuse(string $code): never
    {
        throw new BusinessException(__('errors.receipt_' . $code), 'receipt_' . $code, 409);
    }

    public function cancel(string $receiptNo, string $reason, User $by): FeeReceiptCancellation
    {
        return DB::transaction(function () use ($receiptNo, $reason, $by) {
            $cashbook = app(CashBookService::class);
            $cashbook->lockInstitution();
            $lines = FeePayment::where('receipt_no', $receiptNo)->orderBy('line_no')->get();
            if ($lines->isEmpty()) abort(404);
            if ($lines->contains(fn ($l) => $l->reverses_id !== null)) $this->refuse('not_cancellable');   // a refund or cancellation receipt itself
            if (FeeReceiptCancellation::where('receipt_no', $receiptNo)->exists()) $this->refuse('already_cancelled');
            if (FeePayment::whereIn('reverses_id', $lines->pluck('id'))->exists()) $this->refuse('refunded');
            if ($lines->contains(fn ($l) => $l->online_payment_id !== null)) $this->refuse('online');
            $carry = FeeReceiptCarry::where('from_receipt_no', $receiptNo)->orderBy('id')->value('to_receipt_no');
            if ($carry && Money::toPaisa(app(\App\Http\Controllers\Fees\FeeController::class)->receiptData($carry)['balance_left']) === 0) $this->refuse('carried_paid');

            $time = now();
            $first = $lines->first();
            $cashbook->assertCashWrite($time->toDateString(), $first->payment_method);
            $prefix = self::PREFIX . $time->format('Y') . '-';
            $last = FeePayment::where('receipt_no', 'like', $prefix . '%')->orderByDesc('id')->value('receipt_no');
            $reversal = $prefix . str_pad((string) ($last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1), 5, '0', STR_PAD_LEFT);
            foreach ($lines->values() as $n => $line) {
                FeePayment::create($line->only(['student_id', 'enrollment_id', 'batch_id', 'fee_category_id', 'amount', 'discount', 'month', 'payment_method']) +
                    ['paid_amount' => Money::format(-Money::toPaisa((string) $line->paid_amount)), 'receipt_no' => $reversal, 'line_no' => $n + 1,
                     'paid_at' => $time, 'collected_by' => $by->id, 'status' => 'reversed', 'reverses_id' => $line->id]);
            }
            // the fee's posted accounting voucher (source fee = the line_no 1 row) is reversed on the same day
            $voucher = \App\Models\Voucher::where('source', 'fee')->where('source_id', $first->id)->where('status', 'posted')->value('id');
            if ($voucher && !\App\Models\Voucher::where('reverses_id', $voucher)->exists()) {
                app(AccountingService::class)->reverse($by, $voucher, mb_substr('Receipt ' . $receiptNo . ' cancelled', 0, 255), $time->toDateString());
            }
            $row = FeeReceiptCancellation::create(['receipt_no' => $receiptNo, 'reversal_receipt_no' => $reversal, 'reason' => $reason, 'cancelled_by' => $by->id]);
            AuditLog::record('fee_receipt.cancelled', $row, ['receipt_no' => $receiptNo, 'reversal_receipt_no' => $reversal]);
            app(\App\Services\Notifications\Announcer::class)->receiptCancelled($row);   // D365 PUSH.3
            return $row;
        });
    }

    /** the counter's new receipt names the receipt it corrects: same student, cancelled, not yet corrected (checked before collecting) */
    public function correctable(string $receiptNo, int $studentId): FeeReceiptCancellation
    {
        $row = FeeReceiptCancellation::where('receipt_no', $receiptNo)->lockForUpdate()->first();
        if (!$row || $row->new_receipt_no !== null || (int) FeePayment::where('receipt_no', $receiptNo)->value('student_id') !== $studentId) {
            throw ValidationException::withMessages(['corrects' => __('errors.receipt_not_correctable')]);
        }
        return $row;
    }

    /** set once (null -> the new receipt no); never changed afterwards */
    public function link(FeeReceiptCancellation $row, string $newReceiptNo): void
    {
        $updated = FeeReceiptCancellation::whereKey($row->id)->whereNull('new_receipt_no')->update(['new_receipt_no' => $newReceiptNo]);
        if ($updated !== 1) throw ValidationException::withMessages(['corrects' => __('errors.receipt_not_correctable')]);
        AuditLog::record('fee_receipt.corrected', $row->fresh(), ['receipt_no' => $row->receipt_no, 'new_receipt_no' => $newReceiptNo]);
    }
}
