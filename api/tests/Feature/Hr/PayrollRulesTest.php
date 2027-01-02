<?php

namespace Tests\Feature\Hr;

use App\Models\{AdminPageGrant, AuditLog, Institution, StaffAttendance};
use App\Services\Hr\AttendanceSummary;
use App\Support\Money;

// D400 (3) PRL.3: each institution's own rules for what is taken from a salary
class PayrollRulesTest extends PayrollRunTestCase
{
    private function mark($staff, array $days): void
    {
        foreach ($days as $d => $status) StaffAttendance::factory()->create(['staff_id' => $staff->id, 'date' => sprintf('2026-10-%02d', $d), 'status' => $status]);
    }

    private function rules($i, array $payroll, array $weekly = [5]): void
    {
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['payroll' => $payroll, 'hr' => ['weekly_holidays' => $weekly]])])->save();
        $this->bindTenant($i->fresh());
    }

    private function absence($run): ?array { return collect($run->items->first()->breakdown)->firstWhere('code', 'absence'); }

    public function test_only_the_admin_changes_the_rules_and_the_change_is_written_down(): void
    {
        [$i, $admin, , $accountant] = $this->payroll();
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['payroll' => ['basis_days' => 'fixed_30', 'max_active_advances' => 2]])])->save();
        $host = $this->hostOf($i);
        $this->api('GET', $host, 'hr/payroll-rules', $accountant)->assertOk()->assertJsonPath('data', ['lates_per_day' => 0, 'attendance_from' => null, 'weekly_holiday_set' => false, 'may_edit' => false]);
        $new = ['lates_per_day' => 3, 'attendance_from' => '2026-10-01'];
        $this->api('PUT', $host, 'hr/payroll-rules', $accountant, $new)->assertForbidden();
        $this->api('PUT', $host, 'hr/payroll-rules', $this->makeUser($i, 'teacher'), $new)->assertForbidden();
        foreach ([['lates_per_day' => 32, 'attendance_from' => null], ['lates_per_day' => -1, 'attendance_from' => null], ['lates_per_day' => 3], ['lates_per_day' => 3, 'attendance_from' => '01/10/2026']] as $bad)
            $this->api('PUT', $host, 'hr/payroll-rules', $admin, $bad)->assertUnprocessable();
        $this->api('PUT', $host, 'hr/payroll-rules', $admin, $new)->assertOk()->assertJsonPath('data.lates_per_day', 3)->assertJsonPath('data.attendance_from', '2026-10-01')->assertJsonPath('data.may_edit', true);
        $this->api('PUT', $host, 'hr/payroll-rules', $admin, $new)->assertOk();   // nothing changed: nothing written
        $saved = Institution::find($i->id)->settings['payroll'];
        $this->assertSame(['fixed_30', 2, 3, '2026-10-01'], [$saved['basis_days'], $saved['max_active_advances'], $saved['late_policy']['lates_per_day'], $saved['attendance_from']]);
        $this->bindTenant($i->fresh());
        $log = AuditLog::where('action', 'salary.rules')->get();
        $this->assertCount(1, $log);
        $this->assertSame([$admin->id, ['lates_per_day' => 0, 'attendance_from' => null], $new], [$log[0]->user_id, $log[0]->new_data['old'] ?? $log[0]->old_data, $log[0]->new_data['new'] ?? $log[0]->new_data]);
    }

    public function test_three_late_days_make_one_absent_day_within_the_month_and_the_reasons_add_up(): void
    {
        $this->travelTo('2026-10-31 12:00:00');
        [$i, , $staff, $accountant] = $this->payroll();
        $this->rules($i, ['late_policy' => ['lates_per_day' => 3], 'attendance_from' => '2026-10-11']);
        // 4-10 October without an entry: before the start; 1 and 3 October marked absent count all the same; 30 October (Friday) is a holiday
        $days = array_fill_keys(array_diff(range(11, 29), [16, 23, 20]), 'present');
        foreach ([11, 12, 13, 14, 15] as $d) $days[$d] = 'late';
        $this->mark($staff, [1 => 'absent', 3 => 'absent'] + $days);

        $d = app(AttendanceSummary::class)->days('staff', $staff->id, '2026-10');
        $this->assertSame([5, 4, ['2026-10-20', '2026-10-31']], [$d['late_count'], $d['absent_days'], $d['unmarked']]);
        $this->assertSame(6, $d['uncounted_days']);   // 4-8 and 10 October

        $run = $this->draft($accountant); $line = $this->absence($run);
        $this->assertSame([['absent', '2.00'], ['unmarked', '2.00'], ['late', '1.00']], array_map(fn ($p) => [$p['reason'], $p['days']], $line['parts']));   // 5 late = 1 day, 2 left over
        $this->assertSame('4516.13', $line['amount']);   // 28,000 x 5 / 31
        $this->assertSame(Money::toPaisa($line['amount']), array_sum(array_map(fn ($p) => Money::toPaisa($p['amount']), $line['parts'])));
    }

    public function test_without_rules_late_days_take_nothing_and_every_past_day_without_an_entry_is_absent(): void
    {
        [$i, , $staff, $accountant] = $this->payroll();   // 15 October
        $this->rules($i, []);
        $this->mark($staff, [1 => 'late', 3 => 'late', 4 => 'late', 5 => 'present', 6 => 'present', 7 => 'present', 8 => 'present', 10 => 'present', 11 => 'present', 12 => 'present', 13 => 'present']);
        $line = $this->absence($this->draft($accountant));
        // 14 and 15 October; the days after today are not absent
        $this->assertEquals([['reason' => 'unmarked', 'days' => '2.00', 'amount' => '1806.45']], $line['parts']);
        $this->assertSame('1806.45', $line['amount']);
    }

    public function test_the_list_shows_the_days_and_says_when_the_attendance_or_the_rules_changed(): void
    {
        $this->travelTo('2026-10-31 12:00:00');
        [$i, $admin, $staff, $accountant] = $this->payroll();
        $this->rules($i, ['attendance_from' => '2026-10-31']);
        $this->mark($staff, [28 => 'late', 29 => 'absent', 31 => 'present']);
        $run = $this->draft($accountant); $id = $run->items->first()->id; $net = $run->items->first()->net;
        $show = fn () => $this->api('GET', $this->hostOf($i), "hr/payroll-runs/{$run->id}", $accountant)->assertOk();
        $show()->assertJsonPath("days.{$id}.late_count", 1)->assertJsonPath("days.{$id}.absent_days", 1)->assertJsonPath('stale', false);

        $this->api('PUT', $this->hostOf($i), 'hr/payroll-rules', $admin, ['lates_per_day' => 1, 'attendance_from' => '2026-10-31'])->assertOk();
        $show()->assertJsonPath('stale', true)->assertJsonPath('data.items.0.net', $net);   // only told; the numbers wait for "recompute"
        $this->api('POST', $this->hostOf($i), "hr/payroll-runs/{$run->id}/recompute", $accountant)->assertOk();
        $show()->assertJsonPath('stale', false)->assertJsonPath('data.items.0.breakdown.2.parts.1.reason', 'late');

        $this->bindTenant($i->fresh());
        $this->mark($staff, [27 => 'absent']);
        $show()->assertJsonPath('stale', true);
    }

    public function test_an_approved_run_keeps_its_rules_and_numbers(): void
    {
        $this->travelTo('2026-10-31 12:00:00');
        [$i, $admin, $staff, $accountant] = $this->payroll();
        $this->rules($i, ['late_policy' => ['lates_per_day' => 1], 'attendance_from' => '2026-10-31']);
        $this->mark($staff, [28 => 'late', 31 => 'present']);
        $run = $this->draft($accountant);
        $this->runs()->transition($admin, $run->id, 'review'); $this->runs()->transition($admin, $run->id, 'approve');
        $before = $run->fresh('items')->items->first()->getAttributes();
        $this->api('PUT', $this->hostOf($i), 'hr/payroll-rules', $admin, ['lates_per_day' => 0, 'attendance_from' => null])->assertOk();
        $this->api('POST', $this->hostOf($i), "hr/payroll-runs/{$run->id}/recompute", $accountant)->assertUnprocessable();
        $this->api('GET', $this->hostOf($i), "hr/payroll-runs/{$run->id}", $accountant)->assertOk()->assertJsonPath('stale', false)->assertJsonPath('days', []);
        $this->bindTenant($i->fresh());
        $this->assertSame($before, $run->fresh('items')->items->first()->getAttributes());
        $this->assertSame(1, $run->fresh()->settings_snapshot['late_policy']['lates_per_day']);
    }

    public function test_a_page_tick_reads_the_rules_but_does_not_change_them(): void
    {
        [$i, $admin] = $this->payroll();
        $t = $this->makeUser($i, 'teacher');
        AdminPageGrant::create(['user_id' => $t->id, 'page_key' => 'hr-payroll', 'access' => 'edit', 'granted_by' => $admin->id]);
        $this->withHeader('X-Admin-Panel', '1');
        $this->api('GET', $this->hostOf($i), 'hr/payroll-rules', $t)->assertOk()->assertJsonPath('data.may_edit', false);
        $this->api('PUT', $this->hostOf($i), 'hr/payroll-rules', $t, ['lates_per_day' => 3, 'attendance_from' => null])->assertForbidden();
    }
}
