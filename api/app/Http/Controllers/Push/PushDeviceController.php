<?php

namespace App\Http\Controllers\Push;

use App\Http\Controllers\Controller;
use App\Http\Requests\Push\PushDeviceRequest;
use App\Services\Auth\LastingLogin;
use App\Services\Push\{FcmClient, PlatformPush, Push, PushPhones};
use Illuminate\Http\Request;

// D365 (2) PUSH.1: the site inside the IPS Live app hands over the phone it runs on. Only the signed-in person's own phone; the answer
// never holds the token. On the central host (/writer/...) the same for the browser of a writer, moderator or the Super Admin (D378 WPUSH.3).
class PushDeviceController extends Controller
{
    public const SESSION_KEY = 'push_device_uuid';   // so that a logout forgets this phone even when the app's own call did not arrive

    public function __construct(private PushPhones $phones) {}

    /** PUT /push-device */
    public function store(PushDeviceRequest $request)
    {
        // a head office admin visiting a branch (D250) keeps their phone at the head office
        if ($request->user()->headOfficeId !== null) return response()->json(['success' => true, 'data' => ['registered' => false]]);
        // 409, not 401: a revoked phone gets no push, but its person stays signed in on the site
        if (!$this->phones->register($request->user(), $request->validated())) {
            return response()->json(['success' => false, 'error' => 'device_revoked', 'message' => __('errors.device_revoked')], 409);
        }
        if ($request->hasSession()) $request->session()->put(self::SESSION_KEY, $request->input('device_uuid'));
        if ($request->user()->institution_id !== null) app(LastingLogin::class)->phone($request, $request->input('device_uuid'));   // D383 (7) WIFI.4
        return response()->json(['success' => true, 'data' => ['registered' => $request->input('push_token') !== null]]);
    }

    /** GET /push-preference: does this institution push at all, does this person want it, and the public values for a browser (D378 WPUSH.2) or null */
    public function preference(Request $request, Push $push)
    {
        if ($request->user()->institution_id === null) {   // no institution, so no institution switch: offered once the server's values are there
            $web = app(FcmClient::class)->web();
            return response()->json(['success' => true, 'data' => ['offered' => $web !== null, 'on' => app(PlatformPush::class)->wants($request->user()), 'web' => $web]]);
        }
        return response()->json(['success' => true, 'data' => ['offered' => $push->switchedOn(app('currentInstitution')), 'on' => (bool) (($request->user()->notification_preferences ?? [])['push'] ?? true),
            'web' => app(FcmClient::class)->web()]]);
    }

    /** PUT /push-preference {on}: D365 (8) PUSH.2, the person's own choice for all their phones; the other choices in the column stay */
    public function setPreference(Request $request, Push $push)
    {
        $on = $request->validate(['on' => 'required|boolean'])['on'];
        $u = $request->user();
        // a head office admin visiting a branch (D250) changes their own row at the head office
        abort_if($u->headOfficeId !== null, 403);
        $u->forceFill(['notification_preferences' => array_merge($u->notification_preferences ?? [], ['push' => (bool) $on])])->save();
        return $this->preference($request, $push);
    }

    /** DELETE /push-device {device_uuid} */
    public function destroy(Request $request)
    {
        $data = $request->validate(['device_uuid' => 'required|uuid']);
        $this->phones->forget($request->user(), $data['device_uuid']);
        return response()->json(['success' => true, 'data' => ['registered' => false]]);
    }
}
