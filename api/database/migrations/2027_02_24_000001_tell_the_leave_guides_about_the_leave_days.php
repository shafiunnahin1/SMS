<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D393 (1) LVF.1: the guides of the two leave pages tell of the leave days. A text the Super Admin has edited is left alone.
// down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'teacher/leave' => [
            'steps_bn' => [['"ছুটির আবেদন" চাপুন।', 'ওপরের ছকে এ বছর কোন ধরনের ছুটি কত দিন প্রাপ্য, কত ভোগ করেছেন আর কত বাকি তা দেখুন। তারপর "ছুটির আবেদন" চাপুন।']],
            'steps_en' => [['Press "Ask for leave".', 'The table on top shows for each type how many days you are allowed this year, have used and have left. Then press "Ask for leave".']],
        ],
        'admin/hr/leave' => [
            'steps_bn' => [['তালিকায় "অনুমোদন" বা "প্রত্যাখ্যান" চাপুন।', 'তালিকায় "ছুটির হিসাব" চেপে দেখুন কার কত দিন প্রাপ্য, ভোগকৃত ও অবশিষ্ট; তারপর "অনুমোদন" বা "প্রত্যাখ্যান" চাপুন।']],
            'steps_en' => [['Press "Approve" or "Reject" in the list.', 'Press "Leave days" in the list to see how many days the person is allowed, has used and has left; then press "Approve" or "Reject".']],
        ],
    ];

    public function up(): void
    {
        foreach (self::LINES as $page => $texts) {
            $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
            if (!$g || str_contains($g->steps_en, $texts['steps_en'][0][1])) continue;   // no guide yet, or seeded with the new text already
            $new = [];
            foreach ($texts as $column => $pairs) $new[$column] = str_replace(array_column($pairs, 0), array_column($pairs, 1), $g->$column);
            if ($new == array_intersect_key((array) $g, $new)) continue;
            DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
