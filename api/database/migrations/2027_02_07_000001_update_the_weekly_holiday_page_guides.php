<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D386 (1) HRS.1: the guides of the academic calendar and of the router page say where the weekly holiday is entered now. A text the Super
// Admin has edited is left alone; a missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const CALENDAR = ['bn' => 'ছুটি ট্যাবের ওপরে সাপ্তাহিক ছুটির দিনে টিক দিয়ে সংরক্ষণ করুন; এটি শিক্ষার্থী, শিক্ষক ও কর্মচারী সবার জন্য।', 'en' => 'On top of the Holidays tab tick the weekly holiday and save; it is for students, teachers and staff alike.'];
    private const ROUTER = ['bn' => ['সাপ্তাহিক ছুটির দিন ও শুরুর সময় দিন।', 'শুরুর সময় দিন। সাপ্তাহিক ছুটির দিন একাডেমিক ক্যালেন্ডারে দিতে হয়।'], 'en' => ['Set the weekly holidays and the start times.', 'Set the start times. The weekly holiday is set in the academic calendar.']];

    public function up(): void
    {
        foreach (DB::table('page_guides')->whereIn('page_key', ['admin/academic/calendar', 'admin/settings/presence'])->whereNull('updated_by')->get() as $g) {
            $new = [];
            foreach (['bn', 'en'] as $l) {
                $text = $g->{"steps_{$l}"};
                if ($g->page_key === 'admin/settings/presence') $new["steps_{$l}"] = str_replace(self::ROUTER[$l][0], self::ROUTER[$l][1], $text);
                elseif (!str_contains($text, self::CALENDAR[$l])) {
                    $lines = explode("\n", $text);
                    array_splice($lines, 2, 0, [self::CALENDAR[$l]]);
                    $new["steps_{$l}"] = implode("\n", $lines);
                }
            }
            if (array_filter($new, fn ($v, $k) => $v !== $g->$k, ARRAY_FILTER_USE_BOTH)) DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
