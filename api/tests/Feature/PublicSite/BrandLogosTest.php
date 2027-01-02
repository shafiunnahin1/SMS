<?php

namespace Tests\Feature\PublicSite;

use App\Models\Institution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// D364 LOGO.2: header logo, square icon and tab icon - each saved again as PNG with its transparency and served; a wrong type or a
// too small picture is 422; another institution is unchanged; while one is empty the header logo is used
class BrandLogosTest extends TestCase
{
    use RefreshDatabase;

    private function site(string $slug): array
    {
        $i = $this->makeInstitution($slug);
        $i->forceFill(['settings' => ['public_site' => ['enabled' => true, 'headline' => 'Keep me']], 'enabled_modules' => ['public_site' => true]])->save();
        return [$i->fresh(), $this->hostOf($i), $this->makeUser($i, 'admin')];
    }

    /** a transparent PNG with a red block in the middle and bytes after its end */
    private function png(int $w, int $h): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h); imagealphablending($im, false); imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledrectangle($im, intdiv($w, 4), intdiv($h, 4), intdiv($w * 3, 4), intdiv($h * 3, 4), imagecolorallocate($im, 255, 0, 0));
        ob_start(); imagepng($im); $b = ob_get_clean();
        return UploadedFile::fake()->createWithContent('my logo.png', $b . 'HIDDEN-TAIL');
    }

    private function disk(string $path): array
    {
        $b = Storage::disk('public')->get($path);
        $im = imagecreatefromstring($b);
        return [$b, imagesx($im), imagesy($im), imagecolorsforindex($im, imagecolorat($im, 0, 0)), imagecolorsforindex($im, imagecolorat($im, intdiv(imagesx($im), 2), intdiv(imagesy($im), 2)))];
    }

    public function test_header_logo_is_reencoded_with_its_shape_and_transparency(): void
    {
        Storage::fake('public');
        [$i, $host, $admin] = $this->site('logo-a');
        $this->api('POST', $host, 'admin/theme/logo', $admin, ['logo' => $this->png(1500, 500)])->assertOk();
        $path = $i->fresh()->logo_path;
        $this->assertMatchesRegularExpression("#^institutions/{$i->id}/branding/logo-[0-9a-f-]{36}\.png$#", $path);
        [$b, $w, $h, $corner, $middle] = $this->disk($path);
        $this->assertSame([1200, 400], [$w, $h]);
        $this->assertStringNotContainsString('HIDDEN-TAIL', $b);
        $this->assertSame([127, 255], [$corner['alpha'], $middle['red']]);
    }

    public function test_square_icon_makes_three_sizes_and_replaces_the_old_ones(): void
    {
        Storage::fake('public');
        [$i, $host, $admin] = $this->site('logo-b');
        $urls = $this->api('POST', $host, 'admin/settings/website/icon', $admin, ['icon' => $this->png(1000, 600)])->assertOk()->json('data.icon_urls');
        $path = $i->fresh()->settings['public_site']['icon_path'];
        foreach ([512 => $path, 192 => str_replace('.png', '-192.png', $path), 180 => str_replace('.png', '-180.png', $path)] as $size => $p) {
            [, $w, $h, $corner, $middle] = $this->disk($p);
            $this->assertSame([$size, $size, 255], [$w, $h, $middle['red']]);
            $this->assertSame($size === 180 ? 0 : 127, $corner['alpha'], 'the phone picture has a white ground, the others stay transparent');
            $this->assertStringEndsWith($p, $urls[$size]);
        }
        $this->assertSame('Keep me', $i->fresh()->settings['public_site']['headline']);
        $this->assertSame($urls, $this->api('GET', $host, 'bootstrap')->json('data.settings.public_site.icon_urls'));
        $this->api('PUT', $host, 'admin/settings/website', $admin, ['headline' => 'New'])->assertOk()->assertJsonMissingPath('data.icon_path');
        $this->assertSame($path, $i->fresh()->settings['public_site']['icon_path'], 'saving the page keeps the icon');
        $this->api('PUT', $host, 'admin/settings/website', $admin, ['icon_path' => 'x.png'])->assertStatus(422);
        $this->api('POST', $host, 'admin/settings/website/icon', $admin, ['icon' => $this->png(512, 512)])->assertOk();
        $this->assertCount(3, Storage::disk('public')->allFiles());
    }

    public function test_tab_icon_makes_a_png_and_an_ico(): void
    {
        Storage::fake('public');
        [$i, $host, $admin] = $this->site('logo-c');
        foreach ([1, 2] as $n) $this->api('POST', $host, 'admin/settings/website/favicon', $admin, ['favicon' => $this->png(100, 100)])->assertOk();
        $path = $i->fresh()->favicon_path;
        [$b, $w, $h, $corner] = $this->disk($path);
        $this->assertSame([32, 32, 127], [$w, $h, $corner['alpha']]);
        $ico = Storage::disk('public')->get(str_replace('.png', '.ico', $path));
        $this->assertSame(['r' => 0, 't' => 1, 'n' => 1], unpack('vr/vt/vn', $ico));
        $this->assertSame($b, substr($ico, unpack('V', $ico, 18)[1]));
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $html = $this->get("http://{$host}/")->assertOk()->getContent();
        $this->assertStringContainsString('.ico">', $html);
        $this->assertStringContainsString(basename($path), $html);
    }

    public function test_wrong_type_or_too_small_is_422_and_others_stay_unchanged(): void
    {
        Storage::fake('public');
        [$i, $host, $admin] = $this->site('logo-d'); [$o] = $this->site('logo-e');
        $before = $o->fresh()->toArray();
        $teacher = $this->makeUser($i, 'teacher');
        foreach (['icon' => 511, 'favicon' => 31] as $kind => $small) {
            $url = "admin/settings/website/{$kind}";
            $this->api('POST', $host, $url, $admin, [])->assertStatus(422);
            $this->api('POST', $host, $url, $admin, [$kind => $this->png($small, 600)])->assertStatus(422)->assertJsonValidationErrors($kind);
            $this->api('POST', $host, $url, $admin, [$kind => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertStatus(422);
            $this->api('POST', $host, $url, $admin, [$kind => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])->assertStatus(422);
            $this->api('POST', $host, $url, $teacher, [$kind => $this->png(600, 600)])->assertForbidden();
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        foreach (['icon', 'favicon'] as $kind) $this->api('POST', $host, "admin/settings/website/{$kind}", $admin, [$kind => $this->png(600, 600)])->assertOk();
        $this->assertSame($before, $o->fresh()->toArray());
    }

    public function test_the_manifest_uses_the_square_icon_else_the_header_logo(): void
    {
        Storage::fake('public');
        [$i, $host, $admin] = $this->site('logo-f');
        $this->api('GET', $host, 'public/manifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->assertJson(['name' => $i->name, 'display' => 'standalone', 'icons' => []]);
        $this->api('POST', $host, 'admin/theme/logo', $admin, ['logo' => $this->png(300, 100)])->assertOk();
        $this->api('GET', $host, 'public/manifest')->assertJsonPath('icons.0.sizes', 'any');
        $this->assertStringContainsString('rel="apple-touch-icon"', $this->get("http://{$host}/")->getContent());
        $this->api('POST', $host, 'admin/settings/website/icon', $admin, ['icon' => $this->png(600, 600)])->assertOk();
        // D394 (4) UPL.4: Android's share list; files only, to the address that public/push-sw.js answers
        $share = $this->api('GET', $host, 'public/manifest')->json('share_target');
        $this->assertSame(['/share-target', 'POST', 'multipart/form-data', ['files'], 'files'], [$share['action'], $share['method'], $share['enctype'], array_keys($share['params']), $share['params']['files'][0]['name']]);
        $this->assertStringContainsString("url.pathname === '{$share['action']}'", file_get_contents(base_path('../frontend/public/push-sw.js')));
        $this->assertSame(['192x192', '512x512'], array_column($this->api('GET', $host, 'public/manifest')->json('icons'), 'sizes'));
    }
}
