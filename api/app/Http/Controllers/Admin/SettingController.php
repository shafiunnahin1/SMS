<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateGeneralSettingsRequest;
use App\Http\Requests\Admin\UpdateLanguageRequest;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Services\InstitutionSettings;
use App\Services\ThemeService;

// Institution Admin settings for the CURRENT institution only (the tenant bound from the Host)
class SettingController extends Controller
{
    public function __construct(private InstitutionSettings $settings) {}

    /** GET /settings - the institution profile */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->profile()]);
    }

    public function update(UpdateSettingsRequest $request)
    {
        $i = app('currentInstitution');
        $i->forceFill($request->validated())->save();
        app(ThemeService::class)->flush($i);
        return response()->json(['success' => true, 'data' => $this->profile(), 'message' => __('messages.saved')]);
    }

    public function general()
    {
        $i = app('currentInstitution');
        return response()->json(['success' => true, 'data' => $this->settings->general($i) + $this->settings->altName($i) + ['roll_scope' => $this->settings->rollScope($i), 'fees' => $this->settings->dueBlock($i), 'grading' => $this->settings->grading($i), 'location' => $this->settings->location($i), 'contact' => $this->settings->contact($i)]]);   // D197 AAD.1; D214 MAD.3
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request)
    {
        $i = app('currentInstitution');
        $v = $request->validated();
        if (isset($v['grading'])) { $this->settings->setGrading($i, $v['grading']); unset($v['grading']); $i = $i->fresh(); }   // D214 MAD.4
        if (isset($v['fees'])) $v['fees'] = array_merge(($i->settings ?? [])['fees'] ?? [], $v['fees']);   // D197 AAD.1: other fee settings stay
        if (array_key_exists('contact', $v)) $v['contact'] = ['address_bn' => trim((string) ($v['contact']['address_bn'] ?? '')) ?: null, 'address_en' => trim((string) ($v['contact']['address_en'] ?? '')) ?: null,
            'phones' => array_values(array_filter(array_map('trim', $v['contact']['phones'] ?? []), 'strlen')), 'email' => trim((string) ($v['contact']['email'] ?? '')) ?: null];   // D328 CONT.1
        $this->settings->merge($i, $v);
        \App\Services\PublicSite\PublicSiteService::forget($i->id);   // D328 CONT.1: the website shows the contact
        $i = $i->fresh();
        return response()->json(['success' => true, 'data' => $this->settings->general($i) + $this->settings->altName($i) + ['roll_scope' => $this->settings->rollScope($i), 'fees' => $this->settings->dueBlock($i), 'grading' => $this->settings->grading($i), 'location' => $this->settings->location($i), 'contact' => $this->settings->contact($i)], 'message' => __('messages.saved')]);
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
