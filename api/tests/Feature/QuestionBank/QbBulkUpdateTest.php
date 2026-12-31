<?php

namespace Tests\Feature\QuestionBank;

use App\Models\{AuditLog, QbImportBatch, QbImportRecord, QbMedia, QbQuestion, QbQuestionRevision, QbQuestionType, QbSubject, User};
use App\Support\Tenancy;
use Database\Seeders\QbQuestionTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// D391: questions of the bank updated from a file, matched by id only
class QbBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $central;
    private User $super;
    private QbSubject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->central = 'admin.' . config('tenancy.base_domain');
        $this->seed(QbQuestionTypeSeeder::class);
        $this->super = $this->person('super_admin', '01811111111');
        $this->subject = QbSubject::create(['name_bn' => 'রসায়ন', 'name_en' => 'Chemistry']);
    }

    private function person(string $role, string $phone): User
    {
        return User::create(['institution_id' => null, 'name' => 'p', 'role' => $role, 'phone' => $phone, 'password' => 'Super-pass-26', 'is_active' => true]);
    }

    private function question(string $type, string $text, array $more = []): QbQuestion
    {
        return QbQuestion::create($more + ['qb_question_type_id' => QbQuestionType::where('slug', $type)->value('id'), 'qb_subject_id' => $this->subject->id, 'question_text' => $text,
            'difficulty' => 3, 'marks' => 1, 'language' => 'und', 'content_mode' => 'mixed', 'status' => 'review', 'created_by' => $this->super->id]);
    }

    private function mcq(string $text = 'কোনটি মৌল?', array $more = []): QbQuestion
    {
        $q = $this->question('mcq', $text, $more);
        foreach (['ক' => 'পানি', 'খ' => 'লোহা', 'গ' => 'লবণ', 'ঘ' => 'চিনি'] as $label => $content) $q->options()->create(['label' => $label, 'content_text' => $content, 'is_correct' => false, 'sort_order' => 0]);
        return $q;
    }

    private function creative(string $text = 'উদ্দীপক', array $answers = []): QbQuestion
    {
        $q = $this->question('creative', $text);
        foreach (['ক' => 'knowledge', 'খ' => 'understanding', 'গ' => 'application', 'ঘ' => 'higher_order'] as $label => $level) {
            $q->creativeParts()->create(['part_label' => $label, 'cognitive_level' => $level, 'marks' => 1, 'question_text' => "প্রশ্ন {$label}", 'answer_text' => $answers[$label] ?? null, 'sort_order' => 0]);
        }
        return $q;
    }

    public function test_the_questions_of_an_import_come_with_their_ids_in_the_order_of_the_files(): void
    {
        $batch = QbImportBatch::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => $this->super->id, 'format' => 'json', 'source_sha256' => str_repeat('a', 64), 'status' => 'ready',
            'files' => [['name' => 'one.json'], ['name' => 'two.json']]]);
        $mcq = $this->mcq();
        $creative = $this->creative();
        $creative->occurrences()->create(['board' => 'ঢাকা', 'exam_type' => 'SSC', 'year' => 2023, 'note' => 'some site']);
        foreach ([[1, 0, $mcq->id], [0, 1, $creative->id], [0, 0, null]] as [$file, $record, $id]) {
            QbImportRecord::create(['qb_import_batch_id' => $batch->id, 'file_index' => $file, 'record_index' => $record, 'type_slug' => 'mcq', 'payload' => [], 'qb_question_id' => $id]);
        }
        $res = $this->api('GET', $this->central, "super/qb/updates/imports/{$batch->uuid}/questions.json", $this->super)->assertOk();
        $data = json_decode($res->streamedContent(), true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame($batch->uuid, $data['import']);
        $this->assertSame([['id' => $creative->id, 'file' => 'one.json', 'file_index' => 0, 'record_index' => 1, 'type' => 'creative', 'status' => 'review', 'question_text' => 'উদ্দীপক', 'labels' => ['ক', 'খ', 'গ', 'ঘ'],
            'sources' => [['type' => 'board', 'board' => 'ঢাকা', 'institution_name' => null, 'exam_type' => 'SSC', 'year' => 2023, 'note' => 'some site']]],
            ['id' => $mcq->id, 'file' => 'two.json', 'file_index' => 1, 'record_index' => 0, 'type' => 'mcq', 'status' => 'review', 'question_text' => 'কোনটি মৌল?', 'labels' => ['ক', 'খ', 'গ', 'ঘ'], 'sources' => []]], $data['questions']);
        $this->api('GET', $this->central, "super/qb/updates/imports/{$batch->uuid}/questions.json", $this->person('content_writer', '01811111112'))->assertForbidden();
    }

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @param array<string, string> $entries */
    private function zip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'qbup');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $bytes) $zip->addFromString($name, $bytes);
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        return $bytes;
    }

    private function fileOf(array $questions): string
    {
        return json_encode(['questions' => $questions], JSON_UNESCAPED_UNICODE);
    }

    private function send(string $bytes, string $name = 'answers.json')
    {
        return $this->api('POST', $this->central, 'super/qb/updates', $this->super, ['file' => UploadedFile::fake()->createWithContent($name, $bytes)]);
    }

    /** uploads the file and returns [its id, its rows] */
    private function upload(array $questions): array
    {
        $id = $this->send($this->fileOf($questions))->assertCreated()->json('data.id');
        return [$id, $this->rows($id)];
    }

    private function rows(string $id): array
    {
        return $this->api('GET', $this->central, "super/qb/updates/{$id}", $this->super)->assertOk()->json('data.questions');
    }

    private function write(string $id, array $rows, bool $published = false): array
    {
        return array_column($this->api('POST', $this->central, "super/qb/updates/{$id}/apply", $this->super, ['published' => $published,
            'rows' => array_map(fn ($r) => ['row' => $r['row'], 'seen' => $r['seen']], $rows)])->assertOk()->json('data'), 'result');
    }

    public function test_only_the_fields_of_the_file_change_and_a_second_time_nothing_does(): void
    {
        $creative = $this->creative('পুরোনো উদ্দীপক', ['ক' => 'আগের ক']);
        $partIds = $creative->creativeParts()->pluck('id')->all();
        $mcq = $this->mcq();
        $mcq->update(['answer_text' => 'থাকবে']);
        $source = $mcq->occurrences()->create(['board' => 'ঢাকা', 'exam_type' => 'SSC', 'year' => 2023, 'note' => 'other']);
        $free = $mcq->occurrences()->create(['institution_name' => 'আলো কলেজ', 'note' => 'some site']);
        $file = [['id' => $creative->id, 'answers' => ['খ' => 'নতুন খ', 'গ' => '', 'ঘ' => null]],
            ['id' => (string) $mcq->id, 'correct' => 'খ', 'explanation' => "লোহা মৌল।\r\nপানি যৌগ।", 'sources' => [['type' => 'board'], ['type' => 'college']]]];
        [$id, $rows] = $this->upload($file);
        $this->assertSame([['change', ['answer'], false], ['change', ['correct', 'explanation', 'source'], false]], array_map(fn ($r) => [$r['state'], $r['fields'], $r['filled']], $rows));
        $changes = $this->api('GET', $this->central, "super/qb/updates/{$id}/questions?rows[]=0&rows[]=1", $this->super)->assertOk()->json('data');
        $this->assertSame([null, 'নতুন খ'], [$changes[0]['changes'][0]['old'], $changes[0]['changes'][0]['new']]);
        $this->assertSame([[[], ['খ']], [null, "লোহা মৌল।\nপানি যৌগ।"], ['other', 'board']], array_map(fn ($c) => [$c['old'], $c['new']], $changes[1]['changes']));
        $this->assertSame(0, QbQuestionRevision::count());                 // looking writes nothing

        $this->assertSame(['done', 'done'], $this->write($id, $rows));
        $this->assertSame([['আগের ক', 'নতুন খ', null, null], $partIds], [$creative->creativeParts()->pluck('answer_text')->all(), $creative->creativeParts()->pluck('id')->all()]);
        $mcq->refresh();
        $this->assertSame(['পুরোনো উদ্দীপক', 'থাকবে', 'review', ['খ']], [$creative->fresh()->question_text, $mcq->answer_text, $mcq->status, $mcq->options()->where('is_correct', true)->pluck('label')->all()]);
        $this->assertSame([['board', 'ঢাকা', 2023], ['some site', null, null]], [array_values($source->fresh()->only(['note', 'board', 'year'])), array_values($free->fresh()->only(['note', 'board', 'year']))]);
        // the version before (no revision had it) and the one after, and one audit row for each question
        $versions = QbQuestionRevision::where('qb_question_id', $mcq->id)->orderBy('id')->get();
        $this->assertSame([null, "লোহা মৌল।\nপানি যৌগ।"], $versions->pluck('snapshot.explanation_text')->all());
        $this->assertSame(2, Tenancy::withoutTenancy(fn () => AuditLog::where('action', 'qb.question.updated_from_file')->count()));

        // a value or a note with words of its own is a filled field
        $this->assertSame([true, true], array_column($this->upload([['id' => $mcq->id, 'sources' => [['type' => 'board'], ['type' => 'book']]], ['id' => $creative->id, 'answers' => ['ক' => 'অন্য ক']]])[1], 'filled'));

        [$again, $rows] = $this->upload($file);
        $this->assertSame(['same', 'same'], array_column($rows, 'state'));
        $this->assertSame(['same', 'same'], $this->write($again, $rows));
        $this->assertSame(2, QbQuestionRevision::where('qb_question_id', $mcq->id)->count());
    }

    public function test_published_and_since_changed_questions_are_held_back(): void
    {
        $live = $this->mcq('প্রকাশিত', ['status' => 'published']);
        $moved = $this->mcq('পরে বদলানো');
        [$id, $rows] = $this->upload([['id' => $live->id, 'correct' => 'ক'], ['id' => $moved->id, 'correct' => 'ক']]);
        $moved->update(['explanation_text' => 'অন্য কেউ']);
        $this->assertSame(['published', 'changed'], $this->write($id, $rows));
        $this->assertSame(0, $live->options()->where('is_correct', true)->count() + $moved->options()->where('is_correct', true)->count());
        $this->assertSame(['done', 'done'], $this->write($id, $this->rows($id), published: true));
        $this->assertSame('published', $live->fresh()->status);
        $this->assertSame('অন্য কেউ', $moved->fresh()->explanation_text);
    }

    public function test_wrong_records_are_named_and_never_make_a_question(): void
    {
        $mcq = $this->mcq();
        $creative = $this->creative();
        $twice = $this->mcq('দুবার');
        $count = QbQuestion::count();
        [$id, $rows] = $this->upload([['id' => 999999, 'correct' => 'ক'], ['correct' => 'ক'], ['id' => $twice->id, 'correct' => 'ক'], ['id' => $twice->id, 'correct' => 'খ'],
            ['id' => $mcq->id, 'correct' => 'ঙ', 'stimulus' => 'x', 'answers' => ['ক' => 'x'], 'corect' => 'ক', 'sources' => [['type' => 'board']], 'explanation' => 'দেখো [[image:none.png]] <img data-qmx-media="777">'],
            ['id' => $creative->id, 'answers' => ['ক' => 'x', 'ঙ' => 'y'], 'correct' => 'ক'], 'text']);
        $this->assertSame([['unknown_id'], ['no_id'], ['repeated_id'], ['repeated_id'], ['unknown_field', 'no_stimulus', 'no_parts', 'unknown_option', 'picture_missing', 'picture_id', 'sources_count'], ['unknown_part', 'no_options'], ['no_id']],
            array_map(fn ($r) => array_column($r['errors'], 'code'), $rows));
        $this->assertSame(array_fill(0, 7, 'error'), $this->write($id, array_map(fn ($r) => ['row' => $r['row'], 'seen' => $r['seen'] ?? str_repeat('0', 40)], $rows)));
        $this->assertSame([$count, 0], [QbQuestion::count(), QbQuestionRevision::count()]);
        // an id that belongs to another text is told, not refused
        [, $rows] = $this->upload([['id' => $mcq->id, 'question_text' => 'অন্য প্রশ্ন', 'correct' => 'খ'], ['id' => $twice->id, 'question_text' => 'দু বার', 'type' => 'mcq', 'correct' => 'খ']]);
        $this->assertSame([true, false], array_column($rows, 'other_text'));
    }

    public function test_pictures_of_a_zip_are_placed_once_by_their_content(): void
    {
        $creative = $this->creative('পুরোনো');
        $file = fn (string $picture) => $this->zip(["images/{$picture}" => base64_decode(self::PNG), 'images/unused.png' => base64_decode(self::PNG),
            'answers.json' => $this->fileOf([['id' => $creative->id, 'stimulus' => "চিত্র [[image:{$picture}]]", 'answers' => ['ক' => "দেখো [[image:{$picture}]]"]]])]);
        $id = $this->send($file('circuit.png'), 'answers.zip')->assertCreated()->json('data.id');
        $rows = $this->rows($id);
        $this->assertSame([['change', ['stimulus', 'answer']]], array_map(fn ($r) => [$r['state'], $r['fields']], $rows));
        $this->assertSame(['circuit.png'], array_column($this->api('GET', $this->central, "super/qb/updates/{$id}/questions?rows[]=0", $this->super)->json('data.0.pictures'), 'name'));
        $this->assertSame(0, QbMedia::count());
        $this->assertSame(['done'], $this->write($id, $rows));
        $media = QbMedia::sole();
        $this->assertSame([[$media->id], true], [$creative->media()->pluck('qb_media.id')->all(), Storage::disk('private')->exists($media->path)]);
        $this->assertStringContainsString("data-qmx-media=\"{$media->id}\"", $creative->fresh()->question_text);
        // the same picture under another name is the same picture
        $rows = $this->rows($this->send($file('renamed.png'), 'answers.zip')->assertCreated()->json('data.id'));
        $this->assertSame(['same'], array_column($rows, 'state'));
        // a picture only the replaced texts showed is not linked any more
        [$id, $rows] = $this->upload([['id' => $creative->id, 'stimulus' => 'ছবি ছাড়া', 'answers' => ['ক' => 'ছবি ছাড়া']]]);
        $this->assertSame(['done'], $this->write($id, $rows));
        $this->assertSame(0, $creative->media()->count());
    }

    public function test_more_than_ten_pictures_in_one_question_are_told_before_anything_is_written(): void
    {
        $creative = $this->creative('পুরোনো');
        $png = fn (int $n) => base64_decode(self::PNG) . $n;                 // another content each time
        $marks = fn (array $ns) => implode(' ', array_map(fn ($n) => "[[image:p{$n}.png]]", $ns));
        $file = fn (array $ns, array $row) => $this->zip(collect($ns)->mapWithKeys(fn ($n) => ["images/p{$n}.png" => $png($n)])->all() + ['a.json' => $this->fileOf([['id' => $creative->id] + $row])]);
        $look = fn (array $ns, array $row) => [$id = $this->send($file($ns, $row), 'a.zip')->assertCreated()->json('data.id'), $this->rows($id)];

        [$id, $rows] = $look(range(1, 11), ['stimulus' => $marks(range(1, 6)), 'answers' => ['ক' => $marks(range(6, 11))]]);
        $this->assertSame([['code' => 'too_many_pictures', 'n' => 11]], $rows[0]['errors']);
        $this->assertSame(['error'], $this->write($id, array_map(fn ($r) => ['row' => $r['row'], 'seen' => $r['seen'] ?? str_repeat('0', 40)], $rows)));
        $this->assertSame(0, QbMedia::count());

        // ten are allowed, a picture that stands twice is one
        [$id, $rows] = $look(range(1, 10), ['stimulus' => $marks(range(1, 6)), 'answers' => ['ক' => $marks(range(6, 10))]]);
        $this->assertSame(['done'], $this->write($id, $rows));
        $this->assertSame(10, $creative->media()->count());

        // those already there count, and those of a replaced text do not
        [, $rows] = $look([11], ['answers' => ['খ' => $marks([11])]]);
        $this->assertSame([['code' => 'too_many_pictures', 'n' => 11]], $rows[0]['errors']);
        [$id, $rows] = $look([11], ['answers' => ['ক' => $marks([11])]]);
        $this->assertSame(['done'], $this->write($id, $rows));
        $this->assertSame(7, $creative->media()->count());
    }

    public function test_a_passage_changes_without_its_questions(): void
    {
        $q = $this->question('stimulus_mcq_group', 'দল');
        $s = $q->stimuli()->create(['label' => 'stimulus', 'content_text' => 'আগের', 'sort_order' => 0]);
        $item = $q->items()->create(['qb_question_stimulus_id' => $s->id, 'item_type' => 'sub_mcq', 'prompt_text' => 'p', 'prompt_json' => ['options' => ['a', 'b']], 'answer_json' => ['correct' => 1], 'marks' => 1, 'sort_order' => 0]);
        [$id, $rows] = $this->upload([['id' => $q->id, 'stimulus' => 'নতুন']]);
        $this->assertSame(['done'], $this->write($id, $rows));
        $this->assertSame(['নতুন', $s->id], [$s->fresh()->content_text, $item->fresh()->qb_question_stimulus_id]);
    }

    public function test_bad_files_old_uploads_and_other_people(): void
    {
        $this->send('{"questions": [', 'broken.json')->assertStatus(422)->assertJsonPath('error', 'qb_update_bad_json');
        $this->send('{"rows": []}')->assertStatus(422)->assertJsonPath('error', 'qb_import_shape');
        $this->send('[]')->assertStatus(422)->assertJsonPath('error', 'qb_import_empty');
        $this->send('x', 'answers.xlsx')->assertStatus(422);
        $q = $this->mcq();
        [$id] = $this->upload([['id' => $q->id, 'correct' => 'ক']]);
        foreach (['content_writer', 'content_moderator'] as $n => $role) $this->api('GET', $this->central, "super/qb/updates/{$id}", $this->person($role, "0181111112{$n}"))->assertForbidden();
        $this->travel(8)->days();
        $this->upload([['id' => $q->id, 'correct' => 'ক']]);
        $this->api('GET', $this->central, "super/qb/updates/{$id}", $this->super)->assertNotFound()->assertJsonPath('error', 'qb_update_gone');
    }
}
