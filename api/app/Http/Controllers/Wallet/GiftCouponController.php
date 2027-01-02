<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Coupon, WalletGiftCoupon};
use App\Services\Wallet\GiftCoupons;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// D390 (3) GIFT.2 (central host, Super Admin): gift coupons - make one, see how often it was used, stop it.
class GiftCouponController extends Controller
{
    /** GET /super/wallet/gift-coupons */
    public function index(GiftCoupons $gifts)
    {
        return response()->json(['success' => true, 'data' => $gifts->overview()]);
    }

    /** POST /super/wallet/gift-coupons {code?, amount, max_redemptions, last_day, audience, note?} - without a code the server makes one */
    public function store(Request $request)
    {
        $f = $request->validate(['code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{4,30}$/'], 'amount' => ['required', 'regex:/^\d{1,5}(\.\d{1,2})?$/'], 'max_redemptions' => 'required|integer|min:1|max:100000',
            'last_day' => 'required|date_format:Y-m-d|after_or_equal:today', 'audience' => 'required|in:institution,teacher,student,all', 'note' => 'nullable|string|max:255']);
        if (Money::toPaisa((string) $f['amount']) < 100) throw ValidationException::withMessages(['amount' => __('validation.min.numeric', ['attribute' => 'amount', 'min' => 1])]);
        $f['code'] = ($f['code'] ?? null) ? strtoupper($f['code']) : GiftCoupons::newCode();
        // a discount coupon of the same code would leave people guessing which box it belongs to
        if (WalletGiftCoupon::where('code', $f['code'])->exists() || Coupon::where('code', $f['code'])->exists()) throw ValidationException::withMessages(['code' => __('validation.unique', ['attribute' => 'code'])]);
        $c = WalletGiftCoupon::create($f + ['created_by' => $request->user()->id]);
        AuditLog::record('wallet.gift_coupon_created', $request->user(), ['coupon_id' => $c->id]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => GiftCoupons::row($c->fresh())], 201);
    }

    /** POST /super/wallet/gift-coupons/{id}/stop - no new use from now; money already given stays */
    public function stop(Request $request, int $id)
    {
        $c = WalletGiftCoupon::findOrFail($id);
        if (!$c->stopped_at) {
            $c->update(['stopped_at' => now()]);
            AuditLog::record('wallet.gift_coupon_stopped', $request->user(), ['coupon_id' => $c->id]);
        }
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => GiftCoupons::row($c)]);
    }
}
