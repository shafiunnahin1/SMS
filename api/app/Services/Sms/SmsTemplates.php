<?php

namespace App\Services\Sms;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution, SmsTemplate};
use App\Services\{InstitutionSettings, SmsService};
use App\Support\{Money, SmsSegments, SmsTextCatalog, Tenancy};
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * D374 (4) CPL.1: the texts of the SMS. text() is what every sender of a system SMS asks: the institution's own wording when it has one for
 * that language, else exactly the language line of before. One instance per request or job (scoped), so a big list reads the table once.
 */
class SmsTemplates
{
    private array $changed = [];

    /** @param array $vars the variables of the language line (`name`, `date` ...), as before */
    public function text(string $code, array $vars = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $line = SmsTextCatalog::line($code);
        $own = $this->changed()[$code] ?? [];
        $body = $own[$locale] ?? null;
        // a language without a text of its own goes out in the fallback language: then that wording counts
        if ($body === null && !Lang::hasForLocale($line, $locale)) $body = $own[config('app.fallback_locale')] ?? null;
        if ($body === null) return (string) __($line, $vars, $locale);
        $map = [];
        foreach (SmsTextCatalog::TEXTS[$code][2] as $word => $var) $map['{' . $word . '}'] = (string) ($vars[$var] ?? '');
        return strtr($body, $map);
    }

    /** the languages the page offers: those of the institution */
    public function locales(): array
    {
        return app(InstitutionSettings::class)->language(Tenancy::current())['enabled'];
    }

    public function all(): array
    {
        $rows = SmsTemplate::orderBy('id')->get();
        $system = $rows->where('is_system', true)->keyBy('code');
        return [
            'locales' => $this->locales(), 'max_parts' => $this->maxParts(), 'own_words' => $this->labels(SmsTextCatalog::OWN_WORDS), 'own_categories' => SmsTextCatalog::OWN_CATEGORIES,
            'modes' => app(SmsEventPolicy::class)->modes(Tenancy::current()),
            'system' => array_map(fn ($code) => $this->systemView($code, $system->get($code)), array_keys(SmsTextCatalog::TEXTS)),
            'own' => $rows->where('is_system', false)->map(fn ($r) => $this->ownView($r))->values()->all(),
        ];
    }

    /** @param array<string, ?string> $body language => text; an empty one, or the text of before, takes the change back */
    public function saveSystem(string $code, array $body): array
    {
        $row = SmsTemplate::where('code', $code)->where('is_system', true)->first();
        $new = $row?->body ?? [];
        foreach ($this->clean($body) as $loc => $text) {
            if ($text === '' || $text === SmsTextCatalog::original($code, $loc)) { unset($new[$loc]); continue; }
            $this->check($code, $loc, $text);
            $new[$loc] = $text;
        }
        if ($new != ($row?->body ?? [])) {
            if ($new) {
                $row = SmsTemplate::updateOrCreate(['code' => $code], ['name' => Str::limit($this->name($code, 'bn'), 97), 'category' => 'transactional', 'body' => $new, 'is_system' => true, 'is_active' => true]);
            } else { $row->delete(); }
            AuditLog::record('sms_template.updated', $row, ['code' => $code, 'languages' => array_keys($new)]);
            if (!$new) $row = null;
        }
        $this->changed = [];
        return $this->systemView($code, $row);
    }

    public function saveOwn(?SmsTemplate $row, array $data): array
    {
        $body = array_filter($this->clean($data['body']), fn ($t) => $t !== '');
        if (!$body) throw ValidationException::withMessages(['body' => __('sms_templates.need_text')]);
        foreach ($body as $loc => $text) $this->check(null, $loc, $text);
        $values = ['name' => $data['name'], 'category' => $data['category'], 'body' => $body, 'is_active' => $data['is_active'] ?? true];
        if ($row) $row->update($values);
        else $row = SmsTemplate::create($values + ['code' => 'own_' . Str::lower(Str::random(12)), 'is_system' => false]);
        AuditLog::record($row->wasRecentlyCreated ? 'sms_template.created' : 'sms_template.updated', $row, ['code' => $row->code, 'languages' => array_keys($body)]);
        return $this->ownView($row);
    }

    /** the text with sample words, as the phone would show it, with its parts and price */
    public function preview(?string $code, string $locale, string $text): array
    {
        $this->words($code, $locale, $text);
        $i = Tenancy::current();
        $sms = app(SmsService::class);
        $own = $sms->ownRoute($i);
        $full = $sms->compose($this->sample($text, $locale, $i), $own ?? $sms->universalRoute(), $i);
        $parts = SmsSegments::billable($full);
        return ['text' => $full, 'parts' => $parts, 'encoding' => SmsSegments::count($full)['encoding'], 'max_parts' => $this->limit($code, $locale, $i),
            'cost' => $own ? null : Money::format($sms->costOf($full))];
    }

