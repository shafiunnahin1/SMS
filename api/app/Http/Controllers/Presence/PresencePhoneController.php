<?php

namespace App\Http\Controllers\Presence;

use App\Http\Controllers\Controller;
use App\Models\MobileDevice;
use App\Services\Auth\LastingLogin;
use App\Services\Presence\{PresenceBrowser, PresencePhones};
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

// D383 (1), (3) WIFI.1: a person's own attendance phone, and the admin's word on them. The key is shown once, to the page that asked.
class PresencePhoneController extends Controller
{
    public function __construct(private PresencePhones $phones) {}

    /** POST /presence/phone {device_uuid, app_version, agreed?}: from the site inside the app */
    public function store(Request $request)
    {
        $f = $request->validate(['device_uuid' => 'required|uuid', 'app_version' => 'required|string|max:20', 'agreed' => 'sometimes|boolean']);
        $data = $this->phones->enroll($request->user(), $f['device_uuid'], $f['app_version'], (bool) ($f['agreed'] ?? false));
        return response()->json(['success' => true, 'data' => $data + ['path' => '/api/v1/presence']])->header('Cache-Control', 'no-store');
    }

    /** POST /presence/browser {agreed}: D383 (5) WIFI.3, this browser as the person's attendance device */
    public function storeBrowser(Request $request, PresenceBrowser $browser)
    {
        $f = $request->validate(['agreed' => 'required|boolean']);
        [$status, $secret] = $browser->enroll($request->user(), PresenceBrowser::secret($request), (bool) $f['agreed']);
        // D383 (7) WIFI.4: the approved browser stays signed in from now on
        $request->cookies->set(PresenceBrowser::COOKIE, $secret);
        app(LastingLogin::class)->opened($request, $request->user());
        return response()->json(['success' => true, 'data' => ['status' => $status]])->withCookie(self::cookie($secret, $request));
    }

    /** this host only, out of reach of scripts; 400 days is the longest a browser keeps one */
    public static function cookie(string $secret, Request $request): Cookie
    {
        return Cookie::create(PresenceBrowser::COOKIE, $secret, now()->addDays(400), '/api', null, config('session.secure') ?? $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    /** DELETE /presence/phone {device_uuid} */
    public function destroy(Request $request)
    {
        $this->phones->forget($request->user(), $request->validate(['device_uuid' => 'required|uuid'])['device_uuid']);
        return response()->json(['success' => true]);
    }

    /** GET /presence/phones (admin) */
    public function index()
    {
        $list = MobileDevice::whereNotNull('attendance_status')->with('user:id,name,role,institution_id')->orderByRaw("attendance_status = 'pending' desc")->orderByDesc('attendance_status_at')->get();
        return response()->json(['success' => true, 'data' => $list->map(fn ($p) => self::row($p) + ['user_id' => $p->user_id, 'name' => $p->user?->name, 'role' => $p->user?->role])->values()]);
    }

    /** POST /presence/phones/{id}/decision {decision: approve | refuse | revoke} (admin) */
    public function decide(Request $request, int $id)
    {
        $phone = MobileDevice::whereNotNull('attendance_status')->findOrFail($id);
        $phone = $this->phones->decide($phone, $request->validate(['decision' => 'required|in:approve,refuse,revoke'])['decision']);
        return response()->json(['success' => true, 'data' => self::row($phone), 'message' => __('messages.saved')]);
    }

    public static function row(MobileDevice $p): array
    {
        return ['id' => $p->id, 'status' => $p->isRevoked() ? 'revoked' : $p->attendance_status, 'status_at' => $p->attendance_status_at?->toIso8601String(), 'app_version' => $p->app_version, 'browser' => $p->isBrowser(),
            'active' => $p->attendance_key_hash !== null, 'permission' => $p->attendance_permission, 'location_on' => $p->attendance_location_on, 'state_at' => $p->attendance_state_at?->toIso8601String(), 'last_seen_at' => $p->attendance_seen_at?->toIso8601String()];
    }
}
