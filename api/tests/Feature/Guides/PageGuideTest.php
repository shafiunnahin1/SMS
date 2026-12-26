<?php

namespace Tests\Feature\Guides;

use App\Models\{AuditLog, GuideDismissal, PageGuide};
use App\Support\Tenancy;
use Database\Seeders\PageGuideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D350 GDE.2: the page guide texts live in the database (one platform-wide set the Super Admin edits; each save raises the
// version and is audited); each user's "do not show automatically" choice is kept on the server, for themselves only.
class PageGuideTest extends TestCase
{
    use RefreshDatabase;

    private function central(): string { return 'admin.' . config('tenancy.base_domain'); }

    private const BODY = ['title_bn' => 'ছাত্রছাত্রী', 'title_en' => 'Students', 'steps_bn' => "এক\nদুই\n\nতিন", 'steps_en' => "One\nTwo\n\nThree",
        'mistakes_bn' => "ভুল", 'mistakes_en' => 'Mistake'];

    public function test_only_the_super_admin_edits_and_each_save_raises_the_version(): void
    {
        $i = $this->makeInstitution('gde');
        $super = $this->makeUser(null, 'super_admin');
        $admin = $this->makeUser($i, 'admin');
        $this->api('PUT', $this->hostOf($i), 'platform/page-guides/admin/students', $admin, self::BODY)->assertStatus(404);   // central host only
        $this->api('PUT', $this->central(), 'platform/page-guides/admin/students', $super, ['title_bn' => 'x'])->assertStatus(422);
        $this->api('PUT', $this->central(), 'platform/page-guides/Admin Students', $super, self::BODY)->assertStatus(404);   // not a page key
        $this->api('PUT', $this->central(), 'platform/page-guides/admin/students', $super, self::BODY)->assertOk()->assertJsonPath('data.version', 1);
        $this->api('PUT', $this->central(), 'platform/page-guides/admin/students', $super, ['steps_en' => "One\nTwo"] + self::BODY)->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame([2, null], Tenancy::withoutTenancy(fn () => [AuditLog::where('action', 'page_guide.updated')->count(), AuditLog::where('action', 'page_guide.updated')->value('institution_id')]));
        $row = $this->api('GET', $this->central(), 'platform/page-guides', $super)->assertOk()->json('data.0');
        $this->assertSame(['admin/students', 2, "One\nTwo"], [$row['page_key'], $row['version'], $row['steps_en']]);

        // any signed-in user reads it in their language; lines are split, blank lines dropped; a page without text is null
        $this->api('GET', $this->hostOf($i), 'page-guides/admin/students', $admin)->assertOk()
            ->assertJsonPath('data.title', 'ছাত্রছাত্রী')->assertJsonPath('data.steps', ['এক', 'দুই', 'তিন'])->assertJsonPath('data.version', '2');
        $this->withHeader('Accept-Language', 'en');
        $admin->forceFill(['locale' => 'en'])->save();
        $this->api('GET', $this->hostOf($i), 'page-guides/admin/students', $admin)->assertOk()->assertJsonPath('data.steps', ['One', 'Two'])->assertJsonPath('data.mistakes', ['Mistake']);
        $this->api('GET', $this->hostOf($i), 'page-guides/admin/nothing-here', $admin)->assertOk()->assertJsonPath('data', null);
        $this->api('GET', $this->hostOf($i), 'page-guides/admin/students')->assertStatus(401);
    }

    public function test_a_user_turns_a_guide_off_for_themselves_only(): void
    {
        $i = $this->makeInstitution('gde2');
        $other = $this->makeInstitution('gde3');
        $teacher = $this->makeUser($i, 'teacher');
        $parent = $this->makeUser($i, 'parent');
        $stranger = $this->makeUser($other, 'admin');
        $h = $this->hostOf($i);
        $this->api('PUT', $h, 'guide-dismissals/teacher/marks', $teacher, ['text_version' => 'x'])->assertStatus(422);
        $this->api('PUT', $h, 'guide-dismissals/teacher/marks', $teacher, ['text_version' => '3'])->assertOk();
        $this->api('PUT', $h, 'guide-dismissals/teacher/marks', $teacher, ['text_version' => '4'])->assertOk();   // one row, the newer version
        $this->api('PUT', $h, 'guide-dismissals/parent/results', $parent, ['text_version' => '1'])->assertOk();
        $this->assertEquals(['teacher/marks' => '4'], $this->api('GET', $h, 'guide-dismissals', $teacher)->assertOk()->json('data'));
        $this->assertEquals(['parent/results' => '1'], $this->api('GET', $h, 'guide-dismissals', $parent)->json('data'));
        $this->assertEquals([], $this->api('GET', $this->hostOf($other), 'guide-dismissals', $stranger)->json('data'));
        // deleting someone else's page key touches only the caller's own rows
        $this->api('DELETE', $h, 'guide-dismissals/teacher/marks', $parent)->assertOk();
        $this->assertSame(1, Tenancy::as($i, fn () => GuideDismissal::where('user_id', $teacher->id)->count()));
        $this->api('DELETE', $h, 'guide-dismissals/teacher/marks', $teacher)->assertOk();
        $this->assertEquals([], $this->api('GET', $h, 'guide-dismissals', $teacher)->json('data'));
        $this->assertSame($i->id, Tenancy::as($i, fn () => GuideDismissal::first()->institution_id));
    }

    public function test_a_staff_member_reads_guides_and_keeps_their_own_choices_like_everybody(): void
    {
        $i = $this->makeInstitution('gde4');
        $h = $this->hostOf($i);
        $super = $this->makeUser(null, 'super_admin');
        $staff = $this->makeUser($i, 'institution_staff');
        $admin = $this->makeUser($i, 'admin');
        $this->api('PUT', $this->central(), 'platform/page-guides/admin/students', $super, self::BODY)->assertOk();
        $this->api('GET', $h, 'page-guides/admin/students', $staff)->assertOk()->assertJsonPath('data.title', 'ছাত্রছাত্রী');
        $this->api('PUT', $h, 'guide-dismissals/admin/students', $staff, ['text_version' => '1'])->assertOk();
        $this->assertEquals(['admin/students' => '1'], $this->api('GET', $h, 'guide-dismissals', $staff)->assertOk()->json('data'));
        $this->assertEquals([], $this->api('GET', $h, 'guide-dismissals', $admin)->assertOk()->json('data'));   // only their own
        $this->api('DELETE', $h, 'guide-dismissals/admin/students', $staff)->assertOk();
        $this->assertEquals([], $this->api('GET', $h, 'guide-dismissals', $staff)->json('data'));
        $this->api('GET', $h, 'students', $staff)->assertForbidden();   // the business pages stay closed without a tick or a duty
    }

    public function test_the_seeder_fills_empty_pages_only_and_never_overwrites_an_edited_text(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        $this->api('PUT', $this->central(), 'platform/page-guides/admin/students', $super, self::BODY)->assertOk();
        $this->seed(PageGuideSeeder::class);
        $this->seed(PageGuideSeeder::class);   // twice: nothing doubles
        $texts = PageGuideSeeder::texts();
        $this->assertSame(count($texts), PageGuide::count());
        $this->assertSame("One\nTwo\n\nThree", PageGuide::where('page_key', 'admin/students')->value('steps_en'));
        foreach ($texts as $key => $g) {
            $this->assertMatchesRegularExpression('/^' . \App\Http\Controllers\Guides\PageGuideController::KEY . '$/', $key);
            foreach (['title_bn', 'title_en', 'steps_bn', 'steps_en', 'mistakes_bn', 'mistakes_en'] as $f) $this->assertNotEmpty($g[$f], "$key $f");
        }
        $roll = PageGuide::where('page_key', 'admin/academic/roll-setup')->first()->inLanguage('en');
        $this->assertContains('Choose the rules for a missed exam and for equal scores.', $roll['steps']);
    }
    // Live 500 "Malformed UTF-8": without the /u flag \R matched the byte 0x85 inside "অ" (E0 A6 85) and cut the letter in two
    public function test_a_bangla_line_with_the_letter_o_is_never_split_inside_a_character(): void
    {
        $this->assertSame(['অনুমতি আছে', 'অভিভাবক'], PageGuide::lines("অনুমতি আছে\r\nঅভিভাবক"));
        $i = $this->makeInstitution('gdeu');
        $admin = $this->makeUser($i, 'admin');
        PageGuide::create(['page_key' => 'admin/students', 'version' => 1, 'title_bn' => 'অনুমতি', 'title_en' => 'A',
            'steps_bn' => "অনুমতি অনুযায়ী\nঅভিভাবক", 'steps_en' => 'x', 'mistakes_bn' => 'অ', 'mistakes_en' => 'y']);
        $this->api('GET', $this->hostOf($i), 'page-guides/admin/students', $admin)->assertOk()
            ->assertJsonPath('data.steps', ['অনুমতি অনুযায়ী', 'অভিভাবক'])->assertJsonPath('data.mistakes', ['অ']);
    }
}
