<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D374 (3) MSG.1: the guides of the two message pages said "not built yet". A text the Super Admin has edited is left alone; a missing one
// is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    private const LAST = ["অভিযোগ হলে প্রতিষ্ঠানের অ্যাডমিন কথোপকথনটি খুলে দেখতে পারেন।", 'After a complaint the admin of the institution can open the conversation.'];
    private const FIXED = ["পাঠানো বার্তা বদলানো বা মোছা যায় না; পাঠানোর আগে একবার পড়ে নিন।", 'A sent message cannot be changed or deleted; read it once before sending.'];

    public function up(): void
    {
        $steps = [
            'teacher/messages' => [
                ["তালিকা থেকে অভিভাবক বেছে নিন; যাঁদের সন্তানকে এখন পড়ান শুধু তাঁরাই থাকেন।", 'নিচের ঘরে বার্তা লিখে "পাঠান" চাপুন (সর্বোচ্চ ১,০০০ অক্ষর)।', 'অভিভাবক বেলে ও ফোনে জানবেন যে নতুন বার্তা এসেছে; SMS যায় না।'],
                ['Choose a parent from the list; only parents of students you teach now are there.', 'Write the message and press "Send" (at most 1,000 characters).', 'The parent is told in the bell and on the phone that there is a new message; no SMS is sent.'],
            ],
            'parent/messages' => [
                ["তালিকা থেকে শিক্ষক বেছে নিন; যাঁরা এখন আপনার সন্তানকে পড়ান তাঁরাই থাকেন।", 'নিচের ঘরে বার্তা লিখে "পাঠান" চাপুন (সর্বোচ্চ ১,০০০ অক্ষর)।', 'শিক্ষক উত্তর দিলে বেলে ও ফোনে জানতে পারবেন।'],
                ['Choose a teacher from the list; the teachers who teach your child now are there.', 'Write the message and press "Send" (at most 1,000 characters).', 'When the teacher answers you are told in the bell and on the phone.'],
            ],
        ];
        foreach ($steps as $page => [$bn, $en]) {
            DB::table('page_guides')->where('page_key', $page)->whereNull('updated_by')->where('version', 1)->update([
                'steps_bn' => implode("\n", $bn), 'steps_en' => implode("\n", $en), 'mistakes_bn' => self::FIXED[0] . "\n" . self::LAST[0], 'mistakes_en' => self::FIXED[1] . "\n" . self::LAST[1],
                'version' => 2, 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void {}
};
