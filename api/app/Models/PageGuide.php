<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// D350 GDE.2: a menu page's guide text - one platform-wide set (no institution_id, like PlatformSetting; AGENTS.md rule 8
// exception list). Steps and mistakes are stored one item per line, in Bangla and English. Only the Super Admin edits it.
class PageGuide extends Model
{
    protected $fillable = ['page_key', 'title_bn', 'title_en', 'steps_bn', 'steps_en', 'mistakes_bn', 'mistakes_en', 'version', 'updated_by'];
    protected $casts = ['version' => 'integer'];

    public function updater() { return $this->belongsTo(User::class, 'updated_by'); }

    /** the lines of one text, blank lines dropped */
    public static function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text)), fn ($l) => $l !== ''));
    }

    /** the guide in one language (bn or en) */
    public function inLanguage(string $lang): array
    {
        $l = $lang === 'en' ? 'en' : 'bn';
        return ['page_key' => $this->page_key, 'title' => $this->{"title_$l"}, 'steps' => self::lines($this->{"steps_$l"}),
            'mistakes' => self::lines($this->{"mistakes_$l"}), 'version' => (string) $this->version];
    }
}
