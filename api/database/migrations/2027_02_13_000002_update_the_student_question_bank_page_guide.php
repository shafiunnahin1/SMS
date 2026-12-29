<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D387 QBL.1: the guide of the student's question bank tells about the own lists and the read marks. A text the Super Admin has edited is left alone; a
// missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    /** pages, then for each language: the line it goes after, and the new line */
    private const LINES = [
        [['student/question-bank'],
            ['না-কেনা অংশ ওয়ালেট থেকে কিনুন; মেয়াদ দেখায়।', '"তালিকায় রাখুন" চেপে প্রশ্ন পছন্দের তালিকায় বা নিজের নামে বানানো তালিকায় রাখুন। পড়া শেষে "পড়া হয়েছে" চিহ্ন দিন; পুরো তালিকায় একসাথেও দেওয়া যায়।'],
            ['Buy what is not bought from the wallet; the validity shows.', 'Press "Keep in a list" to keep a question in your favourites or in a list you name yourself. Mark a question as read when you are done; a whole list can be marked at once.']],
    ];

    public function up(): void
    {
        foreach (self::LINES as [$pages, $bn, $en]) {
            foreach (DB::table('page_guides')->whereIn('page_key', $pages)->whereNull('updated_by')->get() as $g) {
                if (str_contains($g->steps_en, $en[1])) continue;   // seeded with the new text already
                DB::table('page_guides')->where('id', $g->id)->update(['steps_bn' => $this->with($g->steps_bn, $bn), 'steps_en' => $this->with($g->steps_en, $en), 'version' => $g->version + 1, 'updated_at' => now()]);
            }
        }
    }

    private function with(string $steps, array $line): string
    {
        $lines = explode("\n", $steps);
        $at = array_search($line[0], $lines, true);
        array_splice($lines, $at === false ? count($lines) : $at + 1, 0, [$line[1]]);
        return implode("\n", $lines);
    }

    public function down(): void {}
};
