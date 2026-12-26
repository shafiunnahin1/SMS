<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D377 (3) DUE.2: the guide of the page now tells about the automatic reminders. A text the Super Admin has edited is left alone; a missing one
// is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const BN = ['শুধু অ্যাডমিন: "স্বয়ংক্রিয় রিমাইন্ডার"-এ মাসের এক বা দুই দিন ও সময় ঠিক করে চালু করলে নিজে থেকেই যাবে। SMS-এর সুইচ আলাদা।', 'তালিকায় টিক দিয়ে কাউকে স্বয়ংক্রিয় রিমাইন্ডারে বেছে রাখা বা বাদ দেওয়া যায়।'];
    private const EN = ['The admin only: in "Automatic reminders" set one or two days of the month and the hour and switch it on; it then goes by itself. SMS has its own switch.', 'Tick students in the list to choose them for the automatic reminders or to leave them out.'];

    public function up(): void
    {
        $guide = DB::table('page_guides')->where('page_key', 'admin/fees/reminders')->whereNull('updated_by')->where('version', 1)->first();
        if (!$guide) return;
        DB::table('page_guides')->where('id', $guide->id)->update(['steps_bn' => $guide->steps_bn . "\n" . implode("\n", self::BN), 'steps_en' => $guide->steps_en . "\n" . implode("\n", self::EN),
            'version' => 2, 'updated_at' => now()]);
    }

    public function down(): void {}
};
