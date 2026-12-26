<?php

namespace Tests\Feature\Access;

use App\Models\{AdminPageGrant, AuditLog};
use App\Support\{AdminPages, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D312 DLG.1: the real admin ticks admin menu pages per teacher / accountant / staff member; unknown or principal-only pages are
// refused; only this institution's active people; only the admin reads or changes grants; every change is audited.
class PageGrantTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_admin_ticks_pages_per_person(): void
    {
        $s = $this->school('pgrant');
        $o = $this->school('pgrant2');
        $h = $s['host'];
        $karim = $s['karimUser'];

        $list = $this->api('GET', $h, 'admin/page-grants', $s['admin'])->assertOk();
        $this->assertSame(AdminPages::GROUPS, $list->json('data.groups'));
        $row = collect($list->json('data.people'))->firstWhere('user_id', $karim->id);
        $this->assertSame([], $row['pages']);
        $this->assertNull(collect($list->json('data.people'))->firstWhere('user_id', $s['admin']->id), 'the admin holds no grants');

        // set, keep the menu order, replace
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects', 'students']])->assertOk()
            ->assertJsonPath('data.pages', ['students', 'subjects']);
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects', 'collect']])->assertOk()
            ->assertJsonPath('data.pages', ['subjects', 'collect']);
        Tenancy::as($s['i'], fn () => $this->assertEqualsCanonicalizing(['subjects', 'collect'], AdminPageGrant::where('user_id', $karim->id)->pluck('page_key')->all()));
        $this->assertSame(['subjects', 'collect'], collect($this->api('GET', $h, 'admin/page-grants', $s['admin'])->json('data.people'))->firstWhere('user_id', $karim->id)['pages']);

        // never grantable, unknown, duplicate
        foreach (['handover', 'staff-accounts', 'dashboard', 'nonsense', 'student-portal', 'parent-portal'] as $bad) {   // D359: still never grantable / unknown
            $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => [$bad]])->assertStatus(422);
        }
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['subjects', 'subjects']])->assertStatus(422);

        // only this institution's grantable people; only the admin
        $this->api('PUT', $h, "admin/users/{$s['admin']->id}/page-grants", $s['admin'], ['pages' => []])->assertNotFound();
        $this->api('PUT', $h, "admin/users/{$o['karimUser']->id}/page-grants", $s['admin'], ['pages' => []])->assertNotFound();
        $this->api('GET', $h, 'admin/page-grants', $karim)->assertForbidden();
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $karim, ['pages' => ['students']])->assertForbidden();

        // clear; the same list again writes no audit row
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => []])->assertOk()->assertJsonPath('data.pages', []);
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => []])->assertOk();
        Tenancy::as($s['i'], function () use ($karim) {
            $this->assertSame(0, AdminPageGrant::where('user_id', $karim->id)->count());
            $this->assertSame(3, AuditLog::where('action', 'admin_page_grants.user')->count());
        });
        Tenancy::as($o['i'], fn () => $this->assertSame(0, AdminPageGrant::count()));

        foreach (['subscription', 'people-access', 'domain', 'hr-payroll', 'hr-pf', 'hr-revisions', 'sms-sender', 'imports', 'wallet', 'payments'] as $ok) {   // D359 PGR.1: grantable now
            $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => [$ok]])->assertOk();
        }
    }
}
