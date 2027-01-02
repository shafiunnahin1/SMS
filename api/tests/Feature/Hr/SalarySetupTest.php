<?php

namespace Tests\Feature\Hr;

use App\Models\{AuditLog, PayrollItem, PayrollRun, SalaryAdjustment, SalaryComponent, SalaryPayAccount, SalaryRevision, SalaryStructure, StaffMember, Teacher};
use App\Support\Tenancy;
use Tests\Feature\Access\PanelRequests;

// D400 (1) PRL.1: the first salary of many people on one page, proposed and approved together
class SalarySetupTest extends RevisionTestCase
{
    use PanelRequests;

    private function row(string $type, int $id, array $extra = []): array
    {
        return $extra + ['payee_type' => $type, 'payee_id' => $id, 'basic' => '15000', 'lines' => [], 'effective_from' => '2026-10-01'];
    }

    public function test_the_page_lists_everybody_who_works_here_and_makes_the_usual_allowances_once(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); [, $teacher] = $this->teacher($i);
        $h = $this->hostOf($i);
        $gone = StaffMember::factory()->create(['status' => 'inactive']);
        $set = StaffMember::factory()->create();
        $this->revisionService()->transition($admin, $this->initial($admin, 'staff', $set->id)->id, 'approve');

        $data = $this->api('GET', $h, 'hr/salary-setup', $admin)->assertOk()->assertJsonPath('data.approver', true)->json('data');
        $this->assertSame([['teacher', $teacher->id, 'none'], ['staff', $staff->id, 'none'], ['staff', $set->id, 'set']],
            array_map(fn ($r) => [$r['payee_type'], $r['payee_id'], $r['state']], $data['rows']));
        $this->assertSame(['20000.00', '28000.00'], [$data['rows'][2]['basic'], $data['rows'][2]['gross']]);
        $this->assertNotContains($gone->id, array_column(array_filter($data['rows'], fn ($r) => $r['payee_type'] === 'staff'), 'payee_id'));
        $this->assertEqualsCanonicalizing(['house_rent', 'medical', 'transport'], array_column($data['components'], 'code'));

