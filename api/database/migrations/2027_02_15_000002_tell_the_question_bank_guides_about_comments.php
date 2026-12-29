<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D387 QBL.3: the guides of the question bank pages tell about comments, and the four tabs. A text the Super Admin has edited is left alone; the
// guide of the new page is added by PageGuideSeeder. down() keeps the new text.
return new class extends Migration
{
    /** pages, then for each language: the line it goes after, and the new line */
    private const LINES = [
        [['student/question-bank'],
            ['তালিকা বেছে "পড়ার সময়" চেপে একবারের বা সপ্তাহের বাছাই করা দিনের সময় দিন। সময় হলে ঘণ্টায় ও ফোনে নোটিফিকেশন যাবে; সব প্রশ্ন পড়া থাকলে যাবে না।', '"মন্তব্য" চেপে প্রশ্ন নিয়ে মন্তব্য পড়ুন, লিখুন বা কারও মন্তব্যের উত্তর দিন; উত্তর খোলা থাকলেই বোতামটি আসে। অন্য প্রতিষ্ঠানের কেউ আপনার নাম দেখেন না। খারাপ মন্তব্যে "রিপোর্ট" চাপুন।'],
            ['Choose a list and press "Reading time" to set a time once or on chosen weekdays. The bell and your phone tell you when it comes, unless every question is read.', 'Press "Comments" to read, write or answer comments on a question; the button shows once its answer is open. Nobody in another institution sees your name. Press "Report" on a bad comment.']],
        [['teacher/question-bank'],
            ['বাছাই প্রশ্ন প্রশ্নপত্রে যোগ করুন।', '"মন্তব্য" চেপে প্রশ্ন নিয়ে মন্তব্য পড়ুন, লিখুন বা কারও মন্তব্যের উত্তর দিন; উত্তর খোলা থাকলেই বোতামটি আসে। অন্য প্রতিষ্ঠানের কেউ আপনার নাম দেখেন না। খারাপ মন্তব্যে "রিপোর্ট" চাপুন।'],
            ['Add the selected questions to a paper.', 'Press "Comments" to read, write or answer comments on a question; the button shows once its answer is open. Nobody in another institution sees your name. Press "Report" on a bad comment.']],
        [['admin/question-bank'],
            ['বাছাই করা প্রশ্ন প্রশ্নপত্রে যোগ করুন।', '"মন্তব্য" চেপে প্রশ্ন নিয়ে মন্তব্য পড়ুন, লিখুন বা কারও মন্তব্যের উত্তর দিন; উত্তর খোলা থাকলেই বোতামটি আসে। অন্য প্রতিষ্ঠানের কেউ আপনার নাম দেখেন না। খারাপ মন্তব্যে "রিপোর্ট" চাপুন।'],
            ['Add the selected questions to a question paper.', 'Press "Comments" to read, write or answer comments on a question; the button shows once its answer is open. Nobody in another institution sees your name. Press "Report" on a bad comment.']],
    ];

    /** the line about the tabs: for each language, old and new */
    private const TABS = [
        'steps_bn' => ['এই পাতার ওপরের ট্যাবে প্রশ্নব্যাংক, প্রশ্নপত্র আর প্রশ্নব্যাংকের খরচ পাশাপাশি আছে; যে ট্যাবের অনুমতি আছে, শুধু সেটাই দেখা যায়।', 'এই পাতার ওপরের ট্যাবে প্রশ্নব্যাংক, প্রশ্নপত্র, প্রশ্নব্যাংকের খরচ আর প্রশ্নের মন্তব্য পাশাপাশি আছে; যে ট্যাবের অনুমতি আছে, শুধু সেটাই দেখা যায়।'],
        'steps_en' => ['The tabs on top hold the question bank, question papers and question bank spending side by side; only the tabs you are allowed show.', 'The tabs on top hold the question bank, question papers, question bank spending and question comments side by side; only the tabs you are allowed show.'],
    ];

    public function up(): void
    {
        foreach (DB::table('page_guides')->whereIn('page_key', ['admin/question-bank', 'admin/question-bank/papers', 'admin/question-bank/spending'])->whereNull('updated_by')->get() as $g) {
            $new = collect(self::TABS)->map(fn ($line, $col) => str_replace($line[0], $line[1], $g->$col))->all();
            if ($new['steps_en'] !== $g->steps_en) DB::table('page_guides')->where('id', $g->id)->update($new + ['version' => $g->version + 1, 'updated_at' => now()]);
        }
        foreach (self::LINES as [$pages, $bn, $en]) {
            foreach (DB::table('page_guides')->whereIn('page_key', $pages)->whereNull('updated_by')->get() as $g) {
                if (str_contains($g->steps_en, $en[1])) continue;   // seeded with the new text already
                DB::table('page_guides')->where('id', $g->id)->update(['steps_bn' => $this->with($g->steps_bn, $bn), 'steps_en' => $this->with($g->steps_en, $en), 'version' => $g->version + 1, 'updated_at' => now()]);
            }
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
