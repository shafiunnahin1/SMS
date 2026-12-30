<?php

namespace App\Http\Controllers\Uploads;

use App\Http\Controllers\Controller;
use App\Services\Uploads\{LinkFile, LinkFileException};
use Illuminate\Http\{Request, Response};
use Illuminate\Validation\Rule;

/** D394 (3) UPL.3: POST /uploads/from-link, any signed-in person on their own host. Passes the file on; nothing is stored or logged. */
class LinkFileController extends Controller
{
    public function __invoke(Request $request, LinkFile $files)
    {
        $in = $request->validate(['url' => 'required|string|max:2000', 'max_mb' => 'required|integer|min:1', 'types' => 'required|array|min:1|max:20',
            'types.*' => ['required', 'string', Rule::in(array_keys(LinkFile::TYPES))]]);
        try {
            $file = $files->fetch($in['url'], $in['types'], (int) $in['max_mb']);
        } catch (LinkFileException $e) {
            return response()->json(['success' => false, 'error' => $e->error, 'message' => __('errors.' . $e->error, $e->with)], 422);
        }
        return new Response($file['body'], 200, ['Content-Type' => $file['type'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($file['name'])]);
    }
}
