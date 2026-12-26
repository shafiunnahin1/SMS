<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D374 (6) CPL.3: the guide of the emergency message page said "not built yet". A text the Super Admin has edited is left alone; a missing one
// is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('page_guides')->where('page_key', 'admin/sms/emergency')->whereNull('updated_by')->where('version', 1)->update([
            'steps_bn' => implode("\n", ['কাকে পাঠাবেন বাছুন, তারপর লেখা লিখুন বা টেমপ্লেট নিন।', '"প্রাপক ও খরচ দেখুন" চেপে সংখ্যা ও খরচ দেখুন।', '"জরুরি" শব্দটি লিখে "এখনই পাঠান" চাপুন।', 'বিপদ কেটে গেলে বার্তাটি খুলে "সব ঠিক আছে" জানান।']),
            'steps_en' => implode("\n", ['Choose who gets it, then write the text or take a template.', 'Press "See recipients and cost" and check the number and the cost.', 'Type the word EMERGENCY and press "Send now".', 'When the danger is over, open the message and tell them all is well.']),
            'mistakes_bn' => implode("\n", ['সাধারণ খবরের জন্য ব্যবহার করা; এটি রাতেও যায় এবং SMS বন্ধ রাখা অভিভাবকও পান।', 'ওয়ালেটে টাকা কম থাকলে সবাই SMS পান না; কার যায়নি তা রিপোর্টে দেখুন।']),
            'mistakes_en' => implode("\n", ['Using it for ordinary news; it goes at night too, and to guardians who switched SMS off.', 'With too little in the wallet not everybody gets the SMS; the report shows who did not.']),
            'version' => 2, 'updated_at' => now(),
        ]);
    }

    public function down(): void {}
};
