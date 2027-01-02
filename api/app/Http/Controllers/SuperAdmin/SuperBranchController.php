<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Services\Auth\PrincipalProvisioningService;
use App\Services\Branches\BranchService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D250 MB.1: the Super Admin sees head offices and their branches, links / unlinks an existing institution, and activates a
// branch a head office opened - choosing its modules; the subscription follows the D47 prices as for any institution.
class SuperBranchController extends Controller
{
    public function __construct(private BranchService $branches) {}

    /** GET /super/branches */
    public function index()
    {
        $heads = Institution::where('is_head_office', true)->orderBy('name')->get();
        return response()->json(['success' => true, 'data' => $heads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'slug' => $h->slug, 'status' => $h->status,
            'branches' => $this->branches->branchesOf($h)->map(fn ($b) => $this->branches->row($b))->values()])->values()]);
    }

    /** POST /super/branches/link */
    public function link(Request $request)
    {
        $in = $request->validate(['head_office_id' => 'required|integer', 'branch_id' => 'required|integer', 'branch_name' => 'nullable|string|max:100']);
        $b = $this->branches->link((int) $in['head_office_id'], (int) $in['branch_id'], $in['branch_name'] ?? null);
        return response()->json(['success' => true, 'data' => $this->branches->row($b), 'message' => __('messages.saved')]);
    }

    /** POST /super/branches/{id}/unlink */
    public function unlink(int $id)
    {
        return response()->json(['success' => true, 'data' => $this->branches->row($this->branches->unlink($id)), 'message' => __('messages.saved')]);
    }

    /** POST /super/branches/{id}/activate: modules, then the branch and its first admin; the temporary password shows once */
    public function activate(Request $request, int $id, PrincipalProvisioningService $provisioning)
    {
        $in = $request->validate(['modules' => 'present|array', 'modules.*' => ['string', Rule::in(config('release.modules'))]]);
        $b = Institution::findOrFail($id);
        if ($b->parent_institution_id === null) throw new BusinessException(__('errors.branch_not_linked'), 'branch_not_linked', 409);
        $password = \Illuminate\Support\Facades\DB::transaction(function () use ($b, $in, $request, $provisioning) {
            $password = $provisioning->activateBranch($b->id, $request->user());
            $this->branches->setModules($b->fresh(), array_values(array_unique($in['modules'])));
            return $password;
        });
        $this->branches->flush($b);
        return response()->json(['success' => true, 'data' => $this->branches->row($b->fresh()) + ['credentials' => ['temporary_password' => $password, 'must_change_password' => true]],
            'message' => __('messages.saved')])->header('Cache-Control', 'no-store');
    }
}
