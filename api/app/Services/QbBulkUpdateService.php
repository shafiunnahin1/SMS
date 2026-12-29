<?php

namespace App\Services;

use App\Models\{QbImportBatch, QbImportRecord, QbQuestion, QbQuestionOccurrence};
use App\Support\QbSource;

// D391: questions already in the bank, updated from a file. The id is the only key; no question is made here and no status changes.
class QbBulkUpdateService
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * QBUP.1: the questions of one import as JSON, in the order of its files. `labels` are the names the answers go by in the update file
     * (the parts of a creative question, the options of an MCQ). A staged record that was never sent has no question and is left out.
     */
    public function download(QbImportBatch $batch, callable $write): void
    {
        $write('{"import":' . json_encode($batch->uuid, self::JSON) . ',"questions":[');
        $first = true;
        QbImportRecord::where('qb_import_batch_id', $batch->id)->whereNotNull('qb_question_id')->select(['id', 'file_index', 'record_index', 'qb_question_id'])
            ->orderBy('file_index')->orderBy('record_index')->chunk(500, function ($records) use ($batch, $write, &$first) {
                $questions = QbQuestion::with(['type', 'options', 'creativeParts', 'occurrences'])->whereIn('id', $records->pluck('qb_question_id'))->get()->keyBy('id');
                $types = $this->sourceTypes($questions->keys()->all());
                foreach ($records as $r) {
                    if (!$q = $questions->get($r->qb_question_id)) continue;
                    $write(($first ? "\n" : ",\n") . json_encode(['id' => $q->id, 'file' => $batch->files[$r->file_index]['name'] ?? '', 'file_index' => $r->file_index,
                        'record_index' => $r->record_index, 'type' => $q->type?->slug, 'status' => $q->status, 'question_text' => $q->question_text,
                        'labels' => $q->creativeParts->pluck('part_label')->merge($q->options->pluck('label'))->all(),
                        'sources' => $q->occurrences->map(fn ($o) => ['type' => $types[$o->id]] + $o->only(['board', 'institution_name', 'exam_type', 'year', 'note']))->all()], self::JSON));
                    $first = false;
                }
            });
        $write("\n]}\n");
    }

    /** @return array<int, string> source row id -> the type the students' check takes it for (D384 (1)) */
    private function sourceTypes(array $questionIds): array
    {
        return QbQuestionOccurrence::whereIn('qb_question_id', $questionIds)->toBase()->selectRaw('id, ' . QbSource::typeSql() . ' as source_type')->pluck('source_type', 'id')->all();
    }
}
