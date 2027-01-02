<?php

namespace Tests\Feature\QuestionBank;

use App\Http\Resources\QbQuestionPublicResource;
use App\Models\{QbImportBatch, QbImportRecord, QbMedia, QbQuestion, QbSubject, User};
use App\Services\QbImportPictures;
use App\Support\QbImportExamples;
use App\Support\Toon\ToonEncoder;
use Database\Seeders\QbQuestionTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// D373 (QBZ.1): questions and their pictures in one ZIP - named by [[image:x.png]] or the list images; missing and refused pictures stop
// their own question only; a picture enters the bank once, when its question is sent; an unsafe or too big ZIP is refused before anything is kept.
class QbZipImportTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private string $central;
    private User $writer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->central = 'admin.' . config('tenancy.base_domain');
        $this->seed(QbQuestionTypeSeeder::class);
        $this->writer = $this->writer('01811111111');
        QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Mathematics']);
    }

    private function writer(string $phone): User
    {
        return User::create(['institution_id' => null, 'name' => 'w', 'role' => 'content_writer', 'phone' => $phone, 'password' => 'Writer-pass-26', 'is_active' => true]);
    }

    private function short(string $text, array $more = []): array
    {
        return $more + ['question_type' => 'short', 'language' => 'en', 'question_text' => $text, 'settings' => ['subject' => ['name' => 'Mathematics']]];
    }

    /** @param array<string, string> $entries path in the ZIP => bytes */
    private function zip(array $entries, ?callable $more = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'qbzt');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $bytes) $zip->addFromString($name, $bytes);
        if ($more) $more($zip);
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        return $bytes;
    }

    private function questions(array $list): string
    {
        return json_encode(['questions' => $list], JSON_UNESCAPED_UNICODE);
    }

    private function send(string $bytes, ?User $user = null)
    {
        return $this->api('POST', $this->central, 'writer/imports', $user ?? $this->writer, ['zip' => UploadedFile::fake()->createWithContent('paper.zip', $bytes)]);
    }

    private function show(string $id): array
    {
        return $this->api('GET', $this->central, "writer/imports/{$id}", $this->writer)->assertOk()->json('data');
    }

    private function records(string $id): array
    {
        return $this->api('GET', $this->central, "writer/imports/{$id}/records", $this->writer)->assertOk()->json('data');
    }

    public function test_questions_and_pictures_are_staged_with_the_two_lists_and_nothing_enters_the_bank(): void
    {
        $png = base64_decode(self::PNG);
        $id = $this->send($this->zip([
            'My paper/q.json' => $this->questions([
                $this->short("Look.\n[[image:Fig One.PNG]]\nWhat is it?"),
                $this->short('Name the shape.', ['images' => ['two.gif', 'Fig one.png']]),
                $this->short('Lost [[image:lost.png]] picture'),
                $this->short('Not a picture [[image:fake.jpg]]'),
            ]),
            'My paper/images/fig one.png' => $png, 'My paper/images/two.gif' => base64_decode(self::GIF), 'My paper/images/spare.png' => $png,
            'My paper/images/fake.jpg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'My paper/images/drawing.svg' => '<svg/>',
            'My paper/images/big.png' => $png . str_repeat('x', 2048 * 1024), 'My paper/readme.txt' => 'hello', '__MACOSX/My paper/images/._fig one.png' => 'x', 'My paper/.DS_Store' => 'x',
        ]))->assertCreated()->json('data.id');

        $show = $this->show($id);
        $this->assertSame(['ready', 'zip', 4, 2, 2], [$show['status'], $show['format'], $show['counts']['total'], $show['counts']['valid'], $show['counts']['invalid']]);
        $this->assertSame(['total' => 6, 'used' => 2, 'missing' => [['name' => 'lost.png', 'questions' => [['record' => 3]]]],
            'refused' => [['name' => 'fake.jpg', 'reason' => 'type'], ['name' => 'drawing.svg', 'reason' => 'type'], ['name' => 'big.png', 'reason' => 'size']],
            'unused' => ['spare.png'], 'ignored' => ['readme.txt']], $show['pictures']);

        $rows = $this->records($id);
        $this->assertSame(["Name the shape.\n[[image:two.gif]]\n[[image:Fig one.png]]", ['two.gif', 'fig one.png']],
            [$rows[1]['payload']['question_text'], array_column($rows[1]['pictures'], 'key')], 'the list goes to the end of the question');
        $this->assertSame(['picture_missing', 'lost.png'], [$rows[2]['errors'][0]['code'], $rows[2]['errors'][0]['name']]);
        $this->assertSame(['picture_type', 'fake.jpg'], [$rows[3]['errors'][0]['code'], $rows[3]['errors'][0]['name']]);
        $this->assertStringContainsString('expiration=', $rows[0]['pictures'][0]['url']);
        $this->assertSame([0, 0], [QbMedia::count(), QbQuestion::count()]);
        Storage::disk('private')->assertMissing("platform/qb-imports/{$id}/source.zip");
        $this->assertStringContainsString('lost.png', $this->api('GET', $this->central, "writer/imports/{$id}/errors.csv", $this->writer)->getContent());
    }

    public function test_sending_puts_each_shown_picture_in_the_bank_once_and_an_answer_picture_stays_locked(): void
    {
        $png = base64_decode(self::PNG);
        $mcq = ['question_type' => 'mcq', 'language' => 'en', 'question_text' => 'Which one? [[image:stem.png]]', 'explanation_text' => 'See [[image:why.png]]', 'settings' => ['subject' => ['name' => 'Mathematics']],
            'options' => [['label' => 'A', 'text' => '[[image:a.png]]', 'is_correct' => true], ['label' => 'B', 'text' => 'none', 'is_correct' => false]]];
        $id = $this->send($this->zip(['q.toon' => ToonEncoder::encode(['questions' => [$mcq, $this->short('Again [[image:STEM.png]] here')]]),
            'images/stem.png' => $png, 'images/why.png' => $png, 'images/a.png' => $png, 'images/spare.png' => $png]))->assertCreated()->json('data.id');
        $this->assertSame(2, $this->show($id)['counts']['valid'], json_encode(array_column($this->records($id), 'errors')));

        $this->api('POST', $this->central, "writer/imports/{$id}/select", $this->writer, ['all_valid' => true, 'selected' => true])->assertOk();
        $this->assertSame(2, $this->api('POST', $this->central, "writer/imports/{$id}/finalize", $this->writer)->assertOk()->json('result.imported'));

        $this->assertSame([3, [$this->writer->id]], [QbMedia::count(), QbMedia::distinct()->pluck('uploaded_by')->all()], 'the unused one is not kept; the shared one only once');
        [$first, $second] = QbQuestion::orderBy('id')->get()->all();
        $this->assertSame(['review', 'review'], [$first->status, $second->status]);
        $stem = QbMedia::where('path', 'like', '%-1.png')->sole();
        $mark = '<img data-qmx-media="' . $stem->id . '" data-qmx-width="100" data-qmx-align="center">';
        $this->assertSame(["Which one? {$mark}", "Again {$mark} here"], [$first->question_text, $second->question_text]);
        $this->assertSame([3, 1], [$first->media()->count(), $second->media()->count()]);
        Storage::disk('private')->assertExists($stem->path);

        $locked = QbQuestionPublicResource::make($first, false);
        $why = QbMedia::where('path', 'like', '%-2.png')->sole()->id;
        $this->assertNotContains($why, array_column($locked['media'], 'id'), 'the picture of the explanation would give the answer away');
        $this->assertCount(2, $locked['media']);
        $this->assertCount(3, $this->records($id)[0]['pictures'], 'the review still shows them');
    }

    public function test_a_quick_edit_checks_the_pictures_again_and_the_full_editor_gets_them(): void
    {
        $id = $this->send($this->zip(['q.json' => $this->questions([$this->short('Look [[image:typo.png]]')]), 'images/right.png' => base64_decode(self::PNG)]))->json('data.id');
        $record = QbImportRecord::sole();
        $url = "writer/imports/{$id}/records/{$record->id}";
        $this->assertSame([], $this->api('PATCH', $this->central, $url, $this->writer, ['question_text' => 'Look [[image:right.png]]'])->assertOk()->json('data.errors'));
        $this->assertSame([[], []], [$this->show($id)['pictures']['missing'], $this->show($id)['pictures']['unused']]);
        $this->assertSame('picture_mark', $this->api('PATCH', $this->central, $url, $this->writer, ['question_text' => 'Look [[image:]]'])->json('data.errors.0.code'));
        $this->api('PATCH', $this->central, $url, $this->writer, ['question_text' => 'Look [[image:right.png]]'])->assertOk();

        $question = $this->api('POST', $this->central, "{$url}/open-editor", $this->writer)->assertOk()->json('data.question_id');
        $this->assertStringContainsString('data-qmx-media="' . QbMedia::sole()->id . '"', QbQuestion::findOrFail($question)->question_text);
    }

    public function test_a_question_holds_at_most_ten_pictures_and_only_where_one_can_be_drawn(): void
    {
        $files = ['q.json' => $this->questions([
            $this->short('Many', ['images' => array_map(fn ($i) => "p{$i}.png", range(1, 11))]),
            ['question_type' => 'fill_in_the_blank', 'question_text' => 'The root is ___.', 'settings' => ['subject' => ['name' => 'Mathematics']], 'items' => [['item_type' => 'gap', 'answer_json' => ['answers' => ['[[image:p1.png]]']]]]],
            $this->short('Bad list', ['images' => [['x' => 1]]]),
        ])];
        foreach (range(1, 11) as $i) $files["images/p{$i}.png"] = base64_decode(self::PNG);
        $rows = $this->records($this->send($this->zip($files))->assertCreated()->json('data.id'));
        $this->assertSame(['picture_many', 'picture_place', 'images.0'], [$rows[0]['errors'][0]['code'], $rows[1]['errors'][0]['code'], $rows[2]['errors'][0]['path']]);
    }

    public function test_a_zip_that_must_not_be_opened_is_refused_and_nothing_is_kept(): void
    {
        $q = $this->questions([$this->short('A question')]);
        $png = base64_decode(self::PNG);
        $cases = [
            'qb_zip_broken' => 'this is not a zip',
            'qb_zip_password' => $this->zip(['q.json' => $q], fn ($z) => $z->setEncryptionName('q.json', \ZipArchive::EM_AES_256, 'secret')),
            'qb_zip_nested' => $this->zip(['q.json' => $q, 'more.zip' => 'PK']),
            'qb_zip_unsafe' => $this->zip(['q.json' => $q, '../../evil.png' => $png]),
            'qb_zip_same_name' => $this->zip(['q.json' => $q, 'images/a.png' => $png, 'images/b/A.PNG' => $png]),
            'qb_zip_no_questions' => $this->zip(['images/a.png' => $png]),
        ];
        foreach ($cases as $code => $bytes) {
            $r = $this->send($bytes)->assertStatus(422);
            $this->assertSame($code, $r->json('error'));
            $this->assertStringNotContainsString('qb_zip', $r->json('message'));
            $this->travel(1)->minutes();                               // ten uploads a minute
        }
        config(['qb_import.max_pictures' => 1]);
        $this->assertSame('qb_zip_too_many_pictures', $this->send($this->zip(['q.json' => $q, 'images/a.png' => $png, 'images/b.png' => $png]))->json('error'));
        config(['qb_import.max_unzipped_mb' => 1]);
        $this->assertSame('qb_zip_too_big_open', $this->send($this->zip(['q.json' => $q, 'images/a.png' => str_repeat("\0", 1048577)]))->json('error'), 'a small ZIP that opens into a big one');
        config(['qb_import.max_zip_kb' => 1]);
        $this->send($this->zip(['q.json' => $q, 'images/a.png' => random_bytes(3000)]))->assertStatus(422)->assertJsonValidationErrors('zip');
        $this->assertSame([0, []], [QbImportBatch::count(), Storage::disk('private')->allFiles()]);
        $limits = require config_path('qb_import.php');
        $this->assertSame([92160, 1000, 300], [$limits['max_zip_kb'], $limits['max_pictures'], $limits['max_unzipped_mb']], 'the limits of D373');
    }

    public function test_an_entry_that_unpacks_to_more_than_it_says_is_not_taken(): void
    {
        $bytes = $this->zip(['q.json' => $this->questions([$this->short('A question')]), 'images/a.png' => str_repeat('A', 5000)]);
        $at = strrpos($bytes, "PK\x01\x02");                            // the table entry of a.png: its unpacked size is at +24
        $lying = substr_replace($bytes, pack('V', 100), $at + 24, 4);
        $id = $this->send($lying)->json('data.id');
        $this->assertSame('failed', $id ? $this->show($id)['status'] : 'failed');
        $this->assertSame(0, QbImportRecord::count());
    }

    public function test_the_same_zip_reopens_its_import_and_another_writer_cannot_see_it(): void
    {
        $zip = $this->zip(['q.json' => $this->questions([$this->short('Look [[image:a.png]]')]), 'images/a.png' => base64_decode(self::PNG)]);
        $id = $this->send($zip)->assertCreated()->json('data.id');
        $this->assertSame([$id, true], [$this->send($zip)->assertOk()->json('data.id'), $this->send($zip)->json('reused')]);
        $this->api('GET', $this->central, "writer/imports/{$id}", $this->writer('01822222222'))->assertNotFound();
        $moderator = User::create(['institution_id' => null, 'name' => 'm', 'role' => 'content_moderator', 'phone' => '01833333333', 'password' => 'Writer-pass-26', 'is_active' => true]);
        $this->send($zip, $moderator)->assertForbidden();                 // D123 (7): writers and the Super Admin
    }

    public function test_a_picture_named_without_a_zip_is_an_error_and_other_uploads_are_as_before(): void
    {
        $made = $this->api('POST', $this->central, 'writer/imports', $this->writer, ['text' => $this->questions([$this->short('Look [[image:a.png]]'), $this->short('Plain')]), 'format' => 'json'])->assertCreated()->json('data.id');
        $rows = $this->records($made);
        $this->assertSame(['picture_missing', []], [$rows[0]['errors'][0]['code'], $rows[1]['errors']]);
        $this->assertNull($this->show($made)['pictures']);
    }

    public function test_the_example_zip_can_be_uploaded_as_it_is(): void
    {
        $zip = $this->api('GET', $this->central, 'writer/imports/example.zip', $this->writer)->assertOk()->assertHeader('Content-Type', 'application/zip')->getContent();
        $show = $this->show($this->send($zip)->assertCreated()->json('data.id'));
        $this->assertSame([2, 2, 2, [], []], [$show['counts']['total'], $show['counts']['valid'], $show['pictures']['used'], $show['pictures']['missing'], $show['pictures']['unused']]);
        $this->assertArrayHasKey('images', QbImportExamples::schema()['$defs']['question']['properties']);
        $this->assertSame(\App\Http\Controllers\QuestionBank\QbMediaController::MAX_KB, config('qb_import.max_picture_kb'));
        $this->assertCount(4, QbImportPictures::MIMES);
    }
}
