<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D390 GIFT.2: the guides of the two wallet pages tell about the gift balance and gift coupons. A text the Super Admin has edited is
// left alone. down() keeps the new text.
return new class extends Migration
{
    /** page, then for each language: the line it goes after, and the new line */
    private const LINES = [
        'admin/wallet' => [
            ['"রিচার্জ ও খরচের হিসাব" অংশে প্রতিটি যোগ ও কাটা দেখুন; পুরনোগুলোর জন্য "আরও" চাপুন।', '"গিফট ব্যালেন্স" আলাদা দেখানো হয়: SN-LMS-এর দেওয়া টাকা। প্রশ্নব্যাংক ও মডিউলের বিলে আগে এই টাকা কাটে, তারপর আসল টাকা; SMS বা ডোমেইনে লাগে না, তোলা যায় না। গিফট কুপন থাকলে নম্বর লিখে "যোগ করুন" চাপুন।'],
            ['"Recharges and spending" shows every addition and charge; press "More" for older ones.', 'The "Gift balance" is shown apart: money given by SN-LMS. The question bank and module bills take it first, then the real money; it does not pay for SMS or a domain and cannot be paid out. If you have a gift coupon, type its code and press "Add".']],
        'student/wallet' => [
            ['অঙ্ক দিয়ে bKash-এ টাকা যোগ করুন; যাচাইয়ের পর ব্যালান্সে আসে।', 'গিফট কুপন থাকলে নম্বর লিখে "যোগ করুন" চাপুন। টাকা "গিফট ব্যালেন্স"-এ আসে; প্রশ্ন কিনলে আগে সেখান থেকে কাটে।'],
            ['Enter an amount and top up with bKash; it is added after checking.', 'If you have a gift coupon, type its code and press "Add". The money goes to the "Gift balance", which pays first when you buy questions.']],
    ];

    public function up(): void
    {
        foreach (self::LINES as $page => [$bn, $en]) {
            $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
            if (!$g || str_contains($g->steps_en, $en[1])) continue;   // not there yet, or seeded with the new text already
            DB::table('page_guides')->where('id', $g->id)->update(['steps_bn' => $this->with($g->steps_bn, $bn), 'steps_en' => $this->with($g->steps_en, $en), 'version' => $g->version + 1, 'updated_at' => now()]);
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
