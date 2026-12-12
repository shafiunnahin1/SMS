<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\FeeWaiverRequest;
use App\Http\Resources\FeeWaiverResource;
use App\Models\FeeWaiver;
use App\Services\Fees\FeeWaiverService;
use Illuminate\Http\Request;

// D275 ADF.3 (docs/modules/fees-advanced.md "Admission fee and discounts (D275)" §3-4): discounts and discount requests.
// List and request: admin, accountant, staff with staff.fee_waiver.index / .request (StaffIdentityBoundary). Decide: admin only.
class FeeWaiverController extends Controller
{
    public function __construct(private FeeWaiverService $waivers) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:pending,approved,rejected', 'student_id' => 'nullable|integer', 'per_page' => 'nullable|integer|min:1|max:100']);
        $page = FeeWaiver::with(['student.user:id,name', 'category:id,name,frequency'])
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['student_id'] ?? null, fn ($q, $s) => $q->where('student_id', $s))
            ->orderByRaw("status = 'pending' DESC")->orderByDesc('id')->paginate((int) ($f['per_page'] ?? 20));
        return FeeWaiverResource::collection($page)->additional(['success' => true]);
    }

    public function store(FeeWaiverRequest $request)
    {
        $w = $this->waivers->create($request->validated(), $request->user());
        return (new FeeWaiverResource($w->load(['student.user:id,name', 'category:id,name,frequency'])))
            ->additional(['success' => true, 'message' => __('messages.saved')])->response()->setStatusCode(201);
    }

    public function approve(Request $request, int $id)
    {
        $w = FeeWaiver::findOrFail($id);
        $d = $request->validate(['value' => 'nullable|decimal:0,2|min:0.01|max:999999']);
        return $this->show($this->waivers->approve($w, isset($d['value']) ? (string) $d['value'] : null, $request->user()));
    }

    public function reject(Request $request, int $id)
    {
        $w = FeeWaiver::findOrFail($id);
        $d = $request->validate(['rejection_reason' => 'required|string|max:500']);
        return $this->show($this->waivers->reject($w, $d['rejection_reason'], $request->user()));
    }

    public function end(Request $request, int $id)
    {
        return $this->show($this->waivers->end(FeeWaiver::findOrFail($id), $request->user()));
    }

    private function show(FeeWaiver $w)
    {
        return (new FeeWaiverResource($w->fresh(['student.user:id,name', 'category:id,name,frequency'])))->additional(['success' => true, 'message' => __('messages.saved')]);
    }
}
