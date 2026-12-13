<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AdminPageGrant, AuditLog, User};
use App\Support\AdminPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// D312 DLG.1: the real admin ticks, page by page of the admin menu, what a teacher / accountant / staff member may do as admin.
// Every change is one audit row (ids and page keys only).
class PageGrantController extends Controller
{
    /** GET /admin/page-grants - the grantable pages by menu group and every person who may hold grants, with their pages */
    public function index()
    {
        $grants = AdminPageGrant::orderBy('page_key')->get()->groupBy('user_id');
        $people = User::inTenant()->whereIn('role', AdminPages::ROLES)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])
            ->map(fn (User $u) => ['user_id' => $u->id, 'name' => $u->name, 'role' => $u->role,
                'pages' => array_values(array_intersect(AdminPages::keys(), ($grants[$u->id] ?? collect())->pluck('page_key')->all()))]);
        return response()->json(['success' => true, 'data' => ['groups' => AdminPages::GROUPS, 'people' => $people]]);
    }

    /** PUT /admin/users/{id}/page-grants { pages: [...] } - replaces the person's pages */
    public function update(Request $request, int $id)
    {
        $u = User::inTenant()->whereIn('role', AdminPages::ROLES)->where('is_active', true)->findOrFail($id);
        $v = $request->validate(['pages' => 'present|array|max:200', 'pages.*' => ['string', 'distinct', Rule::in(AdminPages::keys())]]);
        $new = array_values(array_intersect(AdminPages::keys(), $v['pages']));
        $old = AdminPageGrant::where('user_id', $u->id)->pluck('page_key')->all();
        $old = array_values(array_intersect(AdminPages::keys(), $old));
        DB::transaction(function () use ($u, $new, $request) {
            AdminPageGrant::where('user_id', $u->id)->whereNotIn('page_key', $new ?: [''])->delete();
            foreach ($new as $key) AdminPageGrant::firstOrCreate(['user_id' => $u->id, 'page_key' => $key], ['granted_by' => $request->user()->id]);
        });
        if ($old !== $new) AuditLog::record('admin_page_grants.user', $u, ['from' => $old, 'to' => $new]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['user_id' => $u->id, 'pages' => $new]]);
    }
}
