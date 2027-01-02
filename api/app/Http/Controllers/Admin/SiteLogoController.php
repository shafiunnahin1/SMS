<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use Illuminate\Http\Request;

// D364 LOGO.2: the two logos beside the header logo (ThemeController@logo) in the website settings
class SiteLogoController extends Controller
{
    /** POST /admin/settings/website/icon (multipart `icon`), the square icon of at least 512px */
    public function icon(Request $request, ThemeService $themes)
    {
        $request->validate(['icon' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=512,min_height=512']], ['icon.dimensions' => __('messages.icon_too_small', ['min' => 512])]);
        $urls = $themes->uploadIcon(app('currentInstitution'), $request->file('icon'));
        return response()->json(['success' => true, 'message' => __('messages.logo_uploaded'), 'data' => ['icon_urls' => $urls]]);
    }

    /** POST /admin/settings/website/favicon (multipart `favicon`), the browser tab icon */
    public function favicon(Request $request, ThemeService $themes)
    {
        $request->validate(['favicon' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=32,min_height=32']], ['favicon.dimensions' => __('messages.icon_too_small', ['min' => 32])]);
        $theme = $themes->uploadFavicon(app('currentInstitution'), $request->file('favicon'), $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.logo_uploaded'), 'data' => ['favicon_url' => $theme['favicon_url']]]);
    }
}
