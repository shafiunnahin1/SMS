<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateGeneralSettingsRequest;
use App\Http\Requests\Admin\UpdateLanguageRequest;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Services\{InstitutionNames, InstitutionSettings};
use App\Services\ThemeService;
use App\Support\AdminPanel;
use App\Exceptions\BusinessException;
use Illuminate\Validation\ValidationException;

// Institution Admin settings for the CURRENT institution only (the tenant bound from the Host)
class SettingController extends Controller
{
    public function __construct(private InstitutionSettings $settings, private InstitutionNames $names) {}

    /** GET /settings - the institution profile */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->profile()]);
    }

    public function update(UpdateSettingsRequest $request)
    {
        $i = app('currentInstitution');
        $v = $request->validated();
        $i = $this->rename($i, $v, ['name'], $request->user());   // CONT.1: the name has one way to change
        $i->forceFill(collect($v)->except('name')->all())->save();
        app(ThemeService::class)->flush($i);
        return response()->json(['success' => true, 'data' => $this->profile(), 'message' => __('messages.saved')]);
    }

    public function general()
    {
        $i = app('currentInstitution');
        return response()->json(['success' => true, 'data' => $this->settings->general($i) + $this->settings->altName($i) + ['roll_scope' => $this->settings->rollScope($i), 'fees' => $this->settings->dueBlock($i), 'grading' => $this->settings->grading($i), 'location' => $this->settings->location($i), 'contact' => $this->settings->contact($i)] + $this->names->current($i) + (AdminPanel::isHead(request()->user()) ? ['name_log' => $this->names->log($i)] : [])]);   // D197 AAD.1; D214 MAD.3
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request)
    {
        $i = app('currentInstitution');
        $v = $request->validated();
        if (isset($v['grading'])) { $this->settings->setGrading($i, $v['grading']); unset($v['grading']); $i = $i->fresh(); }   // D214 MAD.4
        if (isset($v['fees'])) $v['fees'] = array_merge(($i->settings ?? [])['fees'] ?? [], $v['fees']);   // D197 AAD.1: other fee settings stay
        if (array_key_exists('contact', $v)) $v['contact'] = ['address_bn' => trim((string) ($v['contact']['address_bn'] ?? '')) ?: null, 'address_en' => trim((string) ($v['contact']['address_en'] ?? '')) ?: null,
            'phones' => array_values(array_filter(array_map('trim', $v['contact']['phones'] ?? []), 'strlen')), 'email' => trim((string) ($v['contact']['email'] ?? '')) ?: null];   // D328 CONT.1
        $i = $this->rename($i, $v, ['name', 'name_en', 'name_ar', 'name_alt', 'alt_name_locale'], $request->user());
        $this->settings->merge($i, collect($v)->except(['name', 'name_en', 'name_ar', 'name_alt', 'alt_name_locale'])->all());
        \App\Services\PublicSite\PublicSiteService::forget($i->id);   // D328 CONT.1: the website shows the contact
        $i = $i->fresh();
        return response()->json(['success' => true, 'data' => $this->settings->general($i) + $this->settings->altName($i) + ['roll_scope' => $this->settings->rollScope($i), 'fees' => $this->settings->dueBlock($i), 'grading' => $this->settings->grading($i), 'location' => $this->settings->location($i), 'contact' => $this->settings->contact($i)] + $this->names->current($i) + (AdminPanel::isHead(request()->user()) ? ['name_log' => $this->names->log($i)] : []), 'message' => __('messages.saved')]);
    }

    /** CONT.1 (owner, 2026-12-27): only the institution's real admin changes a name - a person who works here by a page tick may save the rest */
    private function rename(\App\Models\Institution $i, array $v, array $keys, \App\Models\User $by): \App\Models\Institution
    {
        $in = array_intersect_key($v, array_flip($keys));
        // the second name of an older page (D214 MAD.3) is the English or the Arabic name, after its language
        $locale = array_key_exists('alt_name_locale', $in) ? $in['alt_name_locale'] : $this->settings->altName($i)['alt_name_locale'];
        if ($locale && array_key_exists('name_alt', $in)) $in += ["name_{$locale}" => $in['name_alt']];
        unset($in['name_alt']);
        if (!$in) return $i;
        $changes = $this->names->changes($i, $in);
        if ($changes && !AdminPanel::isHead($by)) throw new BusinessException('only the admin renames the institution', 'forbidden', 403);
        if (array_key_exists('name', $changes) && $changes['name'] === null) throw ValidationException::withMessages(['name' => __('messages.name_required')]);
        if (array_key_exists('name_en', $changes) && $changes['name_en'] === null) throw ValidationException::withMessages(['name_en' => __('messages.name_required')]);
        return $this->names->save($i, $in);
    }

    public function language()
    {
        return response()->json(['success' => true, 'data' => $this->settings->language(app('currentInstitution'))]);
    }

    public function updateLanguage(UpdateLanguageRequest $request)
    {
        $i = app('currentInstitution');
        $this->settings->merge($i, [
            'locales' => array_values(array_unique($request->input('enabled'))),
            'default_locale' => $request->input('default'),
            'sms_locale' => $request->input('sms_locale') ?? $request->input('default'),
        ]);
        return response()->json(['success' => true, 'data' => $this->settings->language($i->fresh()), 'message' => __('messages.saved')]);
    }

    private function profile(): array
    {
        return app('currentInstitution')->fresh()->only(['id', 'name', 'slug', 'institution_type', 'address', 'phone', 'email', 'status']);
    }
}
