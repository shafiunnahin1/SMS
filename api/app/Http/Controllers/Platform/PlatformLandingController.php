<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformLanding;

// D251 LND.1: GET /public/platform - the SN-LMS landing page data (central host, no login, nothing private)
class PlatformLandingController extends Controller
{
    public function show(PlatformLanding $landing)
    {
        return response()->json(['success' => true, 'data' => $landing->summary()]);
    }

    /** D262 LOGO.1: GET /public/platform/logo - the uploaded platform logo, served by the app (nginx does not see the storage volume) */
    public function logo()
    {
        $path = \App\Models\PlatformSetting::read(PlatformLanding::LOGO_KEY);
        abort_unless($path && \Illuminate\Support\Facades\Storage::disk('public')->exists($path), 404);
        return response(\Illuminate\Support\Facades\Storage::disk('public')->get($path), 200, [
            'Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
