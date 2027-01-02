<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\DomainPurchaseResource;
use App\Models\DomainPurchase;
use App\Services\DomainPurchaseService;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D281 CDM.3 (docs/modules/custom-domain.md Part H): the institution admin buys a non-.bd domain through Cloudflare Registrar,
// paid from the wallet. Feature flag custom_domain (D47, no plan check); the platform setting domain_purchase must be on.
class DomainPurchaseController extends Controller
{
    public function __construct(private DomainPurchaseService $purchases) {}

    public function index()
    {
        $s = DomainPurchaseService::settings();
        return DomainPurchaseResource::collection(DomainPurchase::orderByDesc('id')->get())->additional([
            'success' => true,
            'meta' => ['enabled' => DomainPurchaseService::open(), 'fee' => $s['fee']],
        ]);
    }

    public function check(Request $request)
    {
        $v = $request->validate(['domain' => ['required', 'string', 'max:255']]);
        $q = $this->purchases->quote(Tenancy::current(), $v['domain']);
        return response()->json(['success' => true, 'data' => array_intersect_key($q, array_flip(['domain', 'available', 'reason', 'amount', 'years']))]);
    }

    public function store(Request $request)
    {
        $v = $request->validate(['domain' => ['required', 'string', 'max:255'], 'amount' => ['required', 'string', 'max:20']]);
        $p = $this->purchases->buy(Tenancy::current(), $v['domain'], $v['amount'], $request->user());
        return (new DomainPurchaseResource($p))->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }
}
