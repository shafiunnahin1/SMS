<?php

namespace App\Http\Controllers\Presence;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PresenceGap};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// D383 (1) WIFI.1 (mobile-app.md section 9 (6)): the gaps in the middle of a day. A decision is a new row over the old one; it is a note for
// the admin and changes neither the attendance row nor the pay.
class PresenceGapController extends Controller
{
    /** GET /presence/gaps?date=&status= (admin) */
    public function index(Request $request)
    {
        $f = $request->validate(['date' => 'sometimes|date_format:Y-m-d', 'status' => 'sometimes|in:pending,approved,rejected,auto_counted']);
        $q = PresenceGap::current()->with('user:id,name,institution_id')->orderByDesc('out_at')->orderByDesc('id');
        if (isset($f['date'])) $q->whereDate('date', $f['date']);
        if (isset($f['status'])) $q->where('status', $f['status']);
        $page = $q->paginate(50);
        return response()->json(['success' => true, 'data' => collect($page->items())->map(fn ($g) => self::row($g) + ['user_id' => $g->user_id, 'name' => $g->user?->name])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** POST /presence/gaps/{id}/decision {decision: approve | reject, note?} (admin) */
    public function decide(Request $request, int $id)
    {
        $gap = PresenceGap::findOrFail($id);
        $f = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:255']);
        $new = DB::transaction(function () use ($gap, $f, $request) {
            PresenceGap::whereKey($gap->id)->lockForUpdate()->first();
            if (PresenceGap::where('supersedes_id', $gap->id)->exists()) throw new BusinessException('already decided', 'presence_already_decided', 409);
            $new = PresenceGap::create(['user_id' => $gap->user_id, 'date' => $gap->date->toDateString(), 'out_at' => $gap->out_at, 'in_at' => $gap->in_at, 'kind' => $gap->kind, 'reason' => $gap->reason,
                'status' => $f['decision'] === 'approve' ? 'approved' : 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $f['note'] ?? null, 'supersedes_id' => $gap->id]);
            AuditLog::record('presence.gap_decided', $new, ['old' => $gap->status, 'new' => $new->status]);
            return $new;
        });
        return response()->json(['success' => true, 'data' => self::row($new), 'message' => __('messages.saved')]);
    }

    public static function row(PresenceGap $g): array
    {
        return ['id' => $g->id, 'date' => $g->date->toDateString(), 'out_at' => $g->out_at->toIso8601String(), 'in_at' => $g->in_at?->toIso8601String(), 'kind' => $g->kind, 'reason' => $g->reason, 'status' => $g->status,
            'decided_at' => $g->decided_at?->toIso8601String(), 'note' => $g->decision_note];
    }
}
