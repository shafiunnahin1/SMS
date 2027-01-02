<?php

namespace Tests\Feature\QuestionBank;

use App\Support\Pdf\PdfQuestionSplitter;
use Tests\TestCase;

// D245 PDFS.1: whatever the server's PDF text extractor, a space it put before ? ! । , ; : is dropped from the question, option and
// creative-part texts (raw_text keeps the block as read); other spaces and labels stay
class QbPdfPunctuationTest extends TestCase
{
    public function test_spaces_before_punctuation_are_dropped_from_the_texts(): void
    {
        $page = "১. বাংলাদেশের রাজধানী কোনটি ?\nক. ঢাকা , পুরান ঢাকা\nখ. চট্টগ্রাম\nউত্তর : ক\n"
            . "২. উদ্দীপক : একটি আয়তক্ষেত্রের দৈর্ঘ্য ৮ সেমি !\nক. পরিসীমার সূত্র লেখো । ১\nখ. ক্ষেত্রফল নির্ণয় করো ; ২\nগ. কর্ণের দৈর্ঘ্য কত ? ৩\nঘ. তুলনা করো : ৪";
        $q = (new PdfQuestionSplitter)->split([['page_number' => 1, 'readable' => true, 'text' => $page]]);
        $this->assertCount(2, $q);
        $this->assertSame('বাংলাদেশের রাজধানী কোনটি?', $q[0]['question_text']);
        $this->assertSame(['ঢাকা, পুরান ঢাকা', 'চট্টগ্রাম'], array_column(array_slice($q[0]['options'], 0, 2), 'text'));
        $this->assertTrue($q[0]['options'][0]['is_correct'], 'the answer line "উত্তর : ক" is still read');
        $this->assertStringContainsString('কোনটি ?', $q[0]['raw_text'], 'raw_text stays as read');
        $this->assertSame(['পরিসীমার সূত্র লেখো।', 'ক্ষেত্রফল নির্ণয় করো;', 'কর্ণের দৈর্ঘ্য কত?', 'তুলনা করো:'], array_column($q[1]['creative_parts'], 'question_text'));
        $this->assertSame('a b', PdfQuestionSplitter::tightPunctuation('a b'), 'other spaces stay');
    }
}
