<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\LegalTexts;
use Illuminate\Http\Request;

// D379 LGL.1: the published privacy policy or terms of the institution of this host, no login; data null = nothing published yet
class PublicLegalController extends Controller
{
    public function show(Request $request, LegalTexts $texts, string $doc)
    {
        return response()->json(['success' => true, 'data' => $texts->published($doc, $request->query('locale') === 'en' ? 'en' : 'bn')]);
    }
}
