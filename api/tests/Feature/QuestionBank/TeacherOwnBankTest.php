<?php

namespace Tests\Feature\QuestionBank;

use App\Models\{Institution, QbPaper, QbPrice, QbQuestion, QbQuestionOption, QbQuestionType, QbSubject, QbTeacherUnlock, QbUnlock, QbWriterEarning, User, UserWallet, UserWalletTransaction, WalletGiftTransaction};
use App\Services\Learner\TeacherRegistrationService;
use App\Services\QuestionBank\QbReconcileService;
use App\Services\Wallet\{GiftWallet, StudentWalletService};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D390 (4) TCH.2: a self-registered teacher buys questions from the own wallet at the institutions' prices and makes papers; the
// purchases and the papers are that teacher's alone - neither another such teacher nor an institution has them.
class TeacherOwnBankTest extends TestCase
{
    use RefreshDatabase;

    private Institution $home;
    private string $host;
    private int $mcq;
    private int $subject;
    private User $writer;
    private User $a;
    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_policy.own_work_gate' => true]);   // as on the site: page ticks are an institution's; these teachers have none
        $this->writer = User::create(['institution_id' => null, 'name' => 'w', 'role' => 'content_writer', 'phone' => '01700000008', 'password' => 'Writer-pass-2026', 'is_active' => true]);
        $this->mcq = QbQuestionType::create(['slug' => 'mcq', 'name_bn' => 'বহুনির্বাচনী', 'name_en' => 'MCQ', 'family' => 'mcq'])->id;
        $this->subject = QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Maths'])->id;
        QbPrice::create(['audience' => 'institution', 'item_kind' => 'question_answer', 'qb_question_type_id' => $this->mcq, 'amount' => '2.00', 'effective_from' => now()->subDay(), 'created_by' => $this->writer->id]);
        QbPrice::create(['audience' => 'student', 'item_kind' => 'question_answer', 'qb_question_type_id' => $this->mcq, 'amount' => '9.00', 'effective_from' => now()->subDay(), 'created_by' => $this->writer->id]);
        \App\Models\PlatformSetting::write(\App\Services\QbEarningService::SHARE_KEY, '50.00', $this->writer->id);
        $this->home = TeacherRegistrationService::institution();
        $this->host = TeacherRegistrationService::host();
        [$this->a, $this->b] = [$this->teacher('01712345671', 10_00, 0), $this->teacher('01712345672', 10_00, 0)];
    }

    private function teacher(string $phone, int $money, int $gift): User
    {
        return Tenancy::as($this->home, function () use ($phone, $money, $gift) {
            $u = User::create(['institution_id' => $this->home->id, 'name' => 'T' . $phone, 'role' => 'teacher', 'phone' => $phone, 'password' => 'Boipora2026', 'is_active' => true]);
            app(StudentWalletService::class)->move($u, 'recharge', $money, 'test:in', null);
            if ($gift) app(GiftWallet::class)->add(UserWallet::where('user_id', $u->id)->first(), 'coupon', $gift, 'test:gift', null);
            return $u;
        });
    }

    private function question(): QbQuestion
    {
        $q = QbQuestion::create(['qb_question_type_id' => $this->mcq, 'qb_subject_id' => $this->subject, 'question_text' => '2+2?', 'answer_text' => 'SECRET-ANSWER', 'status' => 'published', 'created_by' => $this->writer->id, 'published_at' => now()]);
        foreach (['4', '5'] as $k => $o) QbQuestionOption::create(['qb_question_id' => $q->id, 'label' => ['ক', 'খ'][$k], 'content_text' => $o, 'is_correct' => $k === 0]);
        return $q;
    }

    private function paper(array $ids): array
    {
        return ['title' => 'মডেল টেস্ট', 'sections' => [['title' => 'ক বিভাগ', 'items' => array_map(fn ($id) => ['qb_question_id' => $id, 'marks' => '1'], $ids)]]];
    }

    public function test_a_question_is_bought_once_from_the_own_wallet_and_opens_for_that_teacher_alone(): void
    {
        $q = $this->question();
        $school = $this->makeInstitution('tbk');
        $inside = $this->makeUser($school, 'teacher');
        $head = $this->makeUser($school, 'admin');
        Tenancy::as($school, fn () => \App\Models\AdminPageGrant::create(['institution_id' => $school->id, 'user_id' => $inside->id, 'page_key' => 'question-bank', 'access' => 'view', 'granted_by' => $head->id]));
        $school->forceFill(['sms_balance' => '50'])->save();
        $this->assertStringNotContainsString('SECRET-ANSWER', $this->api('GET', $this->host, "question-bank/questions/{$q->id}", $this->a)->assertOk()->assertJsonPath('data.quote.price', '2.00')->getContent());
        $this->api('GET', $this->host, "question-bank/quote?item_type=question&item_id={$q->id}", $this->a)->assertOk()->assertJsonPath('data.balance', '10.00');
        $this->api('POST', $this->host, 'question-bank/buy', $this->a, ['item_type' => 'question', 'item_id' => $q->id])->assertCreated()->assertJsonPath('data.charged', '2.00')->assertJsonPath('data.balance', '8.00');
        $this->api('POST', $this->host, 'question-bank/buy', $this->a, ['item_type' => 'question', 'item_id' => $q->id])->assertOk()->assertJsonPath('data.already_owned', true)->assertJsonPath('data.balance', '8.00');
        $this->assertStringContainsString('SECRET-ANSWER', $this->api('GET', $this->host, 'question-bank/questions', $this->a)->assertOk()->assertJsonPath('data.0.comments', null)->getContent());

        // nobody else has it: another self-registered teacher, a school's teacher
        foreach (['question-bank/questions', "question-bank/questions/{$q->id}"] as $url) {
            $this->assertStringNotContainsString('SECRET-ANSWER', $this->api('GET', $this->host, $url, $this->b)->assertOk()->getContent());
            $this->assertStringNotContainsString('SECRET-ANSWER', $this->api('GET', $this->hostOf($school), $url, $inside)->assertOk()->getContent());
        }
        // and the other pays for the own copy; no institution row, no institution money
        $this->api('POST', $this->host, 'question-bank/buy', $this->b, ['item_type' => 'question', 'item_id' => $q->id])->assertCreated()->assertJsonPath('data.balance', '8.00');
        $this->assertSame([2, 0, '50.00'], [QbTeacherUnlock::anyInstitution()->count(), QbUnlock::anyInstitution()->count(), (string) $school->fresh()->sms_balance]);
        $this->assertSame(['teacher_unlock', 'teacher_unlock'], QbWriterEarning::pluck('source')->all());
        $this->assertSame(['1.00', '1.00'], QbWriterEarning::pluck('amount')->map(fn ($v) => (string) $v)->all());
        $this->assertSame([], app(QbReconcileService::class)->run());
    }

    public function test_gift_money_goes_first_and_a_short_wallet_buys_nothing(): void
    {
        $c = $this->teacher('01712345673', 1_00, 1_50);
        [$q, $r] = [$this->question(), $this->question()];
        $this->api('POST', $this->host, 'question-bank/buy', $c, ['item_type' => 'question', 'item_id' => $q->id])->assertCreated()->assertJsonPath('data.balance', '0.50')->assertJsonPath('data.gift_balance', '0.00');
        $this->assertSame('0.25', (string) QbWriterEarning::sole()->amount, 'the share is of the real part only');
        $this->api('POST', $this->host, 'question-bank/buy', $c, ['item_type' => 'question', 'item_id' => $r->id])->assertStatus(422)->assertJsonPath('error', 'wallet_insufficient');
        $this->assertSame([1, 1, 1], [QbTeacherUnlock::anyInstitution()->count(), UserWalletTransaction::anyInstitution()->where('user_id', $c->id)->where('type', 'purchase')->count(), WalletGiftTransaction::anyInstitution()->where('type', 'purchase')->count()]);
        $this->api('POST', $this->host, 'question-bank/buy', $c, ['item_type' => 'question', 'item_id' => $r->id, 'price' => '0'])->assertStatus(422)->assertJsonValidationErrors('price');
        $this->api('POST', $this->host, 'question-bank/buy', $c, ['item_type' => 'concept', 'item_id' => 1])->assertNotFound();
        $this->assertSame([], app(QbReconcileService::class)->run());
    }

    public function test_papers_and_folders_are_the_teachers_own(): void
    {
        [$q, $r] = [$this->question(), $this->question()];
        $this->api('POST', $this->host, 'question-bank/papers', $this->a, $this->paper([$q->id, $r->id]))->assertStatus(422)->assertJsonPath('error', 'qb_paper_unbought')->assertJsonPath('data.total', '4.00');
        $this->api('POST', $this->host, 'question-bank/buy-many', $this->a, ['question_ids' => [$q->id, $r->id]])->assertOk()->assertJsonPath('data.balance', '6.00');
        $id = $this->api('POST', $this->host, 'question-bank/papers', $this->a, $this->paper([$q->id, $r->id]))->assertCreated()->json('data.id');
        $this->api('POST', $this->host, "question-bank/papers/{$id}/finalize", $this->a, [])->assertOk();
        $print = $this->api('GET', $this->host, "question-bank/papers/{$id}/pdf?format=json&answers=1", $this->a)->assertOk()->assertJsonPath('data.institution', '');
        $this->assertStringContainsString('SECRET-ANSWER', $print->getContent());
        $folder = $this->api('POST', $this->host, 'question-bank/paper-folders', $this->a, ['name' => 'আমার'])->assertCreated()->json('data.id');
        $this->api('PUT', $this->host, "question-bank/papers/{$id}/folder", $this->a, ['folder_id' => $folder])->assertOk();

        $this->assertSame([], $this->api('GET', $this->host, 'question-bank/papers', $this->b)->assertOk()->json('data'));
        $this->assertSame([], $this->api('GET', $this->host, 'question-bank/paper-folders', $this->b)->assertOk()->json('data'));
        foreach ([['GET', "papers/{$id}"], ['PUT', "papers/{$id}"], ['DELETE', "papers/{$id}"], ['POST', "papers/{$id}/finalize"], ['GET', "papers/{$id}/revisions"], ['GET', "papers/{$id}/pdf"], ['PUT', "papers/{$id}/folder"], ['PUT', "paper-folders/{$folder}"], ['DELETE', "paper-folders/{$folder}"]] as [$m, $u]) {
            $this->api($m, $this->host, "question-bank/{$u}", $this->b, $m === 'GET' ? [] : $this->paper([$q->id]))->assertNotFound();
        }
        // the other cannot use questions bought by the first
        $this->api('POST', $this->host, 'question-bank/papers', $this->b, $this->paper([$q->id]))->assertStatus(422)->assertJsonPath('error', 'qb_paper_unbought');
        $this->assertSame(1, QbPaper::anyInstitution()->count());
        // what stays closed
        foreach (["papers/{$id}/omr-form", 'concepts?qb_topic_id=1', 'resources', "questions/{$q->id}/comments", 'spending'] as $u) $this->api('GET', $this->host, "question-bank/{$u}", $this->a)->assertNotFound();
    }

    public function test_a_blueprint_plans_only_with_the_teachers_own_questions(): void
    {
        $q = $this->question();
        $bp = \App\Models\QbBlueprint::create(['name_bn' => 'মডেল', 'qb_subject_id' => $this->subject, 'total_marks' => '1', 'is_active' => true, 'created_by' => $this->writer->id]);
        \App\Models\QbBlueprintItem::create(['qb_blueprint_id' => $bp->id, 'sort_order' => 0, 'section_title' => 'ক', 'qb_question_type_id' => $this->mcq, 'question_count' => 1, 'marks_each' => '1']);
        $this->api('POST', $this->host, 'question-bank/buy', $this->a, ['item_type' => 'question', 'item_id' => $q->id])->assertCreated();
        $items = fn (User $u) => count($this->api('POST', $this->host, "question-bank/blueprints/{$bp->id}/plan", $u, [])->assertOk()->json('data.sections.0.items') ?? []);
        $this->assertSame([1, 0], [$items($this->a), $items($this->b)]);
    }
}
