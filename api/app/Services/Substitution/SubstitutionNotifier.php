<?php

namespace App\Services\Substitution;

use App\Models\{LeaveApplication, LeaveSubstitutionEvent, Program, Subject, Teacher, User};
use App\Notifications\GeneralNotification;
use App\Services\SmsService;
use App\Support\{SectionName, Tenancy};
use Carbon\Carbon;

// D200 SUBL.4 (docs/API.md D199 notifications): in-app only, written in the SAME transaction as the event (so both commit or
// neither), one per recipient per event: the notification carries delivery_key = leave-substitution:{institution}:{event}:{user}:
// database and a recipient who already has that key is skipped - a replay or a retried transaction never adds a second notice.
// The body has the date, time, class / subject, the other teacher's name - never the leave reason. D201: the same text also goes by SMS.
class SubstitutionNotifier
{
    /** @param int|null $oldTarget the Teacher who held the slot before this event (for cleared / invalidated covers) */
    public function notify(LeaveSubstitutionEvent $e, ?int $oldTarget = null, ?string $as = null): void
    {
        $type = $as ?? $e->event_type;
        // D366 (6), (9): confirmed by an approver, or still agreed when the leave is approved: the class is theirs now
        if ($e->result_status === 'confirmed' && in_array($type, ['slot_created', 'leave_approved', 'cover_replaced'], true)) $type = 'cover_assigned';
        $leave = LeaveApplication::find($e->leave_application_id);
        $applicant = $leave?->user_id;
        // D366 (10): the requests before approval, their answers and withdrawals have an SMS switch of their own, off at first
        $asking = $leave?->status === 'draft' || ($leave?->status === 'pending' && in_array($type, ['offer_created', 'offer_accepted', 'offer_declined', 'cover_cleared'], true));
        $userOf = fn (?int $teacherId) => $teacherId ? Teacher::whereKey($teacherId)->value('user_id') : null;
        $ids = match ($type) {
            'offer_created', 'cover_replaced', 'cover_assigned' => [$userOf($e->substitute_teacher_id)],
            'offer_accepted', 'offer_declined' => [$this->offeredBy($e), $applicant],
            'cover_cleared', 'source_invalidated', 'substitute_leave_invalidated', 'leave_cancelled', 'leave_rejected' => [$userOf($oldTarget), $oldTarget ? $applicant : null],
            'source_refreshed' => User::inTenant()->where('role', 'admin')->where('is_active', true)->pluck('id')->all(),
            default => [],
        };
        $told = [];   // user id => the text they get
        foreach (array_filter($ids) as $id) $told[(int) $id] = $type;
        // D365 BELL.1 / D366 (9): the teacher who was asked or had agreed, and whose period now goes to another one, is told too
        if (in_array($type, ['offer_created', 'cover_replaced', 'cover_assigned'], true) && $oldTarget && $oldTarget !== (int) $e->substitute_teacher_id && $this->wasTold($e) && ($old = $userOf($oldTarget))) $told += [(int) $old => 'cover_cleared'];
        if ($asking) unset($told[(int) $e->user_id]);   // nobody is told what they have just done
        if (!$told) return;
        $institution = Tenancy::current();
        $names = ['program' => Program::whereKey($e->source_program_id)->value('name'), 'batch' => $e->source_batch_id,
            'subject' => Subject::whereKey($e->source_subject_id)->value('name')];
        $teacher = fn (?int $id) => $id ? User::inTenant()->whereKey($userOf($id))->value('name') : null;
        $short = SectionName::sms($names['batch']) ?? (string) $names['program'];   // D401 (3): an SMS has no session
        $vars = ['date' => Carbon::parse($e->occurrence_date)->format('d/m/Y'), 'time' => substr((string) $e->source_start_time, 0, 5) . '-' . substr((string) $e->source_end_time, 0, 5),
            'class' => $names['batch'] && SectionName::applies() ? SectionName::title($names['batch']) : $short, 'subject' => (string) $names['subject'],
            'original' => (string) $teacher($e->original_teacher_id), 'substitute' => (string) $teacher($e->substitute_teacher_id ?? $oldTarget)];
        $phones = app(\App\Services\Push\Push::class)->reachable(array_keys($told), 'leave_substitution');   // D365 PUSH.1
        foreach (User::inTenant()->whereIn('id', array_keys($told))->where('is_active', true)->get() as $u) {
            $text = $told[$u->id];
            $key = "leave-substitution:{$institution->id}:{$e->id}:{$u->id}:database";
            if ($u->notifications()->where('data->data->delivery_key', $key)->exists()) continue;
            $loc = app(SmsService::class)->localeFor($u, $institution);
            // D201 SUBM.2: every cover notice is also an SMS when the recipient has a phone and has not switched SMS (or this kind) off.
            // The intent is this row's `sms` state, written with the event; the job is queued only after the commit.
            $prefs = $u->notification_preferences ?? [];
            $sms = $u->phone && ($prefs['sms'] ?? true) && ($prefs['leave_substitution'] ?? true) ? 'pending' : 'skipped';
            // D208: the institution's choice for this event - off: no SMS; manual: it waits in the SMS history; auto: as before
            $mode = app(\App\Services\Sms\SmsEventPolicy::class)->mode($event = $asking ? 'cover_request' : 'substitution', $institution);
            if ($sms === 'pending' && $mode === 'off') $sms = 'skipped';
            if ($sms === 'pending' && $mode === 'manual') $sms = 'manual';
            $body = __('substitution.' . $text, $vars, $loc);
            $words = app(\App\Services\Sms\SmsTemplates::class)->text('cover_' . preg_replace('/^cover_/', '', $text), ['class' => $short] + $vars, $loc);   // D374 CPL.1
            $notice = (new GeneralNotification(__('substitution.title', [], $loc), $body, 'leave_substitution',
                ['delivery_key' => $key, 'leave_id' => $e->leave_application_id, 'slot_id' => $e->leave_substitution_slot_id, 'version' => $e->version, 'status' => $text === $type ? $e->result_status : 'unassigned', 'sms' => $sms] + ($words !== $body ? ['sms_text' => $words] : [])))->pushedBySender();
            $notice->id = (string) \Illuminate\Support\Str::uuid();   // set here: the sender only fills the id on its own clone
            $u->notify($notice);
            if (isset($phones[$u->id])) app(\App\Services\Push\Push::class)->tell($u, 'leave_substitution', $notice->id);
            if ($sms === 'pending') \App\Jobs\SendSubstitutionSmsJob::dispatch($u->id, (string) $notice->id, $institution->id)->afterCommit();
            if ($sms === 'manual') app(\App\Services\Sms\SmsEventPolicy::class)->dispatch($event, $u->phone, $words);
        }
    }

    /** the slot's teacher before this event knew about it: asked or agreed (a nomination is silent) */
    private function wasTold(LeaveSubstitutionEvent $e): bool
    {
        return in_array(LeaveSubstitutionEvent::where('leave_substitution_slot_id', $e->leave_substitution_slot_id)->where('version', '<', $e->version)->orderByDesc('version')->value('result_status'), ['offered', 'confirmed'], true);
    }

    /** the reviewer whose offer is being answered */
    private function offeredBy(LeaveSubstitutionEvent $e): ?int
    {
        return LeaveSubstitutionEvent::where('leave_substitution_slot_id', $e->leave_substitution_slot_id)->whereIn('event_type', ['offer_created', 'cover_replaced', 'slot_created'])
            ->where('result_status', 'offered')->where('version', '<', $e->version)->orderByDesc('version')->value('user_id');
    }
}
