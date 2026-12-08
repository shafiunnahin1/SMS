<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PlatformSetting};
use App\Services\Platform\PlatformLanding;
use Illuminate\Http\Request;

// D251 LND.1: the Super Admin sets the landing page's promotional YouTube video (platform_settings; youtube links only)
class SuperLandingController extends Controller
{
    public function show()
    {
        $url = PlatformSetting::read(PlatformLanding::VIDEO_KEY);
        return response()->json(['success' => true, 'data' => ['video_url' => $url, 'video_id' => PlatformLanding::videoId($url)]]);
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
}
