<?php

namespace Tests\Feature\Fees;

use App\Models\{Batch, FeeCategory, Program, Student, User};
use App\Services\EnrollmentService;
use App\Support\{AmountInWords, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D301: the receipt follows the owner's sample school receipt - class, section, roll, total in words, collector, two copies.
class ReceiptLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_amount_in_words_bangla_and_english(): void
    {
        $this->assertSame('এক হাজার নয়শত টাকা মাত্র', AmountInWords::taka('1900.00', 'bn'));
        $this->assertSame('পঁচিশ টাকা পঞ্চাশ পয়সা মাত্র', AmountInWords::taka('25.50', 'bn'));
        $this->assertSame('এক লক্ষ বিশ হাজার পাঁচশত একুশ টাকা মাত্র', AmountInWords::taka('120521', 'bn'));
        $this->assertSame('বারো কোটি এক টাকা মাত্র', AmountInWords::taka('120000001', 'bn'));
        $this->assertSame('শূন্য টাকা মাত্র', AmountInWords::taka('0', 'bn'));
        $this->assertSame('One thousand nine hundred taka only', AmountInWords::taka('1900', 'en'));
        $this->assertSame('Two lakh forty-five thousand taka and five paisa only', AmountInWords::taka('245000.05', 'en'));
    }

    public function test_receipt_carries_class_section_roll_words_collector_and_two_copies(): void
    {
        Queue::fake();
        $this->travelTo('2026-10-20 10:00:00');
        $i = $this->makeInstitution('rcpschool');
        $i->forceFill(['address' => 'ছলিমাবাদ, বাঞ্ছারামপুর'])->save();
        $student = Tenancy::as($i, function () {
            FeeCategory::create(['name' => 'মাসিক বেতন', 'amount' => 750, 'frequency' => 'monthly']);
            $b = Batch::create(['program_id' => Program::create(['name' => 'ষষ্ঠ'])->id, 'name' => 'ক']);
            $s = Student::create(['student_id' => 'S-9', 'guardian_phone' => '01733333333']);
            app(EnrollmentService::class)->enroll($s, $b, ['enrolled_at' => '2026-10-01']);
            return $s;
        });
        $accountant = $this->makeUser($i, 'accountant');
        $host = $this->hostOf($i);
        $keys = array_column($this->api('GET', $host, "fees/dues?student_id={$student->id}", $accountant)->json('data.lines'), 'key');
        $r = $this->api('POST', $host, 'fees/collect', $accountant, ['student_id' => $student->id, 'payment_method' => 'cash',
            'lines' => [['key' => $keys[0]]]])->assertCreated()->json('data');

        $this->assertSame('ষষ্ঠ', $r['class']);
        $this->assertSame('ক', $r['section']);
        $this->assertSame(1, $r['roll']);
        $this->assertSame($accountant->name, $r['collector']);
        $this->assertStringEndsWith('টাকা মাত্র', $r['total_words']);

        $this->bindTenant($i);
        $fake = new class extends \App\Services\PdfService {
            public ?string $html = null;
            public array $paper = [];
            public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait', bool $qbankFigures = false): string
            {
                $this->paper = [$paper, $orientation];
                $this->html = view($view, $data + ['institution' => Tenancy::current(), 'theme' => app(\App\Services\ThemeService::class)->getTheme(Tenancy::current()),
                    'locale' => 'bn', 'dir' => 'ltr', 'logo' => null])->render();
                return '%PDF';
            }
        };
        // D325 RCT.1: one A5 portrait copy by default, no copy labels; the footer line from general settings
        $i->forceFill(['settings' => ['fees' => ['receipt_footer' => 'শিক্ষাই আলো']]])->save();
        $this->bindTenant($i->fresh());
        app(\App\Http\Controllers\Fees\FeeController::class)->receipt(request(), $r['id'], $fake);
        $this->assertSame(['a5', 'portrait'], $fake->paper);
        $this->assertSame(1, substr_count($fake->html, $r['receipt_no'] . '</strong>'), 'one copy');
        $this->assertStringNotContainsString(e(__('pdf.receipt.copy_office')), $fake->html);
        $this->assertStringContainsString('শিক্ষাই আলো', $fake->html);

        // "with office copy" (?copies=2): A4 landscape, two A5 halves with labels (D303)
        app(\App\Http\Controllers\Fees\FeeController::class)->receipt(\Illuminate\Http\Request::create('/', 'GET', ['copies' => '2']), $r['id'], $fake);
        $this->assertSame(['a4', 'landscape'], $fake->paper);
        $html = $fake->html;
        $colour = app(\App\Services\ThemeService::class)->getTheme($i)['primary_color'];
        $this->assertStringContainsString($colour, $html, 'colour by default');
        $this->assertSame(2, substr_count($html, $r['receipt_no'] . '</strong>'), 'two copies');
        foreach ([__('pdf.receipt.copy_office'), __('pdf.receipt.copy_student'), 'ছলিমাবাদ, বাঞ্ছারামপুর', $r['total_words'], $accountant->name, __('pdf.receipt.collector')] as $needle) {
            $this->assertStringContainsString(e($needle), $html);
        }

        // D302 (2): black-and-white on request - the institution's colour is gone
        app(\App\Http\Controllers\Fees\FeeController::class)->receipt(\Illuminate\Http\Request::create('/', 'GET', ['print' => 'bw', 'copies' => '2']), $r['id'], $fake);
        $this->assertStringNotContainsString($colour, $fake->html);
        $this->assertSame(2, substr_count($fake->html, $r['receipt_no'] . '</strong>'));
    }
}
