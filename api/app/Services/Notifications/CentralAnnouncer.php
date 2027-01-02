<?php

namespace App\Services\Notifications;

use App\Jobs\SendCentralBellJob;
use App\Models\{AuditLog, Institution, QbConcept, QbQuestion, QbResource, QbWithdrawalRequest, SupportTicket, User};
use App\Notifications\GeneralNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{Cache, DB};
use Ramsey\Uuid\Uuid;

// D365 BELL.3: the bell of the central host, for the platform's own people only: question-bank writers, moderators and the super admin.
// The push to their browsers follows from the row (PlatformPush, D378 WPUSH.3). Never an amount, an account, a reason or a person's contact in the words; whoever did the
// thing is not told of it.
class CentralAnnouncer
{
    private const CONTENT = ['question' => QbQuestion::class, 'concept' => QbConcept::class, 'resource' => QbResource::class];

    /** what the super admin hears: audited action => [type, text]; the text names the institution of the row */
    private const SUPER = [
        'institution.created' => ['institution_new', 'bell.central_institution'], 'wallet.recharge_requested' => ['wallet_request', 'bell.central_wallet'],
        'online_payment.needs_review' => ['payment_review', 'bell.central_payment'], 'admin.handover.created' => ['admin_changed', 'bell.central_admin'],
    ];

    /** Called for every audited action; a bell problem never undoes the work itself */
    public function audited(AuditLog $log): void { rescue(fn () => $this->hear($log)); }

    private function hear(AuditLog $log): void
    {
        if (preg_match('/^qb\.(question|concept|resource)\.(submitted|published|rejected)$/', $log->action, $m)) $this->content($log, $m[1], $m[2]);
        elseif ($log->action === 'qb.import.submitted') $this->content($log, 'question', 'submitted');
        elseif (in_array($log->action, ['qb.withdrawal.paid', 'qb.withdrawal.rejected'], true)) {
            $what = substr($log->action, 14);
            $this->later([(int) QbWithdrawalRequest::whereKey($log->model_id)->value('writer_user_id')], 'qb_withdrawal', "bell.central_withdrawal_{$what}", [], ['withdrawal_id' => $log->model_id], "withdrawal:{$log->model_id}:{$what}");
        } elseif ($log->action === 'qb.withdrawal.requested') {
            $this->later($this->people('super_admin'), 'qb_withdrawal_new', 'bell.central_withdrawal_new', ['name' => (string) User::whereKey($log->user_id)->value('name')], ['withdrawal_id' => $log->model_id], "withdrawal:{$log->model_id}:new");
        } elseif ($log->action === 'qb.writer_settings.updated') $this->later($this->people('content_writer'), 'qb_rates', 'bell.central_rates', [], [], "rates:{$log->id}");
        elseif ($log->action === 'qb.writer.updated') $this->later([(int) $log->model_id], 'qb_account', 'bell.central_account', [], [], "account:{$log->id}");
        elseif ($to = self::SUPER[$log->action] ?? null) {
            $this->later(array_diff($this->people('super_admin'), [$log->user_id]), $to[0], $to[1], ['institution' => (string) Institution::whereKey($log->institution_id)->value('name')], ['institution_id' => $log->institution_id], "{$log->action}:{$log->model_id}");
        }
    }

    /** a ticket that is not urgent; an urgent one has its own message (SupportService) */
    public function ticket(SupportTicket $t): void
    {
        $this->later($this->people('super_admin'), 'support_new', 'bell.central_ticket', ['no' => $t->ticket_no, 'institution' => (string) Institution::whereKey($t->institution_id)->value('name')], ['ticket_id' => $t->id], "ticket:{$t->id}");
    }

    /**
     * Published or returned: its writer, one message for all that is decided within ten minutes. Submitted: the moderators, one message
     * for each kind every four hours. Both are sent when that time is over.
     */
    private function content(AuditLog $log, string $of, string $what): void
    {
        $new = $what === 'submitted';
        $len = $new ? 4 * 3600 : 600;
        $slot = intdiv(now()->getTimestamp(), $len);
        $writer = $new ? null : (int) (self::CONTENT[$of])::whereKey($log->model_id)->value('created_by');
        if (!$new && $writer === (int) $log->user_id) return;
        $to = $new ? $this->people('content_moderator') : [$writer];
        $key = $new ? "waiting:{$of}:{$slot}" : "reviewed:{$of}:{$what}:{$writer}:{$slot}";
        DB::afterCommit(fn () => rescue(function () use ($to, $new, $of, $what, $key, $slot, $len) {
            if (!$to || !Cache::add("central-told:{$key}", 1, $len)) return;   // an import of hundreds queues one job
            $this->later($to, $new ? 'qb_waiting' : 'qb_reviewed', $new ? "bell.central_waiting_{$of}" : "bell.central_{$what}_{$of}", [], ['of' => $of], $key, now()->setTimestamp(($slot + 1) * $len));
        }));
    }

    /** @return int[] */
    private function people(string $role): array { return User::platform()->where('is_active', true)->where('role', $role)->pluck('id')->all(); }

    private function later(array $userIds, string $type, string $text, array $vars, array $data, string $key, ?\DateTimeInterface $at = null): void
    {
        if ($userIds = array_values(array_filter($userIds))) SendCentralBellJob::dispatch($userIds, $type, $text, $vars, $data, $key)->delay($at)->afterCommit();
    }

    /** one row for each person, however often the job runs; only active people of the platform, never a user of an institution */
    public function tell(array $userIds, string $type, string $text, array $vars, array $data, string $key): void
    {
        foreach (User::platform()->where('is_active', true)->whereIn('id', $userIds)->get() as $u) {
            $loc = in_array($u->locale, ['bn', 'en', 'ar'], true) ? $u->locale : config('app.locale');
            $row = (new GeneralNotification(__("{$text}_title", $vars, $loc), __("{$text}_body", $vars, $loc), $type, $data))->pushedBySender();
            $row->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "central-bell:{$key}:{$u->id}")->toString();
            try {
                $u->notify($row);
            } catch (UniqueConstraintViolationException) {
                // already told
            }
        }
    }
}
