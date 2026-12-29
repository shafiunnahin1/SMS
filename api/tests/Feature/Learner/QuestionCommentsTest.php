<?php

namespace Tests\Feature\Learner;

use App\Models\{AuditLog, Institution, LearnerProfile, PlatformSetting, QbChapter, QbClassLevel, QbQuestion, QbQuestionComment, QbQuestionCommentReport, QbQuestionType, QbStudentUnlock, QbSubject, QbUnlock, Student, User};
use App\Services\Learner\{LearnerRegistrationService, QuestionComments, StudentSourceService};
use App\Services\Privacy\StudentErasureService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D387 (3) QBL.3: comments on a question are shared by all institutions, and a reader elsewhere learns the role and the class, nothing else
class QuestionCommentsTest extends TestCase
{
    use RefreshDatabase;

    private User $super;
    private QbQuestion $q;
    private QbClassLevel $class;
    private Institution $a;
    private Institution $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->makeUser(null, 'super_admin');
        $s = QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Maths']);
        $c = QbChapter::create(['qb_subject_id' => $s->id, 'name_bn' => '১', 'name_en' => 'Ch 1']);
        $t = QbQuestionType::create(['slug' => 'mcq', 'name_bn' => 'বহুনির্বাচনী', 'name_en' => 'MCQ', 'family' => 'mcq']);
        $this->class = QbClassLevel::create(['name_en' => 'C9', 'name_bn' => '৯', 'education_level' => 'secondary', 'is_active' => true]);
        $this->q = QbQuestion::create(['qb_question_type_id' => $t->id, 'qb_subject_id' => $s->id, 'qb_chapter_id' => $c->id, 'question_text' => 'Q?', 'answer_text' => 'SECRET', 'status' => 'published',
            'created_by' => $this->super->id, 'published_at' => now()]);
        $this->q->occurrences()->create(['note' => 'board', 'board' => 'Dhaka', 'exam_type' => 'SSC', 'year' => 2024]);
        PlatformSetting::where('setting_key', StudentSourceService::KEY)->delete();
        (require database_path('migrations/2027_02_11_000001_start_the_question_sources_of_students.php'))->up();
        [$this->a, $this->b] = [$this->institution('comments-a'), $this->institution('comments-b')];
    }

    private function institution(string $sub): Institution
    {
        $i = $this->makeInstitution($sub);
        $i->update(['name' => strtoupper($sub)]);
        return $i;
    }

    private function person(Institution $i, string $role, string $name): User
    {
        return User::create(['institution_id' => $i->id, 'name' => $name, 'phone' => '0171' . random_int(1000000, 9999999), 'role' => $role, 'password' => 'Person@2026', 'is_active' => true]);
    }

    private function student(Institution $i, string $name, bool $open = true): User
    {
        $u = $this->person($i, 'student', $name);
        Tenancy::as($i, function () use ($u, $open) {
            LearnerProfile::create(['user_id' => $u->id, 'qb_class_level_id' => $this->class->id]);
            if ($open) $this->open($u);
        });
        return $u;
    }

    private function open(User $u): void
    {
        QbStudentUnlock::create(['student_user_id' => $u->id, 'item_type' => 'question', 'item_id' => $this->q->id, 'price' => '0.00', 'reason' => 'free', 'expires_at' => now()->addMonth()]);
    }

    private function ask(string $method, User $u, string $path, array $data = [])
    {
        $i = Institution::find($u->institution_id);
        $host = $i->id === LearnerRegistrationService::institution()->id ? LearnerRegistrationService::host() : $this->hostOf($i);
        return $this->api($method, $host, ($u->role === 'student' ? 'student/qb/' : 'question-bank/') . $path, $u, $data);
    }

    private function write(User $u, string $body, ?int $to = null) { return $this->ask('POST', $u, "questions/{$this->q->id}/comments", ['body' => $body] + ($to ? ['parent_id' => $to] : [])); }
    private function read(User $u): array { return $this->ask('GET', $u, "questions/{$this->q->id}/comments")->assertOk()->json('data'); }

    public function test_a_reader_of_another_institution_gets_the_role_and_the_class_only(): void
    {
        [$ana, $mate, $far] = [$this->student($this->a, 'Ana Rahman'), $this->student($this->a, 'Mate'), $this->student($this->b, 'Far')];
        $id = $this->write($ana, 'Is the answer right?')->assertCreated()->json('data.id');
        $this->assertSame('Ana Rahman', $this->read($mate)[0]['name']);
        $seen = $this->read($far)[0];
        $this->assertEqualsCanonicalizing(['id', 'removed', 'body', 'role', 'class', 'mine', 'hidden', 'reported', 'created_at', 'replies'], array_keys($seen));
        $this->assertSame(['student', ['name_bn' => '৯', 'name_en' => 'C9'], false], [$seen['role'], $seen['class'], $seen['mine']]);
        $reply = $this->write($far, 'I think so', $id)->assertCreated()->json('data.id');
        $this->write($ana, 'Thanks', $reply)->assertCreated();                                        // a reply to a reply stands under the same comment
        $thread = $this->read($ana);
        $this->assertCount(1, $thread);
        $this->assertSame(['I think so', 'Thanks'], array_column($thread[0]['replies'], 'body'));
        $raw = json_encode($this->ask('GET', $ana, "questions/{$this->q->id}/comments")->json());
        foreach (['Far', 'COMMENTS-B', 'institution', 'user_id', $far->phone] as $never) if ($never) $this->assertStringNotContainsString((string) $never, $raw);
        $this->assertSame([$this->a->id, $this->b->id, $this->a->id], QbQuestionComment::anyInstitution()->orderBy('id')->pluck('institution_id')->map(fn ($v) => (int) $v)->all());
        $row = collect($this->ask('GET', $far, 'questions')->assertOk()->json('data'))->firstWhere('id', $this->q->id);
        $this->assertSame(3, $row['comments']);
    }

    public function test_self_registered_students_do_not_learn_each_others_names(): void
    {
        $i = LearnerRegistrationService::institution();
        [$one, $two] = [$this->student($i, 'First Learner'), $this->student($i, 'Second Learner')];
        $this->write($one, 'Hello')->assertCreated()->assertJsonMissingPath('data.name');
        $seen = $this->read($two)[0];
        $this->assertArrayNotHasKey('name', $seen);
        $this->assertStringNotContainsString('First', json_encode($seen));
    }

    public function test_comments_need_an_open_answer(): void
    {
        $buyer = $this->student($this->a, 'Buyer');
        $this->write($buyer, 'The answer is kha')->assertCreated();
        $other = $this->student($this->a, 'Other', false);
        $this->ask('GET', $other, "questions/{$this->q->id}/comments")->assertForbidden()->assertJsonPath('error', 'qb_comments_locked');
        $this->write($other, 'x')->assertForbidden();
        $row = collect($this->ask('GET', $other, 'questions')->json('data'))->firstWhere('id', $this->q->id);
        $this->assertNull($row['comments']);
        $teacher = $this->person($this->b, 'teacher', 'Teacher');
        $this->ask('GET', $teacher, "questions/{$this->q->id}/comments")->assertForbidden();
        Tenancy::as($this->b, fn () => QbUnlock::create(['item_type' => 'question', 'item_id' => $this->q->id, 'price' => '0.00', 'reason' => 'free', 'unlocked_by' => $teacher->id]));
        $this->write($teacher, 'Yes, kha')->assertCreated()->assertJsonPath('data.role', 'teacher')->assertJsonPath('data.class', null);
        $this->assertSame('teacher', $this->read($buyer)[0]['role']);
    }

    public function test_contact_details_long_texts_and_the_thirty_first_comment_are_refused(): void
    {
        $u = $this->student($this->a, 'Writer');
        foreach (['call 01712345678', 'ফোন ০১৭১২-৩৪৫ ৬৭৮', '+880 1712 345678', '0 1 7 1 2 3 4 5 6 7 8', 'me@example.com', 'me @ example . com', 'https://x.y', 'www.example.org', 't.me/abc', 'see example.com', "017\u{200B}12345678"] as $bad) {
            $this->assertTrue(QuestionComments::hasContact($bad), $bad);
        }
        foreach (['উত্তর ১২.৫ হবে', 'x = 1.5/2', '2024 সালের বোর্ড', '10000000000 এর বর্গমূল', 'sin.cos হয় না', '৩.১৪১৫৯২৬৫৩৫', 'f(x)=x^2+1'] as $good) $this->assertFalse(QuestionComments::hasContact($good), $good);
        $this->write($u, 'call 01712345678')->assertStatus(422)->assertJsonValidationErrors('body');
        $this->write($u, str_repeat('ক', 1001))->assertStatus(422);
        $this->write($u, "  \n ")->assertStatus(422);
        $this->write($u, str_repeat('ক', 1000))->assertCreated();
        Tenancy::as($this->a, function () use ($u) {
            $c = app(QuestionComments::class);
            for ($n = 2; $n <= 30; $n++) $c->delete($u, $c->write($u, $this->q, "n $n", null)['id']);
        });
        $this->write($u, 'one more')->assertStatus(429)->assertJsonPath('error', 'qb_comments_day');   // deleting gives no new turn
        $this->travel(1)->days();
        $this->write($u, 'next day')->assertCreated();
    }

    public function test_three_reports_hide_a_comment_until_the_admin_looks(): void
    {
        [$u, $far] = [$this->student($this->a, 'Writer'), $this->student($this->b, 'Far')];
        $id = $this->write($u, 'rude')->json('data.id');
        $this->ask('POST', $u, "comments/$id/report")->assertStatus(422)->assertJsonPath('error', 'qb_comment_own');
        $this->ask('POST', $far, "comments/$id/report")->assertOk();
        $this->ask('POST', $far, "comments/$id/report")->assertOk();
        $this->assertSame(1, QbQuestionCommentReport::anyInstitution()->count());
        $this->assertTrue($this->read($far)[0]['reported']);
        foreach (['B', 'C'] as $n) $this->ask('POST', $this->student($this->b, $n), "comments/$id/report")->assertOk();
        $this->assertSame([], $this->read($far));
        $this->assertTrue($this->read($u)[0]['hidden']);
        $admin = $this->makeUser($this->a, 'admin');
        $row = $this->ask('GET', $admin, 'comment-reviews')->assertOk()->json('data.0');
        $this->assertSame(['rude', 'Writer', 3, 'waiting'], [$row['body'], $row['name'], $row['reports'], $row['state']]);
        $other = $this->makeUser($this->b, 'admin');
        $this->assertSame([], $this->ask('GET', $other, 'comment-reviews')->json('data'));
        $this->ask('PUT', $other, "comment-reviews/$id", ['hidden' => true])->assertNotFound();
        $this->ask('PUT', $admin, "comment-reviews/$id", ['hidden' => false])->assertOk();
        $this->assertCount(1, $this->read($far));
        $this->assertSame([], $this->ask('GET', $admin, 'comment-reviews')->json('data'));
        $this->ask('PUT', $admin, "comment-reviews/$id", ['hidden' => true])->assertOk();
        $this->assertSame([], $this->read($far));
        $this->assertSame(['qb_comment.restored', 'qb_comment.hidden'], AuditLog::anyInstitution()->where('action', 'like', 'qb_comment.%')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('rude', AuditLog::anyInstitution()->where('action', 'like', 'qb_comment.%')->get()->toJson());
        $central = config('tenancy.central_domains')[0];
        $seen = $this->api('GET', $central, 'super/qb/comment-reviews', $this->super)->assertOk()->json('data.0');
        $this->assertSame(['COMMENTS-A', 'hidden'], [$seen['institution'], $seen['state']]);
        $this->assertArrayNotHasKey('name', $seen);
        $this->api('PUT', $central, "super/qb/comment-reviews/$id", $this->super, ['hidden' => false])->assertOk();
        $this->assertCount(1, $this->read($far));
        $this->assertSame($this->a->id, (int) AuditLog::anyInstitution()->latest('id')->first()->institution_id);
    }

    public function test_the_admin_turns_comments_off_for_the_institution(): void
    {
        [$u, $far] = [$this->student($this->a, 'Writer'), $this->student($this->b, 'Far')];
        $this->write($u, 'hi')->assertCreated();
        $admin = $this->makeUser($this->a, 'admin');
        $this->assertTrue($this->ask('GET', $admin, 'comment-reviews')->json('meta.enabled'));
        $this->ask('PUT', $admin, 'comment-settings', ['enabled' => false])->assertOk();
        $this->ask('GET', $u, "questions/{$this->q->id}/comments")->assertForbidden()->assertJsonPath('error', 'qb_comments_off');
        $this->write($u, 'x')->assertForbidden();
        $this->assertNull(collect($this->ask('GET', $u, 'questions')->json('data'))->firstWhere('id', $this->q->id)['comments']);
        $this->assertCount(1, $this->read($far));
        $this->ask('PUT', $this->makeUser($this->b, 'teacher'), 'comment-settings', ['enabled' => false])->assertForbidden();
    }

    public function test_deleting_and_erasure_take_the_text_and_the_writer_away(): void
    {
        [$u, $far] = [$this->student($this->a, 'Writer'), $this->student($this->b, 'Far')];
        $id = $this->write($u, 'first')->json('data.id');
        $reply = $this->write($far, 'reply', $id)->json('data.id');
        $this->ask('DELETE', $far, "comments/$id")->assertNotFound();
        $this->ask('DELETE', $u, "comments/$id")->assertOk();
        $left = $this->read($far)[0];
        $this->assertSame(['id' => $id, 'removed' => true], collect($left)->except('replies')->all());
        $this->assertSame([null, null], array_values(QbQuestionComment::anyInstitution()->find($id)->only(['user_id', 'body'])));
        $this->ask('DELETE', $far, "comments/$reply")->assertOk();
        $this->assertSame(0, QbQuestionComment::anyInstitution()->count());
        $alone = $this->write($u, 'alone')->json('data.id');
        $this->ask('POST', $u, 'comments/' . $this->write($far, 'x')->json('data.id') . '/report')->assertOk();
        Tenancy::as($this->a, function () use ($u) {
            $program = \App\Models\Program::create(['name' => 'Nine', 'type' => 'class']);
            $s = Student::create(['user_id' => $u->id, 'student_id' => 'S-1', 'program_id' => $program->id, 'guardian_phone' => '01700000000', 'admission_date' => now()->toDateString()]);
            $this->actingAs($this->super);
            app(StudentErasureService::class)->anonymize($s, $this->super->id);
        });
        $this->assertNull(QbQuestionComment::anyInstitution()->find($alone));
        $this->assertSame(0, QbQuestionCommentReport::anyInstitution()->count());
    }
}
