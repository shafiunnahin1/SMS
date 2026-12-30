<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D366 LCR.4: the guides of the approver's leave page and of the substitutes page tell of the plan, the entry of a leave asked for by phone and
// who confirms at once. A text the Super Admin has edited is left alone. down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'admin/hr/leave' => [
            'steps_bn' => [['কারও ছুটি লিখতে "নতুন ছুটি" চাপুন; শিক্ষক বা কর্মচারী, ধরন, শুরু ও শেষ তারিখ আর কারণ দিন।', 'কারও ছুটি লিখতে "নতুন ছুটি" চাপুন; শিক্ষক বা কর্মচারী, ধরন, শুরু ও শেষ তারিখ আর কারণ দিন। ফোনে বা মুখে চাওয়া ছুটি হলে নিচের ঘরে টিক দিন: ছুটিটি তখনই মঞ্জুর হয়, আর শিক্ষকের ক্লাস থাকলে সেখানেই বদলি শিক্ষক বাছা যায়।'], ['শিক্ষকের ক্লাস থাকলে পিরিয়ডগুলো ওপরে আসে। প্রতিটিতে বদলি শিক্ষক বাছুন বা ফাঁকা রাখুন, তারপর "এই বাছাইসহ অনুমোদন" চাপুন।', 'শিক্ষকের ক্লাস থাকলে পুরো পরিকল্পনা ওপরে আসে: কে রাজি, কার উত্তর বাকি, কোন পিরিয়ড খালি। দরকারে শিক্ষক বদলান, তারপর "এই বাছাইসহ অনুমোদন" চাপুন। আপনি নতুন কাউকে বাছলে ক্লাসটি সঙ্গে সঙ্গে তাঁর হয়। মঞ্জুরের পর বদলাতে তালিকার "ক্লাসের বদলি" চাপুন।']],
            'steps_en' => [['To enter a leave press "New leave"; give the teacher or staff member, type, first and last date and the reason.', 'To enter a leave press "New leave"; give the teacher or staff member, type, first and last date and the reason. For a leave asked for by phone or in person tick the box below: it is approved at once, and substitutes for a teacher\'s classes are chosen right there.'], ['If the teacher has classes, the periods show on top. Pick a substitute for each or leave it open, then press "Approve with these choices".', 'If the teacher has classes, the whole plan shows on top: who agreed, who has not answered, which periods are open. Change a teacher where needed, then press "Approve with these choices". Someone you pick gets the class at once. To change it after the approval press "Class cover" in the list.']],
            'mistakes_bn' => [['অনুমোদনের পর বদলি না দেওয়া।', 'অনুমোদনের পর খালি পিরিয়ডে বদলি না দেওয়া।']],
            'mistakes_en' => [['Not arranging cover after approval.', 'Not arranging cover for the periods still open after approval.']],
        ],
        'admin/academic/substitutions' => [
            'steps_bn' => [['শিক্ষক গ্রহণ করলে পিরিয়ডটি নিশ্চিত হয় এবং তিনি সেই হাজিরা নেন।', 'ছুটি মঞ্জুর করার অনুমতি থাকলে আপনি "শিক্ষক দিন" চাপলেই পিরিয়ডটি নিশ্চিত হয়; অন্যদের ক্ষেত্রে শিক্ষক গ্রহণ করলে নিশ্চিত হয়। এরপর তিনি সেই হাজিরা নেন।']],
            'steps_en' => [['When the teacher accepts, the period is confirmed and they take its attendance.', 'If you may approve leave, pressing "Give the class" confirms the period at once; for others it is confirmed when the teacher accepts. The teacher then takes its attendance.']],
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
