<?php

namespace App\Services;

use App\Models\{AuditLog, InstitutionLegalText, User};
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D379 LGL.1: the privacy policy and the terms of service the institution's admin writes in the general settings. "Save" keeps a draft for
// the admin alone; "Publish" puts it on the institution's /privacy or /terms page. Plain text; the page itself draws headings and lists.
class LegalTexts
{
    public const DOCS = ['privacy', 'terms'];
    public const LOCALES = ['bn', 'en'];

    /** both documents for the admin's page */
    public function forAdmin(): array
    {
        $rows = InstitutionLegalText::with('publisher:id,name')->get()->keyBy(fn ($r) => "{$r->doc}.{$r->locale}");
        $out = [];
        foreach (self::DOCS as $doc) {
            $main = $rows->get("{$doc}.bn");
            foreach (self::LOCALES as $l) $out[$doc][$l] = $rows->get("{$doc}.{$l}")?->draft;
            $out[$doc] += ['published_at' => $main?->published_at?->toIso8601String(), 'published_by' => $main?->publisher?->name,
                'changed' => collect(self::LOCALES)->contains(fn ($l) => ($r = $rows->get("{$doc}.{$l}")) && $r->draft !== $r->published)];
        }
        return $out;
    }

    public function save(string $doc, array $texts, User $by, bool $publish = false): void
    {
        DB::transaction(function () use ($doc, $texts, $by, $publish) {
            foreach (self::LOCALES as $l) {
                $text = self::clean($texts[$l] ?? null);
                $set = ['draft' => $text] + ($publish ? ['published' => $text, 'published_at' => now(), 'published_by' => $by->id] : []);
                InstitutionLegalText::updateOrCreate(['institution_id' => Tenancy::current()->id, 'doc' => $doc, 'locale' => $l], $set);
            }
            // who published what and when - never the text (D379 (3))
            if ($publish) AuditLog::record('legal_text.published', Tenancy::current(), ['doc' => $doc]);
        });
    }

    /** the published text a visitor reads; the Bangla one when the English is empty; null before the first publish */
    public function published(string $doc, string $locale): ?array
    {
        $rows = InstitutionLegalText::where('doc', $doc)->whereNotNull('published')->get()->keyBy('locale');
        $r = $rows->get($locale) ?? $rows->get('bn');
        return $r ? ['text' => $r->published, 'locale' => $r->locale, 'published_at' => $r->published_at?->toIso8601String()] : null;
    }

    /** new lines made one kind, no control characters, no marker lines of the platform's own file */
    public static function clean(?string $text): ?string
    {
        $text = preg_replace('/[^\P{C}\n\t\x{200C}\x{200D}]/u', '', str_replace(["\r\n", "\r"], "\n", (string) $text));
        $text = trim(preg_replace('/^<!--.*-->[ \t]*\n?/m', '', $text));
        return $text === '' ? null : $text;
    }
}
