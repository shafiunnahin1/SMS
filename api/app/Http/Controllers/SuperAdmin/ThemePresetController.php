<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\ThemePresetRequest;
use App\Models\{AuditLog, Institution, ThemePreset};
use App\Rules\ThemeTokensRule;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// D260 SAP.2 (docs/THEMING.md "Seeded Presets", API endpoints): the ready-made looks. An institution keeps its own copy of a
// preset's colours; its layout, pack and tokens are read from the preset, so an edit of those reaches everyone who uses it.
class ThemePresetController extends Controller
{
    public function __construct(private ThemeService $themes) {}

    public function index()
    {
        $used = Institution::whereNotNull('theme_preset_id')->selectRaw('theme_preset_id, COUNT(*) AS n')->groupBy('theme_preset_id')->pluck('n', 'theme_preset_id');
        return response()->json(['success' => true,
            'data' => ThemePreset::orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => self::row($p, (int) ($used[$p->id] ?? 0)))->values(),
            'meta' => [
                'layouts' => ThemeService::LAYOUTS,
                'packs' => collect(config('ui_packs'))->map(fn ($p, $key) => ['key' => $key, 'label' => $p['label'], 'layouts' => $p['layouts']])->values(),
                'tokens' => ThemeTokensRule::ALLOWED, 'default_tokens' => ThemeService::DEFAULT_TOKENS, 'types' => ThemePresetRequest::types(),
            ]]);
    }

    public function store(ThemePresetRequest $request)
    {
        $p = ThemePreset::create(self::fields($request->validated()));
        AuditLog::record('theme_preset.created', $request->user(), ['preset' => $p->key]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($p->fresh(), 0)], 201);
    }

    public function update(ThemePresetRequest $request, int $id)
    {
        $p = ThemePreset::findOrFail($id);
        $p->fill(self::fields($request->validated()));
        $changed = array_keys($p->getDirty());
        $p->save();
        $users = Institution::where('theme_preset_id', $p->id)->get();
        $users->each(fn ($i) => $this->themes->flush($i));
        if ($changed) AuditLog::record('theme_preset.updated', $request->user(), ['preset' => $p->key, 'changed' => $changed]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($p, $users->count())]);
    }

    public function destroy(Request $request, int $id)
    {
        $gone = DB::transaction(function () use ($id) {
            $p = ThemePreset::lockForUpdate()->findOrFail($id);
            if (Institution::where('theme_preset_id', $p->id)->exists()) return null;
            $p->delete();
            return $p;
        });
        if (!$gone) return response()->json(['success' => false, 'error' => 'theme_preset_in_use', 'message' => __('errors.theme_preset_in_use')], 422);
        AuditLog::record('theme_preset.deleted', $request->user(), ['preset' => $gone->key]);
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    /** no type ticked = every type; a default token is not kept, as in the seeded presets */
    private static function fields(array $f): array
    {
        $f['allowed_types'] = ($f['allowed_types'] ?? null) ?: null;
        $f['tokens'] = array_filter($f['tokens'], fn ($v, $k) => $v !== ThemeService::DEFAULT_TOKENS[$k], ARRAY_FILTER_USE_BOTH);
        return $f;
    }

    private static function row(ThemePreset $p, int $used): array
    {
        return $p->only(['id', 'key', 'name', 'description', 'layout_key', 'ui_pack', 'primary_color', 'secondary_color', 'accent_color', 'theme_mode',
            'allowed_types', 'is_premium', 'is_active', 'sort_order']) + ['tokens' => array_merge(ThemeService::DEFAULT_TOKENS, $p->tokens ?? []), 'institutions_count' => $used];
    }
}
