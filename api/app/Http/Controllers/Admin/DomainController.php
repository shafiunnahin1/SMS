<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDomainRequest;
use App\Http\Resources\InstitutionDomainResource;
use App\Models\{DomainPurchase, InstitutionDomain};
use App\Services\{DomainPurchaseService, DomainService};
use App\Support\Tenancy;

// D270 CDM.1 (docs/modules/custom-domain.md "API Endpoints", Cloudflare for SaaS per docs/ops/custom-domain-cloudflare-saas.md):
// the institution admin's own domains. Feature flag custom_domain; the default subdomain always keeps working.
class DomainController extends Controller
{
    public function __construct(private DomainService $domains) {}

    public function index()
    {
        $i = Tenancy::current();
        return InstitutionDomainResource::collection(InstitutionDomain::orderByDesc('is_primary')->orderBy('id')->get())->additional([
            'success' => true,
            'meta' => [
                'default_url'  => 'https://' . $i->slug . '.' . config('tenancy.base_domain'),
                'primary_url'  => $this->domains->primaryUrl($i),
                'cname_target' => config('tenancy.cname_target'),
                'max_domains'  => (int) config('tenancy.max_domains'),
                'require_approval' => (bool) config('tenancy.require_approval'),
            ],
        ]);
    }

    public function store(StoreDomainRequest $request)
    {
        $d = $this->domains->add(Tenancy::current(), $request->validated('domain'), $request->user()->id);
        return (new InstitutionDomainResource($d))->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }

    public function verify(int $id)
    {
        return $this->show($this->domains->verify(InstitutionDomain::findOrFail($id)));
    }

    public function primary(int $id)
    {
        return $this->show($this->domains->makePrimary(InstitutionDomain::findOrFail($id)));
    }

    public function destroy(int $id)
    {
        $d = InstitutionDomain::findOrFail($id);
        $bought = DomainPurchase::where('institution_domain_id', $d->id)->first();   // D281: a bought domain stops serving and is not renewed
        $this->domains->remove($d);
        if ($bought) app(DomainPurchaseService::class)->detached($bought);
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    private function show(InstitutionDomain $d)
    {
        return (new InstitutionDomainResource($d->fresh()))->additional(['success' => true, 'message' => __('messages.saved')]);
    }
}
