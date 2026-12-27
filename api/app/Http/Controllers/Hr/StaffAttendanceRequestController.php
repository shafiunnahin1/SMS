<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\StaffAttendanceRequest;
use App\Services\Hr\AttendanceRequestService;
use App\Services\Presence\{PresenceDay, PresenceReview};
use Illuminate\Http\Request;

// D383 (11) WIFI.6: a person's own requests, and those waiting for whoever may enter the attendance
class StaffAttendanceRequestController extends Controller
{
    public function __construct(private AttendanceRequestService $service) {}

    /** GET /presence/requests: the own ones */
    public function mine(Request $request)
    {
        $list = StaffAttendanceRequest::asked()->where('user_id', $request->user()->id)->orderByDesc('id')->limit(30)->get();
        return response()->json(['success' => true, 'data' => $list->map(fn ($r) => self::row($r))->values(), 'days_back' => AttendanceRequestService::DAYS_BACK]);
    }

    /** POST /presence/requests */
    public function store(Request $request)
    {
        $f = $request->validate(['date' => 'required|date_format:Y-m-d', 'check_in' => 'nullable|date_format:H:i', 'check_out' => 'nullable|date_format:H:i', 'reason' => 'nullable|string|max:255']);
        return response()->json(['success' => true, 'data' => self::row($this->service->ask($request->user(), $f)), 'message' => __('messages.saved')], 201);
    }

    /** POST /presence/requests/{id}/cancel */
    public function withdraw(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => self::row($this->service->withdraw($request->user(), $id)), 'message' => __('messages.saved')]);
    }

    /** GET /teacher-attendance/requests/{teacher|staff}?status= : with what the day has by now (the router or somebody else may have been faster) */
    public function index(Request $request, string $type)
    {
        $f = $request->validate(['status' => 'sometimes|in:pending,approved,rejected,cancelled']);
        $page = StaffAttendanceRequest::asked()->whereNotNull("{$type}_id")->where('status', $f['status'] ?? 'pending')->with(['user:id,name,institution_id', 'decider:id,name,institution_id'])->orderBy('date')->orderBy('id')->paginate(50);
        $rows = collect($page->items());
        $days = PresenceDay::model($type)::whereIn("{$type}_id", $rows->pluck("{$type}_id"))->whereIn('date', $rows->map(fn ($r) => $r->date->toDateString())->unique())->get()->keyBy(fn ($d) => $d->{"{$type}_id"} . ':' . $d->date->toDateString());
        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => self::row($r) + ['name' => $r->user?->name, 'own' => AttendanceRequestService::own($request->user(), $r->user_id), 'decided_by' => $r->decider?->name,
            'row' => PresenceReview::row($days->get($r->{"{$type}_id"} . ':' . $r->date->toDateString()))])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** POST /teacher-attendance/requests/{teacher|staff}/{id}/decision */
    public function decide(Request $request, int $id, string $type)
    {
        $r = StaffAttendanceRequest::asked()->whereNotNull("{$type}_id")->findOrFail($id);
        $f = $request->validate(['decision' => 'required|in:approve,reject', 'status' => 'nullable|in:present,late', 'check_in' => 'nullable|date_format:H:i', 'check_out' => 'nullable|date_format:H:i', 'note' => 'nullable|string|max:255']);
        return response()->json(['success' => true, 'data' => self::row($this->service->decide($request->user(), $r, $f)), 'message' => __('messages.saved')]);
    }

    private static function row(StaffAttendanceRequest $r): array
    {
        return ['id' => $r->id, 'type' => $r->payeeType(), 'date' => $r->date->toDateString(), 'check_in' => $r->check_in ? substr($r->check_in, 0, 5) : null, 'check_out' => $r->check_out ? substr($r->check_out, 0, 5) : null,
            'reason' => $r->reason, 'status' => $r->status, 'note' => $r->decision_note, 'created_at' => $r->created_at?->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String()];
    }
}
