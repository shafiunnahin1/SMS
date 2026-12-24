<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D364 GAL.1: a gallery photo is decoded and saved again as JPEG (EXIF/GPS and anything appended never reach storage), at most
// 1600px on its longest side with a 400px thumbnail beside it, under a server UUID name on the public disk. The browser already
// sends an upright, shrunk JPEG; the size check below keeps a very large picture from using up the server's memory.
final class GalleryImage
{
    public const RULES = ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'];
    public const MAX_SIDE = 1600;
    public const THUMB_SIDE = 400;
    private const MAX_PIXELS = 20_000_000;

    public static function store(int $institutionId, UploadedFile $file, string $field = 'photo'): string
    {
        $fail = fn () => ValidationException::withMessages([$field => __('validation.image', ['attribute' => $field])]);
        $bytes = (string) $file->get();
        $size = @getimagesizefromstring($bytes);
        if (!$size || $size[0] < 1 || $size[1] < 1) throw $fail();
        if ($size[0] * $size[1] > self::MAX_PIXELS) throw ValidationException::withMessages([$field => __('messages.photo_too_many_pixels')]);
        $src = @imagecreatefromstring($bytes);
        if (!$src) throw $fail();
        $path = "institutions/{$institutionId}/site/gallery/" . Str::uuid() . '.jpg';
        try {
            $files = [$path => self::jpeg($src, self::MAX_SIDE, 82), self::thumb($path) => self::jpeg($src, self::THUMB_SIDE, 78)];
        } finally {
            imagedestroy($src);
        }
        foreach ($files as $p => $b) {
            if (!Storage::disk('public')->put($p, $b)) {
                self::delete($path);
                throw new \RuntimeException('public storage unavailable');
            }
        }
        return $path;
    }

    public static function thumb(string $path): string
    {
        return preg_replace('/\.jpg$/', '-thumb.jpg', $path);
    }

    public static function delete(string $path): void
    {
        if (str_contains($path, '/site/gallery/')) Storage::disk('public')->delete([$path, self::thumb($path)]);
    }

    public static function urls(string $path): array
    {
        return ['url' => Storage::disk('public')->url($path), 'thumb_url' => Storage::disk('public')->url(self::thumb($path))];
    }

    private static function jpeg(\GdImage $src, int $side, int $quality): string
    {
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        try {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // transparent parts become white
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start();
            try { $ok = imagejpeg($dst, null, $quality); $out = ob_get_contents(); } finally { ob_end_clean(); }
            if (!$ok || !is_string($out) || $out === '') throw new \RuntimeException('gallery photo could not be encoded');
            return $out;
        } finally {
            imagedestroy($dst);
        }
    }
}
