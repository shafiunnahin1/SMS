<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, FeePayment, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D329/D330 RCT.6: the PDF date in the user's language ("১০ নভেম্বর, ২০২৬" / "10 November, 2026"); with no enrollment in the
// payment year, the class and roll of the fee's year; black-and-white without the institution's colour, colour with it, both with
// print-color-adjust; another institution unchanged. Synthetic data only.
class ReceiptDateLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_date_fee_year_class_and_two_looks(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('rdate', 'school');
        $other = $this->makeInstitution('rdate2', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $line = Tenancy::as($i, function () use ($admin) {
            $fee = FeeCategory::create(['name' => 'Session charge', 'amount' => 800, 'frequency' => 'yearly']);
            AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $s = Student::create(['student_id' => 'S-7', 'guardian_phone' => '01711111111']);
            app(EnrollmentService::class)->enroll($s, Batch::create(['program_id' => Program::create(['name' => 'Seven'])->id, 'name' => 'A', 'academic_year_id' => $y27->id]),
                ['enrolled_at' => '2026-11-01', 'roll_no' => 4]);
            // a 2027 fee paid in 2026, on a line with no enrollment: the student has no 2026 enrollment
            return FeePayment::create(['student_id' => $s->id, 'fee_category_id' => $fee->id, 'month' => '2027', 'amount' => 800, 'discount' => 0,
                'paid_amount' => 800, 'payment_method' => 'cash', 'paid_at' => now(), 'status' => 'paid', 'receipt_no' => 'RDATE-1', 'line_no' => 1,
                'collected_by' => $admin->id, 'next_due_date' => '2026-12-14']);
        });

        $r = $this->api('GET', $host, "fees/receipt/{$line->id}?format=json", $admin)->assertOk()->json('data');
        $this->assertSame(['Seven', 4], [$r['class'], $r['roll']], 'the fee year\'s class and roll');

        $this->bindTenant($i->fresh());
        $fake = new class extends \App\Services\PdfService {
            public ?string $html = null;
            public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait', bool $qbankFigures = false): string
            {
                $this->html = view($view, $data + ['institution' => Tenancy::current(), 'theme' => app(\App\Services\ThemeService::class)->getTheme(Tenancy::current()),
                    'locale' => app()->getLocale(), 'dir' => 'ltr', 'logo' => null])->render();
                return '%PDF';
            }
        };
        $pdf = function ($lang, array $q = []) use ($line, $fake) {
            app()->setLocale($lang);
            app(\App\Http\Controllers\Fees\FeeController::class)->receipt(\Illuminate\Http\Request::create('/', 'GET', $q), $line->id, $fake);
            return $fake->html;
        };
        $colour = app(\App\Services\ThemeService::class)->getTheme($i)['primary_color'];

        $bn = $pdf('bn', ['print' => 'bw']);
        foreach (['১০ নভেম্বর, ২০২৬', '১৪ ডিসেম্বর, ২০২৬', 'Seven', '৪', 'print-color-adjust: exact', '#666666'] as $needle) $this->assertStringContainsString($needle, $bn);
        $this->assertStringNotContainsString('10/11/2026', $bn);
        $this->assertStringNotContainsString($colour, $bn, 'black-and-white: no institution colour');

        $en = $pdf('en', ['print' => 'bw']);
        foreach (['10 November, 2026', '14 December, 2026'] as $needle) $this->assertStringContainsString($needle, $en);

        $c = $pdf('bn');
        $this->assertStringContainsString($colour, $c, 'colour: the institution colour');
        $this->assertStringContainsString('print-color-adjust: exact', $c);
        $this->assertStringNotContainsString('#666666', $c);
        app()->setLocale('bn');

        // the other institution has no receipt of this one
        $this->bindTenant($other->fresh());
        $this->assertSame(0, FeePayment::where('receipt_no', 'RDATE-1')->count());
    }
}
