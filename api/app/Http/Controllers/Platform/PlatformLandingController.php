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
}
