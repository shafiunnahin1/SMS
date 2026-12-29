<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\QbImportBatch;
use App\Services\QbBulkUpdateService;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\ValidationException;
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

    /** POST /super/qb/updates {file}: a JSON file, or a ZIP with images/ (QBUP.2). Nothing is written to a question here */
    public function store(Request $request): JsonResponse
    {
        $in = $request->validate(['file' => ['required', 'file', 'extensions:json,zip', 'max:' . (int) config('qb_import.max_zip_kb')]]);
        $max = (int) config('qb_import.max_file_kb');
        if (strtolower($in['file']->getClientOriginalExtension()) === 'json' && $in['file']->getSize() > $max * 1024) {
            throw ValidationException::withMessages(['file' => __('validation.max.file', ['attribute' => 'file', 'max' => $max])]);
        }
        return response()->json(['success' => true, 'data' => ['id' => $this->updates->store($request->user(), $in['file'])]], 201);
    }

    /** GET /super/qb/updates/{id}: every question of the file and what would change in it, against the bank as it is now */
    public function show(string $uuid): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->updates->overview($uuid)]);
    }

    /** GET /super/qb/updates/{id}/questions?rows[]=: the old and the new texts of some of them */
    public function compare(Request $request, string $uuid): JsonResponse
    {
        $in = $request->validate(['rows' => 'required|array|max:50', 'rows.*' => 'integer|min:0|distinct']);
        return response()->json(['success' => true, 'data' => $this->updates->compare($uuid, array_map('intval', $in['rows']))]);
    }

    /** POST /super/qb/updates/{id}/apply {rows: [{row, seen}], published}: writes the chosen ones */
    public function apply(Request $request, string $uuid): JsonResponse
    {
        $in = $request->validate(['rows' => 'required|array|max:50', 'rows.*.row' => 'required|integer|min:0|distinct', 'rows.*.seen' => 'required|string|size:40', 'published' => 'required|boolean']);
        return response()->json(['success' => true, 'data' => $this->updates->apply($uuid, $in['rows'], $request->boolean('published'), $request->user())]);
    }
}
