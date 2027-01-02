<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D400 PRL.1: the guides of the salary pages tell about the new tab, and that a first salary is set there. A text the Super Admin has edited is
// left alone; the guide of the new page is added by its seeder. down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'steps_bn' => [['এই পাতার ওপরের ট্যাবে বেতন-উপাদান, ইনক্রিমেন্ট ও পরিবর্তন আর বাৎসরিক ইনক্রিমেন্ট পাশাপাশি আছে; যে ট্যাবের অনুমতি আছে, শুধু সেটাই দেখা যায়।', 'এই পাতার ওপরের ট্যাবে বেতন বসানো, বেতন-উপাদান, ইনক্রিমেন্ট ও পরিবর্তন আর বাৎসরিক ইনক্রিমেন্ট পাশাপাশি আছে; যে ট্যাবের অনুমতি আছে, শুধু সেটাই দেখা যায়।'], ['কী কাজে: একজনের বেতন প্রথমবার ঠিক করা, বাড়ানো, কমানো, পদোন্নতি বা ভুল সংশোধন।', 'কী কাজে: একজনের বেতন বাড়ানো, কমানো, পদোন্নতি বা ভুল সংশোধন। প্রথমবার বেতন বসাতে "বেতন বসানো" ট্যাবে যান।']],
        'steps_en' => [['The tabs on top hold salary components, increments and changes, and annual increments side by side; only the tabs you are allowed show.', 'The tabs on top hold setting salaries, salary components, increments and changes, and annual increments side by side; only the tabs you are allowed show.'], ['What for: setting one person\'s first salary, a raise, a cut, a promotion or a correction.', 'What for: one person\'s raise, cut, promotion or a correction. A first salary is set on the tab "Set salaries".']],
    ];

    public function up(): void
    {
        foreach (DB::table('page_guides')->whereIn('page_key', ['admin/hr/salary-components', 'admin/hr/revisions', 'admin/hr/increments'])->whereNull('updated_by')->get() as $g) {
            $new = [];
            foreach (self::LINES as $col => $lines) $new[$col] = str_replace(array_column($lines, 0), array_column($lines, 1), $g->$col);
            if ($new['steps_bn'] === $g->steps_bn && $new['steps_en'] === $g->steps_en) continue;   // seeded with the new text already
            DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
