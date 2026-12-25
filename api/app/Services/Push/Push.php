<?php

namespace App\Services\Push;

use App\Jobs\SendPushJob;
use App\Models\{Institution, User};
use App\Services\ModuleGate;
use App\Services\Sms\SmsEventPolicy;
use App\Support\{NoticeCatalog, Tenancy};
use Illuminate\Support\Facades\Lang;

// D273 RM.5, D365 (5)-(7): decides who gets a push and what becomes of the event's SMS. The text is a fixed short one per event
// (lang/*/push.php), so an amount, a mark or a reason cannot reach a lock screen; a type without a text gets no push. Off per
// institution until it is switched on (institutions.settings.push.enabled).
class Push
{
    public function __construct(private FcmClient $fcm, private SmsEventPolicy $sms) {}

    public function enabled(Institution $i): bool
    {
        return (bool) (($i->settings ?? [])['push']['enabled'] ?? false) && $this->fcm->configured();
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
        return Lang::has("push.{$type}_title", 'en') && (!$module || app(ModuleGate::class)->allows($i, $module)) && ($prefs['push'] ?? true) && ($prefs[$type] ?? true);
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
