<?php

namespace App\Services\Hr;

use App\Models\PayrollItem;

// D383 (13): once the pay of a month is approved or paid, that person's attendance of the month takes nothing any more. A bonus run
// does not look at the attendance.
class PayrollFreeze
{
    public function holds(string $type, int $payeeId, string $date): bool
    {
        return PayrollItem::where('payee_type', $type)->where('payee_id', $payeeId)
            ->whereHas('run', fn ($q) => $q->where('month', substr($date, 0, 7))->whereIn('status', ['approved', 'paid'])->where('kind', '!=', 'bonus'))->exists();
    }
}
