<?php

namespace App\Http\Controllers\Presence;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{MobileDevice, PresenceGap};
use App\Services\Presence\{PresenceBrowser, PresenceDay, PresenceIngest, PresencePeople, PresencePhones, PresenceReview, PresenceSettings};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// D383 WIFI.1: what the attendance phone sends (with its key only), a person's own day, and the admin's day and review list
class PresenceController extends Controller
{
    public function __construct(private PresenceSettings $settings, private PresencePeople $people) {}

    /** POST /presence/events (presence.key) */
    public function events(Request $request, PresenceIngest $ingest, PresencePhones $phones)
    {
        $this->noRouterAddress($request->all());
        $f = $request->validate([
            'sent_at' => 'required|date|after:2000-01-01|before:2037-01-01',
            'events' => 'required|array|list|min:1|max:200',
            'events.*.id' => 'required|uuid',
            'events.*.event' => 'required|in:in,out,seen',
            'events.*.source' => 'required|in:wifi,button',
            'events.*.router_id' => 'required|integer|min:1',
            'events.*.occurred_at' => 'required|date|after:2000-01-01|before:2037-01-01',
            'events.*.age_seconds' => 'present|nullable|integer|min:0|max:31536000',
        ]);
        $phone = $request->attributes->get('presence.phone');
        $results = $ingest->take($phone, $request->attributes->get('presence.user'), $f['events'], CarbonImmutable::parse($f['sent_at']), $request->ip());
        return response()->json(['success' => true, 'data' => ['results' => $results] + $this->forPhone($phone, $phones)]);
    }

    /** POST /presence/status (presence.key): the phone's permission and whether its location is on */
    public function status(Request $request, PresencePhones $phones)
    {
        $this->noRouterAddress($request->all());
        $f = $request->validate(['permission' => 'required|in:always,foreground,denied,default', 'location' => 'required|boolean']);
        $phone = $request->attributes->get('presence.phone');
        $phone->forceFill(['attendance_permission' => $f['permission'], 'attendance_location_on' => $f['location'], 'attendance_state_at' => now(), 'attendance_seen_at' => now()])->save();
        return response()->json(['success' => true, 'data' => $this->forPhone($phone, $phones)]);
    }

    /** GET /presence/me?date= : the own day only */
    public function me(Request $request, PresenceDay $day, PresenceBrowser $browser)
    {
        $date = $this->date($request);
        $u = $request->user();
        $who = $u->headOfficeId === null ? $this->people->of($u) : null;
        if (!$who) return response()->json(['success' => true, 'data' => null]);   // no teacher or staff record: there is nothing to show
        [$type, $payee] = $who;
        $row = PresenceDay::model($type)::where($type . '_id', $payee->id)->whereDate('date', $date)->first();
        $phones = MobileDevice::phones()->where('user_id', $u->id)->whereNotNull('attendance_status')->orderByDesc('attendance_status_at')->get();
        return response()->json(['success' => true, 'data' => [
            'date' => $date, 'mode' => $this->settings->mode(), 'type' => $type, 'working_day' => $this->people->workingDay($date), 'on_leave' => $this->people->onLeave($type, $payee, $date),
            'start' => $this->settings->start($type, null, $date), 'end' => app(\App\Services\Calendar\Hours::class)->on($type, $date)['end'] /* D386 (2) */, 'by_hand' => PresencePeople::byHand($u), 'row' => PresenceReview::row($row),
            'gaps' => PresenceGap::current()->where('user_id', $u->id)->whereDate('date', $date)->orderBy('out_at')->get()->map(fn ($g) => PresenceGapController::row($g))->values(),
            'browser' => $browser->on() ? ['status' => $browser->status($u, PresenceBrowser::secret($request))] : null,   // WIFI.3
            'phones' => $phones->map(fn ($p) => PresencePhoneController::row($p))->values(),
        ]]);
    }

    /** POST /presence/browser/mark {event: in | out}: D383 (5) WIFI.3, the button in the person's approved browser */
    public function browser(Request $request, PresenceBrowser $browser)
    {
        $event = $request->validate(['event' => 'required|in:in,out'])['event'];
        $secret = PresenceBrowser::secret($request);
        $browser->mark($request->user(), $secret, $event, $request->ip());
        return response()->json(['success' => true, 'data' => ['mode' => $this->settings->mode()]])->withCookie(PresencePhoneController::cookie($secret, $request));   // its time starts anew
    }

    /** PUT /presence/by-hand {on}: D383 (4) WIFI.2, "I give attendance by hand"; the person's other choices in the column stay */
    public function byHand(Request $request)
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        $u = $request->user();
        if ($u->headOfficeId !== null || !$this->people->of($u)) throw new BusinessException('no teacher or staff record', 'presence_not_staff', 403);
        $u->forceFill(['notification_preferences' => array_merge($u->notification_preferences ?? [], ['presence_by_hand' => $on])])->save();
        return response()->json(['success' => true, 'data' => ['by_hand' => $on], 'message' => __('messages.saved')]);
    }

    /** GET /presence/days?date= (admin), also in the trial */
    public function days(Request $request, PresenceReview $review)
    {
        return response()->json(['success' => true, 'data' => ['mode' => $this->settings->mode()] + $review->day($this->date($request))]);
    }

    /** GET /presence/review (admin) */
    public function review(PresenceReview $review)
    {
        return response()->json(['success' => true, 'data' => $review->all()]);
    }

    private function forPhone(MobileDevice $phone, PresencePhones $phones): array
    {
        $s = $this->settings->all();
        return ['mode' => $s['mode'], 'away_minutes' => (int) $s['away_minutes'], 'routers' => $phones->routers($phone)];
    }

    private function date(Request $request): string
    {
        return $request->validate(['date' => 'sometimes|date_format:Y-m-d|after:2000-01-01|before:2037-01-01'])['date'] ?? today(PresencePeople::ZONE)->toDateString();
    }

    /** a phone never sends the address or name of a Wi-Fi, not even the school's; the value is not repeated in the answer or a log */
    private function noRouterAddress(array $input): void
    {
        array_walk_recursive($input, function ($v, $k) {
            if (in_array(strtolower((string) $k), ['bssid', 'ssid'], true)) throw ValidationException::withMessages(['events' => __('errors.presence_no_address')]);
        });
    }
}
