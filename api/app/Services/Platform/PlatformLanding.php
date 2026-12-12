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
        // D272 (owner, 2026-12-10): "free" is billing's always-free list (D187 (1), config subscriptions.free_modules), not the
        // D251 core set - after the 30-day trial only these stay on without payment
        $free = config('subscriptions.free_modules', []);
        foreach (self::TYPES as $type) {
            $def = config("institution_types.$type");
            $modules = array_values(array_filter(array_unique(\App\Services\ModuleGate::billable(array_merge(self::CORE_MODULES, $def['modules'] ?? []))),
                fn ($m) => \App\Services\ModuleGate::released($m)));   // D285: students/enrollments are priced as student_reg
            $types[] = ['key' => $type, 'label' => $def['label'], 'modules' => array_map(fn ($m) => [
                'key' => $m, 'free' => in_array($m, $free, true),
                'monthly_price' => in_array($m, $free, true) ? '0.00' : (isset($prices[$m]) ? $prices[$m]->monthly_price : '0.00'),
                'yearly_price' => in_array($m, $free, true) ? '0.00' : (isset($prices[$m]) ? $prices[$m]->yearly_price : '0.00'),
            ], $modules)];
        }
        $id = self::videoId(PlatformSetting::read(self::VIDEO_KEY));
        return [
            'name' => 'SN-LMS',
            'base_domain' => config('tenancy.base_domain'),
            'types' => $types,
            'core_modules' => array_values(array_intersect($free, $shipped)),
            'video' => $id ? ['id' => $id, 'embed_url' => "https://www.youtube-nocookie.com/embed/$id"] : null,
            'signup_open' => (bool) config('auth_policy.activation.public_signup_enabled'),
            'logo_url' => self::logoUrl(),   // D262 LOGO.1
        ];
    }
}
