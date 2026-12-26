<?php
namespace Tests\Feature\Hr;

use App\Models\{AuditLog, LeaveApplication, PayrollItem, PayrollRun, SalaryAdjustment, SalaryAdvance, SalaryPayAccount, SalaryRevision, SalaryStructure, StaffMember, Teacher, User};
use App\Support\AdminPanel;
use Tests\Feature\Access\PanelRequests;

// D359 PGR.1: whoever has a pay or leave page ticked does all the work of that page - a teacher too. The person's own pay and leave
// stay closed (D206, D353 (4)), nobody approves what they prepared themselves (D87), a view tick only reads, D33 stays for support tokens.
class TickedPayPagesTest extends PayrollRunTestCase
{
    use PanelRequests;

    /** the school of PayrollRunTestCase with a teacher who has a salary and a pay account */
    private function withTeacher(): array
    {
        [$i, $admin, $staff, $accountant] = $this->payroll();
        [$user, $teacher] = $this->teacher($i);
        $r = $this->initial($admin, 'teacher', $teacher->id);
        $this->revisionService()->transition($admin, $r->id, 'approve');
        SalaryPayAccount::factory()->create(['payee_type' => 'teacher', 'payee_id' => $teacher->id]);
        return [$i, $admin, $staff, $accountant, $user, $teacher];
    }

    public function test_every_pay_page_opens_for_a_ticked_teacher_and_only_the_ticked_one(): void
    {
        [$i, , $staff, , $user] = $this->withTeacher();
        $h = $this->hostOf($i);
        $pages = ['hr-staff' => 'hr/staff', 'hr-components' => 'hr/salary-components', 'hr-revisions' => 'hr/revisions', 'hr-increments' => 'hr/revisions?kind=increment', 'hr-bonus' => 'hr/bonus-schemes',
            'hr-adjustments' => 'hr/adjustments', 'hr-advances' => 'hr/advances', 'hr-payroll' => 'hr/payroll-runs', 'hr-pf' => 'hr/pf/entries', 'hr-reports' => 'hr/reports/held', 'leave' => 'hr/leaves'];
        $this->assertSame([], array_diff(array_keys($pages), \App\Support\AdminPages::keys()));
        foreach ($pages as $page => $path) {
            $this->tick($user, [$page === 'hr-components' ? 'hr-reports' : 'hr-components' => 'edit']);   // another pay page is not this one
            $this->panel('GET', $h, $path, $user)->assertForbidden();
            $this->tick($user, [$page => 'view']);
            $this->assertSame(200, $this->panel('GET', $h, $path, $user)->status(), "{$page}: {$path}");
            $this->assertSame(403, $this->api('GET', $h, $path, $user)->status(), "{$page} outside the panel");
        }
        // the increments page reads the increments, not every salary change
        $this->tick($user, ['hr-increments' => 'edit']);
        $this->panel('GET', $h, 'hr/revisions?kind=increment', $user)->assertOk()->assertJsonCount(0, 'data');
        $this->panel('GET', $h, 'hr/revisions', $user)->assertForbidden()->assertJsonPath('error', 'page_not_granted');
        $this->panel('GET', $h, 'hr/revisions?page=1', $user)->assertForbidden();
        // a view tick only reads; a support token never sees pay (D33)
        $this->tick($user, ['hr-advances' => 'view']);
        $body = ['payee_type' => 'staff', 'payee_id' => $staff->id, 'amount' => '500.00', 'reason' => 'x', 'recover_from_month' => '2026-11'];
        $this->panel('POST', $h, 'hr/advances', $user, $body)->assertForbidden()->assertJsonPath('error', 'page_view_only');
        $this->tick($user, ['hr-advances' => 'edit']);
        $this->panel('POST', $h, 'hr/advances', $user, $body)->assertCreated();
        $this->panel('GET', $h, 'hr/advances', $user, [], ['impersonated'])->assertForbidden()->assertJsonPath('error', 'sensitive_scope');
        $this->assertSame('teacher', User::find($user->id)->role);
    }

