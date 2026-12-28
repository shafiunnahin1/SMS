<?php

namespace Tests\Feature\Mobile;

use App\Models\{LearnerProfile, QbQuestion, QbStudentUnlock, QbUnlock};
use App\Support\Tenancy;

// D278 / D280 RM.16 (mobile-app.md section 17): GET /offline/catalog - only what the web would open, only the user's own class
// (a student's profile or program class, a teacher's batches' programs), page by page, never an answer; `ids=` says which of
// the phone's saved ids are still permitted. Parents, accountants and other roles get an empty list; a module off, nothing.
class MobileOfflineCatalogTest extends MobileTestCase
{
    use MobileOfflineWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->platformContent();
    }

    private function catalog(array $w, string $token, string $query)
    {
        return $this->mobile('GET', $this->hostOf($w['i']), "offline/catalog?{$query}", $token);
    }

    private function idsIn($res): array
    {
        return array_column($res->json('data.items'), 'id');
    }

    public function test_teacher_and_student_see_only_their_own_class_and_never_an_answer(): void
    {
        $w = $this->school('offlinea');
        foreach (['teacher', 'student'] as $role) {
            $token = $this->tokenOf($w, $role);
            $q = $this->catalog($w, $token, 'kind=qb_question')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->assertEqualsCanonicalizing([$this->qb['q6'], $this->qb['q6b']], $this->idsIn($q), "{$role}: class 6 published questions only");
            $this->assertStringNotContainsString('SECRET', $q->getContent(), "{$role}: no answer, explanation or body in the list");
            $item = $q->json('data.items.0');
            foreach (['kind', 'id', 'title', 'size', 'content_hash', 'purchased', 'offline_until'] as $k) $this->assertArrayHasKey($k, $item);
            $this->assertSame([false, null], [$item['purchased'], $item['offline_until']]);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $item['content_hash']);

            $this->assertSame([$this->qb['k6']], $this->idsIn($this->catalog($w, $token, 'kind=qb_concept')->assertOk()), "{$role}: class 6 concepts");
            $r = $this->catalog($w, $token, 'kind=qb_resource')->assertOk();
            $this->assertSame([$this->qb['r6']], $this->idsIn($r), "{$role}: class 6 resources (not class 7's subject-level PDF)");
            $this->assertSame(15, $r->json('data.items.0.size'), 'not unlocked: the size of the preview pages only');
        }
    }

    public function test_other_roles_get_an_empty_list(): void
    {
        $w = $this->school('offlineb');
        foreach (['parent', 'accountant', 'admin'] as $role) {
            $res = $this->catalog($w, $this->tokenOf($w, $role), 'kind=qb_question')->assertOk();
            $this->assertSame([], $res->json('data.items'), $role);
            $this->assertSame([], $this->catalog($w, $this->tokenOf($w, $role), "kind=qb_question&ids={$this->qb['q6']}")->json('data.permitted_ids'), $role);
        }
    }

    public function test_no_class_link_means_no_question_bank_items(): void
    {
        $w = $this->school('offlinec');
        $this->assertSame([], $this->idsIn($this->catalog($w, $this->tokenOf($w, 'teacher2'), 'kind=qb_question')->assertOk()), 'a teacher without a batch');
        Tenancy::as($w['i'], fn () => LearnerProfile::where('user_id', $w['student']->id)->delete());
        $this->assertSame([], $this->idsIn($this->catalog($w, $this->tokenOf($w, 'student'), 'kind=qb_question')->assertOk()), 'a student without a class');
    }

    public function test_purchased_follows_the_webs_unlocks(): void
    {
        $w = $this->school('offlined');
        $other = $this->school('offlinee');
        Tenancy::as($other['i'], fn () => QbUnlock::create(['item_type' => 'question', 'item_id' => $this->qb['q6'], 'unlocked_by' => $other['teacher']->id, 'price' => '0.50', 'reason' => 'paid']));
        $teacher = $this->tokenOf($w, 'teacher');
        $purchased = fn ($token) => array_column(array_filter($this->catalog($w, $token, 'kind=qb_question')->json('data.items'), fn ($i) => $i['purchased']), 'id');
        $this->assertSame([], $purchased($teacher), "another institution's purchase opens nothing here");

        Tenancy::as($w['i'], fn () => QbUnlock::create(['item_type' => 'question', 'item_id' => $this->qb['q6'], 'unlocked_by' => $w['teacher']->id, 'price' => '0.50', 'reason' => 'paid']));
        $before = collect($this->catalog($w, $teacher, 'kind=qb_question')->json('data.items'))->keyBy('id');
        $this->assertSame([$this->qb['q6']], $purchased($teacher), 'the institution bought it: every teacher has it');
        $this->assertNotNull($before[$this->qb['q6']]['offline_until']);
        $student = $this->tokenOf($w, 'student');
        $this->assertSame([], $purchased($student), "the institution's purchase is not the student's");

        Tenancy::as($w['i'], fn () => QbStudentUnlock::create(['student_user_id' => $w['student']->id, 'item_type' => 'question', 'item_id' => $this->qb['q6b'],
            'price' => '1.00', 'reason' => 'paid', 'expires_at' => now()->addDays(10)]));
        $first = collect($this->catalog($w, $student, 'kind=qb_question')->json('data.items'))->keyBy('id');
        $this->assertSame([$this->qb['q6b']], $purchased($student), "the student's own purchase");

        Tenancy::as($w['i'], fn () => QbStudentUnlock::where('student_user_id', $w['student']->id)->update(['expires_at' => now()->subMinute()]));
        $after = collect($this->catalog($w, $student, 'kind=qb_question')->json('data.items'))->keyBy('id');
        $this->assertFalse($after[$this->qb['q6b']]['purchased'], 'an expired purchase is no longer purchased');
        $this->assertNotSame($first[$this->qb['q6b']]['content_hash'], $after[$this->qb['q6b']]['content_hash'], 'so the phone fetches the free part again');
    }

    public function test_the_phone_narrows_by_subject_chapter_and_pages_through(): void
    {
        $w = $this->school('offlinef');
        $first = QbQuestion::find($this->qb['q6']);
        for ($n = 0; $n < 120; $n++) {
            $q = QbQuestion::create($first->only(['qb_question_type_id', 'qb_subject_id', 'qb_chapter_id', 'answer_text', 'status', 'created_by', 'published_at']) + ['question_text' => "Q{$n}"]);
            $q->occurrences()->create(['board' => 'ঢাকা', 'year' => 2024]);
            $q->classLevels()->attach($this->qb['c6']);
        }
        $token = $this->tokenOf($w, 'student');
        $this->assertSame([$this->qb['q6b']], $this->idsIn($this->catalog($w, $token, "kind=qb_question&qb_chapter_id={$this->qb['ch6b']}")));
        $this->assertSame([], $this->idsIn($this->catalog($w, $token, "kind=qb_question&qb_chapter_id={$this->qb['ch7']}")), 'another class\'s chapter: nothing');
        $this->assertSame([$this->qb['k6']], $this->idsIn($this->catalog($w, $token, "kind=qb_concept&qb_subject_id={$this->qb['s6']}")));

        $seen = []; $cursor = null; $pages = 0;
        do {
            $res = $this->catalog($w, $token, 'kind=qb_question' . ($cursor ? "&cursor={$cursor}" : ''))->assertOk();
            $this->assertLessThanOrEqual(100, count($res->json('data.items')));
            $seen = [...$seen, ...$this->idsIn($res)];
            $cursor = $res->json('data.next_cursor');
            $pages++;
        } while ($cursor && $pages < 10);
        $this->assertSame(2, $pages);
        $this->assertCount(122, array_unique($seen), 'every class-6 question once');
    }

    public function test_ids_says_which_saved_items_are_still_permitted(): void
    {
        $w = $this->school('offlineg');
        $token = $this->tokenOf($w, 'teacher');
        $ids = implode(',', [$this->qb['q6'], $this->qb['q7'], $this->qb['qDraft'], 999999]);
        $this->catalog($w, $token, "kind=qb_question&ids={$ids}")->assertOk()
            ->assertJsonPath('data.permitted_ids', [$this->qb['q6']]);
        $this->catalog($w, $token, 'kind=qb_resource&ids=' . $this->qb['r6'] . ',' . $this->qb['r7'])->assertJsonPath('data.permitted_ids', [$this->qb['r6']]);
        $this->catalog($w, $token, 'kind=qb_question&ids=' . implode(',', range(1, 501)))->assertStatus(422);
        $this->catalog($w, $token, 'kind=qb_question&ids=1;2')->assertStatus(422);
        $this->catalog($w, $token, 'kind=qb_video')->assertStatus(422);
    }

    public function test_a_module_switched_off_lists_nothing(): void
    {
        $w = $this->school('offlineh');
        $w['i']->forceFill(['enabled_modules' => ['question_bank' => false]])->save();
        $token = $this->tokenOf($w, 'teacher');
        $this->assertSame([], $this->catalog($w, $token, 'kind=qb_question')->assertOk()->json('data.items'));
        $this->catalog($w, $token, "kind=qb_question&ids={$this->qb['q6']}")->assertJsonPath('data.permitted_ids', []);
    }

    public function test_the_institutions_own_items_follow_the_webs_reads_with_the_full_id_list(): void
    {
        $w = $this->school('offlinei');
        $this->ownContent($w);
        $teacher = $this->tokenOf($w, 'teacher');
        foreach (['homework' => [$w['hw1']], 'lesson_plan' => [$w['plan1']], 'syllabus' => [$w['math']->id], 'class_material' => []] as $kind => $ids) {
            $res = $this->catalog($w, $teacher, "kind={$kind}")->assertOk();
            $this->assertSame($ids, $this->idsIn($res), "teacher {$kind}: own only");
            $this->assertSame($ids, $res->json('data.permitted_ids'), "teacher {$kind}: the full permitted list");
        }
        $this->assertSame(13, $this->catalog($w, $teacher, 'kind=homework')->json('data.items.0.size'), 'the homework file');
        $this->assertSame('Page 12', $this->catalog($w, $teacher, 'kind=homework')->json('data.items.0.title'));

        $student = $this->tokenOf($w, 'student');
        $this->assertSame([$w['hw1']], $this->catalog($w, $student, 'kind=homework')->json('data.permitted_ids'), "the student's own class homework");
        $this->assertSame([], $this->catalog($w, $student, 'kind=lesson_plan')->json('data.items'), 'lesson plans are the teacher\'s');
        $this->assertSame([], $this->catalog($w, $student, 'kind=syllabus')->json('data.items'), 'syllabus hidden by default');
        $w['i']->forceFill(['settings' => array_replace($w['i']->settings ?? [], ['syllabus' => ['show_parents' => true]])])->save();
        $this->assertSame([$w['math']->id, $w['science']->id], $this->catalog($w, $student, 'kind=syllabus')->json('data.permitted_ids'), 'shown: subjects with units');

        $before = $this->catalog($w, $student, 'kind=syllabus')->json('data.items.0.content_hash');
        Tenancy::as($w['i'], fn () => \App\Models\SyllabusCoverage::create(['batch_id' => $w['batch']->id,
            'unit_id' => \App\Models\SyllabusUnit::where('title', 'Decimals')->value('id'), 'teacher_id' => $w['t1']->id, 'covered_on' => now()->toDateString()]));
        $this->assertNotSame($before, $this->catalog($w, $student, 'kind=syllabus')->json('data.items.0.content_hash'), 'a chapter completed: the hash changes');

        foreach (['parent', 'accountant'] as $role) {
            $this->assertSame([], $this->catalog($w, $this->tokenOf($w, $role), 'kind=homework')->json('data.permitted_ids'), $role);
        }
        $w['i']->forceFill(['enabled_modules' => ['homework' => false]])->save();
        $this->assertSame([], $this->catalog($w, $teacher, 'kind=homework')->json('data.permitted_ids'), 'homework module off');
    }
}
