<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\QbImportBatch;
use App\Services\QbBulkUpdateService;
use Symfony\Component\HttpFoundation\StreamedResponse;

// D391: the Super Admin updates questions that are already in the bank from a file, matched by their id only
class QbBulkUpdateController extends Controller
{
    public function __construct(private QbBulkUpdateService $updates) {}

    /** GET /super/qb/updates/imports/{id}/questions.json: every question of one import with its id (QBUP.1) */
    public function questions(string $uuid): StreamedResponse
    {
        $batch = QbImportBatch::where('uuid', $uuid)->firstOrFail();
        return response()->streamDownload(fn () => $this->updates->download($batch, function (string $part) { echo $part; }),
            "questions-{$batch->uuid}.json", ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}
