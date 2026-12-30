<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D393 (3) LVF.3: the guides of the two leave pages tell of the application on paper. A text the Super Admin has edited is left alone.
// down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'teacher/leave' => [
            'steps_bn' => [['সিদ্ধান্ত হলে ঘণ্টাতেও জানানো হয়।', 'সিদ্ধান্ত হলে ঘণ্টাতেও জানানো হয়। কাগজে জমা দিতে হলে "আবেদনপত্র" চেপে ছাপুন, তারপর হাতে স্বাক্ষর করুন।']],
            'steps_en' => [['The bell tells you too when it is decided.', 'The bell tells you too when it is decided. If a paper is needed, press "Application (PDF)", print it and sign by hand.']],
        ],
        'admin/hr/leave' => [
            'steps_bn' => [['আবেদন এখানে আসে।', 'আবেদন এখানে আসে। তালিকায় "আবেদনপত্র" চাপলে স্বাক্ষরের জায়গাসহ A4 কাগজ ছাপা যায়।']],
            'steps_en' => [['the request comes here.', 'the request comes here. "Application (PDF)" in the list prints it on A4 with room to sign.']],
        ],
    ];

    public function up(): void
    {
        foreach (self::LINES as $page => $texts) {
            $g = DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->first();
            if (!$g || str_contains($g->steps_en, $texts['steps_en'][0][1])) continue;   // no guide yet, or seeded with the new text already
            $new = [];
            foreach ($texts as $column => $pairs) $new[$column] = str_replace(array_column($pairs, 0), array_column($pairs, 1), $g->$column);
            if ($new == array_intersect_key((array) $g, $new)) continue;
            DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
