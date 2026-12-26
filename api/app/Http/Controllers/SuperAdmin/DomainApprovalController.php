<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{Institution, InstitutionDomain};
use App\Services\DomainService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D260 SAP.3 (docs/modules/custom-domain.md "API Endpoints", Part E; D270): the Super Admin's list of every institution's own
// domains - approve or reject one whose DNS is ready, switch one off, read its state at Cloudflare again. Central host only.
class DomainApprovalController extends Controller
{
    public function __construct(private DomainService $domains) {}

    /** GET /super/domains?status=&search=&cursor= */
    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['sometimes', Rule::in(InstitutionDomain::STATUSES)], 'search' => ['sometimes', 'nullable', 'string', 'max:100'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $q = InstitutionDomain::anyInstitution();
        if (isset($f['status'])) $q->where('status', $f['status']);
        if (filled($f['search'] ?? null)) {
            $like = '%' . addcslashes($f['search'], '%_\\') . '%';
            $q->where(fn ($w) => $w->where('domain', 'like', $like)->orWhereIn('institution_id', Institution::where('name', 'like', $like)->select('id')));
        }
        $page = $q->orderByDesc('id')->cursorPaginate($f['per_page'] ?? 50);
        $names = Institution::whereIn('id', collect($page->items())->pluck('institution_id')->unique())->get(['id', 'name', 'slug'])->keyBy('id');
        return response()->json(['success' => true,
            'data' => collect($page->items())->map(fn (InstitutionDomain $d) => $this->row($d, $names[$d->institution_id] ?? null))->values(),
            'meta' => ['next_cursor' => $page->nextCursor()?->encode(), 'per_page' => $page->perPage(), 'require_approval' => (bool) config('tenancy.require_approval'),
                'waiting' => InstitutionDomain::anyInstitution()->where('status', 'dns_verified')->count()]]);
    }

    /** POST /super/domains/{id}/approve */
    public function approve(Request $request, int $id)
    {
        return $this->act($id, fn (InstitutionDomain $d) => $this->domains->approve($d, $request->user()->id));
    }

    /** POST /super/domains/{id}/reject {reason}: the institution reads the reason on its own domain page */
    public function reject(Request $request, int $id)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        return $this->act($id, fn (InstitutionDomain $d) => $this->domains->reject($d, $reason));
    }

    /** POST /super/domains/{id}/disable: it stops opening the site at once */
    public function disable(int $id)
    {
        return $this->act($id, function (InstitutionDomain $d) {
            if ($d->status === 'disabled') throw new BusinessException('domain already disabled', 'domain_already_disabled', 422);
            $this->domains->deactivate($d, 'disabled');
        });
    }

    /** POST /super/domains/{id}/recheck: an active one is only read; a pending, failed or disabled one is verified (again) */
    public function recheck(int $id)
    {
        return $this->act($id, fn (InstitutionDomain $d) => $d->status === 'active' ? $this->domains->recheck($d, false) : $this->domains->verify($d));
    }

    /** Runs as the domain's own institution, so its audit log and bell get the change */
    private function act(int $id, callable $do)
    {
        $i = Institution::findOrFail(InstitutionDomain::anyInstitution()->findOrFail($id)->institution_id);
        $d = Tenancy::as($i, function () use ($id, $do) {
            $do(InstitutionDomain::findOrFail($id));
            return InstitutionDomain::findOrFail($id);
        });
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->row($d, $i)]);
    }

    private function row(InstitutionDomain $d, ?Institution $i): array
    {
        return [
            'id' => $d->id, 'domain' => $d->domain, 'status' => $d->status, 'is_primary' => $d->is_primary, 'failure_reason' => $d->failure_reason,
            'verification_method' => $d->verification_method, 'last_checked_at' => $d->last_checked_at?->toIso8601String(),
            'dns_verified_at' => $d->dns_verified_at?->toIso8601String(), 'activated_at' => $d->activated_at?->toIso8601String(), 'created_at' => $d->created_at?->toIso8601String(),
            'institution' => ['id' => $d->institution_id, 'name' => $i?->name, 'default_host' => $i ? $i->slug . '.' . config('tenancy.base_domain') : null],
        ];
    }
}
