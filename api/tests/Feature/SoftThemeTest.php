<?php

namespace Tests\Feature;

use App\Models\ThemePreset;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D385 SOFT.1: the soft look
class SoftThemeTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object { return require database_path('migrations/2027_02_05_000001_add_soft_grey_theme_preset.php'); }

    public function test_the_migration_adds_the_one_theme_and_touches_no_other(): void
    {
        $this->migration()->up();
        $this->assertSame(0, ThemePreset::count(), 'an empty database is left to the seeder');
        $this->seed(\Database\Seeders\ThemePresetSeeder::class);
        $seeded = ThemePreset::where('key', 'soft-grey')->first()->only(['name', 'layout_key', 'ui_pack', 'primary_color', 'secondary_color', 'accent_color', 'theme_mode', 'tokens', 'is_active', 'sort_order']);
        ThemePreset::where('key', 'soft-grey')->delete();
        ThemePreset::where('key', 'sunrise')->update(['name' => 'Ours']);
        $before = ThemePreset::orderBy('id')->get()->toArray();
        $this->migration()->up();
        $this->migration()->up();
        $this->assertSame($seeded, ThemePreset::where('key', 'soft-grey')->sole()->only(array_keys($seeded)));
        $this->assertSame($before, ThemePreset::where('key', '!=', 'soft-grey')->orderBy('id')->get()->toArray());
    }

    public function test_an_institution_takes_the_theme_or_only_its_cards(): void
    {
        $this->seed(\Database\Seeders\ThemePresetSeeder::class);
        $i = $this->makeInstitution('soft-x');
        $admin = $this->makeUser($i, 'admin');
        $tokens = fn () => app(ThemeService::class)->getTheme($i->fresh())['tokens'];
        $this->assertSame('bordered', $tokens()['card_style']);                  // nobody's look changes by itself
        $this->api('PUT', $this->hostOf($i), 'admin/theme/tokens', $admin, ['tokens' => ['card_style' => 'soft']])->assertOk();
        $this->assertSame('soft', $tokens()['card_style']);
        app(ThemeService::class)->applyPreset($i->fresh(), ThemePreset::where('key', 'soft-grey')->sole());
        $this->assertSame(['lg', 'soft'], [$tokens()['radius'], $tokens()['card_style']]);
    }
}
