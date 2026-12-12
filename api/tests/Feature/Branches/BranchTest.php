<?php

namespace Tests\Feature\Branches;

use App\Models\{AuditLog, Institution, InstitutionRegistration, User};
use App\Services\ModuleGate;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D250 MB.1: a head office admin opens a branch (inactive, every module off) that only the Super Admin activates; the Super
// Admin links / unlinks existing institutions; one level only; the module switch gates the tenant routes.
class BranchTest extends TestCase
{
    use RefreshDatabase;

    private function req(string $slug, array $over = []): array
    {
        return array_replace_recursive(['name' => 'Rose School Mirpur', 'branch_name' => 'Mirpur', 'slug' => $slug, 'institution_type' => 'school',
            'admin' => ['name' => 'Branch Head', 'contact' => ['channel' => 'phone', 'value' => '01811000001']]], $over);
    }

    public function test_a_head_office_opens_a_branch_and_the_super_admin_activates_it(): void
    {
        $head = $this->makeInstitution('rose', 'school');
        $admin = $this->makeUser($head, 'admin');
        $h = $this->hostOf($head);
        $super = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin', 'is_active' => true]);
        $central = 'admin.' . config('tenancy.base_domain');

        $this->assertSame([false, false, []], array_values($this->api('GET', $h, 'branches', $admin)->assertOk()->json('data')));
        $this->api('POST', $h, 'branches', $admin, $this->req('rose', []))->assertStatus(422);                       // slug taken
        $this->api('POST', $h, 'branches', $admin, $this->req('rose-mirpur', ['institution_type' => 'private_batch']))->assertStatus(422);
        $b = $this->api('POST', $h, 'branches', $admin, $this->req('rose-mirpur'))->assertCreated()->json('data');
        $this->assertSame(['inactive', true, $head->id, 'Mirpur'], [$b['status'], $b['pending_activation'], $b['head_office_id'], $b['branch_name']]);

        $branch = Institution::findOrFail($b['id']);
        $this->assertTrue($head->fresh()->is_head_office);
        $this->assertFalse(app(ModuleGate::class)->allows($branch, 'students'));
        $branchAdmin = Tenancy::as($branch, fn () => User::where('institution_id', $branch->id)->sole());
        $this->assertSame(['admin', false, '01811000001'], [$branchAdmin->role, (bool) $branchAdmin->is_active, $branchAdmin->phone]);
        $this->assertSame(['branch', 'pending'], Tenancy::as($branch, fn () => [InstitutionRegistration::sole()->source, InstitutionRegistration::sole()->review_status]));
        $this->assertSame(1, count($this->api('GET', $h, 'branches', $admin)->json('data.branches')));

        // the branch cannot open branches; the public registration review does not touch a branch request
        $this->api('POST', $central, "super/institutions/{$branch->id}/approve-registration", $super, ['decision' => 'approve'])->assertStatus(409);

        // the Super Admin activates it with the chosen modules; once only
        $this->api('GET', $central, 'super/branches', $super)->assertOk()->assertJsonPath('data.0.branches.0.id', $branch->id);
        $this->api('POST', $central, "super/branches/{$branch->id}/activate", $super, ['modules' => ['nope']])->assertStatus(422);
        $r = $this->api('POST', $central, "super/branches/{$branch->id}/activate", $super, ['modules' => ['students', 'attendance']])->assertOk();
        $this->assertNotEmpty($r->json('data.credentials.temporary_password'));
        $this->assertSame(['active', false], [$r->json('data.status'), $r->json('data.pending_activation')]);
        $branch->refresh();
        $gate = app(ModuleGate::class);
        $this->assertSame([true, true, false], [$gate->allows($branch, 'students'), $gate->allows($branch, 'attendance'), $gate->allows($branch, 'fees')]);
        $this->assertTrue((bool) $branchAdmin->fresh()->is_active);
        $this->api('POST', $central, "super/branches/{$branch->id}/activate", $super, ['modules' => []])->assertStatus(409);

        // a branch admin cannot open branches (one level only)
        $branch->forceFill(['enabled_modules' => ['multi_branch' => true] + $branch->enabled_modules])->save();
        app(\App\Services\ThemeService::class)->flush($branch);
        $branchAdmin->forceFill(['must_change_password' => false])->save();
        $this->api('POST', $this->hostOf($branch), 'branches', $branchAdmin, $this->req('rose-sub'))->assertStatus(409)->assertJsonPath('error', 'branch_not_head_office');
        $this->assertGreaterThan(0, AuditLog::anyInstitution()->where('institution_id', $branch->id)->where('action', 'institution.created')->count());
    }

    public function test_the_super_admin_links_and_unlinks_existing_institutions(): void
    {
        $head = $this->makeInstitution('hq', 'school');
        $a = $this->makeInstitution('city', 'school');
        $c = $this->makeInstitution('town', 'coaching');
        $super = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin', 'is_active' => true]);
        $central = 'admin.' . config('tenancy.base_domain');
        $link = fn ($h, $b) => $this->api('POST', $central, 'super/branches/link', $super, ['head_office_id' => $h, 'branch_id' => $b, 'branch_name' => 'City']);

        $link($head->id, $head->id)->assertStatus(409)->assertJsonPath('error', 'branch_link_invalid');
        $link($head->id, $a->id)->assertOk()->assertJsonPath('data.head_office_id', $head->id);
        $this->assertTrue($head->fresh()->is_head_office);
        $link($c->id, $a->id)->assertStatus(409)->assertJsonPath('error', 'branch_already_linked');
        $link($a->id, $c->id)->assertStatus(409)->assertJsonPath('error', 'branch_not_head_office');
        $link($c->id, $head->id)->assertStatus(409)->assertJsonPath('error', 'branch_has_branches');
        $this->api('POST', $central, "super/branches/{$a->id}/activate", $super, ['modules' => []])->assertStatus(409);   // not a pending branch request

        $this->api('POST', $central, "super/branches/{$a->id}/unlink", $super)->assertOk();
        $this->assertSame([null, null, false], [$a->fresh()->parent_institution_id, $a->fresh()->branch_name, $head->fresh()->is_head_office]);
        $this->api('POST', $central, "super/branches/{$a->id}/unlink", $super)->assertStatus(409)->assertJsonPath('error', 'branch_not_linked');
        $this->assertSame(2, AuditLog::anyInstitution()->where('institution_id', $a->id)->whereIn('action', ['branch.linked', 'branch.unlinked'])->count());

        // others cannot reach the super routes; the tenant routes follow the module switch
        $admin = $this->makeUser($head, 'admin');
        $this->api('GET', $central, 'super/branches', $admin)->assertStatus(403);
        $head->forceFill(['enabled_modules' => ['multi_branch' => false]])->save();
        app(\App\Services\ThemeService::class)->flush($head);
        $this->api('GET', $this->hostOf($head), 'branches', $admin)->assertStatus(403);
        $this->api('GET', $this->hostOf($head), 'branches', $this->makeUser($head, 'teacher'))->assertStatus(403);
    }
}
