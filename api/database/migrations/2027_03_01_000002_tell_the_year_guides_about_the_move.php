<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D399 YR.1: the guides of the year-end and next-year pages tell who moves when the year starts. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const AFTER = ['steps_bn' => 'ধাপগুলো ক্রমে শেষ করুন; আগের ধাপ বাকি থাকলে সতর্কবার্তা দেখাবে।', 'steps_en' => 'Finish the steps in order; a warning shows while an earlier step is pending.'];
    private const LINE = ['steps_bn' => 'নতুন বছর শুরু হলে প্রমোশন পাওয়া সবাই নিজে থেকে নতুন শ্রেণিতে যায়; শাখা না থাকলে "পুরো শ্রেণি" তালিকায়। ওপরের ঘরে দেখুন কে গেছে, কে যায়নি ও কেন। "এখন কার্যকর করুন" দেখালে সংখ্যা মিলিয়ে একবার চাপুন।',
        'steps_en' => 'When the new year starts every promoted student moves into the new class by itself; without a section into the "Whole class" list. The box on top shows who moved, who did not and why. If "Apply now" shows, check the numbers and press it once.'];
    private const OLD = ['mistakes_bn' => 'শুধু নিশ্চিত ভর্তিরাই নতুন বছরে যায়।', 'mistakes_en' => 'Only confirmed places move to the new year.'];
    private const NEW = ['mistakes_bn' => 'প্রমোশন না দিলে পুরনো শিক্ষার্থী নতুন বছরে যায় না; ভর্তি-ফি বাকি থাকলে যায়, টাকা বকেয়া থাকে।', 'mistakes_en' => 'A student who is not promoted does not move to the new year; an unpaid admission fee does not hold anyone back, it stays a due.'];

    public function up(): void
    {
        $this->change('admin/academic/year-end', array_keys(self::LINE), function (string $column, array $lines) {
            if (in_array(self::LINE[$column], $lines, true)) return $lines;   // seeded with the new text already
            $at = array_search(self::AFTER[$column], $lines, true);
            array_splice($lines, $at === false ? count($lines) : $at + 1, 0, [self::LINE[$column]]);
            return $lines;
        });
        $this->change('admin/academic/next-year', array_keys(self::OLD), fn (string $column, array $lines) => array_map(fn ($l) => $l === self::OLD[$column] ? self::NEW[$column] : $l, $lines));
    }

    private function change(string $page, array $columns, \Closure $edit): void
    {
        $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
        if (!$g) return;
        $new = [];
        foreach ($columns as $c) {
            $text = implode("\n", $edit($c, explode("\n", (string) $g->$c)));
            if ($text !== $g->$c) $new[$c] = $text;
        }
        if ($new) DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
    }

    public function down(): void {}
};
