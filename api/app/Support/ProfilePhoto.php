<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

// D355 (PHOTO.2): every profile photo the server receives is decoded and saved as JPEG, at most MAX_SIDE px on its longest
// side and at most MAX_BYTES, the quality lowered step by step (then the size, if still too large). Transparent parts
// become white. Decoding and re-encoding also drops EXIF/GPS and anything appended to the file (D286 (5)).
// The person is never asked to resize: uploads up to 10 MB are accepted (RULE_MAX) and shrunk here.
final class ProfilePhoto
{
    public const MAX_SIDE = 1024;
    public const MAX_BYTES = 300 * 1024;
    /** Laravel's max: is in KB - 10 MB */
    public const RULE_MAX = 10240;
    private const QUALITIES = [85, 75, 65, 55, 45, 35];

    /** The JPEG bytes of the photo; a file that is not a readable picture gives a 422 on $field */
    public static function jpeg(UploadedFile $file, string $field, ?string $message = null): string
    {
        $fail = fn () => ValidationException::withMessages([$field => $message ?? __('validation.image', ['attribute' => $field])]);
        $src = @imagecreatefromstring((string) $file->get());
        if (!$src) throw $fail();
        try {
            $w = imagesx($src); $h = imagesy($src);
            $scale = min(1, self::MAX_SIDE / max($w, $h));
            while (true) {
                $bytes = self::encode($src, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
                if ($bytes === null) throw $fail();
                if (strlen($bytes) <= self::MAX_BYTES || $scale * max($w, $h) <= 64) return $bytes;
                $scale *= 0.8;
            }
        } finally {
            imagedestroy($src);
        }
    }

    /** The highest quality that fits MAX_BYTES (or the lowest one, when none fits at this size) */
    private static function encode(\GdImage $src, int $w, int $h): ?string
    {
        $dst = imagecreatetruecolor($w, $h);
        try {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
            $bytes = null;
            foreach (self::QUALITIES as $q) {
                ob_start();
                try { $ok = imagejpeg($dst, null, $q); $bytes = ob_get_contents(); } finally { ob_end_clean(); }
                if (!$ok || !is_string($bytes)) return null;
                if (strlen($bytes) <= self::MAX_BYTES) break;
            }
            return $bytes;
        } finally {
            imagedestroy($dst);
        }
    }
}