    public function test_a_ticked_teacher_prepares_a_payroll_and_never_approves_their_own(): void
    {
        [$i, $admin, , $accountant, $user] = $this->withTeacher();
        $h = $this->hostOf($i);
        $this->tick($user, ['hr-payroll' => 'edit']);
        $id = $this->panel('POST', $h, 'hr/payroll-runs', $user, ['month' => '2026-10'])->assertCreated()->json('data.id');
        $this->panel('POST', $h, "hr/payroll-runs/{$id}/review", $user)->assertOk();
        // one admin in the school: the sole-approver exception is the admin's own, not a ticked person's
        $this->panel('POST', $h, "hr/payroll-runs/{$id}/approve", $user)->assertForbidden();
        $this->api('POST', $h, "hr/payroll-runs/{$id}/approve", $admin)->assertOk()->assertJsonPath('data.status', 'approved');
        // what somebody else prepared: approved in the teacher's own name
        $other = $this->api('POST', $h, 'hr/payroll-runs', $accountant, ['month' => '2026-10', 'kind' => 'bonus'])->assertCreated()->json('data.id');
        $this->api('POST', $h, "hr/payroll-runs/{$other}/review", $accountant)->assertOk();
        $this->panel('POST', $h, "hr/payroll-runs/{$other}/approve", $user)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->bindTenant($i);
        $run = PayrollRun::findOrFail($other);
        $this->assertSame([$user->id, false], [$run->approved_by, (bool) $run->self_approved]);
        $this->assertSame($user->id, AuditLog::where('action', 'salary.payroll.approved')->where('model_id', $other)->value('user_id'));
        // an institution that allows self-approval allows it here too
        $i->forceFill(['settings' => ['payroll' => ['allow_self_approval' => 'always']]])->save();
        $mine = $this->panel('POST', $h, 'hr/payroll-runs', $user, ['month' => '2026-11'])->assertCreated()->json('data.id');
        $this->panel('POST', $h, "hr/payroll-runs/{$mine}/review", $user)->assertOk();
        $this->panel('POST', $h, "hr/payroll-runs/{$mine}/approve", $user)->assertOk();
    }

    public function test_the_admin_recomputes_a_draft_a_ticked_teacher_prepared_with_an_advance_in_it(): void
    {
        [$i, $admin, $staff, , $user] = $this->withTeacher();
        $h = $this->hostOf($i);
        $advance = $this->api('POST', $h, 'hr/advances', $admin, ['payee_type' => 'staff', 'payee_id' => $staff->id, 'amount' => '1000.00', 'installments' => 2, 'recover_from_month' => '2026-10', 'reason' => 'x'])->assertCreated()->json('data.id');
        $this->bindTenant($i);
        SalaryAdvance::whereKey($advance)->update(['status' => 'active']);
        SalaryAdjustment::factory()->create(['payee_id' => $staff->id, 'status' => 'approved', 'approved_by' => $admin->id, 'kind' => 'allowance', 'amount' => '5000.00', 'month' => '2026-10']);
        $taken = fn (int $run) => PayrollItem::where('run_id', $run)->where('payee_type', 'staff')->firstOrFail()->breakdown;
        $this->tick($user, ['hr-payroll' => 'edit']);
        $id = $this->panel('POST', $h, 'hr/payroll-runs', $user, ['month' => '2026-10'])->assertCreated()->json('data.id');
        $this->bindTenant($i);
        $before = $taken($id);
        $this->assertContains('advance', array_column($before, 'source'));
        $this->tick($user, []);   // the tick is gone; the draft is still the admin's to finish
        $this->api('POST', $h, "hr/payroll-runs/{$id}/recompute", $admin)->assertOk();
        $this->bindTenant($i);
        $this->assertEquals($before, $taken($id));
        $this->assertFalse(request()->attributes->has(AdminPanel::ATTRIBUTE));
        $this->panel('POST', $h, "hr/payroll-runs/{$id}/recompute", $user)->assertForbidden();
    }

