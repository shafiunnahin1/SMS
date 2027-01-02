<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D397 BRD.1: the guide of the fee heads page tells what examinees pay. A text the Super Admin has edited is left alone. down() keeps it.
return new class extends Migration
{
    private const AFTER = ['steps_bn' => 'অঙ্ক বদলালে শুধু বাকি বকেয়ায় নতুন অঙ্ক বসে; আগের রসিদ বদলায় না।', 'steps_en' => 'A new amount applies only to unpaid dues; earlier receipts stay.'];
    private const LINE = ['steps_bn' => 'SSC/HSC পরীক্ষার্থীর মাসিক বেতন তাদের শিক্ষাবর্ষের পরে আর জমে না। বছরের ফি, পরিবহন, হোস্টেল বা মেসের ফি নিতে চাইলে নিচের "SSC/HSC পরীক্ষার্থীদের কাছ থেকে নেওয়া হবে" অংশে সেটি চালু করুন (শুধু অ্যাডমিন)।',
        'steps_en' => 'The monthly fee of SSC / HSC examinees stops after their academic year. To charge them the yearly, transport, hostel or mess fee, switch it on under "Taken from SSC / HSC examinees" below (admin only).'];

    public function up(): void
    {
        $g = DB::table('page_guides')->where('page_key', 'admin/fees/categories')->whereNull('updated_by')->first();
        if (!$g) return;
        $new = [];
        foreach (self::LINE as $column => $line) {
            $steps = explode("\n", $g->$column);
            if (in_array($line, $steps, true)) return;   // seeded with the new text already
            $at = array_search(self::AFTER[$column], $steps, true);
            array_splice($steps, $at === false ? count($steps) : $at + 1, 0, [$line]);
            $new[$column] = implode("\n", $steps);
        }
        DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
    }

    public function down(): void {}
};
