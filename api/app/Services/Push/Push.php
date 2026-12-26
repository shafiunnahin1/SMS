<?php

namespace App\Services\Push;

use App\Jobs\SendPushJob;
use App\Models\{Institution, MobileDevice, User};
use App\Services\ModuleGate;
use App\Services\Sms\SmsEventPolicy;
use App\Support\{NoticeCatalog, Tenancy};

// D273 RM.5, D365 (5)-(7): decides who gets a push and what becomes of the event's SMS. The text is a fixed short one per event
// (lang/*/push.php), so an amount, a mark or a reason cannot reach a lock screen; a type that is not in EVENTS gets no push. On for
// every institution and event until the admin switches it off (institutions.settings.push), and for a person until they do (D372).
class Push
{
    /** the events that can be pushed, each with its own switch; a new one also needs its texts in push.php of lang/bn and lang/en */
    public const EVENTS = ['attendance_absent', 'fee_paid', 'fee_due_reminder', 'result_published', 'notice_new', 'homework_new', 'holiday_new', 'roll_published',
        'staff_leave', 'leave_substitution'];

    public function __construct(private FcmClient $fcm, private SmsEventPolicy $sms) {}

    /** the institution's own switch: on unless the admin switched it off (D372) */
    public function switchedOn(Institution $i): bool { return (bool) (($i->settings ?? [])['push']['enabled'] ?? true); }

    /** the platform's Firebase values are on the server */
    public function ready(): bool { return $this->fcm->configured(); }

    /** event => on or off; on unless the admin switched it off */
    public function events(Institution $i): array
    {
        $stored = (array) (($i->settings ?? [])['push']['events'] ?? []);
        $out = [];
        foreach (self::EVENTS as $type) $out[$type] = (bool) ($stored[$type] ?? true);
        return $out;
    }

    public function enabled(Institution $i): bool { return $this->switchedOn($i) && $this->ready(); }

    /**
     * Which of these people have a phone to push this event to, so that a message to a whole school makes jobs only for them.
     *
     * @return array<int,true> by user id
     */
    public function reachable(array $userIds, string $type): array
    {
        $i = Tenancy::current();
        if (!$i || !$this->enabled($i) || !($this->events($i)[$type] ?? false)) return [];
        return MobileDevice::whereIn('user_id', $userIds)->whereNull('revoked_at')->whereNotNull('push_token')->distinct()->pluck('user_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** "push instead of SMS" (P.4): only an event of the D208 list can be on it, so an OTP or a password reset never is */
    public function insteadOfSms(Institution $i, string $event): bool
    {
        return in_array($event, SmsEventPolicy::keys(), true) && in_array($event, (array) (($i->settings ?? [])['push']['instead_of_sms'] ?? []), true);
    }

    public function allows(User $u, string $type): bool
    {
        $i = Tenancy::current();
        if (!$i || (int) $u->institution_id !== (int) $i->id || !$u->is_active || !$this->enabled($i)) return false;   // D25
        $module = NoticeCatalog::MODULES[$type] ?? null;
        $prefs = $u->notification_preferences ?? [];
        return ($this->events($i)[$type] ?? false) && (!$module || app(ModuleGate::class)->allows($i, $module)) && ($prefs['push'] ?? true) && ($prefs[$type] ?? true);
    }

    /**
     * Push one event to one person's phones, after the surrounding transaction has committed.
     *
     * @param  string  $notificationId  the person's bell row
     * @param  array{event: string, phone: ?string, message: string, by?: ?int, transactional?: bool}|null  $sms  the SMS of the same event for this
     *   person, when it has one: it goes out by its own rules as well, or - where the institution chose push instead - only when no phone was reached
     */
    public function tell(User $u, string $type, string $notificationId, ?array $sms = null): void
    {
        $push = $this->allows($u, $type);
        $hold = $push && $sms && $this->insteadOfSms(Tenancy::current(), $sms['event']);
        if ($sms && !$hold) $this->sms($sms);
        if ($push) SendPushJob::dispatch($u->id, $type, $notificationId, (int) $u->institution_id, $hold ? $sms : null)->afterCommit();
    }

    public function sms(array $sms): void
    {
        $this->sms->dispatch($sms['event'], $sms['phone'], $sms['message'], $sms['by'] ?? null, $sms['transactional'] ?? false);
    }
}
