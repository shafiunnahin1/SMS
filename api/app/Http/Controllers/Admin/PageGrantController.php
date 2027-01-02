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
                'pages' => array_values(array_intersect(AdminPages::keys(), ($grants[$u->id] ?? collect())->pluck('page_key')->all())),
                // D322 ACC.1: view / edit per granted page
                'access' => (object) ($grants[$u->id] ?? collect())->filter(fn ($g) => in_array($g->page_key, AdminPages::keys(), true))->pluck('access', 'page_key')->all()]);
        return response()->json(['success' => true, 'data' => ['groups' => AdminPages::GROUPS, 'people' => $people]]);
    }

    /** PUT /admin/users/{id}/page-grants { pages: [...], access?: {page: view|edit} } - replaces the person's pages; a page
     *  without an access is edit (D322 ACC.1) */
    public function update(Request $request, int $id)
    {
        $u = User::inTenant()->whereIn('role', AdminPages::ROLES)->where('is_active', true)->findOrFail($id);
        $v = $request->validate(['pages' => 'present|array|max:200', 'pages.*' => ['string', 'distinct', Rule::in(AdminPages::keys())],
            'access' => 'sometimes|array|max:200', 'access.*' => [Rule::in(['view', 'edit'])]]);
        $new = array_values(array_intersect(AdminPages::keys(), $v['pages']));
        $want = collect($new)->mapWithKeys(fn ($k) => [$k => ($v['access'] ?? [])[$k] ?? 'edit'])->all();
        $was = AdminPageGrant::where('user_id', $u->id)->whereIn('page_key', AdminPages::keys())->orderBy('page_key')->pluck('access', 'page_key')->all();
        DB::transaction(function () use ($u, $new, $want, $request) {
            AdminPageGrant::where('user_id', $u->id)->whereNotIn('page_key', $new ?: [''])->delete();
            foreach ($want as $key => $access) AdminPageGrant::updateOrCreate(['user_id' => $u->id, 'page_key' => $key], ['access' => $access, 'granted_by' => $request->user()->id]);
        });
        ksort($want);
        if ($was !== $want) {
            AuditLog::record('admin_page_grants.user', $u, ['from' => $was, 'to' => $want]);
            app(\App\Services\Notifications\OfficeAnnouncer::class)->pagesChanged($u);   // D365 PUSH.3
        }
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['user_id' => $u->id, 'pages' => $new, 'access' => (object) $want]]);
    }
}
