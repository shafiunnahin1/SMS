<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D383 (5) WIFI.3: the guides of the own attendance and of the router page tell about the browser of an iPhone. A text the Super Admin has
// edited is left alone; a missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    /** pages, then for each language: the line it goes after, and the new line */
    private const LINES = [
        [['teacher/my-attendance', 'staff/my-attendance', 'accountant/my-attendance'],
            ['"হাজিরা দিন" ও "চেক-আউট" বোতামও আছে; শুধু স্কুলের WiFi-তে কাজ করে।', 'iPhone হলে সাইটেই "ব্রাউজার দিয়ে হাজিরা" অংশে "রাজি, চালু করুন" চাপুন, তারপর স্কুলের WiFi-তে থেকে রোজ নিজে বোতাম চাপুন। অংশটি না দেখলে প্রতিষ্ঠান এটি চালু করেনি।'],
            ['There are also the buttons "Check in" and "Check out"; they work only on the school\'s Wi-Fi.', 'On an iPhone, press "I agree, start" under "Attendance by the browser" on the site, then press the button yourself every day on the school\'s Wi-Fi. If you do not see it, the institution has not switched it on.']],
        [['admin/settings/presence'],
            ['প্রথমে অবস্থা "পরীক্ষামূলক" রাখুন। কয়েক দিন "দিনের তালিকা"-য় ফল মিলিয়ে দেখুন, ঠিক থাকলে "চালু" করুন।', 'iPhone-এর জন্য "iPhone ও ব্রাউজার থেকেও হাজিরা নেওয়া হবে"-তে টিক দিন। তখন স্কুলের WiFi-তে সবসময় অন্তত একটি অনুমোদিত Android ফোন থাকতে হবে।'],
            ['Keep the state on "Trial" first. Compare the results in "Day list" for a few days, then set it to "On".', 'For iPhones tick "Take attendance from an iPhone or a browser too". At least one approved Android phone must then always be on the school\'s Wi-Fi.']],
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
