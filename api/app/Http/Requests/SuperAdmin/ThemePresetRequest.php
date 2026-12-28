<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\ThemePreset;
use App\Rules\ThemeTokensRule;
use App\Services\ThemeService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// D260 SAP.2: one preset, whole on create and on edit; the key names it for good, so it is given once
class ThemePresetRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $colour = ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $current = $this->route('id') ? ThemePreset::findOrFail($this->route('id')) : null;
        return [
            'key'             => $current ? ['prohibited'] : ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('theme_presets', 'key')],
            'name'            => 'required|string|max:100',
            'description'     => 'nullable|string|max:255',
            'layout_key'      => ['required', Rule::in(ThemeService::LAYOUTS)],
            'ui_pack'         => ['required', 'string', $this->fitsLayout($current)],
            'primary_color'   => $colour, 'secondary_color' => $colour, 'accent_color' => $colour,
            'theme_mode'      => 'required|in:light,dark,auto',
            'tokens'          => ['present', 'array', new ThemeTokensRule()],
            'allowed_types'   => 'nullable|array', 'allowed_types.*' => ['string', 'distinct', Rule::in(self::types())],
            'is_premium'      => 'required|boolean',
            'is_active'       => 'required|boolean',
            'sort_order'      => 'required|integer|min:0|max:9999',
        ];
    }

    public static function types(): array
    {
        return array_keys(array_filter(config('institution_types'), fn ($d) => is_array($d) && isset($d['modules'])));
    }

    /** docs/UI-PACKS.md section 7. A pack that is not shipped yet ("fresh") may stay on a preset that has it: it reads as classic */
    private function fitsLayout(?ThemePreset $current): Closure
    {
        return function (string $attribute, mixed $pack, Closure $fail) use ($current) {
            if ($current && $pack === $current->ui_pack && !config("ui_packs.{$pack}")) return;
            $layout = $this->input('layout_key');
            if (!config("ui_packs.{$pack}") || !in_array($layout, config("ui_packs.{$pack}.layouts"), true)) {
                $fail(__('errors.ui_pack_layout', ['pack' => $pack, 'layout' => is_string($layout) ? $layout : '']));
            }
        };
    }
}
