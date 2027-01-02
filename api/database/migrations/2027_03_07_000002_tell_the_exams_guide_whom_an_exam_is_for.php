<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D397 (2), D398 BRD.2: the guide of the exams page tells whom an exam is for. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const PAGES = [
        'admin/exams' => [
            'title_bn' => 'পরীক্ষা',
            'title_en' => 'Exams',
            'steps_bn' => ['কী কাজে: পরীক্ষা (যেমন অর্ধবার্ষিক) তৈরি, বিষয় ও পূর্ণমান ঠিক করা, আর নম্বর তোলা।', 'সাময়িকের জন্য পরীক্ষা-গ্রুপ বানান (যেমন অর্ধবার্ষিক)।', 'শ্রেণি ও বিষয় পূর্ণমানসহ যোগ করুন।', 'স্কুল-কলেজে নতুন পরীক্ষা কাদের তা বাছুন: এ বছরের শিক্ষার্থী, নাকি SSC/HSC পরীক্ষার্থী। নম্বর, প্রবেশপত্র, আসন ও মেধাতালিকায় শুধু তারাই আসে। আগের পরীক্ষার ব্যাচ জানা না থাকলে পাতার ওপরে "ব্যাচ ঠিক করুন" দেখায় (শুধু অ্যাডমিন)।', 'প্রতিটি বিষয়ের নম্বর দেওয়া খুলুন।', 'প্রিন্ট: পাতার ওপরের "প্রিন্ট" চাপলে শুধু এই পাতা ছাপা হয়। "PDF" বা "JPG" চাপলে A4 মাপের ফাইল নামে, ওপরে প্রতিষ্ঠানের নাম, পাতার নাম আর তারিখ থাকে। "শেয়ার" চাপলে ফোন থেকে WhatsApp বা অন্য অ্যাপে PDF পাঠানো যায়। আগে খোঁজ, তারিখ বা ফিল্টার ঠিক করে নিন: পর্দায় যা দেখা যায়, কাগজে শুধু সেটুকুই আসে।'],
            'steps_en' => ['What for: creating exams (such as half-yearly), setting subjects and full marks, and entering marks.', 'Make an exam group for the term (for example Half-yearly).', 'Add the classes and subjects with full marks.', 'In a school or college choose whom a new exam is for: this year\'s students or the SSC/HSC examinees. Marks, admit cards, seats and the merit list hold only them. When the batch of an earlier exam is not known, "Set the batch" shows on top (admin only).', 'Open marks entry for each subject.', 'Print: "Print" on top prints only this page. "PDF" or "JPG" downloads an A4 file with the institution name, page title and date on top. "Share" sends the PDF from a phone to WhatsApp or another app. Set the search, dates or filters first: only what the screen shows goes on paper.'],
            'mistakes_bn' => ['পূর্ণমান ভুল - নম্বর দেওয়ার আগেই ঠিক করুন।', 'কোনো বিষয় বাদ পড়েছে - আগে বিষয় পাতায় যোগ করুন।'],
            'mistakes_en' => ['Full marks wrong - fix them before marks are entered.', 'A subject missing from a class - add it under subjects first.'],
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
