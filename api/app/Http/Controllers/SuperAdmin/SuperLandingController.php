<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PlatformSetting};
use App\Services\Platform\PlatformLanding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D251 LND.1: the Super Admin sets the landing page's promotional YouTube video (platform_settings; youtube links only)
class SuperLandingController extends Controller
{
    public function show()
    {
        $url = PlatformSetting::read(PlatformLanding::VIDEO_KEY);
        return response()->json(['success' => true, 'data' => ['video_url' => $url, 'video_id' => PlatformLanding::videoId($url), 'logo_url' => PlatformLanding::logoUrl()]]);
    }

    public function update(Request $request)
    {
        $f = $request->validate(['video_url' => ['present', 'nullable', 'string', 'max:300', function ($attr, $value, $fail) {
            if ($value !== null && $value !== '' && !PlatformLanding::videoId($value)) $fail(__('errors.landing_video_invalid'));
        }]]);
        $url = ($f['video_url'] ?? '') === '' ? null : $f['video_url'];
        PlatformSetting::write(PlatformLanding::VIDEO_KEY, $url, $request->user()->id);
        AuditLog::record('landing.video_set', $request->user(), ['set' => $url !== null]);
        return response()->json(['success' => true, 'data' => ['video_url' => $url, 'video_id' => PlatformLanding::videoId($url)]]);
    }

    /**
     * D262 LOGO.1: POST /super/settings/logo - the platform's own logo (institutions keep theirs). PNG, JPEG or WebP only (no SVG:
     * script risk), at most 1 MB and 2000x2000 px; the pixels are decoded and re-encoded as PNG (transparency kept) so no metadata
     * or appended payload is stored; a server UUID name on the public disk; the old file is removed.
     */
    public function uploadLogo(Request $request)
    {
        $request->validate(['logo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000']]);
        $image = @imagecreatefromstring($request->file('logo')->get());
        if (!$image) throw ValidationException::withMessages(['logo' => __('validation.image', ['attribute' => 'logo'])]);
        imagealphablending($image, false); imagesavealpha($image, true);
        ob_start();
        try { $ok = imagepng($image, null, 6); $bytes = ob_get_contents(); } finally { ob_end_clean(); imagedestroy($image); }
        if (!$ok || !is_string($bytes)) throw ValidationException::withMessages(['logo' => __('validation.image', ['attribute' => 'logo'])]);
        $path = 'platform/branding/logo-' . Str::uuid() . '.png';
        if (!Storage::disk('public')->put($path, $bytes)) throw new \RuntimeException('Logo storage unavailable');
        $old = PlatformSetting::read(PlatformLanding::LOGO_KEY);
        PlatformSetting::write(PlatformLanding::LOGO_KEY, $path, $request->user()->id);
        if ($old) Storage::disk('public')->delete($old);
        AuditLog::record('platform.logo_set', $request->user(), ['set' => true]);
        return response()->json(['success' => true, 'data' => ['logo_url' => PlatformLanding::logoUrl()], 'message' => __('messages.saved')]);
    }

    /** D262 LOGO.1: DELETE /super/settings/logo - back to the default SN-LMS mark */
    public function deleteLogo(Request $request)
    {
        $old = PlatformSetting::read(PlatformLanding::LOGO_KEY);
        PlatformSetting::write(PlatformLanding::LOGO_KEY, null, $request->user()->id);
        if ($old) Storage::disk('public')->delete($old);
        AuditLog::record('platform.logo_set', $request->user(), ['set' => false]);
        return response()->json(['success' => true, 'data' => ['logo_url' => null], 'message' => __('messages.saved')]);
    }
}
