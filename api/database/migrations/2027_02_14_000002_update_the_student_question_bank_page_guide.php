<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D387 QBL.2: the guide of the student's question bank tells about the reading time of a list. A text the Super Admin has edited is left alone; a
// missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    /** pages, then for each language: the line it goes after, and the new line */
    private const LINES = [
        [['student/question-bank'],
            ['"তালিকায় রাখুন" চেপে প্রশ্ন পছন্দের তালিকায় বা নিজের নামে বানানো তালিকায় রাখুন। পড়া শেষে "পড়া হয়েছে" চিহ্ন দিন; পুরো তালিকায় একসাথেও দেওয়া যায়।', 'তালিকা বেছে "পড়ার সময়" চেপে একবারের বা সপ্তাহের বাছাই করা দিনের সময় দিন। সময় হলে ঘণ্টায় ও ফোনে নোটিফিকেশন যাবে; সব প্রশ্ন পড়া থাকলে যাবে না।'],
            ['Press "Keep in a list" to keep a question in your favourites or in a list you name yourself. Mark a question as read when you are done; a whole list can be marked at once.', 'Choose a list and press "Reading time" to set a time once or on chosen weekdays. The bell and your phone tell you when it comes, unless every question is read.']],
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
