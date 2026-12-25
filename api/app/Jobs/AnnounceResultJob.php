<?php

namespace App\Jobs;

use App\Models\{Exam, FinalResult, Result, ResultSheet, Student};
use App\Services\Fees\DueBlockService;
use App\Services\Notifications\Bell;
use App\Traits\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

// D365 BELL.1: a published exam result or result sheet is told to each student who has one and to the parents, per child; never a
// mark, and not to a student whose result is held back for dues (D197 AAD.1, as the result SMS). Publishing again tells nobody twice.
class AnnounceResultJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;
    public array $backoff = [30, 120];

    /** @param 'exam'|'sheet' $kind */
    public function __construct(public string $kind, public int $id, int $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    public function handle(Bell $bell, DueBlockService $blocks): void
    {
        $of = $this->kind === 'exam' ? Exam::find($this->id) : ResultSheet::find($this->id);
        if ($of?->status !== 'published') return;
        [$rows, $data] = $this->kind === 'exam' ? [Result::where('exam_id', $of->id), ['exam_id' => $of->id]] : [FinalResult::where('result_sheet_id', $of->id), ['result_sheet_id' => $of->id]];
        foreach (Student::active()->with(['user:id,name', 'parents:id'])->whereIn('id', $rows->distinct()->pluck('student_id'))->get() as $s) {
            if ($blocks->isBlocked($s, 'result')) continue;
            $bell->tell([...array_filter([$s->user_id]), ...$s->parents->modelKeys()], 'result_published', 'bell.result', ['name' => $s->user?->name ?? $s->student_id, 'exam' => $of->name],
                $data + ['student_id' => $s->id], "result:{$this->kind}:{$of->id}:{$s->id}");
        }
    }
}
