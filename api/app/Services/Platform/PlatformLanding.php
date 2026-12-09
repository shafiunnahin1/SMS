<?php

namespace App\Services\Platform;

use App\Models\{ModulePrice, PlatformSetting};

// D251 LND.1: what the SN-LMS landing page shows - institution types with their modules and each module's one price
// (D47/D187), the core modules a self-registered institution gets free, and the promotional YouTube video.
class PlatformLanding
{
    public const VIDEO_KEY = 'landing.video_url';
    public const CORE_MODULES = ['students', 'enrollments', 'attendance', 'public_site'];
    public const TYPES = ['school', 'college', 'coaching', 'private_batch'];

    /** youtube.com / youtu.be only; returns the 11-character video id or null */
    public static function videoId(?string $url): ?string
    {
        if (!is_string($url) || $url === '') return null;
        $p = parse_url($url);
        if (!$p || !in_array($p['scheme'] ?? '', ['https', 'http'], true)) return null;
        $host = strtolower($p['host'] ?? '');
        $id = null;
        if ($host === 'youtu.be') $id = ltrim($p['path'] ?? '', '/');
        elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            parse_str($p['query'] ?? '', $q);
            $path = $p['path'] ?? '';
            if ($path === '/watch') $id = $q['v'] ?? null;
            elseif (preg_match('#^/(embed|shorts|live)/([^/]+)$#', $path, $m)) $id = $m[2];
        }
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    /** The core modules on, every other shipped module off (Super Admin per-institution overrides, ModuleGate step 1) */
    public static function coreModules(): array
    {
        return collect(config('release.modules', []))->mapWithKeys(fn ($m) => [$m => in_array($m, self::CORE_MODULES, true)])->all();
    }

    /** D262 LOGO.1: platform setting holding the uploaded platform logo's path on the public disk (null = the default SN-LMS mark) */
    public const LOGO_KEY = 'platform_logo_path';

    public static function logoUrl(): ?string
    {
        $path = PlatformSetting::read(self::LOGO_KEY);
        // served through the app (nginx has no view of the storage volume); the file name in ?v= changes the URL on every upload
        return $path ? '/api/v1/public/platform/logo?v=' . substr(md5($path), 0, 12) : null;
    }

    public function summary(): array
    {
        $prices = ModulePrice::current();
        $shipped = config('release.modules', []);
        $types = [];
        foreach (self::TYPES as $type) {
            $def = config("institution_types.$type");
            $modules = array_values(array_filter(array_unique(array_merge(self::CORE_MODULES, $def['modules'] ?? [])),
                fn ($m) => in_array($m, $shipped, true)));
            $types[] = ['key' => $type, 'label' => $def['label'], 'modules' => array_map(fn ($m) => [
                'key' => $m, 'free' => in_array($m, self::CORE_MODULES, true),
                'monthly_price' => in_array($m, self::CORE_MODULES, true) ? '0.00' : (isset($prices[$m]) ? $prices[$m]->monthly_price : '0.00'),
                'yearly_price' => in_array($m, self::CORE_MODULES, true) ? '0.00' : (isset($prices[$m]) ? $prices[$m]->yearly_price : '0.00'),
            ], $modules)];
        }
        $id = self::videoId(PlatformSetting::read(self::VIDEO_KEY));
        return [
            'name' => 'SN-LMS',
            'base_domain' => config('tenancy.base_domain'),
            'types' => $types,
            'core_modules' => self::CORE_MODULES,
            'video' => $id ? ['id' => $id, 'embed_url' => "https://www.youtube-nocookie.com/embed/$id"] : null,
            'signup_open' => (bool) config('auth_policy.activation.public_signup_enabled'),
            'logo_url' => self::logoUrl(),   // D262 LOGO.1
        ];
    }
}
