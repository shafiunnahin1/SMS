<?php

namespace Tests\Feature\Access;

use App\Models\{Student, Teacher, User};
use App\Support\{AdminPageRoutes, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// ONEP.1 (D353 (3)): a ticked page is the admin's whole page - the shared class lists, the lists its own forms pick from and the one
// part of another page's record its own screen saves. Nothing else of that other page opens, and nothing at all without a tick.
class TickedPagePartsTest extends TestCase
{
    use RefreshDatabase, ExamFixture, PanelRequests;

    private const LISTS = ['academic-groups', 'academic/years', 'batches', 'programs'];

    private array $s;

    private function person(string $role): User
    {
        return $this->tick($this->makeUser($this->s['i'], $role), []);
    }

    public function test_a_ticked_staff_member_has_the_admins_class_lists_and_nobody_has_them_without_a_tick(): void
    {
        $this->s = $this->school('parts1');
        $staff = $this->person('institution_staff');
        foreach (self::LISTS as $p) $this->assertSame(403, $this->panel('GET', $this->s['host'], $p, $staff)->status(), "{$p} without a tick");
        $this->tick($staff, ['library' => 'view']);
        foreach (self::LISTS as $p) {
            $admin = $this->api('GET', $this->s['host'], $p, $this->s['admin'])->assertOk()->json('data');
            $this->assertSame($admin, $this->panel('GET', $this->s['host'], $p, $staff)->assertOk()->json('data'), $p);
            $this->assertSame(403, $this->api('GET', $this->s['host'], $p, $staff)->status(), "{$p} outside the panel");
        }
        // the lists a person with a page reads as the admin; a person without any page has their own rights only
        $other = $this->s['otherUser'];
        $this->tick($other, []);
        $this->panel('GET', $this->s['host'], 'fees/categories', $other)->assertForbidden();
        $this->tick($other, ['subjects' => 'view']);
        $this->panel('GET', $this->s['host'], 'fees/categories', $other)->assertOk();
        $this->panel('GET', $this->s['host'], 'admin/dashboard', $other)->assertForbidden()->assertJsonPath('error', 'page_not_granted');   // the figures of the dashboard are no page's list
    }

    public function test_the_signed_in_lists_handled_as_the_admins_are_only_these(): void
    {
        $open = [];
        foreach (Route::getRoutes() as $route) {
            $m = collect($route->gatherMiddleware())->filter(fn ($x) => is_string($x));
            if (!str_starts_with($route->uri(), 'api/v1/') || !$m->contains('auth:sanctum') || $m->contains(fn ($x) => str_starts_with($x, 'role:'))) continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (AdminPageRoutes::resolve($method, substr($route->uri(), 7)) === AdminPageRoutes::LOOKUP) $open[] = substr($route->uri(), 7);
            }
        }
        sort($open);
        $this->assertSame(self::LISTS, $open);
    }

    public function test_a_page_opens_the_lists_and_buttons_of_its_own_screen(): void
    {
        $opens = [
            'collect' => ['GET fees/dues'], 'waivers' => ['GET fees/dues'], 'installments' => ['GET fees/dues'],
            'qb-papers' => ['GET question-bank/curriculum', 'GET question-bank/blueprints', 'GET question-bank/questions', 'GET question-bank/questions/4', 'POST question-bank/buy', 'POST question-bank/buy-many',
                'GET question-bank/blueprints/2/candidates', 'POST question-bank/blueprints/2/plan'],
            'study-materials' => ['GET question-bank/curriculum', 'GET question-bank/blueprints', 'GET question-bank/quote', 'POST question-bank/buy'],
            'ai' => ['GET question-bank/quote', 'POST question-bank/buy'],
            'exams' => ['GET question-bank/papers', 'GET question-bank/papers/3', 'GET question-bank/paper-folders', 'GET exams/1/merit-list'],
            'students' => ['GET students/5/due-block', 'POST students/5/due-block-exemptions', 'DELETE students/5/due-block-exemptions', 'GET admin/settings/general'],
            'calendar' => ['GET events', 'POST events', 'PUT events/3', 'DELETE events/3', 'GET events/3/registrations', 'POST academic-years', 'PATCH academic-years/2/set-current',
                'GET exams/1/seat-plan', 'POST exams/1/seat-plan/generate', 'PUT exams/1/seat-plan/7'],
            'website' => ['POST admin/theme/logo'], 'madrasa' => ['GET admin/settings/general', 'PUT admin/settings/calendar'],
            'sms' => ['GET subscription/sms-credits'], 'wallet' => ['GET subscription/sms-credits', 'POST subscription/sms-credits'],
            'sms-sender' => ['GET admin/settings/sms-events', 'PUT admin/settings/sms-events'],
            'reports' => ['GET attendance/report'], 'leads' => ['GET academic/referrers', 'GET admin/settings/general'],
            'acc-budgets' => ['GET accounting/accounts'], 'acc-bank' => ['GET accounting/accounts'], 'acc-reports' => ['GET accounting/accounts', 'GET accounting/budgets'],
            't-att' => ['GET hr/staff'], 'hr-revisions' => ['GET hr/staff'], 'hr-adjustments' => ['GET hr/staff'], 'hr-advances' => ['GET hr/staff'], 'hr-pf' => ['GET hr/staff'],
            'leave' => ['GET hr/staff', 'GET hr/leaves/3/substitution-slots', 'GET hr/leaves/3/substitution-slots/2/candidates'], 'question-bank' => ['POST question-bank/papers'],
            'don-campaigns' => ['GET donation-funds'], 'don-list' => ['GET donation-funds', 'GET donors', 'GET donation-campaigns'],
        ];
        foreach ($opens as $page => $calls) foreach ($calls as $call) {
            $this->assertContains($page, AdminPageRoutes::resolve(...explode(' ', $call, 2)), "{$page}: {$call}");
        }
        // and nothing more of the page the record belongs to
        $closed = [
            'collect' => ['POST fees/waivers'], 'exams' => ['POST question-bank/papers', 'PUT question-bank/papers/3', 'DELETE question-bank/papers/3'], 'qb-papers' => ['GET question-bank/spending'],
            'calendar' => ['POST events/3/results', 'POST exams', 'PUT exams/1', 'POST academic/years/2/new-student'], 'website' => ['PUT admin/theme', 'POST admin/site/achievers'],
            'sms' => ['POST subscription/sms-credits', 'GET subscription/modules'], 'wallet' => ['POST subscription/checkout'], 'reports' => ['POST attendance', 'GET attendance'],
            'acc-vouchers' => ['GET accounting/accounts', 'POST accounting/accounts'], 'acc-reports' => ['POST accounting/accounts', 'POST accounting/budgets'],
            'hr-revisions' => ['POST hr/staff', 'PUT hr/staff/2', 'GET hr/staff/2'], 'leave' => ['DELETE hr/staff/2', 'GET hr/substitution-slots', 'PUT hr/leaves/3/substitution-slots/2/offer'],
            'question-bank' => ['GET question-bank/papers', 'PUT question-bank/papers/3', 'DELETE question-bank/papers/3'], 'don-list' => ['POST donors', 'POST donation-funds', 'PUT donation-campaigns/2'],
            'madrasa' => ['PUT admin/settings/general'], 'leads' => ['PUT admin/settings/general', 'PUT students/5/referrer'],
        ];
        foreach ($closed as $page => $calls) foreach ($calls as $call) {
            $this->assertNotContains($page, AdminPageRoutes::resolve(...explode(' ', $call, 2)), "{$page}: {$call}");
        }
    }

    public function test_a_page_saves_only_its_own_part_of_another_record(): void
    {
        $s = $this->s = $this->school('parts2');
        $staff = $this->person('institution_staff');
        $exam = $this->exam($s);
        $teacher = Tenancy::as($s['i'], fn () => Teacher::where('user_id', $s['karimUser']->id)->first());
        $rows = [   // page, path, what the page sends, a field of the whole record
            ['batches', "students/{$s['mine']->id}", ['religion' => 'islam'], ['father_name' => 'X']],
            ['website', "teachers/{$teacher->id}", ['show_public' => true, 'gender' => 'male', 'public_bio' => null], ['designation' => 'Head']],
            ['admit-cards', "exams/{$exam}", ['admit_card_available' => true, 'admit_card_from' => null, 'exam_center' => 'Hall 1', 'admit_card_instructions' => null], ['name' => 'Renamed']],
            ['madrasa', 'admin/settings/general', ['alt_name_locale' => 'ar', 'name_alt' => null], ['use_gpa' => false]],
        ];
        foreach ($rows as [$page, $path, $own, $whole]) {
            $this->tick($staff, [$page => 'view']);
            $this->panel('PUT', $this->s['host'], $path, $staff, $own)->assertForbidden();
            $this->tick($staff, [$page => 'edit']);
            $this->panel('PUT', $this->s['host'], $path, $staff, $own)->assertOk();
            // a field of the whole record beside it (even an empty one), alone, or nothing at all: the record's own page is needed
            foreach ([$own + $whole, $whole, $own + array_fill_keys(array_keys($whole), null), []] as $body) $this->panel('PUT', $this->s['host'], $path, $staff, $body)->assertForbidden();
        }
        Tenancy::as($s['i'], function () use ($s, $exam, $teacher) {
            $this->assertSame(['religion' => 'islam', 'father_name' => null], Student::find($s['mine']->id)->only(['religion', 'father_name']));
            $this->assertSame([true, null], [(bool) $teacher->fresh()->show_public, $teacher->fresh()->designation]);
            $e = \App\Models\Exam::find($exam);
            $this->assertSame(['Half yearly', 2026, 'Hall 1'], [$e->name, (int) $e->academic_year, $e->exam_center]);
        });
        $this->assertSame('ar', data_get($s['i']->fresh()->settings, 'alt_name_locale'));
    }

    public function test_the_forms_work_with_only_their_own_page_ticked(): void
    {
        $s = $this->s = $this->school('parts3');
        $staff = $this->person('institution_staff');
        $this->tick($staff, ['collect' => 'edit']);
        $this->panel('GET', $this->s['host'], "fees/dues?student_id={$s['mine']->id}", $staff)->assertOk();
        $this->tick($staff, ['calendar' => 'view']);
        $year = ['name' => '2031', 'start_date' => '2031-01-01', 'end_date' => '2031-12-31'];
        $this->panel('POST', $this->s['host'], 'academic-years', $staff, $year)->assertForbidden()->assertJsonPath('error', 'page_view_only');
        $this->tick($staff, ['calendar' => 'edit']);
        $this->panel('POST', $this->s['host'], 'academic-years', $staff, $year)->assertCreated();
        // the accounts a voucher may name, not the chart of accounts page
        $this->tick($staff, ['acc-vouchers' => 'edit']);
        $this->panel('GET', $this->s['host'], 'accounting/accounts?active=1', $staff)->assertOk();
        foreach (['accounting/accounts', 'accounting/accounts?active=0', 'accounting/accounts?active=1&type=asset'] as $p) $this->panel('GET', $this->s['host'], $p, $staff)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->panel('POST', $this->s['host'], 'accounting/accounts?active=1', $staff, ['code' => '1999', 'name' => 'X', 'type' => 'asset'])->assertForbidden()->assertJsonPath('error', 'page_not_granted');
    }
}
