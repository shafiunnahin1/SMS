<?php
namespace Tests\Feature\Platform;

use App\Models\{Institution, ModulePrice, PlatformSetting, User};
use App\Services\Auth\ActivationDelivery;
use App\Services\ModuleGate;
use App\Services\Platform\PlatformLanding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D251 LND.1: the SN-LMS landing data, the Super Admin video setting, immediate activation of a public signup with the core modules
class PlatformLandingTest extends TestCase
{
    use RefreshDatabase;
    private ActivationDelivery $delivery;

    private function central(): string { return 'admin.'.config('tenancy.base_domain'); }

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_policy.activation.public_signup_enabled' => true, 'auth_policy.activation.public_self_activation' => true]);
        $this->delivery = new class extends ActivationDelivery {
            public array $messages = [];
            public function available(): bool { return true; }
            public function deliver(string $channel, string $contact, string $code, array $tracking): bool
            { $this->messages[] = compact('code', 'tracking'); return true; }
        };
        app()->instance(ActivationDelivery::class, $this->delivery);
    }

    private function signup(string $slug = 'self-school'): array
    {
        return $this->api('POST', $this->central(), 'public/institutions', null, ['name' => 'Self fixture', 'slug' => $slug, 'institution_type' => 'school',
            'principal' => ['name' => 'Principal fixture', 'contact' => ['channel' => 'phone', 'value' => '+8801712345679'],
                'password' => 'Private-secret-42', 'password_confirmation' => 'Private-secret-42']])->assertCreated()->json('data');
    }

    public function test_platform_summary_lists_types_modules_prices_and_video_on_the_central_host_only(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        ModulePrice::create(['module_key' => 'fees', 'monthly_price' => '250.00', 'yearly_price' => '2500.00', 'effective_from' => now()->subDay(), 'created_by' => $super->id]);
        $data = $this->api('GET', $this->central(), 'public/platform')->assertOk()->json('data');
        $this->assertSame('SN-LMS', $data['name']);
        $this->assertSame(config('tenancy.base_domain'), $data['base_domain']);
        $this->assertSame(['school', 'college', 'coaching', 'private_batch'], array_column($data['types'], 'key'));
        $school = collect($data['types'][0]['modules'])->keyBy('key');
        $this->assertSame('250.00', $school['fees']['monthly_price']);
        $this->assertFalse($school['fees']['free']);
        $this->assertTrue($school['students']['free']);
        $this->assertSame('0.00', $school['students']['monthly_price']);
        foreach ($school->keys() as $m) $this->assertContains($m, config('release.modules'));
        $this->assertNull($data['video']);
        $this->assertTrue($data['signup_open']);

        $i = $this->makeInstitution('plain-school');
        $this->api('GET', $this->hostOf($i), 'public/platform')->assertNotFound();
    }

    public function test_super_admin_sets_only_a_youtube_video_and_others_cannot(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        foreach (['https://example.com/watch?v=abcdefghijk', 'javascript:alert(1)', 'https://youtube.com.evil.com/watch?v=abcdefghijk', 'https://youtu.be/short'] as $bad) {
            $this->api('PUT', $this->central(), 'super/landing', $super, ['video_url' => $bad])->assertStatus(422);
        }
        $this->api('PUT', $this->central(), 'super/landing', $super, ['video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
            ->assertOk()->assertJsonPath('data.video_id', 'dQw4w9WgXcQ');
        $this->api('GET', $this->central(), 'super/landing', $super)->assertOk()->assertJsonPath('data.video_url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $this->api('GET', $this->central(), 'public/platform')->assertOk()
            ->assertJsonPath('data.video.embed_url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
        $this->assertSame('xyzXYZ01234', PlatformLanding::videoId('https://youtu.be/xyzXYZ01234'));
        $this->api('PUT', $this->central(), 'super/landing', $super, ['video_url' => null])->assertOk()->assertJsonPath('data.video_id', null);
        $this->api('GET', $this->central(), 'public/platform')->assertOk()->assertJsonPath('data.video', null);

        $i = $this->makeInstitution('plain-school'); $admin = $this->makeUser($i, 'admin');
        $this->api('GET', $this->hostOf($i), 'super/landing', $admin)->assertNotFound();
        $this->api('PUT', $this->central(), 'super/landing', null, ['video_url' => null])->assertUnauthorized();
    }

    public function test_public_signup_is_active_once_the_code_is_verified_with_the_core_modules_only(): void
    {
        $state = $this->signup(); $i = Institution::findOrFail($state['institution_id']);
        $this->assertSame('inactive', $i->status);
        $code = $this->delivery->messages[array_key_last($this->delivery->messages)]['code'];
        $this->api('POST', $this->central(), "public/institutions/{$i->id}/verify", null, ['public_id' => $state['public_id'], 'code' => $code])
            ->assertOk()->assertJsonMissingPath('data.token');
        $i->refresh(); $u = User::where('institution_id', $i->id)->sole();
        $this->assertSame('active', $i->status);
        $this->assertTrue($u->is_active);
        $gate = app(ModuleGate::class);
        foreach (PlatformLanding::CORE_MODULES as $m) $this->assertTrue($gate->allows($i, $m), $m);
        foreach (['fees', 'exams', 'sms'] as $m) $this->assertFalse($gate->allows($i, $m), $m);
        $this->api('POST', $this->hostOf($i), 'auth/login', null, ['login' => $u->phone, 'password' => 'Private-secret-42'])->assertOk();
        $this->api('GET', $this->hostOf($i), 'bootstrap')->assertOk()
            ->assertJsonPath('data.institution.web_address', 'self-school.'.config('tenancy.base_domain'));
        // the Super Admin can still switch on a paid module
        $i->forceFill(['enabled_modules' => array_merge($i->enabled_modules, ['fees' => true])])->save();
        $this->assertTrue($gate->allows($i->fresh(), 'fees'));
    }

    public function test_without_self_activation_the_d90_review_path_and_a_wrong_code_still_hold(): void
    {
        $state = $this->signup(); $i = Institution::findOrFail($state['institution_id']);
        $this->api('POST', $this->central(), "public/institutions/{$i->id}/verify", null, ['public_id' => $state['public_id'], 'code' => '000000'])->assertStatus(422);
        $this->assertSame('inactive', $i->fresh()->status);

        config(['auth_policy.activation.public_self_activation' => false]);
        $other = $this->signup('review-school'); $j = Institution::findOrFail($other['institution_id']);
        $code = $this->delivery->messages[array_key_last($this->delivery->messages)]['code'];
        $this->api('POST', $this->central(), "public/institutions/{$j->id}/verify", null, ['public_id' => $other['public_id'], 'code' => $code])
            ->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertSame('inactive', $j->fresh()->status);
    }

    public function test_signup_stays_closed_without_delivery(): void
    {
        app()->instance(ActivationDelivery::class, new ActivationDelivery);
        $this->api('POST', $this->central(), 'public/institutions', null, ['name' => 'Closed fixture', 'slug' => 'closed-school', 'institution_type' => 'school',
            'principal' => ['name' => 'P', 'contact' => ['channel' => 'phone', 'value' => '+8801712345670'], 'password' => 'Private-secret-42', 'password_confirmation' => 'Private-secret-42']])->assertStatus(503);
        $this->assertSame(0, PlatformSetting::count() + Institution::count());
    }
}