    private function changed(): array
    {
        $id = Tenancy::current()?->id ?? throw new \App\Exceptions\TenantNotBoundException(SmsTemplate::class);
        return $this->changed[$id] ??= SmsTemplate::where('is_system', true)->get(['code', 'body'])->mapWithKeys(fn ($r) => [$r->code => $r->body ?? []])->all();
    }

    private function clean(array $body): array
    {
        $out = [];
        foreach ($body as $loc => $text) $out[$loc] = trim(str_replace("\r\n", "\n", (string) $text));
        return $out;
    }

    /** CPL.2: the text of a campaign - as an own text, with only the words this audience has @param string[] $words */
    public function checkOwn(string $locale, string $text, array $words): void
    {
        $this->check(null, $locale, $text);
        preg_match_all('/\{([^{}]*)\}/u', $text, $m);
        if ($no = array_diff($m[1], $words)) throw ValidationException::withMessages(["body.{$locale}" => __('sms_campaigns.word_not_here', ['word' => __('sms_templates.words.' . reset($no))])]);
    }

    /** unknown words, a brace left open, and a required word that is gone are refused */
    private function words(?string $code, string $loc, string $text): void
    {
        preg_match_all('/\{([^{}]*)\}/u', $text, $m);
        $unknown = array_diff($m[1], SmsTextCatalog::words($code));
        $rest = preg_replace('/\{[^{}]*\}/u', '', $text);
        if ($unknown || strpbrk($rest, '{}') !== false) {
            throw ValidationException::withMessages(["body.{$loc}" => __('sms_templates.unknown_word', ['word' => $unknown ? '{' . Str::limit((string) reset($unknown), 40) . '}' : '{ }'])]);
        }
        $gone = array_diff(SmsTextCatalog::required($code), $m[1]);
        if ($gone) throw ValidationException::withMessages(["body.{$loc}" => __('sms_templates.missing_word', ['words' => implode(', ', array_map(fn ($w) => '{' . $w . '}', $gone))])]);
    }

    private function check(?string $code, string $loc, string $text): void
    {
        $p = $this->preview($code, $loc, $text);
        if ($p['parts'] > $p['max_parts']) throw ValidationException::withMessages(["body.{$loc}" => __('sms_templates.too_long', ['parts' => $p['parts'], 'max' => $p['max_parts']])]);
    }

    private function maxParts(): int
    {
        return max(1, (int) ((Tenancy::current()->settings ?? [])['sms']['max_segments'] ?? 3));
    }

    /** the limit of the institution, but never less than the text of before needs */
    private function limit(?string $code, string $loc, Institution $i): int
    {
        if ($code === null) return $this->maxParts();
        $sms = app(SmsService::class);
        return max($this->maxParts(), SmsSegments::billable($sms->compose($this->sample(SmsTextCatalog::original($code, $loc), $loc, $i), $sms->ownRoute($i) ?? $sms->universalRoute(), $i)));
    }

    private function sample(string $text, string $locale, Institution $i): string
    {
        $map = ['{institution}' => $i->name, '{short_name}' => ($i->settings ?? [])['sms_short_name'] ?? Str::limit($i->name, 30, '')];
        foreach ((array) __('sms_templates.samples', [], $locale) as $word => $value) $map['{' . $word . '}'] = $value;
        return strtr($text, $map);
    }

    private function name(string $code, ?string $locale = null): string { return (string) __("sms_templates.names.{$code}", [], $locale); }

    private function labels(array $words): array
    {
        return array_map(fn ($w) => ['word' => $w, 'label' => (string) __("sms_templates.words.{$w}")], $words);
    }

    private function systemView(string $code, ?SmsTemplate $row): array
    {
        $body = [];
        foreach ($this->locales() as $loc) {
            $original = SmsTextCatalog::original($code, $loc);
            $body[$loc] = ['text' => $row?->body[$loc] ?? $original, 'original' => $original, 'changed' => isset($row?->body[$loc])];
        }
        return ['code' => $code, 'name' => $this->name($code), 'event' => SmsTextCatalog::event($code), 'body' => $body,
            'words' => $this->labels(SmsTextCatalog::words($code)), 'required' => SmsTextCatalog::required($code)];
    }

    private function ownView(SmsTemplate $r): array
    {
        return ['code' => $r->code, 'name' => $r->name, 'category' => $r->category, 'is_active' => $r->is_active, 'body' => (object) $r->body];
    }
}
