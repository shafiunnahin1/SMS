<?php

namespace Tests\Feature\Learner;

use App\Models\{LearnerProfile, PlatformSetting, PortalPageSetting, QbChapter, QbClassLevel, QbQuestion, QbQuestionRead, QbQuestionType, QbStudentList, QbStudentListItem, QbSubject, User};
use App\Services\Learner\{LearnerRegistrationService, StudentSourceService};
use App\Services\Privacy\StudentErasureService;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D387 QBL.1: a student's own lists of questions and read marks - seen by that student alone, only questions they may see, never an answer
class StudentListsTest extends TestCase
{
    use RefreshDatabase;

    private User $super;
    private array $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->makeUser(null, 'super_admin');
        $s = QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Maths']);
        $c = QbChapter::create(['qb_subject_id' => $s->id, 'name_bn' => '১', 'name_en' => 'Ch 1']);
        $t = QbQuestionType::create(['slug' => 'mcq', 'name_bn' => 'বহুনির্বাচনী', 'name_en' => 'MCQ', 'family' => 'mcq']);
        $this->place = ['qb_question_type_id' => $t->id, 'qb_subject_id' => $s->id, 'qb_chapter_id' => $c->id];
    }

    private function question(string $note = 'board'): QbQuestion
    {
        $q = QbQuestion::create($this->place + ['question_text' => 'Q?', 'answer_text' => 'SECRET', 'status' => 'published', 'created_by' => $this->super->id, 'published_at' => now()]);
        $q->occurrences()->create(['note' => $note, 'board' => $note === 'board' ? 'Dhaka' : null, 'exam_type' => 'SSC', 'year' => 2024]);
        return $q;
    }

    private function start(): void
    {
        PlatformSetting::where('setting_key', StudentSourceService::KEY)->delete();
        (require database_path('migrations/2027_02_11_000001_start_the_question_sources_of_students.php'))->up();
    }

    private function learner(): User
    {
        $i = LearnerRegistrationService::institution();
        $u = User::create(['institution_id' => $i->id, 'name' => 'L', 'phone' => '0171' . random_int(1000000, 9999999), 'role' => 'student', 'password' => 'Learner@2026', 'is_active' => true]);
        $class = QbClassLevel::firstOrCreate(['name_en' => 'C9'], ['name_bn' => '৯', 'education_level' => 'secondary', 'is_active' => true])->id;
        Tenancy::as($i, fn () => LearnerProfile::create(['user_id' => $u->id, 'qb_class_level_id' => $class]));
        return $u;
    }

    private function ask(string $method, string $path, User $u, array $data = [])
    {
        return $this->api($method, LearnerRegistrationService::host(), 'student/qb/' . $path, $u, $data);
    }

    private function lists(User $u): array { return $this->ask('GET', 'lists', $u)->assertOk()->json('data'); }

    public function test_a_student_makes_renames_and_deletes_lists_and_the_favourites_stay(): void
    {
        $u = $this->learner();
        $fav = $this->lists($u);
        $this->assertCount(1, $fav);
        $this->assertSame([null, true, 0, 0], [$fav[0]['name'], $fav[0]['is_favourite'], $fav[0]['total'], $fav[0]['read']]);
        $id = $this->ask('POST', 'lists', $u, ['name' => '  Exam   week '])->assertCreated()->assertJsonPath('data.name', 'Exam week')->json('data.id');
        $this->ask('POST', 'lists', $u, ['name' => 'Exam week'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->ask('POST', 'lists', $u, ['name' => ' '])->assertStatus(422);
        $this->ask('PUT', "lists/{$id}", $u, ['name' => 'Exam week'])->assertOk();
        $this->ask('PUT', "lists/{$id}", $u, ['name' => 'Later'])->assertOk()->assertJsonPath('data.name', 'Later');
        $this->ask('PUT', "lists/{$fav[0]['id']}", $u, ['name' => 'X'])->assertStatus(422)->assertJsonPath('error', 'qb_list_fixed');
        $this->ask('DELETE', "lists/{$fav[0]['id']}", $u)->assertStatus(422)->assertJsonPath('error', 'qb_list_fixed');
        $this->ask('DELETE', "lists/{$id}", $u)->assertOk();
        $this->assertCount(1, $this->lists($u));
    }

    public function test_a_question_is_kept_in_several_lists_without_opening_its_answer_and_read_marks_belong_to_the_question(): void
    {
        [$a, $b, $c] = [$this->question(), $this->question(), $this->question()];
        $this->start();
        $u = $this->learner();
        $fav = $this->lists($u)[0]['id'];
        $mine = $this->ask('POST', 'lists', $u, ['name' => 'Mine'])->json('data.id');
        foreach ([[$fav, $a], [$fav, $a], [$fav, $b], [$mine, $a]] as [$l, $q]) $this->ask('PUT', "lists/{$l}/questions/{$q->id}", $u)->assertOk();
        $this->assertSame(3, $this->asTenant(LearnerRegistrationService::institution(), fn () => QbStudentListItem::count()), 'the same question once in a list');

        $rows = $this->ask('GET', 'questions', $u, ['list_id' => $fav])->assertOk()->assertJsonPath('meta.total', 2)->assertDontSee('SECRET')->json('data');
        $row = collect($rows)->firstWhere('id', $a->id);
        $this->assertEqualsCanonicalizing([$fav, $mine], $row['list_ids']);
        $this->assertFalse($row['read']);
        $this->assertFalse($row['unlocked']);

        $this->ask('PUT', "reads/{$a->id}", $u)->assertOk();
        $this->ask('PUT', "reads/{$a->id}", $u)->assertOk();
        $this->assertSame([[2, 1], [1, 1]], array_map(fn ($l) => [$l['total'], $l['read']], $this->lists($u)), 'one mark shows in every list');
        $this->assertSame([$a->id], array_column($this->ask('GET', 'questions', $u, ['read' => 1])->json('data'), 'id'));
        $this->assertEqualsCanonicalizing([$b->id, $c->id], array_column($this->ask('GET', 'questions', $u, ['read' => 0])->json('data'), 'id'));

        // the whole list; taking the press back leaves what was read before
        $new = $this->ask('POST', "lists/{$fav}/read", $u)->assertOk()->json('data.marked');
        $this->assertSame([$b->id], $new);
        $this->assertSame([2, 2], [$this->lists($u)[0]['total'], $this->lists($u)[0]['read']]);
        $this->ask('POST', 'reads/undo', $u, ['question_ids' => $new])->assertOk();
        $this->assertSame(1, $this->lists($u)[0]['read']);
        $this->ask('DELETE', "reads/{$a->id}", $u)->assertOk();
        $this->assertSame(0, $this->lists($u)[0]['read']);
        $this->ask('DELETE', "lists/{$fav}/questions/{$a->id}", $u)->assertOk();
        $this->assertSame([1, 1], array_column($this->lists($u), 'total'));
    }

    public function test_another_student_reaches_nothing_and_a_question_not_open_to_students_cannot_be_kept_or_marked(): void
    {
        [$open, $closed] = [$this->question(), $this->question('other')];
        $this->start();
        [$u, $other] = [$this->learner(), $this->learner()];
        $fav = $this->lists($u)[0]['id'];
        $list = $this->ask('POST', 'lists', $u, ['name' => 'Mine'])->json('data.id');
        $this->ask('PUT', "lists/{$list}/questions/{$open->id}", $u)->assertOk();
        $this->ask('PUT', "reads/{$open->id}", $u)->assertOk();
        $this->ask('PUT', "lists/{$list}/questions/{$closed->id}", $u)->assertNotFound();
        $this->ask('PUT', "reads/{$closed->id}", $u)->assertNotFound();

        foreach ([['PUT', "lists/{$list}", ['name' => 'X']], ['DELETE', "lists/{$list}", []], ['PUT', "lists/{$list}/questions/{$open->id}", []], ['DELETE', "lists/{$list}/questions/{$open->id}", []],
            ['POST', "lists/{$list}/read", []], ['GET', 'questions?list_id=' . $list, []], ['DELETE', "lists/{$fav}", []]] as [$m, $path, $data]) $this->ask($m, $path, $other, $data)->assertNotFound();
        $this->ask('DELETE', "reads/{$open->id}", $other)->assertOk();
        $this->ask('POST', 'reads/undo', $other, ['question_ids' => [$open->id]])->assertOk();
        $row = $this->ask('GET', 'questions', $other)->json('data.0');
        $this->assertSame([false, []], [$row['read'], $row['list_ids']]);
        $this->assertSame([1, 1], [$this->lists($u)[1]['total'], $this->lists($u)[1]['read']], 'the other student changed nothing');
        $school = $this->makeInstitution('elsewhere');
        $this->api('PUT', $this->hostOf($school), "student/qb/lists/{$list}", $this->makeUser($school, 'student'), ['name' => 'X'])->assertNotFound();
        $this->api('GET', LearnerRegistrationService::host(), 'student/qb/lists')->assertUnauthorized();
    }

    public function test_a_question_whose_source_closes_leaves_the_count_and_the_limits_hold(): void
    {
        $q = $this->question();
        $this->start();
        $u = $this->learner();
        $fav = $this->lists($u)[0]['id'];
        $this->ask('PUT', "lists/{$fav}/questions/{$q->id}", $u)->assertOk();
        $this->asTenant(LearnerRegistrationService::institution(), function () use ($u) { foreach (range(1, 49) as $n) QbStudentList::create(['student_user_id' => $u->id, 'name' => "L{$n}"]); });
        $this->ask('POST', 'lists', $u, ['name' => 'One more'])->assertStatus(422)->assertJsonPath('error', 'qb_lists_full');
        $q->occurrences()->delete();
        $q->occurrences()->create(['note' => 'other', 'exam_type' => 'Guide']);
        $this->assertSame(0, $this->lists($u)[0]['total']);
        $this->assertSame([], $this->ask('GET', 'questions', $u, ['list_id' => $fav])->json('data'));
        $this->assertSame([], $this->ask('POST', "lists/{$fav}/read", $u)->json('data.marked'));
    }

    public function test_the_erasure_of_a_student_removes_the_lists_and_marks(): void
    {
        $q = $this->question();
        $i = $this->makeInstitution('lists-school');
        $u = $this->makeUser($i, 'student');
        $other = User::create(['institution_id' => $i->id, 'name' => 'O', 'phone' => '01710000001', 'role' => 'student', 'password' => 'Student@2026', 'is_active' => true]);
        $this->asTenant($i, function () use ($q, $u, $other) {
            foreach ([$u, $other] as $x) {
                QbStudentList::create(['student_user_id' => $x->id, 'name' => 'Mine'])->items()->create(['qb_question_id' => $q->id]);
                QbQuestionRead::create(['student_user_id' => $x->id, 'qb_question_id' => $q->id]);
            }
            $program = \App\Models\Program::create(['name' => 'Nine', 'type' => 'class']);
            $s = \App\Models\Student::create(['user_id' => $u->id, 'student_id' => 'S-1', 'program_id' => $program->id, 'guardian_phone' => '01700000000', 'admission_date' => now()->toDateString()]);
            \App\Models\Student::create(['user_id' => $other->id, 'student_id' => 'S-2', 'program_id' => $program->id, 'guardian_phone' => '01700000001', 'admission_date' => now()->toDateString()]);
            $this->actingAs($this->super);
            app(StudentErasureService::class)->anonymize($s, $this->super->id);
            $this->assertSame([$other->id], QbStudentList::pluck('student_user_id')->all());
            $this->assertSame([$other->id], QbQuestionRead::pluck('student_user_id')->all());
            $this->assertSame(1, QbStudentListItem::count());
        });
    }

    /** the bodies of the reading-time messages of this person, oldest first */
    private function told(User $u): array
    {
        return $u->notifications()->reorder('created_at')->get()->filter(fn ($n) => $n->data['type'] === 'qb_list_due')->map(fn ($n) => $n->data['body'])->values()->all();
    }

    private function inDhaka(string $at): string { return CarbonImmutable::parse($at)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'); }

    private function sweep(string $at): void
    {
        $this->travelTo(CarbonImmutable::parse($at, 'Asia/Dhaka'));
        $this->artisan('qb:list-reminders')->assertSuccessful();
    }

    // D387 (2) QBL.2
    public function test_a_reading_time_once_tells_the_student_one_time_and_only_while_a_question_is_unread(): void
    {
        $this->start();
        [$a, $b] = [$this->question(), $this->question()];
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Asia/Dhaka'));   // a Monday
        $u = $this->learner();
        $id = $this->ask('POST', 'lists', $u, ['name' => 'Exam'])->json('data.id');
        foreach ([$a, $b] as $q) $this->ask('PUT', "lists/{$id}/questions/{$q->id}", $u)->assertOk();
        $this->ask('PUT', "reads/{$a->id}", $u)->assertOk();

        $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2027-03-01T09:59'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2029-03-01T09:59'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->ask('PUT', "lists/{$id}/reminder", $u, [])->assertStatus(422);
        $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2027-03-01T20:30', 'days' => [1], 'time' => '20:30'])->assertStatus(422);
        $this->ask('PUT', "lists/{$id}/reminder", $this->learner(), ['at' => '2027-03-01T20:30'])->assertNotFound();
        $set = $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2027-03-01T20:30'])->assertOk()->json('data.reminder');
        $this->assertSame(['2027-03-01 20:30', null], [$this->inDhaka($set['at']), $set['days']]);

        $this->sweep('2027-03-01 20:29');
        $this->assertSame([], $this->told($u));
        $this->sweep('2027-03-01 20:30');
        $this->sweep('2027-03-01 20:31');
        $this->assertSame(['"Exam" তালিকার 1টি প্রশ্ন পড়া বাকি।'], $this->told($u));
        $this->assertSame($id, $u->notifications()->first()->data['data']['list_id'] ?? $u->notifications()->first()->data['list_id'] ?? null);
        $this->assertNull(collect($this->lists($u))->firstWhere('id', $id)['reminder']);

        // everything read, or an empty list: the time goes by unsaid
        $this->ask('PUT', "reads/{$b->id}", $u)->assertOk();
        $favourites = $this->lists($u)[0]['id'];
        foreach ([$id, $favourites] as $l) $this->ask('PUT', "lists/{$l}/reminder", $u, ['at' => '2027-03-02T08:00'])->assertOk();
        $this->sweep('2027-03-02 08:00');
        $this->assertCount(1, $this->told($u));
        // a time taken off, and one the server slept through
        $this->ask('DELETE', "reads/{$b->id}", $u)->assertOk();
        $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2027-03-02T09:00'])->assertOk();
        $this->ask('DELETE', "lists/{$id}/reminder", $u)->assertOk();
        $this->sweep('2027-03-02 09:00');
        $this->ask('PUT', "lists/{$id}/reminder", $u, ['at' => '2027-03-02T10:00'])->assertOk();
        $this->sweep('2027-03-03 10:00');
        $this->assertCount(1, $this->told($u));
        $this->assertSame(0, QbStudentList::anyInstitution()->whereNotNull('remind_at')->count());
    }

    public function test_a_weekly_reading_time_comes_back_on_its_days_and_stays_silent_for_a_closed_account_or_a_hidden_page(): void
    {
        $this->start();
        $q = $this->question();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Asia/Dhaka'));   // a Monday
        $u = $this->learner();
        $fav = $this->lists($u)[0]['id'];
        $this->ask('PUT', "lists/{$fav}/questions/{$q->id}", $u)->assertOk();
        foreach ([['days' => [], 'time' => '07:00'], ['days' => [8], 'time' => '07:00'], ['days' => [1]], ['days' => [1], 'time' => '7 pm']] as $bad) $this->ask('PUT', "lists/{$fav}/reminder", $u, $bad)->assertStatus(422);
        // 00:30 in Dhaka is still the day before in UTC; Monday 00:30 is over, so Wednesday comes first
        $this->ask('PUT', "lists/{$fav}/reminder", $u, ['days' => [3, 1], 'time' => '00:30'])->assertOk()->assertJsonPath('data.reminder.days', [1, 3]);
        $this->assertSame('2027-03-03 00:30', $this->inDhaka($this->lists($u)[0]['reminder']['at']));
        $this->sweep('2027-03-03 00:30');
        $this->sweep('2027-03-03 00:31');
        $this->assertSame(['পছন্দের তালিকার 1টি প্রশ্ন পড়া বাকি।'], $this->told($u));
        $this->assertSame('2027-03-08 00:30', $this->inDhaka($this->lists($u)[0]['reminder']['at']));
        $this->sweep('2027-03-08 00:30');
        $this->assertCount(2, $this->told($u));
        $i = LearnerRegistrationService::institution();
        $this->asTenant($i, fn () => PortalPageSetting::create(['portal' => 'student', 'page_key' => 'question-bank', 'mode' => 'off']));
        $this->sweep('2027-03-10 00:30');
        $this->asTenant($i, fn () => PortalPageSetting::query()->delete());
        $u->update(['is_active' => false]);
        $this->sweep('2027-03-15 00:30');
        $this->assertCount(2, $this->told($u));
        $this->assertSame('2027-03-17 00:30', $this->inDhaka(QbStudentList::anyInstitution()->find($fav)->remind_at->toIso8601String()));
    }
}
