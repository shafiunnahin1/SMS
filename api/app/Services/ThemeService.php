<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\ThemePreset;
use App\Support\BrandImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

// docs/modules/institution-branding.md (Layer 1: colours, logo, mode) + docs/THEMING.md (effective theme contract, presets).
// Release 1 edits brand colours, mode and logo only; tokens/layout/pack/preset editing is the R2 theme editor.
class ThemeService
{
    public const DEFAULT_TOKENS = [
        'font_family' => 'hind-siliguri', 'radius' => 'md', 'density' => 'comfortable',
        'card_style' => 'bordered', 'sidebar_style' => 'light', 'table_style' => 'plain',
        'login_template' => 'centered', 'dashboard_variant' => 'cards',
    ];

    public const LAYOUTS = ['sidebar-classic', 'sidebar-mini', 'topnav', 'mobile-compact'];

    public const DEFAULT_BRAND = ['primary_color' => '#185FA5', 'secondary_color' => '#0F6E56', 'accent_color' => '#E67E22', 'theme_mode' => 'light'];

    private const BRAND_FIELDS = ['primary_color', 'secondary_color', 'accent_color', 'theme_mode'];

    /** The fixed contract (docs/THEMING.md "Effective Theme Object"): tokens always carry all eight keys */
    public function getTheme(Institution $i): array
    {
        return Cache::remember("theme:{$i->id}", 3600, function () use ($i) {
            $preset = $i->theme_preset_id ? ThemePreset::find($i->theme_preset_id) : null;
            $typeLayout = config("institution_types.{$i->institution_type}.default_layout");

            $layout = $i->layout_key ?? $preset?->layout_key ?? $typeLayout ?? 'sidebar-classic';
            if (!in_array($layout, self::LAYOUTS, true)) $layout = 'sidebar-classic';
            $primary = $i->primary_color ?? self::DEFAULT_BRAND['primary_color'];

            return [
                'preset_key'      => $preset?->key,
                'layout_key'      => $layout,
                'ui_pack'         => $this->packFor($i, $preset, $layout),
                'primary_color'   => $primary,
                'secondary_color' => $i->secondary_color ?? self::DEFAULT_BRAND['secondary_color'],
                'accent_color'    => $i->accent_color ?? self::DEFAULT_BRAND['accent_color'],
                'on_primary'      => $this->onColor($primary),
                'theme_mode'      => $i->theme_mode ?? 'light',
                'logo_url'        => $i->logo_path ? Storage::disk('public')->url($i->logo_path) : null,
                'favicon_url'     => $i->favicon_path ? Storage::disk('public')->url($i->favicon_path) : null,
                'tokens'          => array_merge(self::DEFAULT_TOKENS, $preset?->tokens ?? [], $i->theme_tokens ?? []),
                'white_label'     => app(ModuleGate::class)->feature($i, 'white_label'),
                'updated_at'      => $i->theme_updated_at,
            ];
        });
    }

    /** Central host (no tenant): the platform default, same shape */
    public function defaultTheme(): array
    {
        return [
            'preset_key' => null, 'layout_key' => 'sidebar-classic', 'ui_pack' => 'classic',
            ...array_diff_key(self::DEFAULT_BRAND, ['theme_mode' => 1]),
            'on_primary' => $this->onColor(self::DEFAULT_BRAND['primary_color']),
            'theme_mode' => 'light', 'logo_url' => null, 'favicon_url' => null,
            'tokens' => self::DEFAULT_TOKENS, 'white_label' => false, 'updated_at' => null,
        ];
    }

    /** Known packs come from config/ui_packs.php (docs/UI-PACKS.md section 7); an unknown key is classic - never a blank page */
    /** With $layout: a stored pair the pack does not fit (an older row, a later layout override) also reads as classic */
    public function packFor(Institution $i, ?ThemePreset $preset, ?string $layout = null): string
    {
        $pack = $i->ui_pack ?? $preset?->ui_pack ?? 'classic';
        if (!array_key_exists($pack, config('ui_packs', ['classic' => []]))) return 'classic';
        return $layout && !in_array($layout, config("ui_packs.{$pack}.layouts", []), true) ? 'classic' : $pack;
    }

    /** docs/UI-PACKS.md section 7: the effective (layout, pack) pair must be one the pack lists, else 422 */
    public function assertCompatible(string $layout, string $pack): void
    {
        $layouts = config("ui_packs.{$pack}.layouts", []);
        if (!in_array($layout, $layouts, true)) {
            throw ValidationException::withMessages(['ui_pack' => __('errors.ui_pack_layout', ['pack' => $pack, 'layout' => $layout])]);
        }
    }

