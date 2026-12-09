<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PlatformSetting, WalletRechargeRequest};
use App\Services\Wallet\WalletRechargeService;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D218 WAL.1 (central host, Super Admin): the payment instructions shown on every top-up page, and the queue of manual top-ups
// of every institution - see the receipt, approve (credits the wallet once) or reject with a reason.
class SuperWalletRechargeController extends Controller
{
    public function __construct(private WalletRechargeService $wallet) {}

    /** GET /super/wallet/recharge-requests?status= */
    public function index(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:pending,approved,rejected']);
        $rows = WalletRechargeRequest::anyInstitution()->with(['institution:id,name', 'user:id,name,username'])->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->orderByDesc('id')->limit(500)->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => WalletRechargeController::row($r) + ['institution' => ['id' => $r->institution_id, 'name' => $r->institution?->name],
            'wallet' => $r->user_id ? 'student' : 'institution',
            'student' => $r->user_id ? ['id' => $r->user_id, 'name' => $r->user?->name, 'username' => $r->user?->username] : null])->values()]);
    }

    /** GET /super/wallet/recharge-requests/{id}/receipt */
    public function receipt(int $id)
    {
        $r = WalletRechargeRequest::anyInstitution()->findOrFail($id);
        return Tenancy::as($r->institution()->firstOrFail(), fn () => $this->wallet->receipt($r));
    }

    /** POST /super/wallet/recharge-requests/{id}/approve {note?, amount?} - D263: amount only for a request filed without one */
    public function approve(Request $request, int $id)
    {
        $d = $request->validate(['note' => 'nullable|string|max:255', 'amount' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/']]);
        return response()->json(['success' => true, 'message' => __('messages.saved'),
            'data' => WalletRechargeController::row($this->wallet->decide($id, $request->user(), true, $d['note'] ?? null, isset($d['amount']) ? (string) $d['amount'] : null))]);
    }

    /** POST /super/wallet/recharge-requests/{id}/reject {reason} */
    public function reject(Request $request, int $id)
    {
        $d = $request->validate(['reason' => 'required|string|max:255']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => WalletRechargeController::row($this->wallet->decide($id, $request->user(), false, $d['reason']))]);
    }

    /** GET /super/wallet/bangla-qr - D263 WQR.1: the uploaded QR (404 when none) */
    public function banglaQr()
    {
        return $this->wallet->qr();
    }

    /** POST /super/wallet/bangla-qr (multipart qr) - PNG / JPEG / WebP, at most 1 MB and 2000x2000 px */
    public function uploadBanglaQr(Request $request)
    {
        $request->validate(['qr' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000']]);
        $this->wallet->storeQr($request->file('qr'), $request->user());
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['bangla_qr' => true]]);
    }

    /** DELETE /super/wallet/bangla-qr */
    public function deleteBanglaQr(Request $request)
    {
        $this->wallet->deleteQr($request->user());
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['bangla_qr' => false]]);
    }

    /** GET /super/wallet/instructions */
    public function instructions()
    {
        return response()->json(['success' => true, 'data' => ['instructions' => (string) PlatformSetting::read('wallet_recharge_instructions', ''), 'bangla_qr' => $this->wallet->hasQr()]]);
    }

    /** PUT /super/wallet/instructions {instructions} */
    public function updateInstructions(Request $request)
    {
        $d = $request->validate(['instructions' => 'present|nullable|string|max:3000']);
        PlatformSetting::write('wallet_recharge_instructions', (string) ($d['instructions'] ?? ''), $request->user()->id);
        AuditLog::create(['institution_id' => null, 'user_id' => $request->user()->id, 'action' => 'wallet.instructions_updated', 'model' => 'PlatformSetting', 'model_id' => null, 'ip_address' => $request->ip()]);
        return $this->instructions();
    }
}
