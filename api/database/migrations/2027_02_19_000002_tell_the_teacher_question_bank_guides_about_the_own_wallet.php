<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D390 (4) TCH.2: a self-registered teacher reads the same two guides, so they say whose wallet pays and who has comments and OMR sheets. A text the
// Super Admin has edited is left alone. down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'teacher/question-bank' => [
            'steps_bn' => [['না-কেনা প্রশ্ন থাকলে দাম দেখে কিনুন; টাকা প্রতিষ্ঠানের ওয়ালেট থেকে যায়।', 'না-কেনা প্রশ্ন থাকলে দাম দেখে কিনুন; টাকা প্রতিষ্ঠানের ওয়ালেট থেকে যায়, নিজে অ্যাকাউন্ট খোলা শিক্ষকের নিজের ওয়ালেট থেকে।'], ['"মন্তব্য" চেপে প্রশ্ন নিয়ে', 'প্রতিষ্ঠানের শিক্ষক হলে "মন্তব্য" চেপে প্রশ্ন নিয়ে']],
            'steps_en' => [['For questions not bought, check the price and buy; the institution wallet pays.', 'For questions not bought, check the price and buy; the institution wallet pays, or the own wallet of a self-registered teacher.'], ['Press "Comments" to read', 'In an institution, press "Comments" to read']]],
        'teacher/question-bank/papers' => [
            'steps_bn' => [['দরকারে OMR শিট তৈরি করুন; ফোল্ডারে গুছিয়ে রাখুন।', 'ফোল্ডারে গুছিয়ে রাখুন। প্রতিষ্ঠানের শিক্ষক দরকারে OMR শিটও তৈরি করতে পারেন।']],
            'steps_en' => [['Make an OMR sheet if needed; keep papers in folders.', 'Keep papers in folders. A teacher of an institution can also make an OMR sheet if needed.']]],
    ];

    public function up(): void
    {
        foreach (self::LINES as $page => $texts) {
            $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
            if (!$g) continue;
            $new = [];
            foreach ($texts as $column => $pairs) $new[$column] = str_replace(array_column($pairs, 0), array_column($pairs, 1), $g->$column);
            if (str_contains($g->steps_en, $texts['steps_en'][0][1]) || $new['steps_bn'] === $g->steps_bn && $new['steps_en'] === $g->steps_en) continue;   // seeded with the new text already
            DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
