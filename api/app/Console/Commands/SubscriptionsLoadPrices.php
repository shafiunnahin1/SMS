<?php

namespace App\Console\Commands;

use App\Models\ModulePrice;
use App\Support\Money;
use Illuminate\Console\Command;

// D320 BIL.2: load the D288 prices (database/seeders/data/module_prices.json, generated from docs/pricing by
// docs/pricing/gen_module_prices.py) into module_prices for every paid module the code sells. Append-only (D187 (5)): a module
// whose current price already equals the file is skipped; a different one gets a NEW row in effect from now, the old rows stay.
// Running it again changes nothing. The Super Admin can still set any price afterwards. Running paid periods are never repriced.
class SubscriptionsLoadPrices extends Command
{
    protected $signature = 'subscriptions:load-prices {--dry-run : only show what would change}';
    protected $description = 'Load the D288 module prices into module_prices (new rows only where the price differs)';

    public function handle(): int
    {
        $file = database_path('seeders/data/module_prices.json');
        $prices = json_decode((string) file_get_contents($file), true)['prices'] ?? null;
        if (!is_array($prices)) { $this->error('module_prices.json is missing or broken'); return self::FAILURE; }

        $current = ModulePrice::current();
        $added = 0;
        foreach (self::paidModules() as $key) {
            $m = $prices[$key]['monthly'] ?? '0.00'; $y = $prices[$key]['yearly'] ?? '0.00';     // not in the price list: 0 (D320 (5))
            $now = $current[$key] ?? null;
            if ($now && Money::toPaisa((string) $now->monthly_price) === Money::toPaisa($m) && Money::toPaisa((string) $now->yearly_price) === Money::toPaisa($y)) continue;
            if (!$now && Money::toPaisa($m) === 0 && Money::toPaisa($y) === 0) continue;          // unpriced already means 0
            $this->line(sprintf('%-22s %10s / %10s', $key, $m, $y));
            if (!$this->option('dry-run')) ModulePrice::create(['module_key' => $key, 'monthly_price' => $m, 'yearly_price' => $y, 'effective_from' => now(), 'created_by' => null]);
            $added++;
        }
        $this->info(($this->option('dry-run') ? 'would add ' : 'added ') . "{$added} price rows");
        return self::SUCCESS;
    }

    /** every module any institution type pays for (aliases as their billing module, D285) */
    public static function paidModules(): array
    {
        $all = [];
        foreach (array_keys(config('institution_types', [])) as $type) {
            $all = array_merge($all, \App\Services\ModuleGate::billable(config("institution_types.{$type}.modules", [])));
        }
        $all = array_values(array_diff(array_unique($all), config('subscriptions.free_modules', [])));
        sort($all);
        return $all;
    }
}
