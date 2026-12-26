<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D374 (4) CPL.1: the guide of the SMS templates page said "not built yet". A text the Super Admin has edited is left alone; a missing one
// is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('page_guides')->where('page_key', 'admin/sms/templates')->whereNull('updated_by')->where('version', 1)->update([
            'steps_bn' => implode("\n", ['তালিকা থেকে একটি SMS বেছে নিন, লেখা বদলান; নিচে নমুনা, অংশ ও খরচ দেখা যাবে।', 'শব্দের বোতামে চাপলে নাম, তারিখ বা টাকার জায়গা লেখায় বসে; * চিহ্নেরগুলো রাখতেই হবে।', '"নতুন টেমপ্লেট" দিয়ে নিজের লেখা বার্তা জমা রাখুন।']),
            'steps_en' => implode("\n", ['Choose an SMS from the list and change its text; the sample, the parts and the price stand below.', 'A word button puts the place of a name, date or amount in the text; those marked * must stay.', 'Keep a message of your own with "New template".']),
            'mistakes_bn' => implode("\n", ['লম্বা বাংলা লেখায় অংশ বাড়ে, তাই খরচও বাড়ে।', 'ভুল হলে "আগের লেখায় ফিরুন" চাপুন।']),
            'mistakes_en' => implode("\n", ['A long Bangla text takes more parts and costs more.', 'If it went wrong press "Back to the text of before".']),
            'version' => 2, 'updated_at' => now(),
        ]);
    }

    public function down(): void {}
};
