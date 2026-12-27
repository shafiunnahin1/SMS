<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Institution, ThemePreset, User};
use Database\Seeders\ThemePresetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D374 THM.1: /admin/theme/{tokens,layout,pack,preset} - the institution's own look on top of a preset
class ThemeEditorTest extends TestCase
{
    use RefreshDatabase;

    private Institution $i;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ThemePresetSeeder::class);
        $this->i = $this->makeInstitution('alokito', 'coaching');
        $this->admin = $this->makeUser($this->i, 'admin');
    }

    private function call_(string $method, string $path, array $data = [])
    {
        return $this->api($method, $this->hostOf($this->i), $path, $this->admin, $data);
    }

    public function test_the_editor_reads_the_look_and_the_presets_this_type_may_choose(): void
    {
        ThemePreset::where('key', 'sunrise')->update(['is_active' => false]);
        $keys = fn () => collect($this->call_('GET', 'admin/theme')->assertOk()->json('data.presets'))->pluck('key')->all();
        $this->assertSame(['classic-blue', 'modern-mint', 'campus-top', 'tutor-lite', 'royal-dark', 'soft-grey'], $keys());
        $this->assertSame(['classic', 'mobile'], array_column($this->call_('GET', 'admin/theme')->json('data.available_packs'), 'key'));

        $this->i->forceFill(['institution_type' => 'school'])->save();
        $this->assertNotContains('tutor-lite', $keys(), 'only for coaching and private batches');
    }

    public function test_a_preset_is_chosen_changed_and_taken_back(): void
    {
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'royal-dark'])->assertOk()      // premium: a label only
            ->assertJsonPath('data.theme.preset_key', 'royal-dark')->assertJsonPath('data.theme.theme_mode', 'dark');

        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'topnav'])->assertOk()->assertJsonPath('data.theme.layout_key', 'topnav');
        $this->call_('PUT', 'admin/theme/tokens', ['tokens' => ['radius' => 'xl', 'card_style' => 'flat']])->assertOk()
            ->assertJsonPath('data.theme.tokens.radius', 'xl')->assertJsonPath('data.theme.tokens.sidebar_style', 'dark');
        $this->call_('PUT', 'admin/theme', ['primary_color' => '#0F766E'])->assertOk();
        $this->assertSame(['radius' => 'xl'], $this->i->fresh()->theme_tokens, 'a value equal to the preset is not kept');
        $this->call_('GET', 'bootstrap')->assertJsonPath('data.theme.layout_key', 'topnav')->assertJsonPath('data.theme.primary_color', '#0F766E');

        // the preset's own values chosen again: nothing of its own is left, so it follows the preset
        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'sidebar-classic'])->assertOk();
        $this->call_('PUT', 'admin/theme/tokens', ['tokens' => ['radius' => 'md']])->assertOk();
        $this->assertSame([null, null], [$this->i->fresh()->layout_key, $this->i->fresh()->theme_tokens]);

        ThemePreset::where('key', 'royal-dark')->update(['is_active' => false]);                    // the current one stays reachable
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'royal-dark'])->assertOk()->assertJsonPath('data.theme.primary_color', '#6D28D9');

        $logs = $this->asTenant($this->i, fn () => AuditLog::where('action', 'theme.updated')->count());
        $this->assertSame(7, $logs);
    }

    public function test_the_menu_style_and_the_pack_are_one_pair(): void
    {
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'tutor-lite'])->assertOk()->assertJsonPath('data.theme.ui_pack', 'mobile');
        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'topnav'])->assertStatus(422)->assertJsonValidationErrors('ui_pack');
        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'topnav', 'ui_pack' => 'classic'])->assertOk()->assertJsonPath('data.theme.ui_pack', 'classic');
        $this->call_('PUT', 'admin/theme/pack', ['ui_pack' => 'mobile'])->assertStatus(422)->assertJsonValidationErrors('ui_pack');
        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'mobile-compact'])->assertOk()->assertJsonPath('data.theme.ui_pack', 'classic');
        $this->call_('PUT', 'admin/theme/pack', ['ui_pack' => 'mobile'])->assertOk()->assertJsonPath('data.theme.ui_pack', 'mobile');
        $this->assertSame([null, null], [$this->i->fresh()->layout_key, $this->i->fresh()->ui_pack]);
    }

    public function test_wrong_values_are_refused_and_change_nothing(): void
    {
        $this->call_('PUT', 'admin/theme/tokens', ['tokens' => ['radius' => 'huge']])->assertStatus(422);
        $this->call_('PUT', 'admin/theme/tokens', ['tokens' => ['css' => 'x']])->assertStatus(422);
        $this->call_('PUT', 'admin/theme/layout', ['layout_key' => 'nope'])->assertStatus(422);
        $this->call_('PUT', 'admin/theme/pack', ['ui_pack' => 'fresh'])->assertStatus(422);
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'nope'])->assertStatus(422);
        ThemePreset::where('key', 'sunrise')->update(['is_active' => false]);
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'sunrise'])->assertStatus(422);
        $this->i->forceFill(['institution_type' => 'school'])->save();
        $this->call_('POST', 'admin/theme/preset', ['preset_key' => 'tutor-lite'])->assertStatus(422);
        $f = $this->i->fresh();
        $this->assertSame([null, null, null, null], [$f->theme_preset_id, $f->layout_key, $f->ui_pack, $f->theme_tokens]);
    }

    public function test_only_the_admin_of_the_institution(): void
    {
        $teacher = $this->makeUser($this->i, 'teacher');
        foreach ([['PUT', 'tokens'], ['PUT', 'layout'], ['PUT', 'pack'], ['POST', 'preset']] as [$m, $p]) {
            $this->api($m, $this->hostOf($this->i), "admin/theme/{$p}", $teacher)->assertForbidden();
            $this->api($m, $this->hostOf($this->makeInstitution('o' . uniqid())), "admin/theme/{$p}", $this->admin)->assertForbidden();
        }
    }
}
