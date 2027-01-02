<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D364 LOGO.2: the institution's logos, decoded and saved again as PNG (transparency kept, nothing appended or hidden survives) under
// a server UUID name on the public disk: the header logo, the square icon (512 / 192 / 180 px) and the browser tab icon (32 px PNG + ICO).
final class BrandImage
{
    public const ICON_SIZES = [512, 192, 180];
    private const LOGO_SIDE = 1200;
    private const MAX_PIXELS = 20_000_000;

    /** the header logo: its own shape, at most 1200px on its longest side */
    public static function logo(int $institutionId, UploadedFile $file): string
    {
        $src = self::open($file, 'logo');
        $k = min(1, self::LOGO_SIDE / max(imagesx($src), imagesy($src)));
        $path = self::name($institutionId, 'logo');
        self::put([$path => self::png($src, max(1, (int) round(imagesx($src) * $k)), max(1, (int) round(imagesy($src) * $k)))]);
        return $path;
    }

    /** the square icon: the stored path is the 512px file, the others lie beside it (icon()). The 180px one has a white ground: a phone shows transparency there as black */
    public static function squareIcon(int $institutionId, UploadedFile $file): string
    {
        $src = self::open($file, 'icon');
        $path = self::name($institutionId, 'icon');
        self::put(array_combine(array_map(fn ($s) => self::icon($path, $s), self::ICON_SIZES), array_map(fn ($s) => self::png($src, $s, $s, $s === 180), self::ICON_SIZES)));
        return $path;
    }

    /** the tab icon: a 32px PNG and the same picture as .ico beside it */
    public static function favicon(int $institutionId, UploadedFile $file): string
    {
        $png = self::png(self::open($file, 'favicon'), 32, 32);
        $path = self::name($institutionId, 'favicon');
        // ICO: header, one directory entry (32x32, 32 bit, offset 22), then the PNG itself
        self::put([$path => $png, self::ico($path) => pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 32, 32, 0, 0, 1, 32, strlen($png), 22) . $png]);
        return $path;
    }

    public static function icon(string $path, int $size): string
    {
        return $size === 512 ? $path : preg_replace('/\.png$/', "-{$size}.png", $path);
    }

    public static function ico(string $path): string
    {
        return preg_replace('/\.png$/', '.ico', $path);
    }

    /** an older upload may have any extension, so only the names made from this path are tried */
    public static function delete(?string $path): void
    {
        if (!$path) return;
        Storage::disk('public')->delete(array_values(array_unique([$path, self::ico($path), self::icon($path, 192), self::icon($path, 180)])));
    }

    /** ['512' => url, '192' => url, '180' => url], or null while there is no square icon */
    public static function iconUrls(?string $path): ?array
    {
        if (!$path) return null;
        $out = [];
        foreach (self::ICON_SIZES as $s) $out[(string) $s] = Storage::disk('public')->url(self::icon($path, $s));
        return $out;
    }

    private static function name(int $institutionId, string $kind): string
    {
        return "institutions/{$institutionId}/branding/{$kind}-" . Str::uuid() . '.png';
    }

    private static function open(UploadedFile $file, string $field): \GdImage
    {
        $bytes = (string) $file->get();
        $size = @getimagesizefromstring($bytes);
        if ($size && $size[0] * $size[1] > self::MAX_PIXELS) throw ValidationException::withMessages([$field => __('messages.photo_too_many_pixels')]);
        $src = $size ? @imagecreatefromstring($bytes) : false;
        if (!$src) throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => $field])]);
        imagepalettetotruecolor($src);
        return $src;
    }

    /** the whole picture fitted into $w x $h and centred; what is left over is transparent (or white) */
    private static function png(\GdImage $src, int $w, int $h, bool $white = false): string
    {
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, $white ? imagecolorallocate($dst, 255, 255, 255) : imagecolorallocatealpha($dst, 0, 0, 0, 127));
        if ($white) imagealphablending($dst, true);
        $sw = imagesx($src); $sh = imagesy($src);
        $k = min($w / $sw, $h / $sh);
        $nw = max(1, (int) round($sw * $k)); $nh = max(1, (int) round($sh * $k));
        imagecopyresampled($dst, $src, intdiv($w - $nw, 2), intdiv($h - $nh, 2), 0, 0, $nw, $nh, $sw, $sh);
        ob_start();
        try { $ok = imagepng($dst, null, 9); $out = ob_get_contents(); } finally { ob_end_clean(); }
        if (!$ok || !is_string($out) || $out === '') throw new \RuntimeException('logo could not be encoded');
        return $out;
    }

    private static function put(array $files): void
    {
        foreach ($files as $path => $bytes) {
            if (Storage::disk('public')->put($path, $bytes)) continue;
            Storage::disk('public')->delete(array_keys($files));
            throw new \RuntimeException('public storage unavailable');
        }
    }
}
