<?php

namespace Tests\Feature;

use App\Models\{AuditLog, ThemePreset, User};
use App\Services\ThemeService;
use Database\Seeders\ThemePresetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D260 SAP.2: the Super Admin lists, adds, edits and deletes theme presets; one in use cannot be deleted
class ThemePresetAdminTest extends TestCase
{
    use RefreshDatabase;

    private string $host;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ThemePresetSeeder::class);
        $this->host = 'admin.' . config('tenancy.base_domain');
        $this->super = User::create(['name' => 'S', 'email' => 's@x.test', 'password' => 'x', 'role' => 'super_admin']);
    }

    private function body(array $over = []): array
    {
        return array_merge(['key' => 'river-green', 'name' => 'River Green', 'description' => null, 'layout_key' => 'topnav', 'ui_pack' => 'classic',
            'primary_color' => '#0F766E', 'secondary_color' => '#134E4A', 'accent_color' => '#F59E0B', 'theme_mode' => 'light',
            'tokens' => ['radius' => 'lg', 'density' => 'comfortable'], 'allowed_types' => [], 'is_premium' => false, 'is_active' => true, 'sort_order' => 9], $over);
    }

    private function send(string $method, string $uri, array $body = [])
    {
        return $this->api($method, $this->host, "super/theme-presets{$uri}", $this->super, $body);
    }

    public function test_lists_presets_in_order_with_use_and_choices(): void
    {
        app(ThemeService::class)->applyPreset($this->makeInstitution('alpha'), ThemePreset::where('key', 'classic-blue')->first());
        $res = $this->send('GET', '')->assertOk();
        $this->assertSame(['classic-blue', 'modern-mint', 'campus-top', 'tutor-lite', 'royal-dark', 'sunrise', 'soft-grey'], array_column($res->json('data'), 'key'));
        $this->assertSame([1, 0], [$res->json('data.0.institutions_count'), $res->json('data.1.institutions_count')]);
        $this->assertCount(8, $res->json('data.0.tokens'));
        $this->assertSame(ThemeService::LAYOUTS, $res->json('meta.layouts'));
        $this->assertSame(['classic', 'mobile'], array_column($res->json('meta.packs'), 'key'));
        $this->assertContains('private_batch', $res->json('meta.types'));
    }

    public function test_creates_a_preset_and_keeps_only_non_default_tokens(): void
    {
        $this->send('POST', '', $this->body())->assertCreated()->assertJsonPath('data.tokens.radius', 'lg')->assertJsonPath('data.allowed_types', null);
        $p = ThemePreset::where('key', 'river-green')->firstOrFail();
        $this->assertSame(['radius' => 'lg'], $p->tokens);
        $this->assertTrue(AuditLog::anyInstitution()->where('action', 'theme_preset.created')->exists());
        $this->send('POST', '', $this->body())->assertStatus(422)->assertJsonValidationErrors('key');
    }

    public function test_refuses_wrong_values(): void
    {
        foreach (['key' => 'River Green', 'layout_key' => 'floating', 'primary_color' => 'green', 'theme_mode' => 'night', 'tokens' => ['radius' => 'huge'],
            'ui_pack' => 'mobile', 'allowed_types' => ['university'], 'name' => '', 'sort_order' => -1] as $field => $bad) {
            $errors = $this->send('POST', '', $this->body([$field => $bad]))->assertStatus(422)->json('errors');
            $this->assertStringStartsWith($field, array_key_first($errors), $field);
        }
        $this->send('POST', '', $this->body(['tokens' => ['css' => 'x']]))->assertStatus(422)->assertJsonValidationErrors('tokens');
        $this->send('POST', '', $this->body(['ui_pack' => 'fresh']))->assertStatus(422)->assertJsonValidationErrors('ui_pack');   // not shipped yet
        $this->assertSame(7, ThemePreset::count());
    }

    public function test_an_edit_reaches_the_institutions_that_use_it_but_not_their_colours(): void
    {
        $i = $this->makeInstitution('alpha');
        $blue = ThemePreset::where('key', 'classic-blue')->first();
        $themes = app(ThemeService::class);
        $themes->applyPreset($i, $blue);
        $this->assertSame('md', $themes->getTheme($i->fresh())['tokens']['radius']);   // now cached

        $body = $this->body(['name' => 'Classic', 'primary_color' => '#111111']);
        unset($body['key']);
        $this->send('PUT', "/{$blue->id}", $body)->assertOk()->assertJsonPath('data.key', 'classic-blue')->assertJsonPath('data.institutions_count', 1);

        $theme = $themes->getTheme($i->fresh());
        $this->assertSame(['topnav', 'lg', '#185FA5'], [$theme['layout_key'], $theme['tokens']['radius'], $theme['primary_color']]);
        $this->send('PUT', "/{$blue->id}", $body + ['key' => 'other'])->assertStatus(422)->assertJsonValidationErrors('key');
        $this->send('PUT', '/999999', $body)->assertNotFound();
    }

    public function test_a_seeded_preset_with_a_pack_not_shipped_yet_can_be_edited(): void
    {
        $mint = ThemePreset::where('key', 'modern-mint')->first();
        $body = $this->body(['name' => 'Mint', 'layout_key' => 'sidebar-mini', 'ui_pack' => 'fresh']);
        unset($body['key']);
        $this->send('PUT', "/{$mint->id}", $body)->assertOk()->assertJsonPath('data.ui_pack', 'fresh');
    }

    public function test_a_preset_in_use_is_not_deleted(): void
    {
        $mint = ThemePreset::where('key', 'modern-mint')->first();
        $i = $this->makeInstitution('alpha');
        $i->forceFill(['theme_preset_id' => $mint->id])->save();
        $this->send('DELETE', "/{$mint->id}")->assertStatus(422)->assertJsonPath('error', 'theme_preset_in_use');
        $this->assertNotNull($mint->fresh());

        $i->forceFill(['theme_preset_id' => null])->save();
        $this->send('DELETE', "/{$mint->id}")->assertOk();
        $this->assertNull($mint->fresh());
        $this->assertTrue(AuditLog::anyInstitution()->where('action', 'theme_preset.deleted')->exists());
    }

    public function test_only_the_super_admin(): void
    {
        $this->api('GET', $this->host, 'super/theme-presets')->assertUnauthorized();
        $admin = User::create(['institution_id' => $this->makeInstitution('alpha')->id, 'name' => 'A', 'email' => 'a@x.test', 'password' => 'x', 'role' => 'admin']);
        $this->api('GET', $this->host, 'super/theme-presets', $admin)->assertForbidden();
    }
}
