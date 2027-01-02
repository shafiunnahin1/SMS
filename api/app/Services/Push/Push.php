<?php

namespace App\Services\Push;

use App\Jobs\SendPushJob;
use App\Models\{Institution, MobileDevice, User};
use App\Notifications\GeneralNotification;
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
        'staff_leave', 'leave_substitution',
        // PUSH.3: the messages the bell had already, then salary paid and fee refund
        'homework_graded', 'student_leave', 'online_class', 'online_exam', 'library_overdue', 'hostel_absent', 'meeting', 'behavior_note', 'scholarship_decision', 'event_result',
        'exam_marks', 'risk_high', 'cpd_enrolled', 'salary', 'teacher_payout_paid', 'fee_refund', 'admission_lead', 'device_silent', 'syllabus_digest', 'subscription',
        'wallet_recharge', 'domain_purchase', 'support_reply', 'ai_review',
        // PUSH.3 part 2: what the bell did not know before
        'exam_routine', 'routine_changed', 'event_notice', 'birthday', 'receipt_cancelled', 'section_changed', 'transport_seat', 'hostel_seat', 'homework_submitted', 'duty_new', 'attendance_missing', 'fee_waiver', 'payroll_waiting', 'sms_low',
        // PUSH.3 part 3
        'seat_plan', 'certificate_issued', 'promotion', 'hostel_bill', 'day_before', 'access_changed', 'request_waiting', 'payment_review', 'stock_low', 'admin_new', 'import_finished', 'account_security',
        // PUSH.3 part 4
        'attendance_present', 'hifz_entry', 'cash_book', 'finance_daily', 'settings_changed',
        'presence_in', 'presence_out', 'presence_edited', 'presence_request', 'presence_off',   // D383 (6) WIFI.1: a teacher's or staff member's own attendance
        'message_new', 'emergency_alert',   // D374 MSG.1, CPL.3
        'qb_list_due',   // D387 (2) QBL.2: the reading time a student set for an own list
        'qb_comment_reply'];   // D389 (5) QBL.4: the platform answered a comment on a question

    /** bell message types that share the switch and the text of one event; every other type is its own event */
    public const EVENT_OF = [
        'online_class_scheduled' => 'online_class', 'online_class_retimed' => 'online_class', 'online_class_cancelled' => 'online_class',
        'online_exam_published' => 'online_exam', 'online_exam_cancelled' => 'online_exam',
        'meeting_requested' => 'meeting', 'meeting_confirmed' => 'meeting', 'meeting_retimed' => 'meeting', 'meeting_cancelled' => 'meeting', 'meeting_reminder' => 'meeting',
        'meeting_parent_requested' => 'meeting', 'meeting_parent_retime' => 'meeting', 'meeting_parent_cancelled' => 'meeting',
        'marks_reminder' => 'exam_marks', 'salary_revision' => 'salary', 'salary_paid' => 'salary', 'salary_advance' => 'salary',
        'subscription_invoice' => 'subscription', 'subscription_grace' => 'subscription', 'subscription_renew_remind' => 'subscription', 'subscription_renew_short' => 'subscription',
        'result_corrected' => 'result_published', 'online_exam_graded' => 'online_exam', 'online_exam_retimed' => 'online_exam', 'online_exam_restored' => 'online_exam', 'notice_reminder' => 'notice_new',
        'exam_tomorrow' => 'day_before', 'event_tomorrow' => 'day_before', 'book_due' => 'day_before', 'cpd_cancelled' => 'cpd_enrolled', 'domain_state' => 'domain_purchase',
        'attendance_late' => 'attendance_present', 'cashbook_closed' => 'cash_book', 'cashbook_reopened' => 'cash_book', 'voucher_reversed' => 'cash_book', 'presence_silent' => 'presence_off',
    ];

    /** D383 (6): the push says what the bell says, because the time is in it and nothing else */
    public const BELL_WORDS = ['presence_in', 'presence_out', 'presence_silent'];

    /** D383 (4) WIFI.2: no text of its own - the app renews the one notice it keeps on the phone, also when it is closed */
    public const DATA_ONLY = ['presence_off'];

    public static function eventOf(string $type): string { return self::EVENT_OF[$type] ?? $type; }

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
        if (!$i || !$this->enabled($i) || !($this->events($i)[self::eventOf($type)] ?? false)) return [];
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
        return ($this->events($i)[self::eventOf($type)] ?? false) && (!$module || app(ModuleGate::class)->allows($i, $module)) && ($prefs['push'] ?? true) && ($prefs[$type] ?? true);
    }

    /**
     * PUSH.3: a bell row was written for one person (Laravel's NotificationSent, see AppServiceProvider). A sender that looks the phones
     * up for many people at once says so with `pushedBySender()`. A push problem never stops the work that sent the message.
     */
    public function rowWritten(User $u, GeneralNotification $row): void
    {
        try {
            // D378 WPUSH.3: the central host's messages are written many at a time but looked up one by one, so `bySender` says nothing here
            if ($u->institution_id === null) {
                app(PlatformPush::class)->tell($u, $row->type(), $row->id);
                return;
            }
            if ($row->bySender) return;
            if ($this->reachable([$u->id], $row->type())) $this->tell($u, $row->type(), $row->id);
        } catch (\Throwable $e) {
            report($e);
        }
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
