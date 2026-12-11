<?php

namespace Tests\Feature\Mobile;

use App\Models\{QbStudentOrder, QbStudentUnlock, QbUnlock};
use App\Support\Tenancy;

// D278 / D280 RM.16 (mobile-app.md section 17): POST /offline/items/{kind}/{id}/link gives a one-time link for 5 minutes, bound
// to the user and the phone; GET /offline/download/{token} spends it on first use (again, late or unknown: 410 link_expired;
// another user or phone: 403 and spent), checks the rights again, answers no-store, sends an answer only when the web would and
// pictures inside the package; an unlocked file streams. Nothing is bought and no amount moves.
class MobileOfflineLinkTest extends MobileTestCase
{
    use MobileOfflineWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->platformContent();
    }

    private function link(array $w, string $token, string $kind, int $id)
    {
        return $this->mobile('POST', $this->hostOf($w['i']), "offline/items/{$kind}/{$id}/link", $token);
    }

    /** the path after /api/mobile/v1/ of a link's url, on this institution's host */
    private function download(array $w, string $token, string $url)
    {
        $this->assertStringStartsWith('http://' . $this->hostOf($w['i']) . '/api/mobile/v1/offline/download/', $url);
        return $this->mobile('GET', $this->hostOf($w['i']), substr($url, strpos($url, '/api/mobile/v1/') + strlen('/api/mobile/v1/')), $token);
    }

    public function test_a_link_works_once_and_the_answer_comes_only_when_unlocked(): void
    {
        $w = $this->school('linka');
        $token = $this->tokenOf($w, 'teacher');
        $res = $this->link($w, $token, 'qb_question', $this->qb['q6'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $url = $res->json('data.url');
        $this->assertMatchesRegularExpression('#/offline/download/[A-Za-z0-9]{40,}$#', $url);
        $this->assertNotEmpty($res->json('data.expires_at'));

        $got = $this->download($w, $token, $url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([$this->qb['q6'], false, '2+2?'], [$got->json('data.id'), $got->json('data.purchased'), $got->json('data.item.question_text')]);
        $this->assertStringNotContainsString('SECRET', $got->getContent(), 'locked: no answer, no explanation');
        $this->download($w, $token, $url)->assertStatus(410)->assertJsonPath('error', 'link_expired');

        Tenancy::as($w['i'], fn () => QbUnlock::create(['item_type' => 'question', 'item_id' => $this->qb['q6'], 'unlocked_by' => $w['teacher']->id, 'price' => '0.50', 'reason' => 'paid']));
        $open = $this->download($w, $token, $this->link($w, $token, 'qb_question', $this->qb['q6'])->json('data.url'))->assertOk();
        $this->assertSame([true, 'SECRET-ANSWER 2+2?', 'SECRET-EXPLAIN 2+2?'], [$open->json('data.purchased'), $open->json('data.item.answer_text'), $open->json('data.item.explanation_text')]);
    }

    public function test_a_link_ends_after_five_minutes_and_an_unknown_token_is_expired(): void
    {
        $w = $this->school('linkb');
        $token = $this->tokenOf($w, 'student');
        $url = $this->link($w, $token, 'qb_concept', $this->qb['k6'])->assertOk()->json('data.url');
        $this->travel(301)->seconds();
        $this->download($w, $token, $url)->assertStatus(410)->assertJsonPath('error', 'link_expired');
        $this->mobile('GET', $this->hostOf($w['i']), 'offline/download/' . str_repeat('a', 64), $token)->assertStatus(410)->assertJsonPath('error', 'link_expired');
        $this->mobile('GET', $this->hostOf($w['i']), 'offline/download/short', $token)->assertStatus(410);
    }

    public function test_another_user_or_another_phone_cannot_use_it_and_spends_it(): void
    {
        $w = $this->school('linkc');
        $mine = $this->tokenOf($w, 'student');
        $url = $this->link($w, $mine, 'qb_question', $this->qb['q6'])->json('data.url');
        $this->download($w, $this->tokenOf($w, 'teacher'), $url)->assertForbidden()->assertJsonPath('error', 'forbidden');
        $this->download($w, $mine, $url)->assertStatus(410);

        $url = $this->link($w, $mine, 'qb_question', $this->qb['q6'])->json('data.url');
        $this->download($w, $this->tokenOf($w, 'student', phone: 2), $url)->assertForbidden();
        $this->download($w, $mine, $url)->assertStatus(410);

        $other = $this->school('linkd');                                      // the same token on another institution's host
        $url = $this->link($w, $mine, 'qb_question', $this->qb['q6'])->json('data.url');
        $path = substr($url, strpos($url, '/api/mobile/v1/') + strlen('/api/mobile/v1/'));
        $this->assertContains($this->mobile('GET', $this->hostOf($other['i']), $path, $this->tokenOf($other, 'student'))->status(), [403, 410]);
        $this->download($w, $mine, $url)->assertStatus(410);
    }

    public function test_rights_are_checked_for_the_link_and_again_at_download(): void
    {
        $w = $this->school('linke');
        $teacher = $this->tokenOf($w, 'teacher');
        $this->link($w, $teacher, 'qb_question', $this->qb['q7'])->assertForbidden();             // another class
        $this->link($w, $teacher, 'qb_question', $this->qb['qDraft'])->assertNotFound();          // a draft is not in the catalogue
        $this->link($w, $teacher, 'qb_question', 999999)->assertNotFound();
        $this->link($w, $teacher, 'qb_video', $this->qb['q6'])->assertForbidden();
        foreach (['parent', 'accountant', 'admin'] as $role) $this->link($w, $this->tokenOf($w, $role), 'qb_question', $this->qb['q6'])->assertForbidden();

        $url = $this->link($w, $teacher, 'qb_question', $this->qb['q6'])->assertOk()->json('data.url');
        $w['i']->forceFill(['enabled_modules' => ['question_bank' => false]])->save();
        $this->download($w, $teacher, $url)->assertForbidden()->assertJsonPath('error', 'module_disabled');
        $this->link($w, $teacher, 'qb_question', $this->qb['q6'])->assertForbidden()->assertJsonPath('error', 'module_disabled');
    }

    public function test_a_book_gives_its_preview_pages_until_unlocked_then_the_file(): void
    {
        $w = $this->school('linkf');
        $token = $this->tokenOf($w, 'student');
        $locked = $this->download($w, $token, $this->link($w, $token, 'qb_resource', $this->qb['r6'])->json('data.url'))->assertOk();
        $this->assertFalse($locked->json('data.purchased'));
        $this->assertSame([base64_encode('PNG-PREVIEW-SIX')], array_column($locked->json('data.item.previews'), 'data'), 'preview pages inside the package');
        $this->assertArrayNotHasKey('file', $locked->json('data.item'));
        $this->assertStringNotContainsString('PDF-BOOK-SIX', $locked->getContent());
        $this->assertStringNotContainsString('platform/qb', $locked->getContent(), 'no storage path or link');

        Tenancy::as($w['i'], fn () => QbStudentUnlock::create(['student_user_id' => $w['student']->id, 'item_type' => 'resource', 'item_id' => $this->qb['r6'],
            'price' => '5.00', 'reason' => 'paid', 'expires_at' => now()->addDays(10)]));
        $file = $this->download($w, $token, $this->link($w, $token, 'qb_resource', $this->qb['r6'])->json('data.url'))->assertOk();
        $this->assertSame('%PDF-BOOK-SIX', $file->streamedContent());
        $this->assertStringContainsString('no-store', (string) $file->headers->get('Cache-Control'));
    }

    public function test_saving_buys_nothing(): void
    {
        $w = $this->school('linkg');
        $token = $this->tokenOf($w, 'student');
        $count = fn () => Tenancy::as($w['i'], fn () => [QbUnlock::count(), QbStudentUnlock::count(), QbStudentOrder::count()]);
        $before = $count();
        foreach (['qb_question' => 'q6', 'qb_concept' => 'k6', 'qb_resource' => 'r6'] as $kind => $key) {
            $this->download($w, $token, $this->link($w, $token, $kind, $this->qb[$key])->json('data.url'))->assertOk();
        }
        $this->assertSame($before, $count());
    }

    public function test_homework_syllabus_and_lesson_plans_come_down_as_the_web_shows_them(): void
    {
        $w = $this->school('linkh');
        $this->ownContent($w);
        $teacher = $this->tokenOf($w, 'teacher');
        $hw = $this->download($w, $teacher, $this->link($w, $teacher, 'homework', $w['hw1'])->assertOk()->json('data.url'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['Page 12', 'Do sums 1-5', base64_encode('%PDF-HOMEWORK')], [$hw->json('data.item.title'), $hw->json('data.item.description'), $hw->json('data.item.file.data')]);
        $this->assertFalse($hw->json('data.purchased'));
        $this->assertStringNotContainsString('homework/hw1.pdf', $hw->getContent(), 'no storage path');

        $syl = $this->download($w, $teacher, $this->link($w, $teacher, 'syllabus', $w['math']->id)->json('data.url'))->assertOk();
        $this->assertSame(['Fractions', 'Halves', 'Decimals'], array_column($syl->json('data.item.units'), 'title'));
        $plan = $this->download($w, $teacher, $this->link($w, $teacher, 'lesson_plan', $w['plan1'])->json('data.url'))->assertOk();
        $this->assertSame(['Halves of a cake', 'Math'], [$plan->json('data.item.objective'), $plan->json('data.item.subject')]);

        $this->link($w, $teacher, 'homework', $w['hw2'])->assertForbidden();                       // another teacher's
        $this->link($w, $teacher, 'lesson_plan', $w['plan2'])->assertForbidden();
        $this->link($w, $teacher, 'syllabus', $w['science']->id)->assertForbidden();                // not a subject they teach
        $this->link($w, $teacher, 'class_material', 1)->assertNotFound();

        $student = $this->tokenOf($w, 'student');
        $this->download($w, $student, $this->link($w, $student, 'homework', $w['hw1'])->assertOk()->json('data.url'))->assertOk();
        $this->link($w, $student, 'homework', $w['hw2'])->assertForbidden();
        $this->link($w, $student, 'lesson_plan', $w['plan1'])->assertForbidden();
        $this->link($w, $student, 'syllabus', $w['math']->id)->assertForbidden();                  // hidden by default
        $w['i']->forceFill(['settings' => array_replace($w['i']->settings ?? [], ['syllabus' => ['show_parents' => true]])])->save();
        $mine = $this->download($w, $student, $this->link($w, $student, 'syllabus', $w['math']->id)->assertOk()->json('data.url'))->assertOk();
        $this->assertSame([['Fractions'], 2], [$mine->json('data.item.chapters'), $mine->json('data.item.total_chapters')], 'completed chapters only');
        $this->assertArrayNotHasKey('units', $mine->json('data.item'));

        $url = $this->link($w, $teacher, 'homework', $w['hw1'])->json('data.url');
        $w['i']->forceFill(['enabled_modules' => ['homework' => false]])->save();
        $this->download($w, $teacher, $url)->assertForbidden()->assertJsonPath('error', 'module_disabled');
    }

    public function test_another_institutions_homework_is_404(): void
    {
        $w = $this->school('linki');
        $this->ownContent($w);
        $other = $this->school('linkj');
        $this->ownContent($other);
        $teacher = $this->tokenOf($w, 'teacher');
        foreach (['homework' => $other['hw1'], 'lesson_plan' => $other['plan1'], 'syllabus' => $other['math']->id] as $kind => $id) {
            $this->link($w, $teacher, $kind, $id)->assertNotFound();
        }
        $this->link($w, $teacher, 'homework', $w['hw1'])->assertOk();
    }
}
