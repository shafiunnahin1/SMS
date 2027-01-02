<?php

namespace App\Console\Commands;

use App\Http\Controllers\OnlineQuiz\OnlineExamProctorController;
use App\Models\{ExamAttemptRecording, OnlineExam};
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

// D247 (16): online-exam camera recordings are personal data - deleted 30 days after the exam ends in every institution (module on or off)
class PurgeExamRecordings extends Command
{
    protected $signature = 'online-exams:purge-recordings';
    protected $description = 'Delete online-exam camera recordings 30 days after the exam ends';

    public function handle(): int
    {
        $n = 0;
        Tenancy::each(function () use (&$n) {
            $exams = OnlineExam::where('end_time', '<', now()->subDays(OnlineExamProctorController::KEEP_DAYS))->where('proctor_mode', '!=', 'none')->pluck('id');
            if ($exams->isEmpty()) return;
            ExamAttemptRecording::whereHas('attempt', fn ($q) => $q->whereIn('online_exam_id', $exams))->each(function ($r) use (&$n) {
                Storage::disk('private')->delete($r->path);
                $r->delete();
                $n++;
            });
        });
        $this->info("purged {$n}");
        return self::SUCCESS;
    }
}
