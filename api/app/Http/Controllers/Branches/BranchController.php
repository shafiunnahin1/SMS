<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Services\Auth\PrincipalProvisioningService;
use App\Services\Branches\BranchService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D250 MB.1: the head office admin sees its branches and opens a new one; a new branch waits (inactive, no modules) until the
// Super Admin activates it. A branch cannot open branches (one level only).
class BranchController extends Controller
{
    public function __construct(private BranchService $branches) {}

    /** GET /branches */
    public function index()
    {
        $me = Tenancy::current();
        return response()->json(['success' => true, 'data' => [
            'is_head_office' => (bool) $me->is_head_office, 'is_branch' => $me->parent_institution_id !== null,
            'branches' => $this->branches->branchesOf($me)->map(fn ($b) => $this->branches->row($b))->values(),
        ]]);
    }

    /** GET /branches/report (D250 MB.2) */
    public function report()
    {
        $me = Tenancy::current();
        if ($me->parent_institution_id !== null) throw new \App\Exceptions\BusinessException(__('errors.branch_not_head_office'), 'branch_not_head_office', 409);
        return response()->json(['success' => true, 'data' => ['date' => now()->toDateString(), 'month' => now()->format('Y-m'), 'rows' => $this->branches->report($me)]]);
    }

    /** POST /branches: a request for a new branch and its first admin */
    public function store(Request $request, PrincipalProvisioningService $provisioning)
    {
        if (is_string($request->input('slug'))) $request->merge(['slug' => strtolower(trim($request->input('slug')))]);
        $in = $request->validate([
            'name' => 'required|string|max:150', 'branch_name' => 'required|string|max:100',
            'slug' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn([...config('tenancy.reserved_slugs'), config('tenancy.learners_slug'), config('tenancy.teachers_slug')]), 'unique:institutions,slug'],
            'institution_type' => ['required', Rule::in(['school', 'college', 'coaching'])],
            'phone' => 'nullable|string|max:20', 'email' => 'nullable|email|max:100', 'address' => 'nullable|string|max:500',
            'admin' => 'required|array:name,contact', 'admin.name' => 'required|string|max:100',
            'admin.contact' => 'required|array:channel,value', 'admin.contact.channel' => 'required|in:phone,email', 'admin.contact.value' => 'required|string|max:100',
        ]);
        $id = $provisioning->provisionBranch(Tenancy::current(), collect($in)->except('admin')->all(), $in['admin'], $request->user());
        return response()->json(['success' => true, 'data' => $this->branches->row(Institution::findOrFail($id)), 'message' => __('branches.requested')], 201);
    }
}
