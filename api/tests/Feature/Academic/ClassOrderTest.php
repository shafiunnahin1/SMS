<?php

namespace Tests\Feature\Academic;

use App\Models\Program;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// FIX.1 (D337, owner 2026-12-15): classes are listed play, nursery, KG, then class 1, 2, ... - not by name; an admin's own order wins
class ClassOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_class_list_starts_with_play_nursery_and_kg(): void
    {
        $i = $this->makeInstitution('classorder', 'school');
        Tenancy::as($i, function () {
            Program::query()->delete();
            foreach ([['১০ম শ্রেণি', 10], ['কেজি', null], ['২য় শ্রেণি', 2], ['প্লে', null], ['১ম শ্রেণি', 1], ['নার্সারি', null]] as [$name, $n]) {
                Program::create(['name' => $name, 'numeric_name' => $n]);
            }
        });
        $admin = $this->makeUser($i, 'admin');
        $names = array_column($this->api('GET', $this->hostOf($i), 'programs', $admin)->assertOk()->json('data'), 'name');
        $this->assertSame(['প্লে', 'নার্সারি', 'কেজি', '১ম শ্রেণি', '২য় শ্রেণি', '১০ম শ্রেণি'], $names);

        Tenancy::as($i, fn () => Program::where('name', '১০ম শ্রেণি')->update(['sort_order' => -1]));
        $names = array_column($this->api('GET', $this->hostOf($i), 'programs', $admin)->json('data'), 'name');
        $this->assertSame('১০ম শ্রেণি', $names[0], 'the admin order comes first');
    }
}
