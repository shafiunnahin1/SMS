<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D401 NAM.1: the guides of the sections page and the year end page tell how a section is named. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const PAGES = [
        'admin/batches' => [
            'title_bn' => 'শাখা',
            'title_en' => 'Sections',
            'steps_bn' => ['কী কাজে: প্রতি শিক্ষাবর্ষে শাখা বা ব্যাচ বানানো আর দায়িত্বপ্রাপ্ত শিক্ষক দেওয়া।', 'শিক্ষাবর্ষ বাছাই করে শাখার তালিকা দেখুন।', '"নতুন" চাপুন; শ্রেণি, শাখা ও দায়িত্বপ্রাপ্ত শিক্ষক দিন। স্কুল-কলেজে শাখার ঘর ফাঁকা রাখা যায়: তখন শ্রেণি ও সেশন দিয়েই নাম হয়। কোচিং ও প্রাইভেট ব্যাচে ব্যাচের নাম দিন।', 'প্রতিটি শাখায় শিক্ষার্থীর সংখ্যা ও অবস্থা দেখুন।', 'শাখায় চাপ দিয়ে খুলে সম্পাদনা করুন।', 'প্রিন্ট: পাতার ওপরের "প্রিন্ট" চাপলে শুধু এই পাতা ছাপা হয়। "PDF" বা "JPG" চাপলে A4 মাপের ফাইল নামে, ওপরে প্রতিষ্ঠানের নাম, পাতার নাম আর তারিখ থাকে। "শেয়ার" চাপলে ফোন থেকে WhatsApp বা অন্য অ্যাপে PDF পাঠানো যায়। আগে খোঁজ, তারিখ বা ফিল্টার ঠিক করে নিন: পর্দায় যা দেখা যায়, কাগজে শুধু সেটুকুই আসে।'],
            'steps_en' => ['What for: making the sections or batches of each year and naming the teacher in charge.', 'Pick the academic year to see the sections.', 'Press "New"; give the class, section and teacher in charge. A school or college may leave the section empty: the class and session are the name then. A coaching centre or private batch gives the batch name.', 'See each section\'s student count and status.', 'Open a section to edit it.', 'Print: "Print" on top prints only this page. "PDF" or "JPG" downloads an A4 file with the institution name, page title and date on top. "Share" sends the PDF from a phone to WhatsApp or another app. Set the search, dates or filters first: only what the screen shows goes on paper.'],
            'mistakes_bn' => ['ভুল শিক্ষাবর্ষে শাখা বানানো।', 'দায়িত্বপ্রাপ্ত শিক্ষক না দেওয়া।', 'একই নামে দুটি শাখা বানানো।'],
            'mistakes_en' => ['Making a section in the wrong academic year.', 'Not giving a teacher in charge.', 'Making two sections with the same name.'],
        ],
        'admin/academic/year-end' => [
            'title_bn' => 'বছর শেষ ও নতুন শিক্ষাবর্ষ',
            'title_en' => 'Year end and new academic year',
            'steps_bn' => ['কী কাজে: বছর শেষে ফল, নতুন রোল, নতুন শাখা আর পরের শিক্ষাবর্ষ খোলার সব ধাপ এক জায়গা থেকে ক্রমে শেষ করা।', 'এই পাতার ওপরের ট্যাবে বছর শেষ আর প্রমোশন ও TC পাশাপাশি আছে (শুধু স্কুল ও কলেজে); যে ট্যাবের অনুমতি আছে, শুধু সেটাই দেখা যায়।', 'পরের শিক্ষাবর্ষ না থাকলে "পরের শিক্ষাবর্ষ তৈরি" চাপুন।', 'প্রতিটি সারি একটি শ্রেণি; নামে চাপ দিলে তার ধাপগুলো পপ-আপে খোলে।', 'প্রতিটি ধাপে "খুলুন" চাপে সেই কাজের পাতায় যান (ফল, রোল, শাখা ইত্যাদি)।', 'ধাপগুলো ক্রমে শেষ করুন; আগের ধাপ বাকি থাকলে সতর্কবার্তা দেখাবে।', 'নতুন বছর শুরু হলে প্রমোশন পাওয়া সবাই নিজে থেকে নতুন শ্রেণিতে যায়; শাখা না থাকলে শুধু শ্রেণির তালিকায়, যেমন "প্রথম — ২০২৭"। ওপরের ঘরে দেখুন কে গেছে, কে যায়নি ও কেন। "এখন কার্যকর করুন" দেখালে সংখ্যা মিলিয়ে একবার চাপুন।', 'প্রিন্ট: পাতার ওপরের "প্রিন্ট" চাপলে শুধু এই পাতা ছাপা হয়। "PDF" বা "JPG" চাপলে A4 মাপের ফাইল নামে, ওপরে প্রতিষ্ঠানের নাম, পাতার নাম আর তারিখ থাকে। "শেয়ার" চাপলে ফোন থেকে WhatsApp বা অন্য অ্যাপে PDF পাঠানো যায়। আগে খোঁজ, তারিখ বা ফিল্টার ঠিক করে নিন: পর্দায় যা দেখা যায়, কাগজে শুধু সেটুকুই আসে।'],
            'steps_en' => ['What for: finishing every year-end step in order from one place: results, new rolls, new sections and the next year.', 'The tabs on top hold year end and promotion/TC side by side (schools and colleges only); only the tabs you are allowed show.', 'If the next academic year is missing press "Create next academic year".', 'Each row is one class; press its name to open its steps in a pop-up.', 'Press "Open" on a step to go to that work (results, rolls, sections and so on).', 'Finish the steps in order; a warning shows while an earlier step is pending.', 'When the new year starts every promoted student moves into the new class by itself; without a section into the list of the class alone, such as "One — 2027". The box on top shows who moved, who did not and why. If "Apply now" shows, check the numbers and press it once.', 'Print: "Print" on top prints only this page. "PDF" or "JPG" downloads an A4 file with the institution name, page title and date on top. "Share" sends the PDF from a phone to WhatsApp or another app. Set the search, dates or filters first: only what the screen shows goes on paper.'],
            'mistakes_bn' => ['রোল ঠিক হওয়ার আগেই নতুন বছরের শাখা বানানো।', 'ভুল করে দুবার নতুন বছর তৈরি করা।', 'আগের ধাপ বাকি রেখে পরের ধাপে চলে যাওয়া।'],
            'mistakes_en' => ['Making the new year\'s sections before the rolls are set.', 'Creating the next year twice by mistake.', 'Moving on while an earlier step is still pending.'],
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
