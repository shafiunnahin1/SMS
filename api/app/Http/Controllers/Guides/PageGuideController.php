<?php

namespace App\Http\Controllers\Guides;

use App\Http\Controllers\Controller;
use App\Models\{GuideDismissal, PageGuide};
use Illuminate\Http\Request;

// D350 GDE.2: a menu page's guide in the user's language, and the user's own "do not show automatically" choices.
// Any signed-in user, for themselves only; the choices are tenant scoped (GuideDismissal), the texts are platform-wide.
class PageGuideController extends Controller
{
    public const KEY = '[a-z0-9][a-z0-9\/_-]{0,59}';

    /** GET /page-guides/{page}: the guide, or null when the page has no text yet (the page then shows no pop-up) */
    public function show(string $page)
    {
        $guide = PageGuide::where('page_key', $page)->first();
        return response()->json(['success' => true, 'data' => $guide?->inLanguage(app()->getLocale())]);
    }

    /** GET /guide-dismissals: page_key => the version turned off */
    public function dismissals(Request $request)
    {
        $rows = GuideDismissal::where('user_id', $request->user()->id)->pluck('text_version', 'page_key');
        return response()->json(['success' => true, 'data' => (object) $rows->all()]);
    }

    /** PUT /guide-dismissals/{page}: do not show this page's guide automatically (until its text changes) */
    public function dismiss(Request $request, string $page)
    {
        $v = $request->validate(['text_version' => 'required|string|max:16|regex:/^[0-9]+$/']);
        GuideDismissal::updateOrCreate(['user_id' => $request->user()->id, 'page_key' => $page], ['text_version' => $v['text_version']]);
        return response()->json(['success' => true]);
    }

    /** DELETE /guide-dismissals/{page}: show it automatically again */
    public function undismiss(Request $request, string $page)
    {
        GuideDismissal::where('user_id', $request->user()->id)->where('page_key', $page)->delete();
        return response()->json(['success' => true]);
    }
}