        // one that was switched off stays off, and nothing is made twice
        $this->bindTenant($i);
        SalaryComponent::where('code', 'transport')->firstOrFail()->update(['is_active' => false]);
        $again = $this->api('GET', $h, 'hr/salary-setup', $admin)->assertOk()->json('data.components');
        $this->assertEqualsCanonicalizing(['house_rent', 'medical'], array_column($again, 'code'));
        $this->bindTenant($i);
        $this->assertSame(3, SalaryComponent::count());
    }

    public function test_many_salaries_are_saved_together_and_a_wrong_row_stops_only_itself(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); [, $teacher] = $this->teacher($i);
        $accountant = $this->makeUser($i, 'accountant');
        $h = $this->hostOf($i);
        [$bad, $late, $gone] = [StaffMember::factory()->create(), StaffMember::factory()->create(), StaffMember::factory()->create(['status' => 'inactive'])];
        $parts = collect($this->api('GET', $h, 'hr/salary-setup', $accountant)->assertOk()->assertJsonPath('data.approver', false)->json('data.components'))->pluck('id', 'code');

        $out = $this->api('POST', $h, 'hr/salary-setup', $accountant, ['rows' => [
            $this->row('teacher', $teacher->id, ['lines' => [['component_id' => $parts['house_rent'], 'mode' => 'fixed', 'value' => '4000.50'], ['component_id' => $parts['medical'], 'mode' => 'fixed', 'value' => '500']]]),
            $this->row('staff', $staff->id, ['lines' => [['component_id' => $parts['house_rent'], 'mode' => 'percent_basic', 'value' => '40']], 'effective_from' => '2026-10-20']),
            $this->row('staff', $bad->id, ['basic' => '12k']),
            $this->row('staff', $late->id, ['effective_from' => '2020-01-01']),
            $this->row('staff', $gone->id), $this->row('staff', 999999),
            $this->row('teacher', $teacher->id, ['basic' => '99']),
        ]])->assertOk()->json('data');
        $this->assertSame(2, $out['saved']);
        $this->assertSame([$bad->id, $late->id, $gone->id, 999999, $teacher->id], array_column($out['failed'], 'payee_id'));
        $this->assertSame([__('salary.setup_basic'), __('salary.setup_date'), __('salary.invalid'), __('salary.invalid'), __('salary.setup_exists')], array_column($out['failed'], 'message'));

        $this->bindTenant($i);
        $made = SalaryRevision::orderBy('id')->get();
        $this->assertSame([['initial', '15000.00', '19500.50', 'proposed', 'none', $accountant->id], ['initial', '15000.00', '21000.00', 'proposed', 'none', $accountant->id]],
            $made->map(fn ($r) => [$r->kind, (string) $r->new_basic, (string) $r->new_gross, $r->status, $r->arrears_policy, $r->proposed_by])->all());
        $this->assertCount(1, $made->pluck('batch_id')->filter()->unique());
        $this->assertSame(0, SalaryStructure::count());   // nothing counts before the approval
        $ids = $made->modelKeys();

        // maker-checker: an accountant never approves; the admin takes the whole list at once
        $this->api('POST', $h, 'hr/salary-setup/approve', $accountant, ['ids' => $ids])->assertForbidden();
        $this->api('POST', $h, 'hr/salary-setup/approve', $admin, ['ids' => $ids])->assertOk()->assertJsonPath('data', ['saved' => 2, 'failed' => []]);
        $this->bindTenant($i);
        $this->assertSame(['applied', 'approved'], SalaryRevision::orderBy('id')->pluck('status')->all());   // the second starts on its day
        $this->assertSame(1, SalaryStructure::count());
        $this->assertSame(0, SalaryAdjustment::count());
        $this->assertSame(['approved', 'set'], collect($this->api('GET', $h, 'hr/salary-setup', $admin)->json('data.rows'))->whereIn('payee_id', [$teacher->id, $staff->id])->where('state', '!=', 'none')->pluck('state')->sort()->values()->all());
        // neither gets a second first salary
        $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('teacher', $teacher->id), $this->row('staff', $staff->id)]])->assertOk()->assertJsonPath('data.saved', 0)->assertJsonCount(2, 'data.failed');
    }

    public function test_who_proposed_approves_only_as_the_one_admin_and_a_taken_back_row_can_be_set_again(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); $h = $this->hostOf($i);
        $second = $this->makeUser($i, 'accountant'); $second->forceFill(['role' => 'admin'])->save();
        $ask = fn () => $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('staff', $staff->id)]])->assertOk()->assertJsonPath('data.saved', 1);
        $ask(); $this->bindTenant($i); $id = SalaryRevision::value('id');
        $this->api('POST', $h, 'hr/salary-setup/approve', $admin, ['ids' => [$id]])->assertOk()->assertJsonPath('data.saved', 0)->assertJsonPath('data.failed.0', ['revision_id' => $id, 'message' => __('salary.setup_second_person')]);
        $this->api('POST', $h, 'hr/salary-setup/cancel', $admin, ['ids' => [$id]])->assertOk()->assertJsonPath('data.saved', 1);
        $ask(); $this->bindTenant($i);
        $second->forceFill(['is_active' => false])->save();
        $new = SalaryRevision::where('status', 'proposed')->value('id');
        $this->api('POST', $h, 'hr/salary-setup/approve', $admin, ['ids' => [$new, $id]])->assertOk()->assertJsonPath('data.saved', 1)->assertJsonPath('data.failed.0.revision_id', $id);
        $this->bindTenant($i);
        $this->assertSame(['15000.00'], SalaryStructure::pluck('basic')->map(fn ($v) => (string) $v)->all());
    }

    public function test_a_ticked_person_never_sets_their_own_salary_and_support_sees_nothing(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); [$user, $teacher] = $this->teacher($i); $h = $this->hostOf($i);
        $this->panel('GET', $h, 'hr/salary-setup', $this->tick($user, ['hr-components' => 'edit']))->assertForbidden();
        $this->tick($user, ['hr-salaries' => 'edit']);
        $rows = $this->panel('GET', $h, 'hr/salary-setup', $user)->assertOk()->json('data.rows');
        $this->assertSame([true, false], array_column($rows, 'own'));
        $this->panel('POST', $h, 'hr/salary-setup', $user, ['rows' => [$this->row('teacher', $teacher->id), $this->row('staff', $staff->id, ['effective_from' => '2026-10-20'])]])
            ->assertOk()->assertJsonPath('data.saved', 1)->assertJsonPath('data.failed.0.message', __('salary.setup_own'));
        $this->bindTenant($i); $id = SalaryRevision::value('id');
        $this->panel('POST', $h, 'hr/salary-setup/approve', $user, ['ids' => [$id]])->assertOk()->assertJsonPath('data.failed.0.message', __('salary.setup_second_person'));
        // the admin set theirs: they do not approve it
        $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('teacher', $teacher->id)]])->assertJsonPath('data.saved', 1);
        $this->bindTenant($i); $own = SalaryRevision::where('payee_type', 'teacher')->value('id');
        $this->panel('POST', $h, 'hr/salary-setup/approve', $user, ['ids' => [$own]])->assertJsonPath('data.failed.0.message', __('salary.setup_own'));
        // the admin's proposal approved by the ticked person starts on its day by the night job
        $this->api('POST', $h, 'hr/salary-setup/cancel', $admin, ['ids' => [$id]])->assertJsonPath('data.saved', 1);
        $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('staff', $staff->id, ['effective_from' => '2026-10-20'])]])->assertJsonPath('data.saved', 1);
        $this->bindTenant($i); $next = SalaryRevision::where('payee_type', 'staff')->where('status', 'proposed')->value('id');
        $this->panel('POST', $h, 'hr/salary-setup/approve', $user, ['ids' => [$next]])->assertJsonPath('data.saved', 1);
        $this->tick($user, ['hr-salaries' => 'view']);
        $this->panel('POST', $h, 'hr/salary-setup', $user, ['rows' => [$this->row('staff', $staff->id)]])->assertForbidden();
        $this->tick($user, ['hr-salaries' => 'edit']);
        $this->travelTo('2026-10-20 12:00:00');
        $this->api('GET', $h, 'hr/salary-setup', $admin)->assertOk();
        $this->artisan('payroll:apply-revisions')->expectsOutputToContain('applied=1 blocked=0')->assertSuccessful();
        // D33
        $token = $admin->createToken('support', ['impersonated'])->plainTextToken; $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson("http://{$h}/api/v1/hr/salary-setup")->assertForbidden()->assertJsonPath('error', 'sensitive_scope');
    }

    public function test_another_institution_is_out_of_reach(): void
    {
        [$i, $admin] = $this->setupHr(); $h = $this->hostOf($i);
        $other = $this->makeInstitution('setup-other');
        [$foreign, $person] = Tenancy::as($other, fn () => [SalaryRevision::factory()->create(['kind' => 'initial']), StaffMember::factory()->create()]);
        foreach (['approve', 'cancel'] as $a) $this->api('POST', $h, "hr/salary-setup/{$a}", $admin, ['ids' => [$foreign->id]])->assertOk()->assertJsonPath('data.saved', 0);
        $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('staff', $person->id)]])->assertOk()->assertJsonPath('data.saved', 0);
        $this->api('POST', $h, 'hr/salary-setup', $admin, ['rows' => [$this->row('staff', $person->id) + ['status' => 'approved']]])->assertUnprocessable();
        Tenancy::as($other, fn () => $this->assertSame($foreign->status, $foreign->fresh()->status));
    }

    public function test_pay_methods_are_set_for_many_and_a_number_is_stored_encrypted_and_shown_masked(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); [$user, $teacher] = $this->teacher($i); $h = $this->hostOf($i);
        $accountant = $this->makeUser($i, 'accountant');
        [$none, $short, $late] = [StaffMember::factory()->create(), StaffMember::factory()->create(), StaffMember::factory()->create()];
        $pay = fn ($id, $method, $extra = [], $type = 'staff') => ['payee_type' => $type, 'payee_id' => $id, 'method' => $method] + $extra;
        $send = fn ($who, $rows) => $this->api('POST', $h, 'hr/salary-setup/pay-methods', $who, ['rows' => $rows]);
        $shown = fn ($id, $type = 'staff') => collect($this->api('GET', $h, 'hr/salary-setup', $admin)->assertOk()->json('data.rows'))->first(fn ($r) => $r['payee_type'] === $type && $r['payee_id'] === $id)['accounts'];

        $out = $send($accountant, [$pay($staff->id, 'bank', ['account_number' => '0000-1111-2222', 'bank_name' => 'Example Bank']), $pay($teacher->id, 'cash', [], 'teacher'),
            $pay($none->id, 'bank', ['bank_name' => 'Example Bank']), $pay($short->id, 'bkash', ['account_number' => '0170000']), $pay($late->id, 'rocket', ['account_number' => '017000000001'])])->assertOk();
        $out->assertJsonPath('data.saved', 3)->assertJsonPath('data.failed', [['payee_type' => 'staff', 'payee_id' => $none->id, 'message' => __('salary.setup_number')],
            ['payee_type' => 'staff', 'payee_id' => $short->id, 'message' => __('salary.setup_mobile')]]);
        $send($admin, [$pay($none->id, 'bank', ['account_number' => 'নম্বর!'])])->assertJsonPath('data.failed.0.message', __('salary.setup_number'));
        $this->assertSame([['bank', '****2222', true]], array_map(fn ($a) => [$a['method'], $a['masked_number'], $a['is_default']], $shown($staff->id)));
        $this->assertSame([], $shown($none->id));

        // another method becomes the one used; going back needs no number, and a changed bank name keeps it
        $send($admin, [$pay($staff->id, 'cash', ['account_number' => '999999'])])->assertJsonPath('data.saved', 1);
        $this->assertSame(['cash', 'bank'], array_column($shown($staff->id), 'method'));
        $this->assertNull($shown($staff->id)[0]['masked_number']);
        $send($admin, [$pay($staff->id, 'bank', ['bank_name' => 'Second Bank', 'account_number' => ''])])->assertJsonPath('data.saved', 1);
        $this->assertEqualsCanonicalizing(['bank', '****2222', 'Second Bank'], array_values(array_intersect_key($shown($staff->id)[0], array_flip(['method', 'masked_number', 'bank_name']))));
        $this->bindTenant($i);
        $raw = SalaryPayAccount::where('method', 'bank')->first();
        $this->assertSame('0000-1111-2222', $raw->account_number);
        $this->assertStringNotContainsString('0000-1111-2222', $raw->getRawOriginal('account_number'));
        $audit = AuditLog::where('action', 'salary.account.updated')->get();
        $this->assertGreaterThanOrEqual(5, $audit->count());
        $this->assertStringNotContainsString('2222', $audit->makeHidden(['id', 'created_at'])->toJson());
        $this->assertStringNotContainsString('0000-1111-2222', $this->api('GET', $h, 'hr/salary-setup', $admin)->content());

        $send($admin, [$pay($staff->id, 'gold')])->assertUnprocessable();
        $send($admin, [$pay($staff->id, 'cash', ['is_default' => false])])->assertUnprocessable();
        $foreign = Tenancy::as($this->makeInstitution('pay-other'), fn () => StaffMember::factory()->create());
        $send($admin, [$pay($foreign->id, 'cash')])->assertOk()->assertJsonPath('data.saved', 0);
        // a ticked teacher sets others', never their own
        $this->tick($user, ['hr-salaries' => 'edit']);
        $this->panel('POST', $h, 'hr/salary-setup/pay-methods', $user, ['rows' => [$pay($teacher->id, 'bkash', ['account_number' => '01700000000'], 'teacher'), $pay($none->id, 'cash')]])
            ->assertOk()->assertJsonPath('data.saved', 1)->assertJsonPath('data.failed.0.message', __('salary.setup_own'));
        $this->tick($user, ['hr-salaries' => 'view']);
        $this->panel('POST', $h, 'hr/salary-setup/pay-methods', $user, ['rows' => [$pay($none->id, 'cash')]])->assertForbidden();
    }

    public function test_pay_held_for_a_missing_method_is_let_go_after_it_is_set_also_for_who_left(): void
    {
        [$i, $admin, $staff] = $this->setupHr(); $h = $this->hostOf($i);
        $this->revisionService()->transition($admin, $this->initial($admin, 'staff', $staff->id)->id, 'approve');
        $run = PayrollRun::factory()->create(['status' => 'approved']);
        $item = PayrollItem::factory()->create(['run_id' => $run->id, 'payee_type' => 'staff', 'payee_id' => $staff->id, 'status' => 'held', 'hold_reason' => 'no_pay_account']);
        $staff->forceFill(['status' => 'inactive'])->save();
        $this->assertContains($staff->id, array_column($this->api('GET', $h, 'hr/salary-setup', $admin)->assertOk()->json('data.rows'), 'payee_id'));
        $this->api('PATCH', $h, "hr/payroll-items/{$item->id}", $admin, ['action' => 'release'])->assertStatus(409);
        $this->api('POST', $h, 'hr/salary-setup/pay-methods', $admin, ['rows' => [['payee_type' => 'staff', 'payee_id' => $staff->id, 'method' => 'cheque']]])->assertOk()->assertJsonPath('data.saved', 1);
        $this->api('PATCH', $h, "hr/payroll-items/{$item->id}", $admin, ['action' => 'release'])->assertOk();
        // a cheque is one of the methods, so it no longer stops the payment of the whole month
        $this->api('POST', $h, "hr/payroll-runs/{$run->id}/pay", $admin, [])->assertOk();
        $this->bindTenant($i);
        $this->assertSame(['paid', 'cheque'], [$item->fresh()->status, $item->fresh()->payment_method]);
        $this->assertNotContains($staff->id, array_column($this->api('GET', $h, 'hr/salary-setup', $admin)->json('data.rows'), 'payee_id'));
    }
}
