<?php

namespace Database\Seeders;

use App\Models\PageGuide;
use Illuminate\Database\Seeder;

// D350 GDE.2: the first page guide texts (database/seeders/data/page-guides.json). Fills ONLY pages that have no text yet:
// a text the Super Admin wrote or edited is never overwritten. Safe to run again (the live deploy runs it every time).
class PageGuideSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::texts() as $key => $g) {
            if (PageGuide::where('page_key', $key)->exists()) continue;
            PageGuide::create(['page_key' => $key, 'version' => 1, 'updated_by' => null]
                + array_map(fn ($v) => is_array($v) ? implode("\n", $v) : $v, $g));
        }
    }

    /** page_key => title_bn, title_en, steps_bn, steps_en, mistakes_bn, mistakes_en (arrays: one line each) */
    public static function texts(): array
    {
        $all = json_decode(file_get_contents(__DIR__ . '/data/page-guides.json'), true, 512, JSON_THROW_ON_ERROR);
        return array_filter($all, fn ($k) => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
    }
}
