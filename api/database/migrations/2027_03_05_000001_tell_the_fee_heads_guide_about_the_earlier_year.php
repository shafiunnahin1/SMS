<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D399 YR.3: the guide of the fee heads page tells of the unpaid fees of an earlier academic year. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const PAGES = [
        'admin/fees/categories' => [
            'title_bn' => 'ফি-র খাত',
            'title_en' => 'Fee heads',
            'steps_bn' => ['কী কাজে: কোন কোন ফি নেওয়া হবে (মাসিক বেতন, পরীক্ষা ফি…) আর কত টাকা, তা ঠিক করা। এখান থেকেই বকেয়া তৈরি হয়।', '"নতুন ফি-র খাত" চাপুন।', 'নাম, অঙ্ক, কত দিন পরপর (মাসিক, বাৎসরিক, একবার) ও কোন শ্রেণিতে প্রযোজ্য তা দিন।', 'ভর্তি এই ফি দিলে সম্পূর্ণ হবে এমন খাতে "ভর্তি সম্পূর্ণ করে" টিক দিন।', 'অঙ্ক বদলালে শুধু বাকি বকেয়ায় নতুন অঙ্ক বসে; আগের রসিদ বদলায় না।', 'SSC/HSC পরীক্ষার্থীর মাসিক বেতন তাদের শিক্ষাবর্ষের পরে আর জমে না। বছরের ফি, পরিবহন, হোস্টেল বা মেসের ফি নিতে চাইলে নিচের "SSC/HSC পরীক্ষার্থীদের কাছ থেকে নেওয়া হবে" অংশে সেটি চালু করুন (শুধু অ্যাডমিন)।', 'আগের শিক্ষাবর্ষের বাকি ফি তালিকায় রাখতে চাইলে নিচের "আগের শিক্ষাবর্ষের বাকি ফি" অংশে নাম ও মোট টাকা দেখে বছরটি চালু করুন (শুধু অ্যাডমিন)। আদায় বা মওকুফ না হওয়া পর্যন্ত থাকবে; কোনো রসিদ বদলায় না।', 'প্রিন্ট: পাতার ওপরের "প্রিন্ট" চাপলে শুধু এই পাতা ছাপা হয়। "PDF" বা "JPG" চাপলে A4 মাপের ফাইল নামে, ওপরে প্রতিষ্ঠানের নাম, পাতার নাম আর তারিখ থাকে। "শেয়ার" চাপলে ফোন থেকে WhatsApp বা অন্য অ্যাপে PDF পাঠানো যায়। আগে খোঁজ, তারিখ বা ফিল্টার ঠিক করে নিন: পর্দায় যা দেখা যায়, কাগজে শুধু সেটুকুই আসে।'],
            'steps_en' => ['What for: setting which fees are charged (monthly fee, exam fee…) and how much. Dues are made from these.', 'Press "New fee head".', 'Give the name, amount, how often (monthly, yearly, once) and the classes it applies to.', 'Tick "Completes admission" for a fee that completes the admission.', 'A new amount applies only to unpaid dues; earlier receipts stay.', 'The monthly fee of SSC / HSC examinees stops after their academic year. To charge them the yearly, transport, hostel or mess fee, switch it on under "Taken from SSC / HSC examinees" below (admin only).', 'To keep the unpaid fees of an earlier academic year in the list, look at the names and the total under "Unpaid fees of an earlier academic year" below and switch the year on (admin only). They stay until paid or waived; no receipt changes.', 'Print: "Print" on top prints only this page. "PDF" or "JPG" downloads an A4 file with the institution name, page title and date on top. "Share" sends the PDF from a phone to WhatsApp or another app. Set the search, dates or filters first: only what the screen shows goes on paper.'],
            'mistakes_bn' => ['আদায় শুরুর পরে "কত দিন পরপর" বদলাতে চাওয়া।', 'ভুল শ্রেণিতে খাত দেওয়া।', 'মাসিক ফিতে "ভর্তি সম্পূর্ণ করে" দেওয়া; এটি শুধু একবার বা বাৎসরিক ফির জন্য।'],
            'mistakes_en' => ['Trying to change "how often" after money was collected.', 'Applying the head to the wrong classes.', 'Using "Completes admission" on a monthly fee; it is for one-time or yearly fees.'],
        ],
    ];

    public function up(): void
    {
        foreach (self::PAGES as $page => $text) {
            $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
            $text = array_map(fn ($v) => is_array($v) ? implode("\n", $v) : $v, $text);
            if (!$g || !array_diff_assoc($text, (array) $g)) continue;
            DB::table('page_guides')->where('id', $g->id)->update($text + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
