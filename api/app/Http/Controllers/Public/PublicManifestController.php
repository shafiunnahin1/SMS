<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use App\Support\BrandImage;

// D364 LOGO.2: the web app manifest that puts the square icon (or, while there is none, the header logo) on a phone's home screen.
// It holds only the name, colour and icon the login page already shows. D378 (4) WPUSH.2: `standalone`, because an iPhone or iPad allows push
// only to a site opened from its home screen like that.
class PublicManifestController extends Controller
{
    public function show(ThemeService $themes)
    {
        $i = app('currentInstitution');
        $t = $themes->getTheme($i);
        $square = BrandImage::iconUrls(($i->settings ?? [])['public_site']['icon_path'] ?? null);
        $icons = $square
            ? array_map(fn ($s) => ['src' => $square[$s], 'sizes' => "{$s}x{$s}", 'type' => 'image/png'], ['192', '512'])
            : ($t['logo_url'] ? [['src' => $t['logo_url'], 'sizes' => 'any']] : []);
        return response()->json(['name' => $i->name, 'short_name' => $i->name, 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'theme_color' => $t['primary_color'], 'icons' => $icons],
            200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
