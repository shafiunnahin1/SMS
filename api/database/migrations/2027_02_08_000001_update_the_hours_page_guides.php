<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D386 (2) HRS.2: the guides of the academic calendar and of the router page tell about the hours. A text the Super Admin has edited is
// left alone; a missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const CALENDAR = ['bn' => '"সময়সূচি" ট্যাবে নিয়মিত শুরু ও শেষের সময় দিন। শীত বা রমজানের জন্য নাম ও তারিখসহ বিশেষ সময়সূচি যোগ করুন; তারিখ এলে নিজে থেকে চালু হয়, শেষ হলে নিয়মিত সময় ফেরে।', 'en' => 'In the Hours tab set the regular start and end times. For winter or Ramadan add special hours with a name and dates; they start by themselves and the regular hours come back afterwards.'];
    private const ROUTER = ['bn' => ['শুরুর সময় দিন। সাপ্তাহিক ছুটির দিন একাডেমিক ক্যালেন্ডারে দিতে হয়।', 'শুরুর সময় ও সাপ্তাহিক ছুটির দিন একাডেমিক ক্যালেন্ডারে দিন।'], 'en' => ['Set the start times. The weekly holiday is set in the academic calendar.', 'Set the start times and the weekly holiday in the academic calendar.']];

    public function up(): void
    {
        foreach (DB::table('page_guides')->whereIn('page_key', ['admin/academic/calendar', 'admin/settings/presence'])->whereNull('updated_by')->get() as $g) {
            $new = [];
            foreach (['bn', 'en'] as $l) {
                $text = $g->{"steps_{$l}"};
                if ($g->page_key === 'admin/settings/presence') $new["steps_{$l}"] = str_replace(self::ROUTER[$l][0], self::ROUTER[$l][1], $text);
                elseif (!str_contains($text, self::CALENDAR[$l])) {
                    $lines = explode("\n", $text);
                    array_splice($lines, 3, 0, [self::CALENDAR[$l]]);
                    $new["steps_{$l}"] = implode("\n", $lines);
                }
            }
            if (array_filter($new, fn ($v, $k) => $v !== $g->$k, ARRAY_FILTER_USE_BOTH)) DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
