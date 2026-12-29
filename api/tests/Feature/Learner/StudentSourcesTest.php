<?php

namespace Tests\Feature\Learner;

use App\Models\{AuditLog, LearnerProfile, PageGuide, PlatformSetting, QbChapter, QbClassLevel, QbPrice, QbQuestion, QbQuestionOccurrence, QbQuestionType, QbStudentScopeAccess, QbSubject, User};
use App\Services\Learner\{LearnerRegistrationService, StudentSourceService};
use App\Support\{QbSource, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// D382 / D384 QBSRC.1: students see and buy only questions with an open source; the Super Admin sets the sources; a new name stays closed and
// is marked new; what a student bought stays open; teachers are not touched. All names here are invented.
class StudentSourcesTest extends TestCase
{
    use RefreshDatabase;

    private User $super;
    private QbSubject $math;
    private QbChapter $ch;
    private int $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = $this->makeUser(null, 'super_admin');
        $this->math = QbSubject::create(['name_bn' => 'গণিত', 'name_en' => 'Maths']);
        $this->ch = QbChapter::create(['qb_subject_id' => $this->math->id, 'name_bn' => '১', 'name_en' => 'Ch 1']);
        $this->type = QbQuestionType::create(['slug' => 'mcq', 'name_bn' => 'বহুনির্বাচনী', 'name_en' => 'MCQ', 'family' => 'mcq'])->id;
        foreach (['chapter_pack', 'question_answer'] as $kind) QbPrice::create(['audience' => 'student', 'item_kind' => $kind, 'amount' => '0.00', 'effective_from' => now()->subDay(),
            'qb_question_type_id' => $kind === 'question_answer' ? $this->type : null, 'created_by' => $this->super->id]);
    }

    private function question(?array ...$sources): QbQuestion
    {
        $q = QbQuestion::create(['qb_question_type_id' => $this->type, 'qb_subject_id' => $this->math->id, 'qb_chapter_id' => $this->ch->id, 'question_text' => 'Q?', 'answer_text' => 'SECRET',
            'status' => 'published', 'created_by' => $this->super->id, 'published_at' => now()]);
        foreach ($sources as $s) $q->occurrences()->create($s);
        $q->options()->create(['label' => 'ক', 'content_text' => '4', 'is_correct' => true, 'sort_order' => 0]);
        return $q;
    }

    private function learner(): User
    {
        $i = LearnerRegistrationService::institution();
        $u = User::create(['institution_id' => $i->id, 'name' => 'L', 'phone' => '0171' . random_int(1000000, 9999999), 'role' => 'student', 'password' => 'Learner@2026', 'is_active' => true]);
        $class = QbClassLevel::firstOrCreate(['name_en' => 'C9'], ['name_bn' => '৯', 'education_level' => 'secondary', 'is_active' => true])->id;
        Tenancy::as($i, fn () => LearnerProfile::create(['user_id' => $u->id, 'qb_class_level_id' => $class]));
        return $u;
    }

    /** the rule starts now, on the questions there are */
    private function start(): void
    {
        PlatformSetting::where('setting_key', StudentSourceService::KEY)->delete();
        (require database_path('migrations/2027_02_11_000001_start_the_question_sources_of_students.php'))->up();
    }

    private function seen(User $u, array $filter = [], ?string $host = null): array
    {
        return collect($this->api('GET', $host ?? LearnerRegistrationService::host(), 'student/qb/questions', $u, $filter)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    private function one(User $u, QbQuestion $q)
    {
        return $this->api('GET', LearnerRegistrationService::host(), "student/qb/questions/{$q->id}", $u);
    }

    private function buy(User $u, string $type, int $id)
    {
        return $this->api('POST', LearnerRegistrationService::host(), 'student/qb/orders', $u, ['items' => [['item_type' => $type, 'item_id' => $id]]]);
    }

    private function save(array $whole, array $open = [])
    {
        return $this->api('PUT', config('tenancy.central_domains')[0], 'super/qb/student-sources', $this->super, ['whole' => $whole, 'open' => $open]);
    }

    private function page(): array
    {
        return $this->api('GET', config('tenancy.central_domains')[0], 'super/qb/student-sources', $this->super)->assertOk()->json('data');
    }

    /** @return array<string, array{0: array, 1: string, 2: string}> a source row => its type and name (D384 (1), (2)) */
    public static function forms(): array
    {
        return [
            'the editor: a board' => [['note' => 'board', 'board' => 'ঢা.বো.', 'institution_name' => 'ঢাকা বোর্ড', 'exam_type' => 'SSC', 'year' => 2023], 'board', 'SSC'],
            'the editor: a school, its short name in the board field' => [['note' => 'school', 'board' => 'আউবি', 'institution_name' => 'আলো উচ্চ বিদ্যালয়', 'exam_type' => 'টেস্ট পরীক্ষা'], 'school', 'টেস্ট পরীক্ষা'],
            'the editor: a book without an exam' => [['note' => 'book', 'institution_name' => 'বীজগণিত কলেজ সংস্করণ'], 'book', ''],
            'the editor, other letter case' => [['note' => ' Model_Test ', 'board' => 'x'], 'model_test', ''],
            'an admission test, whatever else is filled' => [['board' => 'ঢাকা', 'institution_name' => 'আলো বিশ্ববিদ্যালয়', 'exam_type' => 'ভর্তি পরীক্ষা'], 'admission', 'ভর্তি পরীক্ষা'],
            'admission in English' => [['exam_type' => 'University Admission'], 'admission', 'University Admission'],
            'imported: a board with a free note' => [['board' => 'রাজশাহী', 'exam_type' => 'এসএসসি', 'note' => 'গণিত · #12', 'year' => 2022], 'board', 'এসএসসি'],
            'a board alone' => [['board' => 'সিলেট'], 'board', ''],
            'a model test at a school' => [['institution_name' => 'আলো স্কুল', 'exam_type' => 'মডেল টেস্ট'], 'model_test', 'মডেল টেস্ট'],
            'a model test in English' => [['exam_type' => 'SSC Model-Test 3'], 'model_test', 'SSC Model-Test 3'],
            'a madrasa by its name' => [['institution_name' => 'নূর দাখিল মাদ্রাসা', 'exam_type' => 'নির্বাচনী পরীক্ষা'], 'madrasa', 'নির্বাচনী পরীক্ষা'],
            'the other spelling of madrasa' => [['institution_name' => 'নূর আলিম মাদরাসা'], 'madrasa', ''],
            'a college by its name' => [['institution_name' => 'Alo Cantonment COLLEGE', 'exam_type' => 'Test Exam'], 'college', 'Test Exam'],
            'any other institution is a school' => [['institution_name' => 'আলো বালিকা উচ্চ বিদ্যালয়', 'exam_type' => 'বার্ষিক পরীক্ষা'], 'school', 'বার্ষিক পরীক্ষা'],
            'a guide: the note without its brackets' => [['note' => 'Guide  practice (page 12) [ch 3]'], 'other', 'Guide practice'],
            'only brackets' => [['note' => '(পৃষ্ঠা ৫)'], 'other', ''],
            'a year alone' => [['year' => 2020], 'other', ''],
            'empty texts' => [['board' => ' ', 'institution_name' => '', 'exam_type' => ' '], 'other', ''],
        ];
    }

    /** Every form of source of the published questions on the live site (D384 (5); read by the owner on 2026-12-29): row, type, name, open at the start */
    private const LIVE = [
        [['board' => 'ঢাকা', 'exam_type' => 'SSC'], 'board', 'SSC', true],
        [['board' => 'ঢাকা', 'exam_type' => 'SSC', 'note' => 'sattacademy'], 'board', 'SSC', true],
        [['note' => 'গাইড অনুশীলন প্রশ্ন'], 'other', 'গাইড অনুশীলন প্রশ্ন', false],
        [['institution_name' => 'আলো উচ্চ বিদ্যালয়', 'exam_type' => 'নির্বাচনী পরীক্ষা'], 'school', 'নির্বাচনী পরীক্ষা', true],
        [['institution_name' => 'আলো উচ্চ বিদ্যালয়', 'exam_type' => 'স্কুল পরীক্ষা', 'note' => 'গাইড উৎস'], 'school', 'স্কুল পরীক্ষা', false],
        [['institution_name' => 'আলো স্কুল অ্যান্ড কলেজ', 'exam_type' => 'স্কুল পরীক্ষা', 'note' => 'গাইড উৎস'], 'college', 'স্কুল পরীক্ষা', false],
        [['board' => 'যশোর', 'exam_type' => 'SSC', 'note' => 'গাইড উৎস'], 'board', 'SSC', true],
        [['note' => 'গাইড অনুশীলন প্রশ্ন (সংক্ষিপ্ত)'], 'other', 'গাইড অনুশীলন প্রশ্ন', false],
        [['note' => 'গাইড অনুশীলন প্রশ্ন (সৃজনশীল)'], 'other', 'গাইড অনুশীলন প্রশ্ন', false],
        [['note' => 'গাইড অনুশীলন প্রশ্ন (বর্ণনামূলক)'], 'other', 'গাইড অনুশীলন প্রশ্ন', false],
    ];

    public function test_every_form_of_source_on_the_live_site(): void
    {
        $open = [];
        foreach (self::LIVE as [$row, $type, $name, $isOpen]) {
            $q = $this->question($row);
            $label = app(StudentSourceService::class)->labels([$q->id])[$q->id][0];
            $this->assertSame([$type, $name], [$label['type'], $label['name']], json_encode($row, JSON_UNESCAPED_UNICODE));
            if ($isOpen) $open[] = $q->id;
        }
        $this->start();
        $this->assertSame($open, $this->seen($this->learner()));
        $names = collect($this->page()['types'])->flatMap(fn ($t) => array_map(fn ($n) => [$t['type'], $n['label'], $n['questions'], $n['open'], $n['is_new']], $t['names']))->all();
        $this->assertEqualsCanonicalizing([['board', 'SSC', 3, true, false], ['school', 'নির্বাচনী পরীক্ষা', 1, true, false], ['school', 'স্কুল পরীক্ষা', 1, false, false],
            ['college', 'স্কুল পরীক্ষা', 1, false, false], ['other', 'গাইড অনুশীলন প্রশ্ন', 4, false, false]], $names);
    }

    #[DataProvider('forms')]
    public function test_the_source_type_and_name_of_a_row(array $row, string $type, string $name): void
    {
        $q = $this->question($row);
        $this->assertSame([$type, $name === '' ? null : $name], array_values(collect(app(StudentSourceService::class)->labels([$q->id])[$q->id][0])->only(['type', 'name'])->all()));
        $found = app(StudentSourceService::class)->found()->sole();
        $this->assertSame([$type, QbSource::key($name), 1], [$found->type, $found->name, (int) $found->questions], 'the counts use the same rule, and the database writes a name as QbSource::key() does');
        $this->assertSame($row, collect(QbQuestionOccurrence::sole()->only(array_keys($row)))->all(), 'the source itself is not changed');
    }

    public function test_which_names_are_a_test_exam(): void
    {
        foreach (['নির্বাচনী পরীক্ষা', 'এসএসসি নির্বাচনী পরীক্ষা ২০২৫', 'টেস্ট পরীক্ষা', 'টেস্ট', 'Test', 'SSC TEST Exam 2025', 'Selection Test', 'বহুনির্বাচনী টেস্ট পরীক্ষা'] as $n) $this->assertTrue(QbSource::isSelectionTest($n), $n);
        foreach (['', 'প্রাক-নির্বাচনী পরীক্ষা', 'Pre-Test', 'Pretest exam', 'মডেল টেস্ট', 'Model Test', 'ক্লাস টেস্ট', 'Class Test', 'সাপ্তাহিক টেস্ট', 'বহুনির্বাচনী', 'টেস্ট পেপার', 'Test Papers', 'Practice test',
            'অর্ধবার্ষিক পরীক্ষা', 'বার্ষিক পরীক্ষা', 'Final', 'Latest', 'SSC'] as $n) $this->assertFalse(QbSource::isSelectionTest($n), $n);
    }

    public function test_at_the_start_board_admission_and_test_exams_are_open_and_a_new_name_waits(): void
    {
        $board = $this->question(['board' => 'ঢাকা', 'exam_type' => 'SSC', 'year' => 2023]);
        $admission = $this->question(['exam_type' => 'ভর্তি পরীক্ষা']);
        $test = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'টেস্ট পরীক্ষা']);
        $yearly = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'বার্ষিক  পরীক্ষা']);
        $guide = $this->question(['note' => 'Guide practice (1)']);
        $none = $this->question();
        $both = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'বার্ষিক পরীক্ষা'], ['board' => 'যশোর']);
        $this->start();
        $u = $this->learner();
        $this->assertSame([$board->id, $admission->id, $test->id, $both->id], $this->seen($u));
        foreach ([$yearly, $guide, $none] as $q) {
            $this->one($u, $q)->assertNotFound();
            $this->buy($u, 'question', $q->id)->assertNotFound();
        }
        // the same for a student of an institution
        $school = $this->makeInstitution('alo');
        $this->assertSame([$board->id, $admission->id, $test->id, $both->id], $this->seen($this->makeUser($school, 'student'), [], $this->hostOf($school)));

        $new = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'নির্বাচনী পরীক্ষা ২০২৭']);
        $laterBoard = $this->question(['board' => 'বরিশাল', 'exam_type' => 'HSC']);
        $this->assertSame([$board->id, $admission->id, $test->id, $both->id, $laterBoard->id], $this->seen($u), 'a new name waits for the Super Admin, a new name of a type open as a whole does not');

        $page = $this->page();
        $this->assertSame([9, 5, 1], [$page['published'], $page['open_to_students'], $page['without_source']]);
        $types = collect($page['types'])->keyBy('type');
        $this->assertSame(QbSource::TYPES, $types->keys()->all());
        $this->assertSame([true, 3], [$types['board']['whole'], $types['board']['questions']]);
        $this->assertSame([false, 4], [$types['school']['whole'], $types['school']['questions']]);
        $this->assertEqualsCanonicalizing([['বার্ষিক পরীক্ষা', 2, false, false], ['টেস্ট পরীক্ষা', 1, true, false], ['নির্বাচনী পরীক্ষা ২০২৭', 1, false, true]],
            array_map(fn ($n) => [$n['label'], $n['questions'], $n['open'], $n['is_new']], $types['school']['names']), 'other spaces are the same name');
        $this->assertSame($new->id, $this->question()->id - 2);
    }

    public function test_the_super_admin_opens_and_closes_and_it_is_audited(): void
    {
        $yearly = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'Yearly Exam']);
        $yearly2 = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'YEARLY  exam']);
        $final = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'Final']);
        $nameless = $this->question(['institution_name' => 'আলো স্কুল']);
        $board = $this->question(['board' => 'ঢাকা']);
        $this->start();
        $u = $this->learner();
        $audits = fn () => Tenancy::withoutTenancy(fn () => AuditLog::where('action', 'qb.student_sources')->orderByDesc('id')->get()->pluck('new_data')->all());

        $this->travel(1)->minutes();
        $r = $this->save(['admission'], [['type' => 'school', 'name' => ' yearly EXAM '], ['type' => 'school', 'name' => null], ['type' => 'school', 'name' => 'Invented']])->assertOk();
        $this->assertSame(['super_admin', 3], [$r->json('data.updated_by'), $r->json('data.open_to_students')]);
        $this->assertSame([$yearly->id, $yearly2->id, $nameless->id], $this->seen($u), 'letter case and spaces do not matter; the rows without a name have their own switch');
        $this->assertEqualsCanonicalizing(['school: ', 'school: yearly exam'], $audits()[0]['opened'], 'a name no question has is not taken');
        $this->assertSame(['board: *'], $audits()[0]['closed']);
        $this->save(['admission'], [['type' => 'school', 'name' => 'yearly exam'], ['type' => 'school', 'name' => '']])->assertOk();
        $this->assertCount(1, $audits(), 'nothing changed, nothing logged');

        // open, but its questions are gone for now: another save does not close it
        QbQuestionOccurrence::whereIn('qb_question_id', [$yearly->id, $yearly2->id])->update(['exam_type' => 'Moved']);
        $this->travel(1)->minutes();
        $this->save(['school', 'board'])->assertOk();
        $this->assertSame([$yearly->id, $yearly2->id, $final->id, $nameless->id, $board->id], $this->seen($u));
        $this->assertSame([], collect($this->page()['types'])->flatMap(fn ($t) => $t['names'])->where('is_new', true)->all(), 'a saved page has been seen');
        QbQuestionOccurrence::where('exam_type', 'Moved')->update(['exam_type' => 'Yearly exam']);
        $this->travel(1)->minutes();
        $this->save(['board'], [['type' => 'school', 'name' => 'yearly exam']])->assertOk();
        $this->assertSame([$yearly->id, $yearly2->id, $board->id], $this->seen($u));

        $this->save(['galaxy'])->assertStatus(422);
        $this->save([], [['type' => 'galaxy', 'name' => 'x']])->assertStatus(422);
        $this->api('PUT', config('tenancy.central_domains')[0], 'super/qb/student-sources', $this->super, ['whole' => ['board']])->assertStatus(422);
        foreach (['content_writer', 'content_moderator'] as $role) $this->api('GET', config('tenancy.central_domains')[0], 'super/qb/student-sources', $this->makeUser(null, $role))->assertForbidden();
        $this->save([])->assertOk();
        $this->assertSame([], $this->seen($u), 'everything closed is allowed');
    }

    public function test_the_student_sees_the_source_and_filters_by_it(): void
    {
        $ssc = $this->question(['board' => 'ঢাকা', 'exam_type' => 'SSC', 'year' => 2023]);
        $hsc = $this->question(['board' => 'ঢাকা', 'exam_type' => 'HSC', 'year' => 2024]);
        $adm = $this->question(['exam_type' => 'ভর্তি পরীক্ষা', 'institution_name' => 'আলো বিশ্ববিদ্যালয়']);
        $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'বার্ষিক পরীক্ষা']);
        $this->start();
        $u = $this->learner();
        $r = $this->api('GET', LearnerRegistrationService::host(), 'student/qb/questions', $u, ['facets' => 1])->assertOk();
        $this->assertSame([['type' => 'board', 'name' => 'SSC', 'board' => 'ঢাকা', 'institution_name' => null, 'year' => 2023]], collect($r->json('data'))->firstWhere('id', $ssc->id)['sources']);
        $this->assertEqualsCanonicalizing([['board', 'SSC', 1], ['board', 'HSC', 1], ['admission', 'ভর্তি পরীক্ষা', 1]], array_map(fn ($s) => [$s['type'], $s['label'], $s['questions']], $r->json('meta.sources')), 'only sources of questions the student gets');
        $this->assertArrayNotHasKey('answer_text', $r->json('data.0'));
        $this->assertSame([$ssc->id, $hsc->id], $this->seen($u, ['source_type' => 'board']));
        $this->assertSame([$hsc->id], $this->seen($u, ['source_type' => 'board', 'source_name' => 'hsc']));
        $this->assertSame([$adm->id], $this->seen($u, ['source_type' => 'admission']));
        $this->assertSame([], $this->seen($u, ['source_type' => 'school']), 'the filter opens nothing');
        $this->api('GET', LearnerRegistrationService::host(), 'student/qb/questions', $u, ['source_type' => 'x'])->assertStatus(422);
        $this->assertSame('SSC', $this->one($u, $ssc)->assertOk()->json('data.sources.0.name'));
    }

    /** QB.9 follow-up (owner 2026-12-29): the student's list has the filters of the teacher's list - the question type and the year too */
    public function test_the_student_filters_by_question_type_and_year_and_gets_only_choices_of_what_they_may_see(): void
    {
        $this->start();
        $u = $this->learner();
        $a = $this->question(['note' => 'board', 'exam_type' => 'SSC', 'year' => 2023]);
        $b = $this->question(['note' => 'board', 'exam_type' => 'SSC', 'year' => 2024]);
        $short = QbQuestionType::create(['slug' => 'short', 'name_bn' => 'সংক্ষিপ্ত', 'name_en' => 'Short', 'family' => 'short'])->id;
        $b->update(['qb_question_type_id' => $short]);
        $closed = $this->question(['note' => 'school', 'exam_type' => 'বার্ষিক', 'year' => 1999]);
        $closed->update(['qb_question_type_id' => QbQuestionType::create(['slug' => 'essay', 'name_bn' => 'রচনা', 'name_en' => 'Essay', 'family' => 'writing'])->id]);
        $class = QbClassLevel::where('name_en', 'C9')->value('id');
        $a->classLevels()->attach($class);

        $r = $this->api('GET', LearnerRegistrationService::host(), 'student/qb/questions', $u, ['facets' => 1])->assertOk();
        $this->assertSame([$this->type, $short], collect($r->json('meta.question_types'))->pluck('id')->sort()->values()->all());
        $this->assertSame([2024, 2023], $r->json('meta.years'));
        $this->assertSame([$class], collect($r->json('data'))->firstWhere('id', $a->id)['class_level_ids']);
        $this->assertStringNotContainsString('SECRET', $r->getContent());
        $this->assertSame([$b->id], $this->seen($u, ['question_type_id' => $short]));
        $this->assertSame([$a->id], $this->seen($u, ['year' => 2023]));
        $this->assertSame([], $this->seen($u, ['year' => 2023, 'question_type_id' => $short]));
        $this->assertSame([], $this->seen($u, ['year' => 1999]));
        $this->assertSame([$a->id], $this->seen($u, ['class_level_id' => $class]));
        $this->assertSame(['id' => $short, 'slug' => 'short', 'name_bn' => 'সংক্ষিপ্ত', 'name_en' => 'Short', 'structure' => null], collect($r->json('data'))->firstWhere('id', $b->id)['type']);
        $rows = collect($r->json('data'))->keyBy('id');   // the price of a locked question is on the list; a type without a price is not for sale
        $this->assertSame(['0.00', null], [$rows[$a->id]['price'], $rows[$b->id]['price']]);
        $this->api('GET', LearnerRegistrationService::host(), 'student/qb/questions', $u, ['year' => 'x'])->assertStatus(422);
    }

    public function test_what_was_bought_stays_open_when_a_source_closes(): void
    {
        $before = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'Final']);
        $none = $this->question();
        $old = $this->learner();
        Tenancy::as(LearnerRegistrationService::institution(), fn () => QbStudentScopeAccess::create(['student_user_id' => $old->id, 'scope' => 'chapter', 'qb_chapter_id' => $this->ch->id, 'price' => '0.00',
            'starts_at' => now()->subDays(10), 'expires_at' => now()->addYear()]));   // bought before there was a rule
        $board = $this->question(['board' => 'ঢাকা', 'exam_type' => 'SSC']);
        $adm = $this->question(['exam_type' => 'ভর্তি পরীক্ষা']);
        $this->start();
        $this->travel(5)->minutes();
        [$single, $pack, $plain] = [$this->learner(), $this->learner(), $this->learner()];
        $this->buy($single, 'question', $board->id)->assertOk()->assertJsonPath('data.opened', 1);
        $this->buy($pack, 'chapter_pack', $this->ch->id)->assertOk()->assertJsonPath('data.opened', 1);
        $this->assertSame([$board->id, $adm->id], $this->seen($pack), 'a pack opens no closed source');
        $this->one($pack, $before)->assertNotFound();

        $this->travel(5)->minutes();
        $this->save(['admission'])->assertOk();            // boards close
        $this->assertSame([$adm->id], $this->seen($plain));
        $this->assertSame([$board->id, $adm->id], $this->seen($single));
        $this->assertTrue($this->one($single, $board)->assertOk()->json('data.unlocked'));
        $this->assertSame([true, true], [$this->one($pack, $board)->json('data.unlocked'), $this->one($pack, $adm)->json('data.unlocked')]);
        $this->assertSame([$before->id, $none->id, $board->id, $adm->id], $this->seen($old), 'a pack from before the rule keeps every question');
        $this->travel(1)->minutes();
        $late = $this->learner();
        $this->buy($late, 'chapter_pack', $this->ch->id)->assertOk();
        $this->one($late, $board)->assertNotFound();
        $practice = fn (User $u) => collect($this->api('POST', LearnerRegistrationService::host(), 'student/qb/practice', $u, ['qb_subject_id' => $this->math->id])->assertCreated()->json('data.questions'))->pluck('id')->sort()->values()->all();
        $this->assertSame([[$board->id, $adm->id], [$adm->id]], [$practice($pack), $practice($late)]);

        $this->travel(5)->minutes();
        $this->save(['admission', 'school'])->assertOk();  // a source opened later comes into the packs too
        $this->assertTrue($this->one($late, $before)->assertOk()->json('data.unlocked'));
        $this->travelTo(now()->addYears(2));
        $this->assertSame([$before->id, $adm->id], $this->seen($single), 'until the validity ends');
    }

    public function test_an_empty_bank_starts_with_boards_and_admission_and_every_name_waits(): void
    {
        $this->start();
        $this->assertFalse(PlatformSetting::where('setting_key', StudentSourceService::KEY)->exists());
        $board = $this->question(['board' => 'ঢাকা']);
        $test = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'টেস্ট পরীক্ষা']);
        $u = $this->learner();
        $this->buy($u, 'chapter_pack', $this->ch->id)->assertOk();
        $this->assertSame([$board->id], $this->seen($u));
        $this->travel(1)->minutes();
        $this->save(['board', 'admission'])->assertOk();
        $this->assertSame([$board->id], $this->seen($u), 'the first save makes no earlier pack a pack from before the rule');
        $this->travel(1)->minutes();
        $this->save(['board', 'admission'], [['type' => 'school', 'name' => 'টেস্ট পরীক্ষা']])->assertOk();
        $this->assertSame([$board->id, $test->id], $this->seen($u));
    }

    // QBSRC.2: the student's guide tells about the choice by source; a text the Super Admin has edited is left alone
    public function test_the_guide_of_the_students_page_gets_the_new_line_once(): void
    {
        $guide = fn (?int $by) => PageGuide::create(['page_key' => 'student/question-bank', 'version' => 1, 'updated_by' => $by, 'title_bn' => 'ক', 'title_en' => 'A',
            'steps_bn' => "বিষয়, অধ্যায় ও টপিক বেছে নিন।\n২", 'steps_en' => "Pick the subject, chapter and topic.\n2", 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        PageGuide::where('page_key', 'student/question-bank')->delete();
        $m = require database_path('migrations/2027_02_12_000001_update_the_student_question_bank_page_guide.php');
        $g = $guide(null);
        $m->up();
        $m->up();
        $g->refresh();
        [$bn, $en] = [explode("\n", $g->steps_bn), explode("\n", $g->steps_en)];
        $this->assertSame([2, 3, 3, '২', '2'], [$g->version, count($bn), count($en), $bn[2], $en[2]]);
        $this->assertStringContainsString('"উৎস"', $bn[1]);
        $this->assertStringContainsString('"Source"', $en[1]);
        $g->delete();
        $own = $guide($this->super->id);
        $m->up();
        $this->assertSame(1, $own->fresh()->version);
    }

    public function test_teachers_are_not_touched(): void
    {
        $closed = $this->question(['institution_name' => 'আলো স্কুল', 'exam_type' => 'Final']);
        $none = $this->question();
        $this->start();
        $school = $this->makeInstitution('alo');
        $rows = $this->api('GET', $this->hostOf($school), 'question-bank/questions', $this->makeUser($school, 'admin'))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$closed->id, $none->id], array_column($rows, 'id'));
    }

    /** the editor shows what the students' check takes a row for, and a save that sends the note back leaves the type as it was */
    public function test_the_editor_gets_the_worked_out_type_of_every_row(): void
    {
        $q = $this->question(['board' => 'Dhaka', 'exam_type' => 'SSC', 'note' => 'some site'], ['institution_name' => 'আলো কলেজ'], ['note' => 'book']);
        $get = fn () => $this->api('GET', 'admin.' . config('tenancy.base_domain'), "writer/questions/{$q->id}", $this->super)->assertOk()->json('data');
        $before = $get();
        $rows = $before['occurrences'];
        $this->assertSame([['board', 'some site'], ['college', null], ['book', 'book']], array_map(null, $before['source_types'], array_column($rows, 'note')));
        $body = ['qb_question_type_id' => $this->type, 'qb_subject_id' => $this->math->id, 'qb_chapter_id' => $this->ch->id, 'difficulty' => 1, 'marks' => '1', 'question_text' => 'Q?',
            'options' => [['label' => 'ক', 'content_text' => '4', 'is_correct' => true], ['label' => 'খ', 'content_text' => '5', 'is_correct' => false]], 'occurrences' => $rows];
        $this->api('PUT', 'admin.' . config('tenancy.base_domain'), "writer/questions/{$q->id}", $this->super, $body)->assertOk();
        $this->assertSame([$rows, $before['source_types']], [$get()['occurrences'], $get()['source_types']]);
    }
}
