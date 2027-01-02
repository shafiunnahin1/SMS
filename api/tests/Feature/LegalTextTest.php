<?php

namespace Tests\Feature;

use App\Models\{AuditLog, InstitutionLegalText, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Access\PanelRequests;
use Tests\TestCase;

// D379 LGL.1: the institution's admin writes the privacy policy and the terms; a draft stays with the admin, a published text is on the page
class LegalTextTest extends TestCase
{
    use PanelRequests, RefreshDatabase;

    private const URL = 'admin/settings/legal';

    private function page($i, string $doc, string $locale = 'bn'): ?array
    {
        return $this->getJson("http://{$this->hostOf($i)}/api/v1/public/legal/{$doc}?locale={$locale}")->assertOk()->json('data');
    }

    private function published(int $institution): int
    {
        return Tenancy::as(\App\Models\Institution::find($institution), fn () => InstitutionLegalText::whereNotNull('published')->count());
    }

    public function test_a_draft_stays_with_the_admin_and_a_published_text_is_on_the_page_with_its_date(): void
    {
        $i = $this->makeInstitution('legal', 'school');
        $admin = $this->makeUser($i, 'admin');
        $h = $this->hostOf($i);
        $this->assertNull($this->page($i, 'privacy'), 'nothing published: the page shows the platform text with its draft note');

        $this->api('PUT', $h, self::URL . '/privacy', $admin, ['bn' => "# নীতি\r\nপ্রথম", 'en' => '# Policy'])->assertOk()->assertJsonPath('data.privacy.bn', "# নীতি\nপ্রথম")->assertJsonPath('data.privacy.published_at', null);
        $this->assertNull($this->page($i, 'privacy'));

        $this->travelTo('2026-12-28 10:00:00');
        $this->api('POST', $h, self::URL . '/privacy/publish', $admin, ['bn' => '# নীতি', 'en' => null])->assertOk()
            ->assertJsonPath('data.privacy.published_by', $admin->name)->assertJsonPath('data.privacy.changed', false);
        $this->assertSame('# নীতি', $this->page($i, 'privacy')['text']);
        $this->assertStringStartsWith('2026-12-28', $this->page($i, 'privacy')['published_at']);
        $this->assertSame(['# নীতি', 'bn'], [($en = $this->page($i, 'privacy', 'en'))['text'], $en['locale']], 'no English text: the Bangla one');
        $this->assertNull($this->page($i, 'terms'), 'the other document is its own');

        // a later draft changes nothing on the page
        $this->api('PUT', $h, self::URL . '/privacy', $admin, ['bn' => 'গোপন খসড়া'])->assertOk()->assertJsonPath('data.privacy.changed', true);
        $this->assertSame('# নীতি', $this->page($i, 'privacy')['text']);
        $this->assertStringNotContainsString('গোপন', json_encode($this->page($i, 'privacy'), JSON_UNESCAPED_UNICODE));
    }

    public function test_publishing_is_logged_without_the_text(): void
    {
        $i = $this->makeInstitution('legal', 'school');
        $admin = $this->makeUser($i, 'admin');
        $this->api('PUT', $this->hostOf($i), self::URL . '/terms', $admin, ['bn' => 'শর্তের লেখা'])->assertOk();
        $this->api('POST', $this->hostOf($i), self::URL . '/terms/publish', $admin, ['bn' => 'শর্তের লেখা'])->assertOk();
        $log = AuditLog::anyInstitution()->where('action', 'legal_text.published')->get();
        $this->assertCount(1, $log);
        $this->assertSame([$i->id, $admin->id, ['doc' => 'terms']], [$log[0]->institution_id, $log[0]->user_id, $log[0]->new_data]);
    }

    public function test_only_the_real_admin_reads_and_writes_them(): void
    {
        $i = $this->makeInstitution('legal', 'school');
        $h = $this->hostOf($i);
        foreach (['teacher', 'accountant', 'institution_staff', 'student', 'parent'] as $role) {
            $u = $this->makeUser($i, $role);
            $this->api('GET', $h, self::URL, $u)->assertForbidden();
            $this->api('PUT', $h, self::URL . '/privacy', $u, ['bn' => 'x'])->assertForbidden();
            $this->api('POST', $h, self::URL . '/privacy/publish', $u, ['bn' => 'x'])->assertForbidden();
            if ($role === 'teacher') {   // the whole settings page ticked "edit" does not reach it
                $this->tick($u, ['general' => 'edit']);
                $this->panel('GET', $h, self::URL, $u)->assertForbidden();
                $this->panel('POST', $h, self::URL . '/privacy/publish', $u, ['bn' => 'x'])->assertForbidden();
            }
        }
        $this->assertSame(0, $this->published($i->id));
    }

    public function test_another_institution_is_never_touched(): void
    {
        [$a, $b] = [$this->makeInstitution('legal', 'school'), $this->makeInstitution('other', 'coaching')];
        $admin = $this->makeUser($a, 'admin');
        $this->api('POST', $this->hostOf($a), self::URL . '/privacy/publish', $admin, ['bn' => 'ক', 'institution_id' => $b->id])->assertOk();
        $this->assertContains($this->api('POST', $this->hostOf($b), self::URL . '/privacy/publish', $admin, ['bn' => 'খ'])->status(), [401, 403, 404]);
        $this->assertSame([1, 0], [$this->published($a->id), $this->published($b->id)]);
        $this->assertNull($this->page($b, 'privacy'));
        $this->assertSame('ক', $this->page($a, 'privacy')['text']);
    }

    public function test_an_empty_or_too_long_text_is_not_published_and_other_documents_do_not_exist(): void
    {
        $i = $this->makeInstitution('legal', 'school');
        $admin = $this->makeUser($i, 'admin');
        $h = $this->hostOf($i);
        foreach (['', null, '   ', '<!-- draft -->', str_repeat('ক', 20001)] as $bad) $this->api('POST', $h, self::URL . '/privacy/publish', $admin, ['bn' => $bad])->assertStatus(422)->assertJsonValidationErrors(['bn']);
        $this->api('POST', $h, self::URL . '/privacy/publish', $admin, ['bn' => str_repeat('ক', 20000)])->assertOk();
        $this->api('PUT', $h, self::URL . '/other', $admin, ['bn' => 'x'])->assertNotFound();
        $this->getJson("http://{$h}/api/v1/public/legal/other")->assertNotFound();
    }
}
