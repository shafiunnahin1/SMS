<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D374 (5) CPL.2: the guide of the SMS campaigns page said "not built yet". A text the Super Admin has edited is left alone; a missing one
// is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('page_guides')->where('page_key', 'admin/sms/campaigns')->whereNull('updated_by')->where('version', 1)->update([
            'steps_bn' => implode("\n", ['"নতুন ক্যাম্পেইন" চেপে কাকে পাঠাবেন তা বাছুন ও লেখা লিখুন।', '"প্রাপক ও খরচ দেখুন" চেপে সংখ্যা, অংশ, খরচ ও ব্যালেন্স মিলিয়ে নিন।', 'এখনই পাঠান, অথবা তারিখ ও সময় ঠিক করে দিন।', 'পাঠানোর পর একই পাতায় কতজনকে গেছে, কার যায়নি দেখুন।']),
            'steps_en' => implode("\n", ['Press "New campaign", choose who gets it and write the text.', 'Press "See recipients and cost" and check the number, parts, cost and balance.', 'Send it now, or set a date and time.', 'Afterwards the same page shows how many went and who did not get it.']),
            'mistakes_bn' => implode("\n", ['রাত ১০টা থেকে সকাল ৭টার মধ্যে SMS যায় না; সকাল ৭টায় যায়।', 'ওয়ালেটে টাকা কম থাকলে পাঠানো যায় না, আগে রিচার্জ করুন।']),
            'mistakes_en' => implode("\n", ['No SMS goes between 10 pm and 7 am; it goes at 7 am.', 'With too little in the wallet it cannot be sent; recharge first.']),
            'version' => 2, 'updated_at' => now(),
        ]);
    }

    public function down(): void {}
};
