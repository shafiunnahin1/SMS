<?php

namespace App\Services\Notices;

use App\Jobs\AnnounceNoticeJob;
use App\Models\{AuditLog, Notice, User};
use App\Services\ModuleGate;
use App\Services\Notifications\Bell;
use App\Support\Tenancy;
use Illuminate\Support\Str;

// D365 BELL.1: a new notice is told in the bell of everyone it is for, once, when its `published_at` comes. The audit row
// `notice.announced` marks a notice as told; a notice waiting for its time is picked up by `notices:announce` every minute.
class NoticeAnnouncer
{
    /** a notice older than this is never announced late (the server was off, or the notice was there before D365) */
    private const DAYS = 3;

    public function __construct(private NoticeAudience $audience, private Bell $bell) {}

    /** after a save: tell now what is already published; a changed audience reaches the people who were not told before */
    public function saved(Notice $n): void
    {
        if ($this->due($n) && ($n->wasRecentlyCreated || $n->wasChanged(['target', 'program_id', 'batch_id']))) $this->queue($n->id);
    }

    /** the minute command: published notices nobody was told about yet; returns how many */
    public function sweep(): int
    {
        $ids = Notice::where('published_at', '<=', now())->where('published_at', '>', now()->subDays(self::DAYS))->pluck('id');
        $told = $ids->isEmpty() ? $ids : AuditLog::where('institution_id', Tenancy::current()->id)->where('action', 'notice.announced')->whereIn('model_id', $ids)->pluck('model_id');
        $new = $ids->diff($told);
        foreach ($new as $id) $this->queue($id);
        return $new->count();
    }

    public function announce(int $id): void
    {
        $n = Notice::find($id);
        if (!$n || !$this->due($n) || !app(ModuleGate::class)->allows(Tenancy::current(), 'notices')) return;
        $ids = $this->audience->recipients($n);
        // the admins see every notice; one for everyone is told to them too
        if ($n->target === 'all' && !$n->program_id && !$n->batch_id) $ids = array_merge($ids, User::inTenant()->where('role', 'admin')->pluck('id')->all());
        // a staff member has no notice page of their own, so the bell carries (nearly) the whole text for them
        $staff = User::inTenant()->whereIn('id', $ids)->where('role', 'institution_staff')->pluck('id')->all();
        foreach ([[array_diff($ids, $staff), 300], [$staff, 3000]] as [$people, $length]) {
            $this->bell->tell(array_values($people), 'notice_new', 'bell.notice', ['title' => $n->title, 'content' => Str::limit(trim($n->content), $length)], ['notice_id' => $n->id], "notice:{$n->id}");
        }
        if (!AuditLog::where('institution_id', $n->institution_id)->where('action', 'notice.announced')->where('model_id', $n->id)->exists()) {
            // a queued job has nobody signed in: the row carries the notice's author, or an admin for an old notice without one
            AuditLog::record('notice.announced', $n, [], $n->created_by ?? User::inTenant()->where('role', 'admin')->min('id'));
        }
    }

    private function due(Notice $n): bool
    {
        return $n->published_at && $n->published_at->lte(now()) && $n->published_at->gt(now()->subDays(self::DAYS));
    }

    private function queue(int $id): void
    {
        AnnounceNoticeJob::dispatch($id, (int) Tenancy::current()->id)->afterCommit();
    }
}
