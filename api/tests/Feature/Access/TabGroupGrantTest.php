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
    }
}
