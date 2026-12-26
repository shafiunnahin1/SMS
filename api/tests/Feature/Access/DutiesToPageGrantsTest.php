<?php

namespace Tests\Feature\Access;

use App\Models\AdminPageGrant;
use App\Services\DepartmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D322 (7) ACC.9: every person's active department duties become admin page ticks before departments leave the site: write keys
// give edit, read keys give view; a revoked duty carries nothing; an existing grant is never lowered; departments stay in their
// tables; another institution is untouched.
class DutiesToPageGrantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_duties_are_carried_to_page_ticks(): void
    {
        $i = $this->makeInstitution('carry', 'school'); $o = $this->makeInstitution('carry2', 'school');
        $admin = $this->makeUser($i, 'admin'); $staff = $this->makeUser($i, 'institution_staff'); $other = \App\Models\User::create(['institution_id' => $i->id, 'name' => 'Other', 'email' => 'other-carry@example.test', 'password' => 'Secret@1234', 'role' => 'institution_staff', 'is_active' => true]);
        $oAdmin = $this->makeUser($o, 'admin'); $oStaff = $this->makeUser($o, 'institution_staff');
        $host = $this->hostOf($i);
        $s = app(DepartmentService::class);
        $setUp = function ($inst, $adm, $user, array $keys, bool $revoke = false) use ($s) {
            $d = Tenancy::as($inst, fn () => $s->create($adm, ['name' => 'Office '.$user->id]));
            $duty = Tenancy::as($inst, fn () => $s->createDuty($adm, $d->id, ['code' => 'D'.$user->id, 'name' => 'Desk', 'permission_keys' => $keys]));
            $m = Tenancy::as($inst, fn () => $s->addMember($adm, $d->id, ['user_id' => $user->id]));
            Tenancy::as($inst, fn () => $s->assignDuties($adm, $m->id, ['duty_ids' => [$duty->id]]));
            if ($revoke) Tenancy::as($inst, fn () => $s->assignDuties($adm, $m->id, ['duty_ids' => []]));
        };
        $setUp($i, $admin, $staff, ['staff.lead.read', 'staff.fee.collect', 'staff.library.read', 'staff.salary_revision.store']);
        $setUp($i, $admin, $other, ['staff.visitor.manage'], true);   // revoked: nothing
        $setUp($o, $oAdmin, $oStaff, ['staff.lead.read']);
        // an earlier edit grant on leads is never lowered to view
        Tenancy::as($i, fn () => AdminPageGrant::create(['user_id' => $staff->id, 'page_key' => 'leads', 'access' => 'edit']));
        Tenancy::as($o, fn () => $this->assertSame(0, AdminPageGrant::count()));

        (require database_path('migrations/2027_01_14_000003_carry_department_duties_to_page_grants.php'))->up();

        Tenancy::as($i, function () use ($staff, $other) {
            $this->assertSame(['collect' => 'edit', 'leads' => 'edit', 'library' => 'view'],
                AdminPageGrant::where('user_id', $staff->id)->orderBy('page_key')->pluck('access', 'page_key')->all());   // salary revisions: never grantable
            $this->assertSame(0, AdminPageGrant::where('user_id', $other->id)->count());
            $this->assertSame([2, 2], [\App\Models\InstitutionDepartment::count(), \App\Models\DepartmentDuty::count()]);   // nothing deleted
        });
        Tenancy::as($o, fn () => $this->assertSame(['leads' => 'view'], AdminPageGrant::where('user_id', $oStaff->id)->pluck('access', 'page_key')->all()));
        // the carried ticks open the admin pages
        $this->api('GET', $host, 'auth/me', $staff)->assertJsonPath('data.user.admin_page_access', ['collect' => 'edit', 'leads' => 'edit', 'library' => 'view']);
    }
}
