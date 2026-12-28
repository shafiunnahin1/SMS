<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D383 (4) WIFI.2: the guide of the own attendance page now tells about attendance by the phone. A text the Super Admin has edited is left
// alone; a missing one is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const BN = ['অ্যাপের ভেতরে "ফোন দিয়ে হাজিরা" অংশে লেখা পড়ে "রাজি, চালু করুন" চাপুন, তারপর "লোকেশন চালু করুন" চেপে "Allow all the time" দিন। এরপর স্কুলের WiFi-তে যুক্ত হলে হাজিরা নিজে থেকে বসে।', '"হাজিরা দিন" ও "চেক-আউট" বোতামও আছে; শুধু স্কুলের WiFi-তে কাজ করে।', 'ফোন দিয়ে হাজিরা দিতে না চাইলে "আমি হাতে হাজিরা দিই"-তে টিক দিন।'];
    private const EN = ['In the app, read "Attendance by phone", press "I agree, start", then "Turn on location" and choose "Allow all the time". After that attendance is entered by itself on the school\'s Wi-Fi.', 'There are also the buttons "Check in" and "Check out"; they work only on the school\'s Wi-Fi.', 'If you do not want to use the phone, tick "I give attendance by hand".'];

    public function up(): void
    {
        foreach (DB::table('page_guides')->whereIn('page_key', ['teacher/my-attendance', 'staff/my-attendance', 'accountant/my-attendance'])->whereNull('updated_by')->where('version', 1)->get() as $guide) {
            if (str_contains($guide->steps_bn, self::BN[0])) continue;   // seeded with the new text already
            DB::table('page_guides')->where('id', $guide->id)->update(['steps_bn' => $guide->steps_bn . "\n" . implode("\n", self::BN), 'steps_en' => $guide->steps_en . "\n" . implode("\n", self::EN),
                'version' => 2, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
