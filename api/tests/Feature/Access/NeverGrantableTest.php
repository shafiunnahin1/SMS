<?php

namespace Tests\Feature\Access;

use App\Models\{AdminPageGrant, User};
use App\Support\{AdminPages, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D322 (4)(5) ACC.8, amended by D359 PGR.1: handover and the portal settings are never grantable (a stored grant for them opens
// nothing); payroll / PF / revisions, SMS sender and imports are grantable now, like exports and achievers; a new teacher /
// accountant / staff account starts with nothing ticked.
class NeverGrantableTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_never_grantable_list_and_new_accounts_start_empty(): void
    {
        $s = $this->school('ngr');
        $h = $s['host'];
        $karim = $s['karimUser'];
        $karim->forceFill(['must_change_password' => false])->save();
        $panel = function (string $m, string $p) use ($h, $karim) {
            $this->app['auth']->forgetGuards();
            return $this->json($m, "http://{$h}/api/v1/{$p}", [], ['Authorization' => 'Bearer ' . $karim->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        };

        foreach (['handover', 'student-portal', 'parent-portal', 'dashboard', 'profile'] as $k) $this->assertNotContains($k, AdminPages::keys());
        foreach (['hr-payroll', 'hr-pf', 'hr-revisions', 'sms-sender', 'imports', 'exports', 'achievers', 'general', 'branches', 'appearance', 'website'] as $k) $this->assertContains($k, AdminPages::keys());

        // a grant stored for a never-grantable page (the student portal settings) opens nothing
        Tenancy::as($s['i'], fn () => DB::table('admin_page_grants')->insert(['institution_id' => $s['i']->id, 'user_id' => $karim->id, 'page_key' => 'student-portal', 'access' => 'edit', 'created_at' => now(), 'updated_at' => now()]));   // guard:allow(C7) the old row as it was saved
        $panel('GET', 'admin/portal-pages/student')->assertForbidden();
        $this->assertNotContains('student-portal', collect($this->api('GET', $h, 'admin/page-grants', $s['admin'])->json('data.people'))->firstWhere('user_id', $karim->id)['pages']);

        // D359 PGR.1: payroll is grantable - without the tick the page is refused, with it the page check lets it through
        $panel('GET', 'hr/payroll-runs')->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['hr-payroll']])->assertOk();
        $this->assertNotSame('page_not_granted', $panel('GET', 'hr/payroll-runs')->json('error'));
        $panel('PUT', "admin/users/{$karim->id}/page-grants")->assertForbidden();   // giving grants stays the real admin's

        // exports: grantable and opens with the grant
        $panel('GET', 'admin/exports')->assertForbidden();
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['exports', 'achievers'], 'access' => ['exports' => 'view']])->assertOk();
        $panel('GET', 'admin/exports')->assertOk();
        $panel('POST', 'admin/exports')->assertForbidden()->assertJsonPath('error', 'page_view_only');

        // a new account starts with nothing ticked
        $new = Tenancy::as($s['i'], fn () => User::create(['institution_id' => $s['i']->id, 'name' => 'New', 'username' => 'NGR-NEW', 'role' => 'accountant', 'password' => 'Account-pass-26', 'is_active' => true]));
        Tenancy::as($s['i'], fn () => $this->assertSame(0, AdminPageGrant::where('user_id', $new->id)->count()));
        $this->assertSame([], collect($this->api('GET', $h, 'admin/page-grants', $s['admin'])->json('data.people'))->firstWhere('user_id', $new->id)['pages']);
    }
}
