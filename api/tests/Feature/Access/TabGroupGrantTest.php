<?php

namespace Tests\Feature\Access;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D360 MENU.1: pages folded into one menu line with tabs keep their own page keys - a person ticked for one tab cannot open the
// others (the server refuses them with page_not_granted), so nobody gains access from the fold.
class TabGroupGrantTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_a_tick_for_one_tab_opens_only_that_tab(): void
    {
        $s = $this->school('tgg');
        $h = $s['host'];
        $karim = $s['karimUser'];
        $karim->forceFill(['must_change_password' => false])->save();
        $panel = function (string $p) use ($h, $karim) {
            $this->app['auth']->forgetGuards();
            return $this->json('GET', "http://{$h}/api/v1/{$p}", [], ['Authorization' => 'Bearer ' . $karim->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        };
        $refused = fn (string $p) => $this->assertSame('page_not_granted', $panel($p)->json('error'), $p);
        $opens = fn (string $p) => $this->assertNotSame('page_not_granted', $panel($p)->json('error'), $p);

        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['acc-vouchers', 'waivers']])->assertOk();
        $opens('accounting/vouchers');
        foreach (['accounting/accounts', 'accounting/budgets', 'accounting/reports/trial-balance', 'accounting/bank-reconciliation/1'] as $p) $refused($p);
        $opens('fees/waivers');
        foreach (['fee-refunds', 'scholarships'] as $p) $refused($p);

        // MENU.4: the registration menu - an ID card tick does not open certificates, a staff tick does not open officer accounts
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['id-cards', 'hr-staff']])->assertOk();
        $opens('students/id-cards/bulk');
        $refused('certificates');
        $opens('hr/staff');
        $refused('admin/staff');

        // MENU.6: with an accountant (daily and period attendance are a teacher's own work, so a teacher opens them anyway):
        // a period attendance tick does not open daily attendance, and the other way round
        $acc = $this->makeUser($s['i'], 'accountant');
        $acc->forceFill(['must_change_password' => false])->save();
        $as = function (string $p) use ($h, $acc) {
            $this->app['auth']->forgetGuards();
            return $this->json('GET', "http://{$h}/api/v1/{$p}", [], ['Authorization' => 'Bearer ' . $acc->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1'])->json('error');
        };
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['period-att']])->assertOk();
        $this->assertNotSame('page_not_granted', $as('period-attendance/report'));
        $this->assertSame('page_not_granted', $as('attendance'));
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['attendance']])->assertOk();
        $this->assertNotSame('page_not_granted', $as('attendance'));
        $this->assertSame('page_not_granted', $as('period-attendance/report'));

        // MENU.8: syllabus and homework, routine and substitutes, year end and promotion stay separate ticks
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['syllabus']])->assertOk();
        $this->assertNotSame('page_not_granted', $as('syllabus/units'));
        $this->assertSame('page_not_granted', $as('homework'));
        $this->assertSame('page_not_granted', $as('routines'));
        $this->assertSame('page_not_granted', $as('tc'));
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['homework']])->assertOk();
        $this->assertNotSame('page_not_granted', $as('homework'));
        $this->assertSame('page_not_granted', $as('syllabus/units'));

        // MENU.10: question papers and question bank spending, merit list and tabulation stay separate ticks
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['qb-papers', 'merit-list']])->assertOk();
        $this->assertNotSame('page_not_granted', $as('question-bank/papers'));
        $this->assertSame('page_not_granted', $as('question-bank/spending'));
        $this->assertSame('page_not_granted', $as('result-sheets'));

        // MENU.14: the pages of one staff and salary line stay separate ticks (a teacher: payroll is an accountant's own work)
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['hr-adjustments', 'hr-revisions', 't-att']])->assertOk();
        foreach (['hr/adjustments', 'hr/revisions', 'hr/staff-attendance'] as $p) $opens($p);
        foreach (['hr/payroll-runs', 'hr/advances', 'hr/bonus-schemes', 'hr/reports/register', 'hr/salary-components', 'hr/leaves'] as $p) $refused($p);

        // MENU.18: the donation pages stay separate ticks (the donation page needs the names of funds and donors, not the other way round)
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['don-funds']])->assertOk();
        $opens('donation-funds');
        foreach (['donors', 'donations', 'donation-campaigns'] as $p) $refused($p);

        // MENU.20: the settings pages stay separate ticks
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['terms', 'memo-register']])->assertOk();
        $opens('admin/settings/terminology');
        $opens('memo-register');
        foreach (['admin/settings/memo', 'admin/settings/website', 'admin/exports', 'wallet/recharge-requests'] as $p) $refused($p);
    }
}
