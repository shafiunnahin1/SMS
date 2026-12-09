<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\{PlatformSetting, WalletRechargeRequest};
use App\Services\Billing\BkashService;
use App\Services\Wallet\WalletRechargeService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D218 WAL.1: the institution's admin tops up the central wallet by hand - where to send (the Super Admin's instructions), the
// request with the receipt, the list of requests and their receipts.
class WalletRechargeController extends Controller
{
    public function __construct(private WalletRechargeService $wallet) {}

    /** GET /wallet/recharge-requests - the instructions, the balance and this institution's requests */
    public function index()
    {
        $rows = WalletRechargeRequest::whereNull('user_id')->orderByDesc('id')->limit(100)->get();
        return response()->json(['success' => true, 'data' => ['instructions' => (string) PlatformSetting::read('wallet_recharge_instructions', ''), 'methods' => WalletRechargeRequest::INSTITUTION_METHODS,
            'bangla_qr' => $this->wallet->hasQr(), 'bkash' => app(BkashService::class)->configured(), 'bkash_enabled' => app(BkashService::class)->enabled(),   // D265: the button follows the on/off switch
            'channels' => $this->wallet->channels(true),
            'min' => WalletRechargeService::MIN, 'balance' => (string) Tenancy::current()->refresh()->sms_balance, 'requests' => $rows->map(fn ($r) => self::row($r))->values()]]);
    }

    /** POST /wallet/recharge-requests (multipart: amount, method, trx_reference, note?, receipt). D263: method bangla_qr takes either
     *  payer_account + amount + trx_reference, or the receipt alone (the file stands in for the three). */
    public function store(Request $request)
    {
        $request->validate(['method' => ['required', Rule::in(WalletRechargeRequest::INSTITUTION_METHODS)]]);
        $money = ['regex:/^\d{1,6}(\.\d{1,2})?$/'];
        $file = ['file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'];
        $d = $request->input('method') === WalletRechargeRequest::BANGLA_QR
            ? $request->validate(['method' => 'required', 'amount' => ['nullable', 'required_without:receipt', ...$money], 'trx_reference' => 'nullable|required_without:receipt|string|min:4|max:100',
                'payer_account' => ['nullable', 'required_without:receipt', 'string', 'regex:/^[0-9+\- ]{4,30}$/'], 'note' => 'nullable|string|max:255', 'receipt' => ['nullable', ...$file]])
            : $request->validate(['method' => 'required', 'amount' => ['required', ...$money], 'trx_reference' => 'required|string|min:4|max:100', 'note' => 'nullable|string|max:255', 'receipt' => ['required', ...$file]]);
        $r = $this->wallet->file($request->user(), $d, $request->file('receipt'));
        return response()->json(['success' => true, 'message' => __('wallet.requested'), 'data' => self::row($r)], 201);
    }

    /** GET /wallet/bangla-qr - D263: the Super Admin's Bangla QR image, shown on the wallet page */
    public function banglaQr()
    {
        return $this->wallet->qr();
    }

    /** GET /wallet/channels/{method}/qr - D264: the QR the Super Admin set for that method */
    public function channelQr(string $method)
    {
        return $this->wallet->channelQr($method);
    }

    /** GET /wallet/recharge-requests/{id}/receipt */
    public function receipt(int $id)
    {
        return $this->wallet->receipt(WalletRechargeRequest::whereNull('user_id')->findOrFail($id));
    }

    public static function row(WalletRechargeRequest $r): array
    {
        return ['id' => $r->id, 'amount' => $r->amount, 'method' => $r->method, 'trx_reference' => $r->trx_reference, 'payer_account' => $r->payer_account, 'note' => $r->note, 'status' => $r->status,
            'decision_note' => $r->decision_note, 'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(), 'has_receipt' => (bool) $r->receipt_path];
    }
}
