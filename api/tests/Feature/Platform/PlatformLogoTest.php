<?php
namespace Tests\Feature\Platform;

use App\Models\PlatformSetting;
use App\Services\Platform\PlatformLanding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// D262 LOGO.1: the Super Admin uploads the platform logo (re-encoded to PNG), replaces it or returns to the default mark
class PlatformLogoTest extends TestCase
{
    use RefreshDatabase;

    private function central(): string { return 'admin.'.config('tenancy.base_domain'); }

    protected function setUp(): void { parent::setUp(); Storage::fake('public'); }

    private function upload($as, UploadedFile $file)
    {
        $this->app['auth']->forgetGuards();
        return $this->post('http://'.$this->central().'/api/v1/super/settings/logo', ['logo' => $file],
            ['Authorization' => 'Bearer '.$as->createToken('t')->plainTextToken, 'Accept' => 'application/json']);
    }

    public function test_upload_is_re_encoded_as_png_and_shown_on_the_landing_data(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        $this->upload($super, UploadedFile::fake()->image('logo.jpg', 300, 300))->assertOk();
        $path = PlatformSetting::read(PlatformLanding::LOGO_KEY);
        $this->assertMatchesRegularExpression('#^platform/branding/logo-[0-9a-f-]{36}\.png$#', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame("\x89PNG", substr(Storage::disk('public')->get($path), 0, 4));
        $url = $this->api('GET', $this->central(), 'public/platform')->assertOk()->json('data.logo_url');
        $this->assertStringStartsWith('/api/v1/public/platform/logo?v=', $url);
        $served = $this->get('http://'.$this->central().$url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(Storage::disk('public')->get($path), $served->getContent());
        $this->api('GET', $this->central(), 'super/landing', $super)->assertOk()->assertJsonPath('data.logo_url', $url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'platform.logo_set', 'institution_id' => null]);
    }

    public function test_replacing_deletes_the_old_file_and_delete_returns_to_default(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        $this->upload($super, UploadedFile::fake()->image('a.png', 100, 100))->assertOk();
        $first = PlatformSetting::read(PlatformLanding::LOGO_KEY);
        $this->upload($super, UploadedFile::fake()->image('b.webp', 100, 100))->assertOk();
        $second = PlatformSetting::read(PlatformLanding::LOGO_KEY);
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        $this->api('DELETE', $this->central(), 'super/settings/logo', $super)->assertOk()->assertJsonPath('data.logo_url', null);
        Storage::disk('public')->assertMissing($second);
        $this->assertNull($this->api('GET', $this->central(), 'public/platform')->json('data.logo_url'));
        $this->get('http://'.$this->central().'/api/v1/public/platform/logo')->assertNotFound();
    }

    public function test_svg_too_big_too_large_dimensions_and_non_images_are_rejected(): void
    {
        $super = $this->makeUser(null, 'super_admin');
        foreach ([
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            UploadedFile::fake()->image('big.png', 500, 500)->size(2048),
            UploadedFile::fake()->image('wide.png', 2500, 100),
            UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
        ] as $bad) {
            $this->upload($super, $bad)->assertStatus(422)->assertJsonValidationErrors('logo');
        }
        $this->assertNull(PlatformSetting::read(PlatformLanding::LOGO_KEY));
    }

    public function test_only_the_super_admin_can_change_the_logo(): void
    {
        $other = $this->makeUser($this->makeInstitution('logo-school'), 'admin');
        $this->upload($other, UploadedFile::fake()->image('a.png', 50, 50))->assertStatus(403);
        $this->api('DELETE', $this->central(), 'super/settings/logo', $other)->assertStatus(403);
        $this->assertNull(PlatformSetting::read(PlatformLanding::LOGO_KEY));
    }
}
