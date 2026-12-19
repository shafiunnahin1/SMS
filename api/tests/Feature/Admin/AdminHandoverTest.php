<?php

namespace Tests\Feature\Admin;

use App\Models\{AuditLog, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D287 (4) ADH.1: the old admin creates the new admin (temporary password, change at first login), then deactivates - never
// deletes - their own account; the last active admin can never step down; every step is audited and the Super Admin sees it.
class AdminHandoverTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_create_the_new_admin_then_step_down_and_the_last_admin_is_kept(): void
    {
        $s = $this->school('adh'); $h = $s['host']; $old = $s['admin'];
        $this->api('POST', $h, 'admin/handover/step-down', $old, ['confirm' => true])->assertStatus(409)->assertJsonPath('error', 'last_admin');
        $this->api('GET', $h, 'admin/handover', $old)->assertOk()->assertJsonPath('data.can_step_down', false);

        $r = $this->api('POST', $h, 'admin/handover/new-admin', $old, ['name' => 'New Head', 'phone' => '01911000777'])->assertCreated();
        $temp = $r->json('data.temporary_password');
        $new = User::find($r->json('data.admin.id'));
        $this->assertSame('admin', $new->role);
        $this->assertTrue((bool) $new->must_change_password, 'the new admin changes the password at the first login');
        $this->assertTrue(Hash::check($temp, $new->password));
        $this->assertSame($old->institution_id, $new->institution_id);
        $this->api('GET', $h, 'admin/handover', $old)->assertOk()->assertJsonPath('data.can_step_down', true)->assertJsonCount(2, 'data.admins');

        $this->api('POST', $h, 'admin/handover/step-down', $old, ['confirm' => true])->assertOk();
        $old->refresh();
        $this->assertFalse((bool) $old->is_active);
        $this->assertNotNull(User::withTrashed()->find($old->id), 'never deleted');
        $this->assertSame(0, $old->tokens()->count(), 'signed out everywhere');
        // the new admin is now the last one and cannot step down
        $new->forceFill(['must_change_password' => false])->save();
        $this->api('POST', $h, 'admin/handover/step-down', $new, ['confirm' => true])->assertStatus(409);

        Tenancy::as($s['i'], function () {
            $this->assertSame(['admin.handover.created', 'admin.handover.stepped_down'], AuditLog::where('action', 'like', 'admin.handover.%')->orderBy('id')->pluck('action')->all());
            $this->assertStringNotContainsString('temporary', json_encode(AuditLog::where('action', 'like', 'admin.handover.%')->get()->toArray()));
        });
        $super = User::firstOrCreate(['phone' => '01700000099'], ['institution_id' => null, 'name' => 's', 'role' => 'super_admin', 'password' => 'Super-pass-2026', 'is_active' => true]);
        $this->api('GET', 'admin.' . config('tenancy.base_domain'), "super/institutions/{$s['i']->id}/admin-handovers", $super)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_guards_on_the_new_admin(): void
    {
        $s = $this->school('adh2'); $h = $s['host']; $a = $s['admin'];
        $this->api('POST', $h, 'admin/handover/new-admin', $a, ['name' => 'X'])->assertStatus(422);   // phone or email needed
        $this->api('POST', $h, 'admin/handover/new-admin', $a, ['name' => 'X', 'email' => $s['karimUser']->email])->assertStatus(422)->assertJsonPath('error', 'contact_taken');
        $this->api('POST', $h, 'admin/handover/step-down', $a)->assertStatus(422);   // an explicit confirm is required
        $this->api('POST', $h, 'admin/handover/new-admin', $s['karimUser'], ['name' => 'X', 'phone' => '01911000778'])->assertForbidden();
    }
}
