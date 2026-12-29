<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Services\Wallet\CashRechargeService;
use Illuminate\Http\Request;

// D390 (1) GIFT.1 (central host, Super Admin): a wallet credited at once for cash handed over, the list of these, and the reverse of a mistake.
class CashRechargeController extends Controller
{
    private const MONEY = ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'];

    public function __construct(private CashRechargeService $cash) {}

    /** GET /super/wallet/cash */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->cash->recent()]);
    }

    /** GET /super/wallet/cash/find?q= - student ID, name, mobile, or the name of an institution */
    public function find(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->cash->find($request->validate(['q' => 'required|string|min:2|max:100'])['q'])]);
    }

    /** POST /super/wallet/cash {key, wallet, id, amount, note?} - the same key is credited once */
    public function store(Request $request)
    {
        $d = $request->validate(['key' => 'required|uuid', 'wallet' => 'required|in:student,institution', 'id' => 'required|integer|min:1', 'amount' => self::MONEY, 'note' => 'nullable|string|max:255']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->cash->credit($request->user(), strtolower($d['key']), $d['wallet'], (int) $d['id'], (string) $d['amount'], $d['note'] ?? null)]);
    }

    /** POST /super/wallet/cash/{wallet}/{id}/reverse {amount, reason} - {id} is the ledger row of the recharge */
    public function reverse(Request $request, string $wallet, int $id)
    {
        abort_unless(in_array($wallet, ['student', 'institution'], true), 404);
        $d = $request->validate(['amount' => self::MONEY, 'reason' => 'required|string|max:255']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->cash->reverse($request->user(), $wallet, $id, (string) $d['amount'], $d['reason'])]);
    }
}
