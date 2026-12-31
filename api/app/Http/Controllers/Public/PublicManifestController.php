<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use App\Support\BrandImage;

// D364 LOGO.2: the web app manifest that puts the square icon (or, while there is none, the header logo) on a phone's home screen.
// It holds only the name, colour and icon the login page already shows. D378 (4) WPUSH.2: `standalone`, because an iPhone or iPad allows push
// only to a site opened from its home screen like that. D394 (4) UPL.4: `share_target` puts the site into Android's share list; its address is
// answered on the phone by public/push-sw.js, never by this server.
class PublicManifestController extends Controller
{
    private const SHARED = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf', 'text/csv', '.csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'];

    public function show(ThemeService $themes)
    {
        $i = app('currentInstitution');
        $t = $themes->getTheme($i);
        $square = BrandImage::iconUrls(($i->settings ?? [])['public_site']['icon_path'] ?? null);
        $icons = $square
            ? array_map(fn ($s) => ['src' => $square[$s], 'sizes' => "{$s}x{$s}", 'type' => 'image/png'], ['192', '512'])
            : ($t['logo_url'] ? [['src' => $t['logo_url'], 'sizes' => 'any']] : []);
        return response()->json(['name' => $i->name, 'short_name' => $i->name, 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'theme_color' => $t['primary_color'], 'icons' => $icons,
            'share_target' => ['action' => '/share-target', 'method' => 'POST', 'enctype' => 'multipart/form-data', 'params' => ['files' => [['name' => 'files', 'accept' => self::SHARED]]]]],
            200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
