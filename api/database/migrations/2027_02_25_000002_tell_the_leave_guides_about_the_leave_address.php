<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D393 (2) LVF.2: the guides of the two leave pages tell of the address during the leave. A text the Super Admin has edited is left alone.
// down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'teacher/leave' => [
            'steps_bn' => [['ছুটির ধরন, শুরু ও শেষ তারিখ আর কারণ দিয়ে সংরক্ষণ করুন।', 'ছুটির ধরন, শুরু ও শেষ তারিখ আর কারণ দিন; চাইলে ছুটিতে কোথায় থাকবেন তাও লিখুন, এটি শুধু আপনি ও ছুটির দায়িত্বপ্রাপ্তরা দেখেন। তারপর সংরক্ষণ করুন।']],
            'steps_en' => [['Give the type, first and last date and the reason, and save.', 'Give the type, first and last date and the reason; you may also write where you will stay, which only you and those in charge of leave see. Then save.']],
        ],
        'admin/hr/leave' => [
            'steps_bn' => [['ধরন, শুরু ও শেষ তারিখ আর কারণ দিন। ফোনে', 'ধরন, শুরু ও শেষ তারিখ, কারণ আর চাইলে ছুটিতে থাকার ঠিকানা দিন। ফোনে']],
            'steps_en' => [['type, first and last date and the reason. For a leave', 'type, first and last date, the reason and, if known, the address during the leave. For a leave']],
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
