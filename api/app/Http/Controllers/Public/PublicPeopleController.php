<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\SitePerson;
use App\Services\PublicSite\{PublicSiteService, SitePeopleService};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D286 WEB.1: the public site's people pages (no login); 404 while the institution's site is switched off
class PublicPeopleController extends Controller
{
    public function __construct(private PublicSiteService $site, private SitePeopleService $people) {}

    private function open(): \App\Models\Institution
    {
        $i = app('currentInstitution');
        abort_unless($this->site->settings($i)['enabled'], 404);
        return $i;
    }

    public function teachers()
    {
        return response()->json(['success' => true, 'data' => $this->people->teachers($this->open())]);
    }

    /** GET /public/people?kind=founder|committee|former_staff */
    public function people(Request $request)
    {
        $this->open();
        $f = $request->validate(['kind' => ['nullable', Rule::in(SitePerson::KINDS)]]);
        return response()->json(['success' => true, 'data' => $this->people->people($f['kind'] ?? null)]);
    }

    public function achievers()
    {
        $this->open();
        return response()->json(['success' => true, 'data' => $this->people->achievers()]);
    }

    public function testimonials()
    {
        $this->open();
        return response()->json(['success' => true, 'data' => $this->people->testimonials()]);
    }
}
