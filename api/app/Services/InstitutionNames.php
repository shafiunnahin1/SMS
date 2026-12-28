<?php

namespace App\Services;

use App\Models\{AuditLog, Exam, Institution};
use App\Support\Tenancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * CONT.1 (owner, 2026-12-27): the one place an institution's name is read and changed. The main (Bangla) name is institutions.name; the
 * English and Arabic ones are settings.name_en / settings.name_ar. settings.name_alt stays what documents print beside the main name
 * (D214 MAD.3): the English or the Arabic name, after settings.alt_name_locale.
 *
 * A paper issued earlier keeps the name it was issued with: every change leaves the old names, the moment, and the exams whose result or
 * admit card was already out in settings.name_history (never sent to a page).
 */
class InstitutionNames
{
    /** @return array{name: string, name_en: ?string, name_ar: ?string} */
    public function current(Institution $i): array
    {
        $s = $i->settings ?? [];
        $as = fn (string $l) => self::text($s["name_{$l}"] ?? null) ?? (($s['alt_name_locale'] ?? null) === $l ? self::text($s['name_alt'] ?? null) : null);
        return ['name' => (string) $i->name, 'name_en' => $as('en'), 'name_ar' => $as('ar')];
    }

    /** the changes $in would really make: [field => new value] */
    public function changes(Institution $i, array $in): array
    {
        $now = $this->current($i);
        $out = [];
        foreach ($now as $k => $v) if (array_key_exists($k, $in) && self::text($in[$k]) !== self::text($v)) $out[$k] = self::text($in[$k]);
        return $out;
    }

    /** Save new names and / or the language of the second name; history, log and caches included. Nothing changed: nothing written. */
    public function save(Institution $i, array $in): Institution
    {
        $saved = DB::transaction(function () use ($i, $in) {
            $i = Institution::whereKey($i->id)->lockForUpdate()->firstOrFail();
            $old = $this->current($i);
            $changed = $this->changes($i, $in);
            $s = $i->settings ?? [];
            $locale = array_key_exists('alt_name_locale', $in) ? $in['alt_name_locale'] : ($s['alt_name_locale'] ?? null);
            if (!$changed && $locale === ($s['alt_name_locale'] ?? null)) return $i;

            $new = array_merge($old, $changed);
            if ($changed) $s['name_history'] = [...($s['name_history'] ?? []), $this->past($i, $s)];
            $s['name_en'] = $new['name_en'];
            $s['name_ar'] = $new['name_ar'];
            $s['alt_name_locale'] = $locale;
            $s['name_alt'] = $locale ? $new["name_{$locale}"] : null;
            if ($changed) $s = $this->renameInTexts($s, $old, $new, $touched);
            $i->forceFill(['name' => $new['name'], 'settings' => $s])->save();
            if ($changed) AuditLog::record('institution.renamed', $i, ['old' => array_intersect_key($old, $changed), 'new' => $changed] + ($touched ? ['website_texts' => $touched] : []));
            return $i;
        });
        app(ThemeService::class)->flush($saved);   // bootstrap, theme and the public site
        return $saved;
    }

    /** The names on a paper issued at $at (null: a new paper) @return array{name: string, alt: ?string}|null null = today's names */
    public function on(Institution $i, ?CarbonInterface $at): ?array
    {
        if (!$at) return null;
        foreach (($i->settings ?? [])['name_history'] ?? [] as $h) if ($at->getTimestamp() < (int) $h['until']) return ['name' => $h['name'], 'alt' => $h['alt'] ?? null];
        return null;
    }

    /** The names on an exam's result papers ('results') or admit cards ('admit'): those of the time they first came out */
    public function onExam(Institution $i, Exam $exam, string $what): ?array
    {
        $out = $what === 'results' ? $exam->status === 'published' : (bool) $exam->admit_card_available;
        if (!$out) return null;
        foreach (($i->settings ?? [])['name_history'] ?? [] as $h) if (in_array((int) $exam->id, $h[$what] ?? [], true)) return ['name' => $h['name'], 'alt' => $h['alt'] ?? null];
        return null;
    }

    /** The last changes, for the admin's settings page: who, when, from what to what */
    public function log(Institution $i, int $limit = 10): array
    {
        return AuditLog::with('user:id,name')->where('institution_id', $i->id)->where('action', 'institution.renamed')->orderByDesc('id')->limit($limit)->get()
            ->map(fn ($l) => ['id' => $l->id, 'at' => $l->created_at?->toIso8601String(), 'by' => $l->user?->name, 'old' => $l->new_data['old'] ?? [], 'new' => $l->new_data['new'] ?? []])->all();
    }

    private function past(Institution $i, array $s): array
    {
        $ids = fn ($q) => $q->pluck('id')->map(fn ($id) => (int) $id)->all();
        return Tenancy::as($i, fn () => ['name' => $i->name, 'alt' => ($s['alt_name_locale'] ?? null) ? self::text($s['name_alt'] ?? null) : null, 'until' => now()->getTimestamp(),
            'results' => $ids(Exam::where('status', 'published')), 'admit' => $ids(Exam::where('admit_card_available', true))]);
    }

    /** the institution's own website texts that spell out the old name get the new one; every other word of them stays */
    private function renameInTexts(array $s, array $old, array $new, ?array &$touched): array
    {
        $touched = [];
        $pairs = [];
        foreach (['name', 'name_en'] as $k) if ($old[$k] && $new[$k] && $old[$k] !== $new[$k]) $pairs[$old[$k]] = $new[$k];
        if (!$pairs || !is_array($s['public_site'] ?? null)) return $s;
        $swap = function ($text) use ($pairs) {
            if (!is_string($text)) return $text;
            foreach ($pairs as $from => $to) if (!str_contains($text, $to)) $text = str_replace($from, $to, $text);
            return $text;
        };
        $site = $s['public_site'];
        foreach (['headline', 'tagline', 'about', 'admission_message', 'seo', 'faq'] as $k) {
            if (!isset($site[$k])) continue;
            $value = $site[$k];
            if (is_array($value)) array_walk_recursive($value, function (&$v) use ($swap) { $v = $swap($v); });
            else $value = $swap($value);
            if ($value !== $site[$k]) { $site[$k] = $value; $touched[] = $k; }
        }
        $s['public_site'] = $site;
        return $s;
    }

    private static function text($v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        return $v === '' ? null : $v;
    }
}