    public function test_salary_changes_are_approved_by_somebody_else_and_start_on_their_day(): void
    {
        [$i, $admin, $staff, , $user, $teacher] = $this->withTeacher();
        $h = $this->hostOf($i);
        $this->tick($user, ['hr-revisions' => 'edit']);
        $body = ['payee_type' => 'staff', 'payee_id' => $staff->id, 'kind' => 'increment', 'change_mode' => 'percent', 'change_value' => '10.00', 'effective_from' => '2026-10-20', 'arrears_policy' => 'none'];
        $own = $this->panel('POST', $h, 'hr/revisions', $user, $body)->assertCreated()->json('data.id');
        $this->panel('POST', $h, "hr/revisions/{$own}/approve", $user)->assertForbidden();
        $this->panel('POST', $h, "hr/revisions/{$own}/cancel", $user)->assertOk();
        // their own salary: neither proposed nor approved by them
        $this->panel('POST', $h, 'hr/revisions', $user, ['payee_type' => 'teacher', 'payee_id' => $teacher->id] + $body)->assertForbidden()->assertJsonPath('error', 'own_matter');
        // the admin's proposal, approved by the ticked teacher, starts on its day
        $id = $this->api('POST', $h, 'hr/revisions', $admin, $body)->assertCreated()->json('data.id');
        $this->panel('POST', $h, "hr/revisions/{$id}/approve", $user)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->travelTo('2026-10-20 12:00:00');
        $this->api('GET', $h, 'hr/revisions', $admin)->assertOk();   // the night job is nobody's panel request
        // not while the page is only to view or taken away, as with an admin who left
        foreach ([[], ['hr-revisions' => 'view'], ['hr-payroll' => 'edit']] as $ticks) {
            $this->tick($user, $ticks);
            $this->artisan('payroll:apply-revisions')->expectsOutputToContain('applied=0 blocked=1')->assertFailed();
        }
        $this->tick($user, ['hr-revisions' => 'edit']);
        $this->artisan('payroll:apply-revisions')->expectsOutputToContain('applied=1 blocked=0')->assertSuccessful();
        $this->bindTenant($i);
        $this->assertSame('applied', SalaryRevision::findOrFail($id)->status);
        $this->assertSame([22000.0, $user->id], [(float) SalaryStructure::where('revision_id', $id)->value('basic'), SalaryStructure::where('revision_id', $id)->value('created_by')]);
        $this->assertFalse(request()->attributes->has(AdminPanel::ATTRIBUTE));
    }

    public function test_a_raise_for_many_leaves_out_the_person_who_proposes_it(): void
    {
        [$i, $admin, $staff, , $user, $teacher] = $this->withTeacher();
        $h = $this->hostOf($i);
        $this->tick($user, ['hr-increments' => 'edit']);
        $body = ['percent' => '10.00', 'effective_from' => '2026-10-20', 'payee_types' => ['teacher', 'staff'], 'min_months_since_last' => 0, 'arrears_policy' => 'none'];
        $people = fn ($r) => collect($r->assertOk()->json('data.rows'))->map(fn ($x) => $x['type'].':'.$x['id'])->sort()->values()->all();
        $all = $people($this->api('POST', $h, 'hr/increment-batches/preview', $admin, $body));
        $this->assertContains("teacher:{$teacher->id}", $all);
        $this->assertContains("staff:{$staff->id}", $all);
        // the same batch from a ticked teacher: everybody but themselves, however the list is cut
        $preview = $this->panel('POST', $h, 'hr/increment-batches/preview', $user, $body);
        $this->assertSame(array_values(array_diff($all, ["teacher:{$teacher->id}"])), $people($preview));
        $this->assertSame([], $people($this->panel('POST', $h, 'hr/increment-batches/preview', $user, ['payee_types' => ['teacher']] + $body)));
        $rows = $this->panel('POST', $h, 'hr/increment-batches', $user, ['preview_token' => $preview->json('data.preview_token')])->assertOk()->json('data');
        $this->assertCount(count($all) - 1, $rows);
        $this->bindTenant($i);
        $this->assertSame(0, SalaryRevision::where('payee_type', 'teacher')->where('payee_id', $teacher->id)->where('kind', 'increment')->count());
        $this->assertSame([$user->id], SalaryRevision::where('kind', 'increment')->distinct()->pluck('proposed_by')->all());
    }

