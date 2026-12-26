<?php

namespace App\Http\Controllers\Guides;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PageGuide};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// D350 GDE.2: the Super Admin's "Page guides" page - every written guide, and the bn / en edit form. Each save raises the version
// (a user who turned the guide off sees the new text once) and is audited (who, when, which page; no text in the log).
class PlatformPageGuideController extends Controller
{
    private const FIELDS = ['title_bn', 'title_en', 'steps_bn', 'steps_en', 'mistakes_bn', 'mistakes_en'];

    public function index()
    {
        $rows = PageGuide::with('updater:id,name')->orderBy('page_key')->get()->map(fn (PageGuide $g) => $g->only(['page_key', ...self::FIELDS, 'version', 'updated_at'])
            + ['updated_by' => $g->updater?->name]);
        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function update(Request $request, string $page)
    {
        $v = $request->validate([
            'title_bn' => 'required|string|max:150', 'title_en' => 'required|string|max:150',
            'steps_bn' => 'required|string|max:5000', 'steps_en' => 'required|string|max:5000',
            'mistakes_bn' => 'nullable|string|max:5000', 'mistakes_en' => 'nullable|string|max:5000',
        ]);
        $v['mistakes_bn'] ??= ''; $v['mistakes_en'] ??= '';
        $guide = DB::transaction(function () use ($page, $v, $request) {
            $g = PageGuide::where('page_key', $page)->lockForUpdate()->first();
            $g = $g ? tap($g)->fill($v + ['version' => $g->version + 1, 'updated_by' => $request->user()->id])
                : new PageGuide($v + ['page_key' => $page, 'version' => 1, 'updated_by' => $request->user()->id]);
            $g->save();
            AuditLog::record('page_guide.updated', $g, ['page_key' => $page, 'version' => $g->version]);
            return $g;
        });
        return response()->json(['success' => true, 'data' => $guide->only(['page_key', ...self::FIELDS, 'version', 'updated_at'])]);
    }
}
