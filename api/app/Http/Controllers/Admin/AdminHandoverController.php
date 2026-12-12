<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Tenancy;
use App\Models\Institution;
use App\Services\Admin\AdminHandoverService;
use Illuminate\Http\Request;

// D287 (4) ADH.1: GET /admin/handover, POST /admin/handover/new-admin, POST /admin/handover/step-down (admin);
// GET /super/institutions/{id}/admin-handovers (Super Admin)
class AdminHandoverController extends Controller
{
    public function __construct(private AdminHandoverService $handover) {}

    public function show(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->handover->state($this->actor($request))]);
    }

    public function store(Request $request)
    {
        $me = $this->actor($request);
        $data = $request->validate(['name' => 'required|string|max:100', 'phone' => 'nullable|string|max:20', 'email' => 'nullable|email:rfc|max:100']);
        return response()->json(['success' => true, 'data' => $this->handover->createAdmin($me, $data)], 201);
    }

    public function stepDown(Request $request)
    {
        $request->validate(['confirm' => 'required|accepted']);
        $this->handover->stepDown($this->actor($request));
        return response()->json(['success' => true, 'data' => ['signed_out' => true]]);
    }

    /** the handover rows of one institution, for the Super Admin (who did what and when; no passwords) */
    public function forSuper(int $id)
    {
        $institution = Institution::findOrFail($id);
        $rows = Tenancy::as($institution, fn () => AuditLog::where('action', 'like', 'admin.handover.%')
            ->with('user:id,name,role')->orderByDesc('id')->limit(100)->get(['id', 'user_id', 'action', 'model_id', 'new_data', 'created_at']));
        return response()->json(['success' => true, 'data' => $rows]);
    }

    private function actor(Request $request)
    {
        $user = $request->user();
        // a Super Admin looking in as the admin (impersonation) never hands the institution over
        if (in_array('impersonated', $user->currentAccessToken()?->abilities ?? [], true)) throw new BusinessException(__('errors.forbidden'), 'forbidden', 403);
        return $user;
    }
}
