<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SessionBearer;
use App\Services\Branches\BranchSessionService;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D250 MB.2 (4): the head office admin enters a branch (a one-time code on the head office host, exchanged on the branch host for
// a short-lived branch-only token), sees that they are in a branch, and leaves. Everything is in the branch's audit log.
class BranchSessionController extends Controller
{
    public function __construct(private BranchSessionService $sessions) {}

    /** POST /branches/{id}/enter (head office host) */
    public function enter(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => $this->sessions->code($request->user(), Tenancy::current(), $id)])
            ->header('Cache-Control', 'no-store');
    }

    /** POST /branch-session/start (branch host, no login): the code becomes the branch session - HttpOnly session for the web (D51) */
    public function start(Request $request)
    {
        $in = $request->validate(['code' => 'required|string|size:48']);
        [$user, $token, $row] = $this->sessions->start($in['code'], Tenancy::current());
        $web = $request->hasSession();
        if ($web) {
            $request->session()->regenerate();
            $request->session()->put(SessionBearer::KEY, $token);
        }
        return response()->json(['success' => true, 'data' => ['token' => $web ? null : $token, 'token_type' => $web ? 'session' : 'Bearer',
            'expires_at' => $row->expires_at?->toIso8601String()]])->header('Cache-Control', 'no-store');
    }

    /** GET /branch-session: am I a head office admin working in this branch? (the banner) */
    public function show(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->sessions->state($request->user())]);
    }

    /** POST /branch-session/leave */
    public function leave(Request $request)
    {
        $this->sessions->leave($request->user());
        if ($request->hasSession()) $request->session()->forget(SessionBearer::KEY);
        return response()->json(['success' => true, 'message' => __('branches.left')]);
    }
}
