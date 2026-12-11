<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\DomainPurchaseResource;
use App\Models\{AuditLog, DomainPurchase, PlatformSetting};
use App\Services\DomainPurchaseService;
use App\Support\{Money, Tenancy};
use Illuminate\Http\Request;

// D281 CDM.3: the Super Admin switches domain buying on, sets the taka-per-dollar rate and the fee, and sees every purchase
class SuperDomainPurchaseController extends Controller
{
    /** GET /super/domain-purchase-settings */
    public function show()
    {
        return response()->json(['success' => true, 'data' => DomainPurchaseService::settings()]);
    }

    /** PUT /super/domain-purchase-settings {enabled, usd_rate, fee} */
    public function update(Request $request)
    {
        $v = $request->validate([
            'enabled'  => ['required', 'boolean'],
            'usd_rate' => ['nullable', 'required_if:enabled,true,1', 'regex:/^\d{1,6}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'fee'      => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ]);
        PlatformSetting::write(DomainPurchaseService::SETTING, ['enabled' => (bool) $v['enabled'], 'usd_rate' => $v['usd_rate'] ?? null,
            'fee' => Money::format(Money::toPaisa($v['fee']))], $request->user()->id);
        AuditLog::record('domain_purchase.settings_set', $request->user(), DomainPurchaseService::settings());
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => DomainPurchaseService::settings()]);
    }

    /** GET /super/domain-purchases: every institution's purchases */
    public function index(Request $request)
    {
        $page = Tenancy::withoutTenancy(fn () => DomainPurchase::anyInstitution()->with('institution:id,name,slug')->orderByDesc('id')->paginate(30));
        return DomainPurchaseResource::collection($page)->additional(['success' => true]);
    }
}
