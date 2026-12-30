<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D366 LCR.3: the guides of a teacher's leave and substitute pages tell of the draft, the requests and handing in. A text the
// Super Admin has edited is left alone. down() keeps the new text.
return new class extends Migration
{
    private const LINES = [
        'teacher/substitutions' => [
            'steps_bn' => [['তারিখ, পিরিয়ড ও ব্যাচ দেখে ক্লাস নিন।', 'তারিখ, পিরিয়ড ও ব্যাচ দেখে "গ্রহণ" বা "প্রত্যাখ্যান" চাপুন। গ্রহণ করলে নিজে আর সরে যাওয়া যায় না; ছুটি মঞ্জুর হলে ক্লাসটি আপনার হয়।'], ['চাইলে কাউকে প্রস্তাব করুন; চূড়ান্ত করেন প্রধান।', 'পিরিয়ডে চাপ দিয়ে ফাঁকা কোনো শিক্ষককে অনুরোধ পাঠান; তাঁর উত্তর সেখানেই দেখা যায়।']],
            'steps_en' => [['Check the date, period and batch and take the class.', 'Check the date, period and batch and press "Accept" or "Decline". Once you accept you cannot step back yourself; the class is yours when the leave is approved.'], ['You may suggest someone; the head decides.', 'Tap a period and send a request to a free teacher; the answer shows there.']],
            'mistakes_bn' => [['নিজের প্রস্তাবকে চূড়ান্ত ভাবা।', 'অনুরোধ পাঠালেই ক্লাসের ব্যবস্থা হয়ে গেছে ভাবা; উত্তর "রাজি" কি না দেখুন।']],
            'mistakes_en' => [['Treating your suggestion as final.', 'Thinking a sent request is enough; see that the answer is "Agreed".']],
        ],
        'teacher/leave' => [
            'steps_bn' => [['ছুটির ধরন, শুরু ও শেষ তারিখ আর কারণ দিয়ে সংরক্ষণ করুন।', 'ছুটির ধরন, শুরু ও শেষ তারিখ আর কারণ দিয়ে সংরক্ষণ করুন। বদলি শিক্ষকের সুবিধা চালু থাকলে এটি আগে খসড়া থাকে, শুধু আপনি দেখেন: পিরিয়ডে চাপ দিয়ে ফাঁকা শিক্ষককে অনুরোধ পাঠান, তারপর "আবেদন জমা দিন" চাপুন। কোনো পিরিয়ড খালি থাকলেও জমা দেওয়া যায়।']],
            'steps_en' => [['Give the type, first and last date and the reason, and save.', 'Give the type, first and last date and the reason, and save. Where substitute teachers are in use it is a draft first that only you see: tap a period, send a request to a free teacher, then press "Hand in". It can be handed in with periods still open.']],
            'mistakes_bn' => [['একই তারিখে দুবার আবেদন করা।', 'একই তারিখে দুবার আবেদন করা; খসড়া রেখে জমা দিতে ভুলে যাওয়া।']],
            'mistakes_en' => [['Asking twice for the same dates.', 'Asking twice for the same dates; leaving a draft without handing it in.']],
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
