<?php

namespace App\Services;

use App\Models\FeeReceiptLink;
use App\Support\Tenancy;
use Illuminate\Support\Str;

// D324 FEE.4: the receipt's QR link - the same receipt, view only, without login, at /r/{code}; the code is long and random (never the
// receipt no) and made the first time the receipt is printed. The institution can switch the page off (settings.fees.receipt_page).
class FeeReceiptLinkService
{
    public function enabled(): bool
    {
        return (bool) (((Tenancy::current()->settings ?? [])['fees'] ?? [])['receipt_page'] ?? true);
    }

    public function codeFor(string $receiptNo): string
    {
        $existing = FeeReceiptLink::where('receipt_no', $receiptNo)->value('code');
        if ($existing) return $existing;
        return FeeReceiptLink::create(['receipt_no' => $receiptNo, 'code' => Str::random(48)])->code;
    }

    /** the QR link of a receipt, or null while the page is switched off */
    public function urlFor(string $receiptNo): ?string
    {
        if (!$this->enabled()) return null;
        return app(DomainService::class)->primaryUrl(Tenancy::current()) . '/r/' . $this->codeFor($receiptNo);
    }

    /** the receipt no behind a code, or null (unknown code, another institution's code, page switched off) */
    public function receiptNoFor(string $code): ?string
    {
        return $this->enabled() ? FeeReceiptLink::where('code', $code)->value('receipt_no') : null;
    }
}
