<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\QbImportBatch;
use App\Models\QbImportRecord;
use App\Models\QbMedia;
use App\Support\QbPictureMarks;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

// D373 (QBZ.1): a question import as one ZIP - its .json/.toon files and their pictures. The ZIP is read from the disk entry by entry,
// never whole in memory, and nothing in it is written under a name it chose: files get our own numbers. The pictures wait in the
// import's private folder (pictures.json says which is which); one enters qb_media only when a question that shows it is sent.
class QbImportPictures
{
    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const PICTURE_NAMES = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'avif', 'jfif'];
    private const ARCHIVES = ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'];
    private const LIST_MAX = 1000;

    /** @var array<string, array<string, array>> batch uuid -> its pictures by key */
    private array $loaded = [];

    /**
     * What the ZIP holds, from its table of contents only. A ZIP that must not be opened is refused here, before anything is kept.
     *
     * @return array{records: list<array>, pictures: list<array>, ignored: list<string>}
     */
    public function inspect(string $path): array
    {
        $zip = $this->open($path);
        try {
            if ($zip->numFiles > (int) config('qb_import.max_zip_entries')) $this->refuse('qb_zip_too_many_entries', ['max' => config('qb_import.max_zip_entries')]);
            $out = ['records' => [], 'pictures' => [], 'ignored' => []];
            $keys = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $s = $zip->statIndex($i);
                if ($s === false) $this->refuse('qb_zip_broken');
                $name = str_replace('\\', '/', $s['name']);              // old Windows tools write backslashes
                if (str_starts_with($name, '/') || preg_match('/^[a-z]:|[\x00-\x1f]/i', $name) || in_array('..', explode('/', $name), true)) $this->refuse('qb_zip_unsafe');
                if (str_ends_with($name, '/')) continue;
                if (($s['encryption_method'] ?? 0) !== 0) $this->refuse('qb_zip_password');
                $total += $s['size'];
                if ($total > (int) config('qb_import.max_unzipped_mb') * 1048576) $this->refuse('qb_zip_too_big_open', ['max' => config('qb_import.max_unzipped_mb')]);
                $base = basename($name);
                if (str_starts_with($name, '__MACOSX/') || str_starts_with($base, '.') || in_array(strtolower($base), ['thumbs.db', 'desktop.ini'], true)) continue;
                $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                $row = ['index' => $i, 'name' => mb_substr($base, 0, 200), 'bytes' => $s['size'], 'ext' => $ext];
                if (in_array($ext, self::ARCHIVES, true)) $this->refuse('qb_zip_nested', ['name' => $row['name']]);
                if (in_array($ext, ['json', 'toon'], true)) {
                    if ($s['size'] > (int) config('qb_import.max_file_kb') * 1024) $this->refuse('qb_zip_record_too_big', ['name' => $row['name'], 'max' => intdiv((int) config('qb_import.max_file_kb'), 1024)]);
                    $out['records'][] = $row;
                } elseif (in_array($ext, self::PICTURE_NAMES, true)) {
                    $key = QbPictureMarks::key($base);
                    if (isset($keys[$key])) $this->refuse('qb_zip_same_name', ['name' => $row['name']]);
                    $keys[$key] = true;
                    $out['pictures'][] = $row + ['key' => $key];
                } else {
                    $out['ignored'][] = $row['name'];
                }
            }
        } finally {
            $zip->close();
        }
        if ($out['records'] === []) $this->refuse('qb_zip_no_questions');
        if (count($out['records']) > ($max = (int) config('qb_import.max_files'))) $this->refuse('qb_import_too_many_files', ['max' => $max]);
        if (count($out['pictures']) > ($max = (int) config('qb_import.max_pictures'))) $this->refuse('qb_zip_too_many_pictures', ['max' => $max]);
        return $out;
    }

    /** in the queue: the question files and the good pictures out of the ZIP, then the list of them; the ZIP itself is not kept after that */
    public function extract(QbImportBatch $batch): void
    {
        $disk = Storage::disk('private');
        if ($disk->exists($this->dir($batch) . '/pictures.json')) return;
        $source = tempnam(sys_get_temp_dir(), 'qbz');
        try {
            $this->fetch($batch, $source);
            $found = $this->inspect($source);
            $zip = $this->open($source);
            foreach ($found['records'] as $n => $r) {
                $this->keep($batch, "{$n}.{$r['ext']}", $this->entry($zip, $r));
            }
            $list = [];
            foreach ($found['pictures'] as $n => $p) {
                $one = ['id' => $n + 1, 'key' => $p['key'], 'name' => $p['name'], 'bytes' => $p['bytes'], 'mime' => null, 'file' => null, 'problem' => null];
                if ($p['bytes'] > (int) config('qb_import.max_picture_kb') * 1024) {
                    $one['problem'] = 'size';
                } else {
                    $bytes = $this->entry($zip, $p);
                    $mime = (@getimagesizefromstring($bytes) ?: [])['mime'] ?? null;      // by content: the name proves nothing
                    if (!isset(self::MIMES[$mime ?? ''])) $one['problem'] = 'type';
                    else {
                        $one = ['mime' => $mime, 'file' => ($n + 1) . '.' . self::MIMES[$mime]] + $one;
                        $this->keep($batch, 'images/' . $one['file'], $bytes);
                    }
                }
                $list[] = $one;
            }
            $zip->close();
            $this->keep($batch, 'pictures.json', json_encode(['pictures' => $list, 'ignored' => array_slice($found['ignored'], 0, 100)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $disk->delete($this->dir($batch) . '/source.zip');
        } finally {
            @unlink($source);
        }
        unset($this->loaded[$batch->uuid]);
    }

    /** the pictures a question names against those the import has: [{path, message, code, name}] (the page says `code` in the reader's language) */
    public function errors(QbImportBatch $batch, array $payload): array
    {
        $errors = [];
        $names = [];
        $say = function (string $path, string $code, string $message, string $name = '') use (&$errors) { $errors["{$code}|{$name}"] ??= ['path' => $path, 'message' => $message, 'code' => $code, 'name' => $name]; };
        foreach (QbPictureMarks::named($payload) as $n) {
            if ($n['name'] === '') { $say($n['path'], 'picture_mark', 'a picture is written as [[image:name.png]]'); continue; }
            if (!$n['allowed']) { $say($n['path'], 'picture_place', 'a picture cannot stand here', $n['name']); continue; }
            $key = QbPictureMarks::key($n['name']);
            $names[$key] = true;
            $p = $this->all($batch)[$key] ?? null;
            if (!$p) $say($n['path'], 'picture_missing', "the import has no picture \"{$n['name']}\"", $n['name']);
            elseif ($p['problem']) $say($n['path'], 'picture_' . $p['problem'], "the picture \"{$p['name']}\" was refused: " . ($p['problem'] === 'size' ? 'it is too big' : 'it is not a jpg, png, webp or gif'), $p['name']);
        }
        if (count($names) > ($max = (int) config('qb_import.max_pictures_per_question'))) $say('question_text', 'picture_many', "at most {$max} pictures in a question");
        return array_values($errors);
    }

    /** the pictures of one staged question for the review page: a number, the name and a 10-minute private link */
    public function shown(QbImportBatch $batch, array $payload): array
    {
        if ($batch->format !== 'zip') return [];
        $out = [];
        foreach (QbPictureMarks::named($payload) as $n) {
            $p = $this->all($batch)[QbPictureMarks::key($n['name'])] ?? null;
            if ($p && !$p['problem']) $out[$p['id']] = ['id' => $p['id'], 'key' => $p['key'], 'name' => $p['name'],
                'url' => Storage::disk('private')->temporaryUrl($this->dir($batch) . '/images/' . $p['file'], now()->addMinutes(10))];
        }
        return array_values($out);
    }

    /** the lists above the review: named but missing (with the questions that name them), refused, and named by nobody */
    public function summary(QbImportBatch $batch): ?array
    {
        if ($batch->format !== 'zip' || $batch->status !== 'ready') return null;
        $all = $this->all($batch);
        $used = [];
        $missing = [];
        $many = count($batch->files) > 1;
        QbImportRecord::where('qb_import_batch_id', $batch->id)->where('payload', 'like', '%[[%')->select(['id', 'file_index', 'record_index', 'payload'])
            ->chunkById(500, function ($rows) use ($all, $batch, $many, &$used, &$missing) {
                foreach ($rows as $r) foreach (QbPictureMarks::named($r->payload ?? []) as $n) {
                    if ($n['name'] === '') continue;
                    $key = QbPictureMarks::key($n['name']);
                    if (isset($all[$key])) { $used[$key] = true; continue; }
                    $missing[$key] ??= ['name' => $n['name'], 'questions' => []];
                    $where = ['record' => $r->record_index + 1] + ($many ? ['file' => $batch->files[$r->file_index]['name'] ?? ''] : []);
                    if (count($missing[$key]['questions']) < 20 && !in_array($where, $missing[$key]['questions'], true)) $missing[$key]['questions'][] = $where;
                }
            });
        $good = array_filter($all, fn ($p) => !$p['problem']);
        return ['total' => count($all), 'used' => count(array_intersect_key($good, $used)),
            'missing' => array_slice(array_values($missing), 0, self::LIST_MAX),
            'refused' => array_values(array_map(fn ($p) => ['name' => $p['name'], 'reason' => $p['problem']], array_filter($all, fn ($p) => $p['problem']))),
            'unused' => array_values(array_map(fn ($p) => $p['name'], array_diff_key($good, $used))),
            'ignored' => $this->index($batch)['ignored']];
    }

    /**
     * Inside the transaction that saves the question: each named picture gets its row in qb_media (once in an import, whoever asks first)
     * and its name in the texts becomes the editor's own picture mark.
     */
    public function place(QbImportBatch $batch, array $body): array
    {
        $named = QbPictureMarks::named($body);
        if ($named === []) return $body;
        QbImportBatch::whereKey($batch->id)->lockForUpdate()->first();   // two senders of one import: the second finds the first one's picture
        $disk = Storage::disk('private');
        $ids = [];
        foreach ($named as $n) {
            $key = QbPictureMarks::key($n['name']);
            if (isset($ids[$key])) continue;
            $p = $this->all($batch)[$key];                               // errors() let the question through, so it is there
            $path = 'platform/qb/' . $batch->created_at->format('Y/m') . "/import-{$batch->uuid}-{$p['file']}";
            $media = QbMedia::where('path', $path)->first();
            if (!$media) {
                if (!$disk->copy($this->dir($batch) . '/images/' . $p['file'], $path)) throw new \RuntimeException('a picture of the import could not be copied');
                $media = QbMedia::create(['path' => $path, 'mime' => $p['mime'], 'size_bytes' => $p['bytes'], 'uploaded_by' => $batch->created_by]);
            }
            $ids[$key] = $media->id;
        }
        $body = QbPictureMarks::walk($body, fn (string $text) => preg_replace_callback(QbPictureMarks::MARK,
            fn ($m) => '<img data-qmx-media="' . $ids[QbPictureMarks::key($m[1])] . '" data-qmx-width="100" data-qmx-align="center">', $text));
        return ['media_ids' => array_values($ids)] + $body;
    }

    /** @return array<string, array> */
    private function all(QbImportBatch $batch): array
    {
        return $this->loaded[$batch->uuid] ??= array_column($this->index($batch)['pictures'], null, 'key');
    }

    private function index(QbImportBatch $batch): array
    {
        $json = $batch->format === 'zip' ? Storage::disk('private')->get($this->dir($batch) . '/pictures.json') : null;
        return $json ? json_decode($json, true, 16, JSON_THROW_ON_ERROR) : ['pictures' => [], 'ignored' => []];
    }

    private function dir(QbImportBatch $batch): string
    {
        return "platform/qb-imports/{$batch->uuid}";
    }

    /** the stored ZIP as a local file, copied in pieces (the private disk may be remote) */
    private function fetch(QbImportBatch $batch, string $to): void
    {
        $in = Storage::disk('private')->readStream($this->dir($batch) . '/source.zip');
        if (!$in) throw new \RuntimeException('the uploaded ZIP is no longer there: upload it again');
        $out = fopen($to, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($out);
        fclose($in);
    }

    private function keep(QbImportBatch $batch, string $file, string $bytes): void
    {
        if (!Storage::disk('private')->put($this->dir($batch) . '/' . $file, $bytes)) throw new \RuntimeException('a file of the ZIP could not be stored');
    }

    /** one entry's bytes; never more than its table entry promised, whatever the packed data unpacks to */
    private function entry(ZipArchive $zip, array $row): string
    {
        $in = $zip->getStreamIndex($row['index']);
        $bytes = $in ? stream_get_contents($in, $row['bytes'] + 1) : false;
        if ($in) fclose($in);
        if ($bytes === false || strlen($bytes) !== $row['bytes']) $this->refuse('qb_zip_broken');
        return $bytes;
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) $this->refuse('qb_zip_broken');
        return $zip;
    }

    private function refuse(string $code, array $with = []): never
    {
        throw new BusinessException(__("errors.{$code}", $with, 'en'), $code, 422, $with);   // the English words stay with a batch that fails in the queue
    }
}
