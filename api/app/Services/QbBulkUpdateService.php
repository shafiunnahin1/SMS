<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Http\Controllers\QuestionBank\QbMediaController;
use App\Models\{AuditLog, QbImportBatch, QbImportRecord, QbMedia, QbQuestion, QbQuestionOccurrence, QbQuestionRevision, User};
use App\Support\{QbPictureMarks, QbRichText, QbSource};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

// D391: questions already in the bank, updated from a file. The id is the only key; no question is made here and no status changes.
// An uploaded file waits on the private disk (its questions as JSON, and the pictures they name); every look compares it with the bank
// as it is now, so nothing about the questions is kept twice. Only the rows that change are written, in place: what the file does not
// have is never read back and written again.
class QbBulkUpdateService
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
    private const DIR = 'platform/qb-updates';
    private const PICTURE = '/data-qmx-media=\\\\?["\']?(\d{1,10})/';
    private const KEEP_DAYS = 7;
    private const TEXT_MAX = 20000;                                     // as QbQuestionRequest
    private const PICTURES_MAX = 10;                                    // as QbQuestionRequest's media_ids: with more, the editor could not save the question
    private const SHOWN_PICTURE = 900000000;                            // a picture not in the bank yet gets a number no qb_media row has
    /** what the downloaded list says about a question; read to check that the id is the right one, or not at all */
    private const TOLD = ['file', 'file_index', 'record_index', 'type', 'status', 'question_text', 'labels'];
    private const FIELDS = ['stimulus', 'answers', 'correct', 'explanation', 'sources'];
    private const WITH = ['type', 'options', 'creativeParts', 'stimuli', 'occurrences', 'media'];

    public function __construct(private QbImportPictures $zips, private QbQuestionWriter $writer) {}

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

    /** QBUP.2: a JSON file, or a ZIP of JSON files and images/ -> the uuid it waits under */
    public function store(User $user, UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $zipped = strtolower($file->getClientOriginalExtension()) === 'zip';
        $found = $zipped ? $this->zips->inspect($path) : ['records' => [['name' => $file->getClientOriginalName()]], 'pictures' => []];
        $zip = $zipped ? $this->zips->open($path) : null;
        $records = [];
        foreach ($found['records'] as $r) {
            if ($zipped && $r['ext'] !== 'json') throw new BusinessException('only JSON', 'qb_update_json_only', 422);
            array_push($records, ...$this->questionsOf($zip ? $this->zips->entry($zip, $r) : (string) file_get_contents($path), $r['name']));
        }
        if ($records === []) throw new BusinessException('no question in the file', 'qb_import_empty', 422);
        if (count($records) > (int) config('qb_import.max_records')) throw new BusinessException('too many questions', 'qb_import_too_many', 422);

        $this->sweep();
        $uuid = (string) Str::uuid7();                                  // its time says when it may be thrown away
        $named = [];
        foreach ($records as $raw) foreach ($this->texts($raw) as $text) foreach (QbPictureMarks::named(['explanation_text' => $text]) as $n) $named[QbPictureMarks::key($n['name'])] = true;
        $pictures = [];
        foreach ($found['pictures'] as $n => $p) {
            if (!isset($named[$p['key']])) continue;
            $one = ['no' => self::SHOWN_PICTURE + $n, 'name' => $p['name'], 'problem' => null];
            if ($p['bytes'] > (int) config('qb_import.max_picture_kb') * 1024) {
                $one['problem'] = 'size';
            } else {
                $bytes = $this->zips->entry($zip, $p);
                $mime = (@getimagesizefromstring($bytes) ?: [])['mime'] ?? '';                  // by content: the name proves nothing
                if (!$ext = QbImportPictures::MIMES[$mime] ?? null) $one['problem'] = 'type';
                else {
                    $one += ['file' => hash('sha256', $bytes) . '.' . $ext, 'mime' => $mime, 'bytes' => $p['bytes']];
                    $this->keep("{$uuid}/images/{$one['file']}", $bytes);
                }
            }
            $pictures[$p['key']] = $one;
        }
        $zip?->close();
        $this->keep("{$uuid}/update.json", json_encode(['name' => mb_substr($file->getClientOriginalName(), 0, 200), 'questions' => $records, 'pictures' => $pictures], self::JSON));
        return $uuid;
    }

    /** every question of the file against the bank as it is now, without the texts (they come page by page: compare()) */
    public function overview(string $uuid): array
    {
        $plan = $this->plan($uuid);
        $rows = [];
        $this->each($plan, null, function (int $i, mixed $raw, ?QbQuestion $q, array $look) use (&$rows) {
            $rows[] = ['row' => $i, 'id' => $this->idOf($raw), 'type' => $q?->type?->slug, 'status' => $q?->status, 'text' => $q ? Str::limit(QbRichText::plain($q->question_text) ?? '', 90) : null,
                'state' => $look['errors'] ? 'error' : ($look['changes'] ? 'change' : 'same'), 'errors' => $look['errors'], 'fields' => array_values(array_unique(array_column($look['changes'], 'field'))),
                'filled' => in_array(true, array_column($look['changes'], 'filled'), true), 'other_text' => $look['other_text'], 'seen' => $look['seen']];
        });
        return ['id' => $uuid, 'name' => $plan['name'], 'questions' => $rows];
    }

    /** the old and the new value of each changed field of some rows of the file, with links to their pictures */
    public function compare(string $uuid, array $rows): array
    {
        $plan = $this->plan($uuid);
        $out = [];
        $this->each($plan, $rows, function (int $i, mixed $raw, ?QbQuestion $q, array $look) use (&$out, $uuid, $plan) {
            $new = [];
            foreach (array_column($look['changes'], 'new') as $text) if (is_string($text)) foreach (QbPictureMarks::named(['explanation_text' => $text]) as $n) {
                $p = $plan['pictures'][$key = QbPictureMarks::key($n['name'])] ?? null;
                if ($p && !$p['problem']) $new[$key] = ['id' => $p['no'], 'key' => $key, 'name' => $p['name'],
                    'url' => Storage::disk('private')->temporaryUrl(self::DIR . "/{$uuid}/images/{$p['file']}", now()->addMinutes(10))];
            }
            $ids = $this->pictureIds(json_encode($look['changes'], self::JSON));
            $out[] = ['row' => $i, 'question_text' => $q?->question_text, 'changes' => array_map(fn ($c) => array_diff_key($c, ['write' => 1]), $look['changes']), 'pictures' => array_values($new),
                'media' => $q ? $q->media->concat($ids ? QbMedia::whereIn('id', $ids)->get() : [])->unique('id')->map(fn ($m) => QbMediaController::view($m))->values()->all() : []];
        });
        return $out;
    }

    /**
     * The chosen rows, each question in its own transaction: one that cannot be written says why and leaves the others alone.
     *
     * @param  list<array{row: int, seen: string}> $chosen `seen` = the state of the question the person looked at
     * @return list<array{row: int, result: string}> done | same | changed | published | error
     */
    public function apply(string $uuid, array $chosen, bool $published, User $user): array
    {
        $plan = $this->plan($uuid);
        $twice = $this->repeated($plan['questions']);
        $out = [];
        foreach ($chosen as $c) {
            $raw = $plan['questions'][$c['row']] ?? null;
            $id = $this->idOf($raw);
            $out[] = ['row' => $c['row'], 'result' => $id === null || isset($twice[$id]) ? 'error' : DB::transaction(function () use ($uuid, $plan, $raw, $id, $c, $published, $user) {
                $q = QbQuestion::whereKey($id)->lockForUpdate()->first()?->load(self::WITH);
                if (!$q) return 'error';
                $look = $this->look($raw, $q, $this->sourceTypes([$id]), $plan['pictures'], $this->inBank($plan['pictures']));
                if ($look['errors']) return 'error';
                if (!$look['changes']) return 'same';
                if ($look['seen'] !== $c['seen']) return 'changed';
                if ($q->status === 'published' && !$published) return 'published';
                $this->write($uuid, $plan, $q, $look['changes'], $user);
                return 'done';
            })];
        }
        return $out;
    }

    private function write(string $uuid, array $plan, QbQuestion $q, array $changes, User $user): void
    {
        $this->writer->keepOld($q, $user);                              // the state before, when no revision has it yet
        $before = $this->pictureIds($this->allTexts($q));
        foreach ($changes as $c) {
            $value = is_string($c['new']) && $c['field'] !== 'source' ? $this->placed($uuid, $plan['pictures'], $c['new'], $user) : $c['new'];
            [$target, $key] = $c['write'];
            match ($target) {
                'question' => $q->update([$key => $value]),
                'part' => $q->creativeParts->firstWhere('id', $key)->update(['answer_text' => $value]),
                'stimulus' => $key ? $q->stimuli->firstWhere('id', $key)->update(['content_text' => $value])
                    : $q->stimuli()->create(['label' => 'stimulus', 'content_text' => $value, 'sort_order' => 0]),
                'options' => $q->options->each(fn ($o) => $o->update(['is_correct' => in_array($o->label, $value, true)])),
                'source' => $q->occurrences->firstWhere('id', $key)->update(['note' => $value]),
            };
        }
        $q->refresh();
        // a picture the new texts show is linked; one that only the replaced text showed is not linked any more
        $after = $this->pictureIds($this->allTexts($q));
        $linked = $q->media()->pluck('qb_media.id')->all();
        $want = array_values(array_unique([...array_diff($linked, array_diff($before, $after)), ...$after]));
        if (array_diff($want, $linked) || array_diff($linked, $want)) $q->media()->sync(QbMedia::whereIn('id', $want)->pluck('id')->all());
        $q->touch();
        $this->writer->revision($q, $user);
        AuditLog::record('qb.question.updated_from_file', $q, ['file' => $plan['name'], 'update' => $uuid, 'fields' => array_values(array_unique(array_column($changes, 'field'))), 'status' => $q->status], $user->id);
    }

    /** $rows = null: all. The questions are read 500 at a time; $fn(position, raw record, question or null, look()) */
    private function each(array $plan, ?array $rows, callable $fn): void
    {
        $twice = $this->repeated($plan['questions']);
        $bank = $this->inBank($plan['pictures']);
        $wanted = $rows === null ? $plan['questions'] : array_intersect_key($plan['questions'], array_flip($rows));
        foreach (array_chunk($wanted, 500, true) as $chunk) {
            $ids = array_values(array_filter(array_map($this->idOf(...), $chunk)));
            $questions = QbQuestion::with(self::WITH)->whereIn('id', $ids)->get()->keyBy('id');
            $types = $this->sourceTypes($ids);
            foreach ($chunk as $i => $raw) {
                $id = $this->idOf($raw);
                $q = $id === null ? null : $questions->get($id);
                $error = $id === null ? ['code' => 'no_id'] : (isset($twice[$id]) ? ['code' => 'repeated_id'] : ($q ? null : ['code' => 'unknown_id']));
                $fn($i, $raw, $q, $error ? ['errors' => [$error], 'changes' => [], 'other_text' => false, 'seen' => null] : $this->look($raw, $q, $types, $plan['pictures'], $bank));
            }
        }
    }

    /**
     * One record of the file against its question. A field that is absent, null or empty is not touched. A text is compared as it would be
     * stored: cleaned, and with the pictures the bank already has in place of their names - so a file that was written once has no change left.
     *
     * @return array{errors: list<array>, changes: list<array>, other_text: bool, seen: string}
     */
    private function look(array $raw, QbQuestion $q, array $types, array $pictures, array $bank): array
    {
        $errors = [];
        $changes = [];
        $err = function (string $code, array $with = []) use (&$errors) { $errors[] = ['code' => $code] + $with; };
        foreach (array_diff(array_keys($raw), ['id'], self::TOLD, self::FIELDS) as $key) $err('unknown_field', ['name' => (string) $key]);
        $text = function (mixed $new, ?string $old, string $field, ?string $label, array $write) use (&$changes, $err, $pictures, $bank, $q) {
            if ($new === null || $new === '') return;
            $at = ['field' => $field, 'label' => $label];
            if (!is_string($new)) { $err('not_text', $at); return; }
            $new = trim(str_replace("\r\n", "\n", $new));
            if ($new === '') return;
            if (mb_strlen($new) > self::TEXT_MAX) { $err('too_long', $at); return; }
            foreach (QbPictureMarks::named(['explanation_text' => $new]) as $n) {
                $p = $n['name'] === '' ? null : ($pictures[QbPictureMarks::key($n['name'])] ?? null);
                if ($n['name'] === '') $err('picture_mark', $at);
                elseif (!$p) $err('picture_missing', $at + ['name' => $n['name']]);
                elseif ($p['problem']) $err('picture_' . $p['problem'], $at + ['name' => $n['name']]);
            }
            $foreign = array_diff($this->pictureIds($new), $q->media->pluck('id')->all());
            if ($foreign && QbMedia::whereIn('id', $foreign)->count() < count($foreign)) $err('picture_id', $at);
            $new = QbRichText::clean($this->marked($new, fn ($key) => $bank[$pictures[$key]['file'] ?? ''] ?? null));
            if ($new !== (string) $old) $changes[] = $at + ['old' => $old, 'new' => $new, 'filled' => trim((string) $old) !== '', 'write' => $write];
        };
        $structure = $q->type?->ui_config['structure'] ?? null;
        $family = $structure ? null : $q->type?->family;

        if (filled($raw['stimulus'] ?? null)) {
            if ($family === 'creative') $text($raw['stimulus'], $q->question_text, 'stimulus', null, ['question', 'question_text']);
            elseif (!in_array($structure, ['passage', 'passage_mcq'], true)) $err('no_stimulus');
            elseif ($q->stimuli->count() > 1) $err('many_stimuli');
            else $text($raw['stimulus'], $q->stimuli->first()?->content_text, 'stimulus', null, ['stimulus', $q->stimuli->first()?->id]);
        }
        if (filled($raw['answers'] ?? null)) {
            if ($family !== 'creative') $err('no_parts');
            elseif (!is_array($raw['answers']) || array_is_list($raw['answers'])) $err('answers_shape');
            else foreach ($raw['answers'] as $label => $answer) {
                $part = $q->creativeParts->first(fn ($p) => trim($p->part_label) === trim((string) $label));
                if (!$part) $err('unknown_part', ['name' => (string) $label]);
                else $text($answer, $part->answer_text, 'answer', $part->part_label, ['part', $part->id]);
            }
        }
        if (filled($raw['correct'] ?? null)) {
            $labels = is_array($raw['correct']) ? $raw['correct'] : [$raw['correct']];
            $have = $q->options->pluck('label')->all();
            if (!in_array($family, ['mcq', 'true_false'], true) || $have === []) $err('no_options');
            elseif (array_filter($labels, fn ($l) => !is_string($l))) $err('unknown_option', ['name' => json_encode($raw['correct'], self::JSON)]);
            elseif ($wrong = array_diff($labels = array_values(array_unique(array_map('trim', $labels))), $have)) $err('unknown_option', ['name' => implode(', ', $wrong)]);
            elseif ($family === 'true_false' && count($labels) !== 1) $err('one_option');
            else {
                $old = $q->options->where('is_correct', true)->pluck('label')->values()->all();
                $new = array_values(array_intersect($have, $labels));
                if ($old !== $new) $changes[] = ['field' => 'correct', 'label' => null, 'old' => $old, 'new' => $new, 'filled' => $old !== [], 'write' => ['options', null],
                    'options' => $q->options->map(fn ($o) => $o->only(['label', 'content_text']))->values()->all()];
            }
        }
        $text($raw['explanation'] ?? null, $q->explanation_text, 'explanation', null, ['question', 'explanation_text']);
        if (filled($raw['sources'] ?? null)) {
            if (!is_array($raw['sources']) || !array_is_list($raw['sources']) || count($raw['sources']) !== $q->occurrences->count()) $err('sources_count', ['n' => $q->occurrences->count()]);
            else foreach ($q->occurrences->values() as $i => $o) {
                $new = is_array($raw['sources'][$i]) ? ($raw['sources'][$i]['type'] ?? null) : $raw['sources'][$i];
                if (blank($new)) continue;
                if (!in_array($new, QbSource::TYPES, true)) { $err('source_type', ['name' => is_scalar($new) ? (string) $new : '']); continue; }
                // the note holds the type (D384 (1)); a type the server works out from the row stays worked out
                // "other" with no words of its own is what an import writes when it does not know: nothing is lost with it
                $words = in_array(mb_strtolower(trim((string) $o->note)), QbSource::TYPES, true) ? null : $o->note;
                if ($new !== $types[$o->id]) $changes[] = ['field' => 'source', 'label' => (string) ($i + 1), 'old' => $types[$o->id], 'new' => $new, 'filled' => filled($words) || $types[$o->id] !== 'other', 'write' => ['source', $o->id],
                    'note' => $words, 'place' => collect($o->only(['board', 'institution_name', 'exam_type', 'year']))->filter()->implode(' · ')];
            }
        }
        if (($n = $this->picturesAfter($q, $changes, $pictures)) > max(self::PICTURES_MAX, $q->media->count())) $err('too_many_pictures', ['n' => $n]);
        $told = $raw['question_text'] ?? null;
        return ['errors' => $errors, 'changes' => $errors ? [] : $changes, 'seen' => $this->state($q),
            'other_text' => (is_string($told) && trim($told) !== '' && $this->plain($told) !== $this->plain($q->question_text)) || (is_string($raw['type'] ?? null) && $raw['type'] !== '' && $raw['type'] !== $q->type?->slug)];
    }

    /** how many pictures write() would leave linked to the question; 0 when the new texts show none */
    private function picturesAfter(QbQuestion $q, array $changes, array $pictures): int
    {
        $texts = array_filter($changes, fn ($c) => $c['field'] !== 'source' && is_string($c['new']));
        $new = implode("\n", array_column($texts, 'new'));
        $files = array_filter(array_map(fn ($n) => $pictures[QbPictureMarks::key($n['name'])]['file'] ?? null, QbPictureMarks::named(['explanation_text' => $new])));   // not in the bank yet; one file = one picture
        if (!$files && !$this->pictureIds($new)) return 0;
        $shown = fn (string $text) => preg_match_all(self::PICTURE, $text, $m) ? array_count_values(array_map('intval', $m[1])) : [];
        $all = $shown($this->allTexts($q));
        $replaced = $shown(implode("\n", array_filter(array_column($texts, 'old'), 'is_string')));
        $added = $this->pictureIds($new);
        $gone = array_filter(array_keys($all), fn ($id) => $all[$id] <= ($replaced[$id] ?? 0) && !in_array($id, $added, true));
        return count(array_unique([...array_diff($q->media->pluck('id')->all(), $gone), ...$added, ...array_diff(array_keys($all), $gone)])) + count(array_unique($files));
    }

    /** what the person looked at: any later change of these makes the row ask for a new look */
    private function state(QbQuestion $q): string
    {
        return sha1(json_encode([$q->status, $q->question_text, $q->explanation_text, $q->options->map->only(['id', 'label', 'content_text', 'is_correct']), $q->creativeParts->map->only(['id', 'part_label', 'question_text', 'answer_text']),
            $q->stimuli->map->only(['id', 'content_text']), $q->occurrences->map->only(['id', 'board', 'institution_name', 'exam_type', 'year', 'note'])], self::JSON));
    }

    private function plain(?string $text): string
    {
        return preg_replace('/\s+/u', '', QbRichText::plain($text) ?? '');
    }

    /** the picture names of a text -> the editor's own picture mark; $id(key) null leaves the name as it is */
    private function marked(string $text, callable $id): string
    {
        return preg_replace_callback(QbPictureMarks::MARK, fn ($m) => ($n = $id(QbPictureMarks::key($m[1]))) ? '<img data-qmx-media="' . $n . '" data-qmx-width="100" data-qmx-align="center">' : $m[0], $text);
    }

    /** the same picture is one row of the bank, however often and under whatever name it is uploaded: its path is its content */
    private function placed(string $uuid, array $pictures, string $text, User $user): string
    {
        return $this->marked($text, function (string $key) use ($uuid, $pictures, $user) {
            $p = $pictures[$key];
            $path = $this->bankPath($p['file']);
            if ($m = QbMedia::where('path', $path)->first()) return $m->id;
            if (!Storage::disk('private')->copy(self::DIR . "/{$uuid}/images/{$p['file']}", $path)) throw new \RuntimeException('a picture of the update could not be copied');
            return QbMedia::create(['path' => $path, 'mime' => $p['mime'], 'size_bytes' => $p['bytes'], 'uploaded_by' => $user->id])->id;
        });
    }

    /** @return array<string, int> file name of a picture -> its qb_media id, for those already in the bank */
    private function inBank(array $pictures): array
    {
        $files = array_values(array_unique(array_filter(array_column($pictures, 'file'))));
        return $files === [] ? [] : QbMedia::whereIn('path', array_map($this->bankPath(...), $files))->pluck('id', 'path')->mapWithKeys(fn ($id, $path) => [basename($path) => $id])->all();
    }

    private function bankPath(string $file): string
    {
        return 'platform/qb/content/' . $file;
    }

    /** @return list<int> the bank's pictures a text shows */
    private function pictureIds(string $text): array
    {
        preg_match_all(self::PICTURE, $text, $m);
        return array_values(array_unique(array_map('intval', $m[1])));
    }

    private function allTexts(QbQuestion $q): string
    {
        return json_encode([$q->question_text, $q->answer_text, $q->explanation_text, $this->writer->parts($q)], self::JSON);
    }

    /** @return list<string> every text of a record that may name a picture */
    private function texts(mixed $raw): array
    {
        if (!is_array($raw)) return [];
        return array_filter([$raw['stimulus'] ?? null, $raw['explanation'] ?? null, ...(is_array($raw['answers'] ?? null) ? array_values($raw['answers']) : [])], 'is_string');
    }

    private function idOf(mixed $raw): ?int
    {
        $id = is_array($raw) ? ($raw['id'] ?? null) : null;
        return (is_int($id) || (is_string($id) && ctype_digit($id) && strlen($id) < 19)) && (int) $id > 0 ? (int) $id : null;
    }

    /** @return array<int, true> the ids that stand in the file more than once */
    private function repeated(array $records): array
    {
        $count = array_count_values(array_filter(array_map($this->idOf(...), $records)));
        return array_map(fn () => true, array_filter($count, fn ($n) => $n > 1));
    }

    private function questionsOf(string $bytes, string $name): array
    {
        try {
            $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $bytes), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BusinessException('not JSON', 'qb_update_bad_json', 422, ['name' => $name]);
        }
        $list = is_array($data) && !array_is_list($data) ? ($data['questions'] ?? null) : $data;
        if (!is_array($list) || !array_is_list($list)) throw new BusinessException('no "questions" list', 'qb_import_shape', 422);
        return $list;
    }

    private function plan(string $uuid): array
    {
        $file = self::DIR . "/{$uuid}/update.json";
        $json = Storage::disk('private')->exists($file) ? Storage::disk('private')->get($file) : null;
        if (!$json) throw new BusinessException('the uploaded file is no longer there', 'qb_update_gone', 404);
        return json_decode($json, true, 72, JSON_THROW_ON_ERROR);
    }

    private function keep(string $file, string $bytes): void
    {
        if (!Storage::disk('private')->put(self::DIR . '/' . $file, $bytes)) throw new \RuntimeException('the update file could not be stored');
    }

    /** uploads older than a week go: what was written from them is in the bank, its revisions and the audit */
    private function sweep(): void
    {
        $old = now()->subDays(self::KEEP_DAYS)->getTimestampMs();
        foreach (Storage::disk('private')->directories(self::DIR) as $dir) {
            $uuid = basename($dir);
            if (Str::isUuid($uuid) && hexdec(substr(str_replace('-', '', $uuid), 0, 12)) < $old) Storage::disk('private')->deleteDirectory($dir);
        }
    }

    /** @return array<int, string> source row id -> the type the students' check takes it for (D384 (1)) */
    private function sourceTypes(array $questionIds): array
    {
        return QbQuestionOccurrence::whereIn('qb_question_id', $questionIds)->toBase()->selectRaw('id, ' . QbSource::typeSql() . ' as source_type')->pluck('source_type', 'id')->all();
    }
}
