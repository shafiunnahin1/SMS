<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D286 (5): a photo for the public site is decoded and re-encoded (EXIF/GPS and anything appended never reach storage) and saved
// under a server UUID name on the public disk, like the avatar re-encode in UserAvatar
final class PublicImage
{
    public const RULES = ['file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'];

    public static function store(int $institutionId, string $folder, UploadedFile $file, string $field = 'photo'): string
    {
        $image = @imagecreatefromstring($file->get());
        if (!$image) throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => $field])]);
        $png = $file->getMimeType() === 'image/png';
        ob_start();
        try { $ok = $png ? imagepng($image) : imagejpeg($image, null, 88); $bytes = ob_get_contents(); }
        finally { ob_end_clean(); imagedestroy($image); }
        if (!$ok || !is_string($bytes)) throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => $field])]);
        $path = "institutions/{$institutionId}/site/{$folder}/" . Str::uuid() . ($png ? '.png' : '.jpg');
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
