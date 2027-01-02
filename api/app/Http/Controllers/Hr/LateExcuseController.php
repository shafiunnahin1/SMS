<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Services\Hr\LateExcuseService;
use App\Services\Presence\PresenceDay;
use Illuminate\Http\{JsonResponse, Request};

// D400 (4) PRL.4: late days are excused by the admin and by the persons the admin ticked for the page "late days"; nobody is guessed from a designation
class LateExcuseController extends Controller
{
    public function __construct(private LateExcuseService $service) {}

    /** GET /teacher-attendance/late?month=2027-01 */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['month' => 'required|date_format:Y-m']);

        return response()->json(['success' => true, 'data' => $this->service->late($request->user(), $f['month'])]);
    }

    /** POST /teacher-attendance/late/{teacher|staff}/{id} {reason} */
    public function store(Request $request, int $id): JsonResponse
    {
        $type = $request->route('type');
        PresenceDay::model($type)::findOrFail($id);   // a row of another institution is not found, whatever else is sent
        $f = $request->validate(['reason' => 'required|string|max:255']);
        $this->service->excuse($request->user(), $type, $id, $f['reason']);

        return response()->json(['success' => true, 'message' => __('messages.saved')]);
    }

    /** DELETE /teacher-attendance/late/{teacher|staff}/{id} */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->service->excuse($request->user(), $request->route('type'), $id, null);

        return response()->json(['success' => true, 'message' => __('messages.saved')]);
    }

    /** GET /teacher-attendance/missing?month=2027-01: for the attendance page */
    public function missing(Request $request): JsonResponse
    {
        $f = $request->validate(['month' => 'required|date_format:Y-m']);

        return response()->json(['success' => true, 'data' => $this->service->missing($f['month'])]);
    }
}
