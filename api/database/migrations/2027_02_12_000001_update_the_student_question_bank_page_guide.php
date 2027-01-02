<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D382 QBSRC.2: the guide of the student's question bank tells about the choice by source. A text the Super Admin has edited is left alone; a
// missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    /** pages, then for each language: the line it goes after, and the new line */
    private const LINES = [
        [['student/question-bank'],
            ['বিষয়, অধ্যায় ও টপিক বেছে নিন।', '"উৎস" থেকে বোর্ড বা পরীক্ষার নাম বাছলে শুধু সেই উৎসের প্রশ্ন দেখায়। প্রতিটি প্রশ্নের নিচে তার উৎস লেখা থাকে।'],
            ['Pick the subject, chapter and topic.', 'Pick a board or an exam under "Source" to see only its questions. The source is written under each question.']],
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
