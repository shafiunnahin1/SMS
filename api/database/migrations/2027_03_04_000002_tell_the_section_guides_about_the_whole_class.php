<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D399 YR.2: the guide of the sections page tells of the whole class and the new ways to divide it. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const PAGES = [
        'admin/academic/year-sections' => [
            'title_bn' => 'পুরো শ্রেণি ও শাখা',
            'title_en' => 'Year sections: the whole class',
            'steps_bn' => ['কী কাজে: একটি শ্রেণির সব শাখার সব শিক্ষার্থীকে মূল রোলের ক্রমে এক তালিকায় দেখা, আর সেখান থেকে শাখা বানানো। বছর শুরুর আগে বা পরে, যেকোনো সময় করা যায়।', 'শিক্ষাবর্ষ, শ্রেণি ও (থাকলে) বিভাগ বেছে নিন। মূল রোল শাখা বদলালেও বদলায় না।', 'নিজে বাছতে: নামে টিক দিন, অথবা জোড়, বিজোড়, ছেলে, মেয়ে বা রোলের সীমার বোতাম চাপুন। "যে শাখায়" ঘরে শাখা বা "নতুন শাখা বানান" বেছে স্থানান্তর করুন।', 'একসঙ্গে ভাগ করতে: আগে শাখার নাম কমা দিয়ে লিখে (যেমন শাপলা, গোলাপ) "শাখা তৈরি" চাপুন। তারপর ভাগ করার নিয়ম বাছুন: রোলের সীমা, জোড়-বিজোড়, ছেলে-মেয়ে, গত বছরের ফল, অথবা সমান ভাগ।', 'কে কোথায় যাবে তা নিচের তালিকায় তীর চিহ্ন দিয়ে আগে দেখায়। মিলিয়ে "ভাগ করুন" চাপুন। পরে টিক দিয়ে যে কাউকে বদলানো যায়।', 'শাখার রোল মূল রোলই থাকে। চাইলে শাখার পাশে "১ থেকে নতুন" বাছুন; আবার মূল রোলেও ফেরানো যায়। আলাদা হলে তালিকায় দুটিই দেখায়।', 'কারও ছেলে না মেয়ে লেখা না থাকলে "ছেলে-মেয়ে বসান" চেপে একসঙ্গে বসিয়ে দিন।', 'শাখা বদলালে ভর্তি, হাজিরা, নম্বর, বকেয়া ও জমা একই থাকে।', 'প্রিন্ট: শ্রেণি বেছে ওপরের "প্রিন্ট" চাপুন; রোল, নাম, আইডি ও শাখাসহ তালিকা ছাপে। "PDF", "JPG" আর "শেয়ার" দিয়ে একই তালিকা A4 মাপে নামানো বা পাঠানো যায়।'],
            'steps_en' => ['What for: seeing every student of every section of a class in one list by the main roll, and making sections from it, before or after the year starts.', 'Choose the academic year, the class and (if it has any) the group. The main roll does not change with the section.', 'By hand: tick the names, or press the odd, even, boys, girls or roll range button. Choose a section or "Make a new section" under "To section" and move.', 'All at once: write the section names with commas and press "Create sections". Then choose how to divide: roll ranges, odd and even, boys and girls, last year\'s result, or equal shares.', 'The list below first shows with an arrow who would go where. Check it and press "Divide". Anyone can be moved by hand afterwards.', 'The section roll is the main roll. Choose "new from 1" beside a section if you wish; it can be set back. When they differ the list shows both.', 'If boy or girl is missing for some, press "Set boy / girl" and fill them together.', 'A change of section keeps the enrollment, attendance, marks, dues and payments.', 'Print: choose the class and press "Print" on top; it prints the list with roll, name, ID and section. "PDF", "JPG" and "Share" download or send the same list on A4.'],
            'mistakes_bn' => ['রোল চূড়ান্ত হওয়ার আগেই শাখা ভাগ।', 'কোনো শিক্ষার্থী শাখা ছাড়া থেকে যাওয়া।', 'নতুন শাখায় শ্রেণি শিক্ষক না বসানো; না বসালে শিক্ষক হাজিরা নিতে পারেন না। "শ্রেণি-শাখা" পাতা থেকে বসান।', 'ফল দেখে ভাগ করা শাখার এমন নাম দেওয়া, যাতে কেউ ছোট বোধ করে।'],
            'mistakes_en' => ['Setting sections before the rolls are final.', 'Leaving a student without a section.', 'Leaving a new section without a class teacher; then the teacher cannot take attendance. Set it on the sections page.', 'Naming sections divided by result so that someone feels small.'],
        ],
        'teacher/year-sections' => [
            'title_bn' => 'পুরো শ্রেণি ও শাখা',
            'title_en' => 'Year sections: the whole class',
            'steps_bn' => ['শিক্ষাবর্ষ ও শ্রেণি বেছে সব শাখার সব শিক্ষার্থীকে মূল রোলের ক্রমে দেখুন।', 'নামে টিক দিয়ে বা বোতামে অনেককে বেছে শাখায় দিন; নতুন শাখাও এখান থেকে বানানো যায়।', 'একসঙ্গে ভাগ করার আগে নিচের তালিকায় তীর চিহ্ন দেখে মিলিয়ে নিন।', 'শাখা বদলালে হাজিরা, নম্বর ও ফি একই থাকে।'],
            'steps_en' => ['Choose the year and class to see every student of every section by the main roll.', 'Tick names, or pick many with the buttons, and put them into a section; a new section is made here too.', 'Before dividing all at once check the arrows in the list below.', 'A change of section keeps attendance, marks and fees.'],
            'mistakes_bn' => ['রোল চূড়ান্ত হওয়ার আগেই শাখা ভাগ।', 'কোনো শিক্ষার্থী শাখা ছাড়া থেকে যাওয়া।'],
            'mistakes_en' => ['Setting sections before the rolls are final.', 'Leaving a student without a section.'],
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
