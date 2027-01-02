<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D386 (4) WAKE.1: the guide of the SMS and push settings tells about the morning alarm. A text the Super Admin has edited is left alone;
// a missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const LINE = ['bn' => '"সকালের অ্যালার্ম" অংশে সবার ফোনে অ্যালার্ম চালু বা বন্ধ করুন; শুরুর সময় ও ছুটি একাডেমিক ক্যালেন্ডার থেকে আসে।', 'en' => 'Under "Morning alarm" turn the alarm on or off for everybody\'s phone; the start times and holidays come from the academic calendar.'];

    private const APP = ['bn' => ['স্কুলে বসে IPS Live অ্যাপে', 'স্কুলে বসে প্রতিষ্ঠানের অ্যাপে'], 'en' => ['in the IPS Live app, press', "in your institution's app, press"]];

    public function up(): void
    {
        // IPS Live is the app of one school only: the guide of the router page names no app
        if ($p = DB::table('page_guides')->where('page_key', 'admin/settings/presence')->whereNull('updated_by')->first()) {
            $new = ['steps_bn' => str_replace(...[...self::APP['bn'], $p->steps_bn]), 'steps_en' => str_replace(...[...self::APP['en'], $p->steps_en])];
            if ($new['steps_bn'] !== $p->steps_bn || $new['steps_en'] !== $p->steps_en) DB::table('page_guides')->where('id', $p->id)->update($new + ['version' => $p->version + 1, 'updated_at' => now()]);
        }

        $g = DB::table('page_guides')->where('page_key', 'admin/settings/sms')->whereNull('updated_by')->first();
        if (!$g || str_contains($g->steps_en, self::LINE['en'])) return;
        $new = [];
        foreach (['bn', 'en'] as $l) {
            $lines = explode("\n", $g->{"steps_{$l}"});
            array_splice($lines, max(count($lines) - 1, 0), 0, [self::LINE[$l]]);   // before the line about printing
            $new["steps_{$l}"] = implode("\n", $lines);
        }
        DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
    }

    public function down(): void {}
};
