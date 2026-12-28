<?php

namespace App\Jobs;

use App\Models\Exam;
use App\Services\Notifications\{Announcer, Bell};
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 PUSH.3 (part 2): the routine of an exam is ready (every subject has its date) or has changed. It runs when the ten minutes of
// typing are over: an exam deleted or a routine taken back by then tells nobody, and all saves of those minutes are one message.
class AnnounceExamRoutineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    /** @param 'published'|'changed' $what */
    public function __construct(public int $examId, public string $what, public int $slot, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(Bell $bell, Announcer $announcer): void
    {
        $exam = Exam::find($this->examId);
        if (!$exam || $exam->status === 'published' || $announcer->examRoutine($exam) === null) return;
        $bell->tell($announcer->families($announcer->examStudents($exam)), 'exam_routine', "bell.exam_routine_{$this->what}", ['exam' => $exam->name], ['exam_id' => $exam->id], "exam-routine:{$exam->id}:{$this->slot}");
    }
}
