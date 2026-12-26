<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PortalPageSetting};
use App\Support\PortalPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// D322 (6) ACC.7: the real admin sets each student / parent portal page to off / view / respond for everyone (not per person).
class PortalPageController extends Controller
{
    /** GET /admin/portal-pages/{portal} - every page of that portal with its mode (no row = respond) */
    public function show(string $portal)
    {
        $set = PortalPages::settings($portal);
        $pages = array_map(fn ($k) => ['key' => $k, 'mode' => $set[$k] ?? 'respond'], array_keys(PortalPages::PAGES[$portal]));
        return response()->json(['success' => true, 'data' => ['portal' => $portal, 'pages' => $pages]]);
    }

    /** PUT /admin/portal-pages/{portal} { modes: {page: off|view|respond} } - pages not sent keep their mode */
    public function update(Request $request, string $portal)
    {
        $keys = array_keys(PortalPages::PAGES[$portal]);
        $v = $request->validate(['modes' => 'required|array|max:60', 'modes.*' => [Rule::in(PortalPages::MODES)]]);
        $bad = array_diff(array_keys($v['modes']), $keys);
        if ($bad) {
            return response()->json(['success' => false, 'error' => 'validation_failed', 'message' => __('validation.in', ['attribute' => 'modes']),
                'errors' => ['modes' => [__('validation.in', ['attribute' => 'modes'])]]], 422);
        }
        $was = PortalPages::settings($portal);
        DB::transaction(function () use ($v, $portal, $request) {
            foreach ($v['modes'] as $key => $mode) {
                PortalPageSetting::updateOrCreate(['portal' => $portal, 'page_key' => $key], ['mode' => $mode, 'updated_by' => $request->user()->id]);
            }
        });
        $now = PortalPages::settings($portal);
        ksort($was); ksort($now);
        if ($was !== $now) AuditLog::record('portal_page_settings.'.$portal, $request->user(), ['from' => $was, 'to' => $now]);
        return $this->show($portal)->setStatusCode(200);
    }
}
