<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// D286 (5): a photo for the public site is decoded and re-encoded (EXIF/GPS and anything appended never reach storage) and saved
// under a server UUID name on the public disk, like the avatar re-encode in UserAvatar
final class PublicImage
{
    public const RULES = ['file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:' . ProfilePhoto::RULE_MAX];

    public static function store(int $institutionId, string $folder, UploadedFile $file, string $field = 'photo'): string
    {
        $bytes = ProfilePhoto::jpeg($file, $field);   // D355: JPEG, <= 300 KB
        $path = "institutions/{$institutionId}/site/{$folder}/" . Str::uuid() . '.jpg';
        if (!Storage::disk('public')->put($path, $bytes)) throw new \RuntimeException('public storage unavailable');
        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path && str_contains($path, '/site/')) Storage::disk('public')->delete($path);
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
