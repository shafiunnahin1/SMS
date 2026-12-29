<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\{Student, WalletGiftTransaction};
use App\Services\Wallet\GiftCoupons;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D390 (3) GIFT.2: a gift coupon typed by the student, by a guardian for a chosen child, or for the institution's wallet by the admin
// (or who holds the wallet page); and the gift ledger of the institution's wallet.
class GiftCouponRedeemController extends Controller
{
    public function __construct(private GiftCoupons $gifts) {}

    /** GET /wallet/gift - the institution's gift balance and its last 100 moves */
    public function show()
    {
        return response()->json(['success' => true, 'data' => ['gift_balance' => (string) Tenancy::current()->refresh()->gift_balance, 'transactions' => self::rows(null)]]);
    }

    /** POST /wallet/gift-coupon {code} */
    public function institution(Request $request)
    {
        return $this->answer($this->gifts->redeem($request->user(), null, $this->code($request)));
    }

    /** POST /student/wallet/gift-coupon {code} */
    public function student(Request $request)
    {
        return $this->answer($this->gifts->redeem($request->user(), $request->user(), $this->code($request)));
    }

    /** POST /parent/children/{id}/gift-coupon {code} - only the guardian's own child, whose account is on */
    public function child(Request $request, int $id)
    {
        $child = Student::whereHas('parents', fn ($q) => $q->whereKey($request->user()->id))->with('user')->findOrFail($id);
        abort_unless($child->user?->is_active, 404);
        return $this->answer($this->gifts->redeem($request->user(), $child->user, $this->code($request)));
    }

    public static function rows(?int $userId): array
    {
        return WalletGiftTransaction::where('user_id', $userId)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($t) => ['id' => $t->id, 'type' => $t->type, 'amount' => (string) $t->amount, 'balance_after' => (string) $t->balance_after, 'created_at' => $t->created_at?->toIso8601String()])->all();
    }

    private function code(Request $request): string { return $request->validate(['code' => 'required|string|max:40'])['code']; }

    private function answer(array $data) { return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $data]); }
}
