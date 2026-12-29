<?php

namespace Tests\Feature\QuestionBank;

use App\Models\{QbImportBatch, QbImportRecord, QbMedia, QbQuestion, QbQuestionRevision, QbQuestionType, QbSubject, User};
use Database\Seeders\QbQuestionTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
