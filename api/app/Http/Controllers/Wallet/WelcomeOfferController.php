<?php

namespace App\Http\Controllers\Wallet;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, WalletWelcomeOffer};
use App\Services\Wallet\WelcomeGift;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// D390 (3) GIFT.3 (central host, Super Admin): opening balances for new accounts - make an offer, turn it on or off.
class WelcomeOfferController extends Controller
{
    private const FOR = ['institution', 'student'];   // teachers with TCH.1 (D390 (3) 5)

    /** GET /super/wallet/welcome-offers */
    public function index()
    {
        return response()->json(['success' => true, 'data' => WalletWelcomeOffer::orderByDesc('id')->limit(200)->get()->map(fn ($o) => WelcomeGift::row($o))->all()]);
    }

    /** POST /super/wallet/welcome-offers {audience, amount, first_day, last_day, budget} - never for a day gone by */
    public function store(Request $request)
    {
        $f = $request->validate(['audience' => 'required|in:' . implode(',', self::FOR), 'amount' => ['required', 'regex:/^\d{1,5}(\.\d{1,2})?$/'], 'budget' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'first_day' => 'required|date_format:Y-m-d|after_or_equal:today', 'last_day' => 'required|date_format:Y-m-d|after_or_equal:first_day']);
        $each = Money::toPaisa((string) $f['amount']);
        if ($each < 100) throw ValidationException::withMessages(['amount' => __('validation.min.numeric', ['attribute' => 'amount', 'min' => 1])]);
        if (Money::toPaisa((string) $f['budget']) < $each) throw ValidationException::withMessages(['budget' => __('errors.welcome_offer_budget')]);
        $this->alone($f['audience'], $f['first_day'], $f['last_day']);
        $o = WalletWelcomeOffer::create($f + ['is_active' => true, 'created_by' => $request->user()->id]);
        AuditLog::record('wallet.welcome_offer_created', $request->user(), ['offer_id' => $o->id]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => WelcomeGift::row($o->fresh())], 201);
    }

    /** PATCH /super/wallet/welcome-offers/{id} {on} - money already given stays */
    public function update(Request $request, int $id)
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $o = WalletWelcomeOffer::findOrFail($id);
        if ($on !== $o->is_active) {
            if ($on && WelcomeGift::row($o)['state'] === 'finished') throw new BusinessException('the budget is used up', 'welcome_offer_finished', 422);
            if ($on) $this->alone($o->audience, $o->first_day->toDateString(), $o->last_day->toDateString());
            $o->update(['is_active' => $on]);
            AuditLog::record($on ? 'wallet.welcome_offer_on' : 'wallet.welcome_offer_off', $request->user(), ['offer_id' => $o->id]);
        }
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => WelcomeGift::row($o->fresh())]);
    }

    /** one offer that is on for one kind of account on one day, so it is clear which one a new account gets */
    private function alone(string $audience, string $first, string $last): void
    {
        if (WalletWelcomeOffer::where('audience', $audience)->where('is_active', true)->whereDate('first_day', '<=', $last)->whereDate('last_day', '>=', $first)->exists()) {
            throw new BusinessException('another offer is on for these days', 'welcome_offer_overlap', 422);
        }
    }
}