    public function test_own_pay_line_and_final_settlement_stay_closed(): void
    {
        [$i, $admin, $staff, $accountant, $user, $teacher] = $this->withTeacher();
        $h = $this->hostOf($i);
        $this->tick($user, ['hr-payroll' => 'edit']);
        $id = $this->api('POST', $h, 'hr/payroll-runs', $accountant, ['month' => '2026-10'])->assertCreated()->json('data.id');
        $this->bindTenant($i);
        $line = fn (string $type) => PayrollItem::where('run_id', $id)->where('payee_type', $type)->value('id');
        [$mine, $theirs] = [$line('teacher'), $line('staff')];
        $this->panel('PATCH', $h, "hr/payroll-items/{$mine}", $user, ['action' => 'hold', 'reason' => 'x'])->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->assertNotSame('own_matter', $this->panel('PATCH', $h, "hr/payroll-items/{$theirs}", $user, ['action' => 'hold', 'reason' => 'x'])->json('error'));
        $this->panel('POST', $h, "hr/final-settlement/teacher/{$teacher->id}/start", $user)->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->assertNotSame('own_matter', $this->panel('POST', $h, "hr/final-settlement/staff/{$staff->id}/start", $user)->json('error'));
    }

    public function test_the_leave_page_is_the_admins_whole_page_except_for_ones_own_leave(): void
    {
        [$i, $admin, $staff, $accountant, $user] = $this->withTeacher();
        $h = $this->hostOf($i);
        $type = \App\Models\LeaveType::first();
        $me = StaffMember::factory()->create(['user_id' => $accountant->id]);
        $ask = fn (array $who, User $by) => $this->api('POST', $h, 'hr/leaves', $by, $who + ['leave_type_id' => $type->id, 'from_date' => '2026-10-20', 'to_date' => '2026-10-20', 'reason' => 'x'])->assertCreated()->json('data.id');
        $theirs = $ask(['staff_id' => $staff->id], $admin);
        $accountants = $ask(['staff_id' => $me->id], $admin);
        $teachers = $ask(['user_id' => $user->id], $admin);

        // an accountant and a teacher with the page ticked approve for others, never for themselves
        $this->tick($accountant, ['leave' => 'edit']);
        $this->tick($user, ['leave' => 'edit']);
        $this->panel('PATCH', $h, "hr/leaves/{$accountants}/approve", $accountant)->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->panel('PATCH', $h, "hr/leaves/{$teachers}/approve", $user)->assertForbidden()->assertJsonPath('error', 'own_matter');
        $this->panel('PATCH', $h, "hr/leaves/{$theirs}/approve", $accountant)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->panel('PATCH', $h, "hr/leaves/{$accountants}/reject", $user, ['reason' => 'x'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->bindTenant($i);
        $this->assertSame($accountant->id, LeaveApplication::findOrFail($theirs)->approved_by);
        // a request for somebody, and their own request from their own page
        $this->panel('POST', $h, 'hr/leaves', $accountant, ['staff_id' => $staff->id, 'leave_type_id' => $type->id, 'from_date' => '2026-10-27', 'to_date' => '2026-10-27', 'reason' => 'x'])->assertCreated();
        $this->api('PATCH', $h, "hr/leaves/{$teachers}/cancel", $user, ['reason' => 'x'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        // to view only
        $this->tick($accountant, ['leave' => 'view']);
        $this->panel('POST', $h, 'hr/leaves', $accountant, ['staff_id' => $staff->id])->assertForbidden()->assertJsonPath('error', 'page_view_only');
    }
}