    public function update(Institution $i, array $data, int $userId): Institution
    {
        $old = $this->getTheme($i);
        $i->forceFill(array_intersect_key($data, array_flip(self::BRAND_FIELDS)) + ['theme_updated_by' => $userId, 'theme_updated_at' => now()])->save();
        return $this->logAndFlush($i, $old);
    }

    public function uploadLogo(Institution $i, UploadedFile $file, int $userId): string
    {
        $old = $this->getTheme($i);
        $before = $i->logo_path;
        $path = BrandImage::logo($i->id, $file);   // D364 LOGO.2: saved again as PNG under a server UUID name
        $i->forceFill(['logo_path' => $path, 'theme_updated_by' => $userId, 'theme_updated_at' => now()])->save();
        BrandImage::delete($before);
        $this->logAndFlush($i, $old);
        return Storage::disk('public')->url($path);
    }

    /** D364 LOGO.2: the browser tab icon, a 32px PNG with an .ico beside it */
    public function uploadFavicon(Institution $i, UploadedFile $file, int $userId): array
    {
        $old = $this->getTheme($i);
        $before = $i->favicon_path;
        $path = BrandImage::favicon($i->id, $file);
        $i->forceFill(['favicon_path' => $path, 'theme_updated_by' => $userId, 'theme_updated_at' => now()])->save();
        BrandImage::delete($before);
        return $this->getTheme($this->logAndFlush($i, $old));
    }

    /** D364 LOGO.2: the square icon; its path is kept in settings.public_site (no column of its own) */
    public function uploadIcon(Institution $i, UploadedFile $file): array
    {
        $site = ($i->settings ?? [])['public_site'] ?? [];
        $path = BrandImage::squareIcon($i->id, $file);
        app(InstitutionSettings::class)->merge($i, ['public_site' => array_replace($site, ['icon_path' => $path])]);
        BrandImage::delete($site['icon_path'] ?? null);
        $this->flush($i);
        if (auth()->check()) AuditLog::record('theme.updated', $i, ['changed' => ['icon']]);
        return BrandImage::iconUrls($path);
    }

    /** Signup / demo seeders: copy the preset's brand, clear overrides so the preset's layout and tokens apply */
    public function applyPreset(Institution $i, ThemePreset $preset, ?int $userId = null): Institution
    {
        $allowed = $preset->allowed_types;
        abort_if($allowed && !in_array($i->institution_type, $allowed, true), 422, __('errors.theme_not_allowed'));

        $layout = $preset->layout_key ?? config("institution_types.{$i->institution_type}.default_layout") ?? 'sidebar-classic';
        $this->assertCompatible($layout, $this->packFor(new Institution(), $preset));   // the pair the institution would get

        $old = $this->getTheme($i);
        $i->forceFill([
            'theme_preset_id' => $preset->id, 'primary_color' => $preset->primary_color, 'secondary_color' => $preset->secondary_color,
            'accent_color' => $preset->accent_color, 'theme_mode' => $preset->theme_mode, 'layout_key' => null, 'ui_pack' => null,
            'theme_tokens' => null, 'theme_updated_by' => $userId, 'theme_updated_at' => now(),
        ])->save();
        return $this->logAndFlush($i, $old);
    }

    public function flush(Institution $i): void
    {
        Cache::forget("theme:{$i->id}");
        Cache::forget("bootstrap:{$i->id}");
        Cache::forget("public_site:{$i->id}");     // D202 PUB.2: name / logo on the public site
    }

    /** institution_theme_logs is not a Release 1 table, so the change goes to audit_logs */
    private function logAndFlush(Institution $i, array $old): Institution
    {
        $this->flush($i);
        $new = $this->getTheme($i);
        $changed = array_keys(array_filter($new, fn ($v, $k) => ($old[$k] ?? null) !== $v && $k !== 'updated_at', ARRAY_FILTER_USE_BOTH));
        if ($changed && auth()->check()) {
            AuditLog::record('theme.updated', $i, ['changed' => $changed, 'old' => array_intersect_key($old, array_flip($changed))]);
        }
        return $i->fresh();
    }

    /** Text colour on the primary colour: dark text on a light primary (relative luminance > 0.5) */
    private function onColor(string $hex): string
    {
        [$r, $g, $b] = array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = fn ($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $l = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
        return $l > 0.5 ? '#111827' : '#FFFFFF';
    }
}
