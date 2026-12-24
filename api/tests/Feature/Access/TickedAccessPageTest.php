<?php

namespace Tests\Feature\Access;

use App\Models\{DepartmentDuty, DepartmentDutyAssignment, DepartmentMembership, InstitutionDepartment, Teacher, TeacherPayout, User};
use App\Services\Auth\ActivationDelivery;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D359 PGR.1: the person access page ticked is the admin's page - staff accounts and departments too - but nobody widens their own
// account or rights with it (D206, D353 (4)); giving page ticks stays the real admin's.
class TickedAccessPageTest extends TestCase
{
    use RefreshDatabase, ExamFixture, PanelRequests;

    private object $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->delivery = new class extends ActivationDelivery {
            public array $messages = [];
            public function deliver(string $channel, string $contact, string $code, array $tracking): bool
            {
                $this->messages[] = compact('code', 'tracking');
                return true;
            }
        };
        app()->instance(ActivationDelivery::class, $this->delivery);
    }

    private function activate(string $host)
    {
        $m = end($this->delivery->messages);
        return $this->api('POST', $host, 'auth/activate', null, ['public_id' => $m['tracking']['public_id'], 'code' => $m['code'], 'password' => 'Private-secret-42', 'password_confirmation' => 'Private-secret-42']);
    }

    public function test_staff_accounts_and_departments_open_with_the_access_page(): void
    {
        $s = $this->school('taccess');
        $h = $s['host'];
        $staff = $this->makeUser($s['i'], 'institution_staff');
        $account = fn (string $phone) => ['name' => 'New person', 'contact' => ['channel' => 'phone', 'value' => $phone]];

        $this->tick($staff, ['library' => 'edit']);
        $this->panel('GET', $h, 'admin/staff', $staff)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->tick($staff, ['people-access' => 'view']);
        $this->panel('GET', $h, 'admin/staff', $staff)->assertOk()->assertJsonCount(1, 'data');
        $this->panel('GET', $h, 'admin/departments', $staff)->assertOk();
        $this->panel('POST', $h, 'admin/staff', $staff, $account('+8801712345601'))->assertForbidden()->assertJsonPath('error', 'page_view_only');
        $this->api('GET', $h, 'admin/staff', $staff)->assertForbidden();   // outside the panel

        $this->tick($staff, ['people-access' => 'edit']);
        $first = $this->panel('POST', $h, 'admin/staff', $staff, $account('+8801712345601'))->assertCreated()->json('data.id');
        $this->activate($h)->assertOk()->assertJsonPath('data.status', 'consumed');
        $this->assertTrue((bool) User::find($first)->is_active);
        // the link works while the person who gave it still has the page to edit
        $second = $this->panel('POST', $h, 'admin/staff', $staff, $account('+8801712345602'))->assertCreated()->json('data.id');
        foreach ([['people-access' => 'view'], ['library' => 'edit'], []] as $ticks) {
            $this->tick($staff, $ticks);
            $this->activate($h)->assertStatus(422)->assertJsonPath('error', 'activation_invalid');
        }
        $this->assertFalse((bool) User::find($second)->is_active);
        $this->tick($staff, ['people-access' => 'edit']);
        $this->activate($h)->assertOk();

        $d = $this->panel('POST', $h, 'admin/departments', $staff, ['name' => 'Office'])->assertCreated()->json('data.id');
        $duty = $this->panel('POST', $h, "admin/departments/{$d}/duties", $staff, ['code' => 'READ', 'name' => 'Reader', 'permission_keys' => ['staff.report.dues']])->assertCreated()->json('data.id');
        $m = $this->panel('POST', $h, "admin/departments/{$d}/members", $staff, ['user_id' => $first])->assertCreated()->json('data.id');
        $this->panel('PUT', $h, "admin/department-memberships/{$m}/duties", $staff, ['duty_ids' => [$duty]])->assertOk();
        Tenancy::as($s['i'], fn () => $this->assertSame($staff->id, DepartmentDutyAssignment::sole()->assigned_by));
        // page ticks: the real admin only
        $this->panel('PUT', $h, "admin/users/{$first}/page-grants", $staff, ['pages' => ['library']])->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->assertSame('institution_staff', User::find($staff->id)->role);
    }

    public function test_nobody_changes_their_own_account_or_rights_there(): void
    {
        $s = $this->school('taccess2');
        $h = $s['host'];
        $staff = $this->tick($this->makeUser($s['i'], 'institution_staff'), ['people-access' => 'edit']);
        $karim = $this->tick($s['karimUser'], ['people-access' => 'edit']);
        [$d, $duty, $free, $mine] = Tenancy::as($s['i'], function () use ($staff, $s) {
            $d = InstitutionDepartment::create(['name' => 'Office', 'status' => 'active', 'created_by' => $s['admin']->id]);
            $duty = fn (string $code) => DepartmentDuty::create(['department_id' => $d->id, 'code' => $code, 'name' => $code, 'permission_keys' => ['staff.report.dues'], 'status' => 'active', 'created_by' => $s['admin']->id])->id;
            $m = DepartmentMembership::create(['department_id' => $d->id, 'user_id' => $staff->id, 'status' => 'active', 'created_by' => $s['admin']->id]);
            [$held, $free] = [$duty('A'), $duty('B')];
            DepartmentDutyAssignment::create(['membership_id' => $m->id, 'duty_id' => $held, 'status' => 'active', 'assigned_by' => $s['admin']->id, 'assigned_at' => now()]);
            return [$d->id, $held, $free, $m->id];
        });
        $own = fn ($r) => $r->assertForbidden()->assertJsonPath('error', 'own_matter');
        $own($this->panel('PUT', $h, "admin/staff/{$staff->id}", $staff, ['name' => 'Changed']));
        $own($this->panel('POST', $h, "admin/staff/{$staff->id}/activation", $staff));
        $own($this->panel('PATCH', $h, "admin/department-memberships/{$mine}", $staff, ['ends_at' => null]));
        $own($this->panel('PUT', $h, "admin/department-memberships/{$mine}/duties", $staff, ['duty_ids' => [$duty, $free]]));
        $own($this->panel('PUT', $h, "admin/departments/{$d}/duties/{$duty}", $staff, ['permission_keys' => ['staff.report.dues', 'staff.library.manage']]));
        $own($this->panel('POST', $h, "admin/departments/{$d}/members", $karim, ['user_id' => $karim->id]));
        $own($this->panel('PUT', $h, "admin/users/{$karim->id}/teacher-features", $karim, ['overrides' => []]));
        Tenancy::as($s['i'], fn () => $this->assertSame([1, 1], [DepartmentMembership::count(), DepartmentDutyAssignment::count()]));
        // somebody else's, a duty they do not hold, and only looking
        $this->panel('PUT', $h, "admin/departments/{$d}/duties/{$free}", $staff, ['name' => 'Free'])->assertOk();
        $this->panel('PUT', $h, "admin/users/{$karim->id}/teacher-features", $staff, ['overrides' => (object) []])->assertOk();
        $this->panel('GET', $h, "admin/users/{$karim->id}/teacher-features", $karim)->assertOk();
        $this->panel('PUT', $h, "admin/staff/{$staff->id}", $karim, ['name' => 'By a colleague'])->assertOk();
    }

    public function test_a_teacher_with_the_payouts_page_never_pays_themselves(): void
    {
        $s = $this->school('taccess3');
        $s['i']->forceFill(['institution_type' => 'coaching'])->save();   // the payouts module is a coaching centre's
        $h = $s['host'];
        $karim = $this->tick($s['karimUser'], ['teacher_payouts' => 'edit']);
        [$mine, $theirs] = Tenancy::as($s['i'], fn () => array_map(fn (User $u) => TeacherPayout::create(['teacher_id' => Teacher::where('user_id', $u->id)->value('id'), 'batch_id' => $s['a']->id, 'month' => '2026-09',
            'classes_taken' => 1, 'collection_base' => '0.00', 'amount' => '100.00', 'status' => 'draft'])->id, [$karim, $s['otherUser']]));
        foreach ([['PUT', '', ['amount' => '900.00', 'note' => 'x']], ['POST', '/approve', []], ['POST', '/pay', ['method' => 'cash', 'date' => now()->toDateString()]]] as [$m, $end, $body]) {
            $this->panel($m, $h, "teacher-payouts/{$mine}{$end}", $karim, $body)->assertForbidden()->assertJsonPath('error', 'own_matter');
        }
        $this->panel('POST', $h, "teacher-payouts/{$theirs}/approve", $karim)->assertOk();
        Tenancy::as($s['i'], fn () => $this->assertSame(['draft', 'approved'], [TeacherPayout::find($mine)->status, TeacherPayout::find($theirs)->status]));
    }
}
