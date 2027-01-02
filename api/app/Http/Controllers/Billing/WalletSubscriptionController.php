<?php

namespace App\Http\Controllers\Billing;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Services\Billing\SubscriptionBillingService;
use App\Support\{Money, Tenancy};
use Illuminate\Http\Request;
use Illuminate\Support\Str;

// D218 WAL.2 (amends D187 (4)): the admin pays the chosen modules' bill from the central wallet. One transaction: the institution
// row is locked, the whole total is taken (never below zero - else 422 `wallet_insufficient`), a ledger row of type `subscription`
// is written and the bill is recorded exactly as a paid checkout was (payment, invoice, lines, coupon, each module's new period).
// D320 (amends D218 (4)): the same debit is used by the daily automatic renewal (SubscriptionRenewalService).
class WalletSubscriptionController extends Controller
{
    public function __construct(private SubscriptionBillingService $billing) {}

    /** POST /subscription/pay-from-wallet {items: [{module_key, billing_cycle}]} */
    public function pay(Request $request)
    {
        $items = $request->validate(['items' => 'required|array|min:1|max:60', 'items.*.module_key' => 'required|string|max:50',
            'items.*.billing_cycle' => 'required|in:monthly,yearly', 'amount' => 'prohibited', 'total' => 'prohibited'])['items'];
        $i = Tenancy::current();
        $quote = $this->billing->quote($i, $items);
        $ref = 'SUB' . $i->id . 'W' . strtoupper(Str::random(8));                               // <= 20 chars, [A-Z0-9]
        $total = Money::toPaisa($quote['total']);
        if ($total === 0 && !$quote['coupon_id']) throw new BusinessException('nothing to pay', 'nothing_to_pay', 422);

        $invoice = $this->billing->payFromWallet($i, $quote, $ref, $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['paid' => true, 'invoice_number' => $invoice->invoice_number, 'total' => $quote['total'],
            'balance' => (string) $i->refresh()->sms_balance, 'gift_balance' => (string) $i->gift_balance]]);
    }
}
