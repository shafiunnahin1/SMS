<?php

namespace Tests\Feature\Billing;

use App\Console\Commands\SubscriptionsLoadPrices;
use App\Models\ModulePrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D320 BIL.2: the D288 prices reach module_prices - append-only, once, every paid module covered, the quote uses them.
class ModulePriceLoadTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_d288_prices_once_and_appends_on_change(): void
    {
        $this->travelTo('2026-12-14 10:00:00');
        ModulePrice::create(['module_key' => 'expenses', 'monthly_price' => '999', 'yearly_price' => '9999', 'effective_from' => now()->subMonth()]);
        $before = ModulePrice::count();

        $this->artisan('subscriptions:load-prices', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame($before, ModulePrice::count());                              // a dry run writes nothing

        $this->artisan('subscriptions:load-prices')->assertSuccessful();
        $cur = ModulePrice::current();
        $this->assertSame(['130.00', '1404.00'], [(string) $cur['student_reg']->monthly_price, (string) $cur['student_reg']->yearly_price]);   // class B
        $this->assertSame(['40.00', '432.00'], [(string) $cur['staff_reg']->monthly_price, (string) $cur['staff_reg']->yearly_price]);         // class A
        $this->assertSame(['260.00', '2808.00'], [(string) $cur['hr_payroll']->monthly_price, (string) $cur['hr_payroll']->yearly_price]);     // class C
        $this->assertArrayNotHasKey('merit_list', $cur);                               // free in the price list: stays unpriced (0)
        $this->assertSame(2, ModulePrice::where('module_key', 'expenses')->count());   // the old row stays, a new one is in effect
        $this->assertNotSame('999.00', (string) $cur['expenses']->monthly_price);
        foreach (SubscriptionsLoadPrices::paidModules() as $k) {
            if ($k !== 'merit_list' && $k !== 'question_bank') $this->assertArrayHasKey($k, $cur, "{$k} has a price");
        }
        $after = ModulePrice::count();
        $this->artisan('subscriptions:load-prices')->assertSuccessful();
        $this->assertSame($after, ModulePrice::count());                               // again: nothing changes

        $total = 0;
        foreach (SubscriptionsLoadPrices::paidModules() as $k) $total += \App\Support\Money::toPaisa((string) ($cur[$k]->monthly_price ?? '0'));
        $this->assertSame(496000, $total);   // paisa: D288's 5,000 less the usage-billed SMS module (40), which stays outside module bills
    }
}
