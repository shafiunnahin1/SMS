<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D394 UPL.3: the guides of the pages with a file tell of the ways to give it. A text the Super Admin has edited is left alone.
// down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'admin/homework' => [
            'steps_bn' => [['দরকার হলে ফাইল (PDF বা ছবি, ৫ MB পর্যন্ত) দিন।', 'দরকার হলে ফাইল (PDF বা ছবি, ৫ MB পর্যন্ত) দিন। ফাইল বাছা, পাতায় টেনে আনা, paste করা বা লিংক দেওয়া যায়।']],
            'steps_en' => [['add a file (PDF or image, up to 5 MB) if needed.', 'add a file (PDF or image, up to 5 MB) if needed. Choose the file, drop it on the page, paste it or give its link.']],
        ],
        'teacher/homework' => [
            'steps_bn' => [['চাইলে ফাইল (PDF/ছবি, ৫ MB পর্যন্ত) দিন।', 'চাইলে ফাইল (PDF/ছবি, ৫ MB পর্যন্ত) দিন। ফাইল বাছা, পাতায় টেনে আনা, paste করা বা লিংক দেওয়া যায়।']],
            'steps_en' => [['add a file (PDF/image, up to 5 MB) if needed.', 'add a file (PDF/image, up to 5 MB) if needed. Choose the file, drop it on the page, paste it or give its link.']],
        ],
        'admin/settings/imports' => [
            'steps_bn' => [['তারপর ফাইলটি (.xlsx বা UTF-8 .csv) দিন।', 'তারপর ফাইলটি (.xlsx বা UTF-8 .csv) দিন। ফাইল বাছা, পাতায় টেনে আনা, paste করা বা লিংক দেওয়া যায়।']],
            'steps_en' => [['fill it in and upload the file (.xlsx or UTF-8 .csv).', 'fill it in and upload the file (.xlsx or UTF-8 .csv). Choose the file, drop it on the page, paste it or give its link.']],
        ],
        'admin/settings/website' => [
            'steps_bn' => [['এক অ্যালবামে সর্বোচ্চ ২০০টি।', 'এক অ্যালবামে সর্বোচ্চ ২০০টি। ফাইল বাছা, পাতায় টেনে আনা, paste করা বা লিংক দেওয়া যায়।']],
            'steps_en' => [['up to 200 in an album.', 'up to 200 in an album. Choose the file, drop it on the page, paste it or give its link.']],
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
