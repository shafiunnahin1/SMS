<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateThemeRequest;
use App\Http\Requests\Admin\UploadLogoRequest;
use App\Models\{Institution, ThemePreset};
use App\Rules\ThemeTokensRule;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Institution Admin, own institution (docs/THEMING.md). D374 THM.1: every institution has all of it, no plan gate; "premium" on a
// preset is a label only.
class ThemeController extends Controller
{
    public function __construct(private ThemeService $themes) {}

    public function show()
    {
        $i = app('currentInstitution');
        $presets = ThemePreset::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $i->theme_preset_id))->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($p) => $p->id === $i->theme_preset_id || !$p->allowed_types || in_array($i->institution_type, $p->allowed_types, true));
        return response()->json(['success' => true, 'data' => [
            'theme' => $this->themes->getTheme($i),
            'overrides' => ['layout_key' => $i->layout_key, 'ui_pack' => $i->ui_pack, 'tokens' => (object) ($i->theme_tokens ?? [])],
            'presets' => $presets->map(fn ($p) => $p->only(['key', 'name', 'description', 'layout_key', 'primary_color', 'secondary_color', 'accent_color', 'theme_mode', 'is_premium'])
                + ['ui_pack' => $this->themes->packFor(new Institution(), $p), 'tokens' => array_merge(ThemeService::DEFAULT_TOKENS, $p->tokens ?? [])])->values(),
            'layouts' => ThemeService::LAYOUTS,
            'available_packs' => collect(config('ui_packs'))->map(fn ($p, $key) => ['key' => $key, 'label' => $p['label'], 'layouts' => $p['layouts']])->values(),
            'token_values' => ThemeTokensRule::ALLOWED,
        ]]);
    }

    public function update(UpdateThemeRequest $request)
    {
        return $this->done($this->themes->update(app('currentInstitution'), $request->validated(), $request->user()->id));
    }

    public function tokens(Request $request)
    {
        $data = $request->validate(['tokens' => ['required', 'array', new ThemeTokensRule]]);
        return $this->done($this->themes->updateTokens(app('currentInstitution'), $data['tokens'], $request->user()->id));
    }

    /** `ui_pack` may come along: a pack that does not fit the new menu style has to change in the same step */
    public function layout(Request $request)
    {
        $data = $request->validate(['layout_key' => ['required', Rule::in(ThemeService::LAYOUTS)], 'ui_pack' => ['sometimes', 'required', Rule::in(array_keys(config('ui_packs')))]]);
        return $this->done($this->themes->updateLayout(app('currentInstitution'), $data['layout_key'], $data['ui_pack'] ?? null, $request->user()->id));
    }

    public function pack(Request $request)
    {
        $data = $request->validate(['ui_pack' => ['required', Rule::in(array_keys(config('ui_packs')))]]);
        return $this->done($this->themes->updateLayout(app('currentInstitution'), null, $data['ui_pack'], $request->user()->id));
    }

    /** Choose a preset, or the current one again = back to the preset: its colours are copied, the institution's own changes go */
    public function preset(Request $request)
    {
        $data = $request->validate(['preset_key' => ['required', 'string', Rule::exists('theme_presets', 'key')]]);
        $i = app('currentInstitution');
        $preset = ThemePreset::where('key', $data['preset_key'])->firstOrFail();
        if (!$preset->is_active && $preset->id !== $i->theme_preset_id) throw ValidationException::withMessages(['preset_key' => __('errors.theme_preset_off')]);
        return $this->done($this->themes->applyPreset($i, $preset, $request->user()->id));
    }

    public function logo(UploadLogoRequest $request)
    {
        $url = $this->themes->uploadLogo(app('currentInstitution'), $request->file('logo'), $request->user()->id);
        return response()->json(['success' => true, 'data' => ['logo_url' => $url], 'message' => __('messages.logo_uploaded')]);
    }

    private function done(Institution $i)
    {
        return response()->json(['success' => true, 'data' => ['theme' => $this->themes->getTheme($i)], 'message' => __('messages.theme_updated')]);
    }
}
