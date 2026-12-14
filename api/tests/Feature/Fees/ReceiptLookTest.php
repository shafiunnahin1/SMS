<?php

namespace Tests\Feature\Fees;

use App\Models\{AcademicYear, Batch, FeeCategory, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D328 RCT.5: the new receipt - "Tuition / Fee Receipt"; class and roll of the payment year's enrollment also for a line without
// one; the whole receipt follows the user's language (title, words, address, slogan; Bangla digits); the slogan is kept in Bangla
// and English, each falling back to the other; another institution unchanged. Synthetic data only.
class ReceiptLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_title_class_roll_and_language(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-10 10:00:00');
        $i = $this->makeInstitution('rlook', 'school');
        $other = $this->makeInstitution('rlook2', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        [$y27, $seven, $student, $adm] = Tenancy::as($i, function () {
            $adm = FeeCategory::create(['name' => 'Admission fee', 'amount' => 900, 'frequency' => 'once', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$six, $seven] = [Program::create(['name' => 'Six']), Program::create(['name' => 'Seven'])];
            $s = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111111']);
            app(EnrollmentService::class)->enroll($s, Batch::create(['program_id' => $six->id, 'name' => 'A', 'academic_year_id' => $y26->id]), ['enrolled_at' => '2026-01-05', 'roll_no' => 12]);
            return [$y27, $seven, $s, $adm];
        });
        $lines = fn () => collect($this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines'));
        $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => $lines()->map(fn ($l) => ['key' => $l['key']])->values()->all()])->assertCreated();
        $this->api('POST', $host, "academic/years/{$y27->id}/promote", $admin, ['program_id' => $seven->id, 'student_ids' => [$student->id]])->assertOk();
        $place = $lines()->firstWhere('enrollment_id', null);
        $this->assertNotNull($place, 'a fee of the coming year\'s place, with no enrollment');
        $r = $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => [['key' => $place['key']]]])->assertCreated()->json('data');
        // the line has no enrollment: class and roll of the enrollment in the payment date's year (2026)
        $this->assertSame(['Six', 12], [$r['class'], $r['roll']]);

        $this->api('PUT', $host, 'admin/settings/general', $admin, ['contact' => ['address_bn' => 'নমুনাপুর, নমুনা সদর', 'address_en' => 'Samplepur, Sample Sadar'],
            'fees' => ['block_admit_card' => false, 'block_result' => false, 'block_threshold' => ['mode' => 'amount', 'value' => '1000'], 'receipt_footer' => 'নমুনা স্লোগান', 'receipt_footer_en' => 'Sample slogan']])
            ->assertOk()->assertJsonPath('data.fees.receipt_footer_en', 'Sample slogan');

        $json = fn ($lang) => $this->withHeader('Accept-Language', $lang)->api('GET', $host, "fees/receipt/{$r['id']}?format=json", $admin)->assertOk();
        $json('bn')->assertJsonPath('data.footer', 'নমুনা স্লোগান')->assertJsonPath('data.institution.address', 'নমুনাপুর, নমুনা সদর');
        $en = $json('en')->assertJsonPath('data.footer', 'Sample slogan')->assertJsonPath('data.institution.address', 'Samplepur, Sample Sadar')->json('data');
        $this->assertStringEndsWith('taka only', $en['total_words']);

        // the PDF: the title and the whole receipt in the language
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
        $pdf = function ($lang) use ($r, $fake) {
            app()->setLocale($lang);
            app(\App\Http\Controllers\Fees\FeeController::class)->receipt(\Illuminate\Http\Request::create('/'), $r['id'], $fake);
            return $fake->html;
        };
        $bn = $pdf('bn');
        foreach (['বেতন / ফি আদায়ের রসিদ', 'নমুনাপুর, নমুনা সদর', 'নমুনা স্লোগান', '৳৯০০', 'জমাদানকারীর স্বাক্ষর'] as $needle) $this->assertStringContainsString($needle, $bn);
        $this->assertStringNotContainsString('Sample slogan', $bn);
        $en = $pdf('en');
        foreach (['Tuition / Fee Receipt', 'Samplepur, Sample Sadar', 'Sample slogan', '৳900', 'Depositor&#039;s signature'] as $needle) $this->assertStringContainsString($needle, $en);
        $this->assertStringNotContainsString('নমুনা স্লোগান', $en);

        // English slogan empty: the Bangla one on an English receipt
        $i->forceFill(['settings' => array_merge($i->fresh()->settings, ['fees' => ['receipt_footer' => 'নমুনা স্লোগান']])])->save();
        $this->bindTenant($i->fresh());
        $this->assertStringContainsString('নমুনা স্লোগান', $pdf('en'));
        app()->setLocale('bn');

        // the other institution keeps its own (empty) slogan and contact
        $this->assertSame([], app(\App\Services\InstitutionSettings::class)->contactFor($other->fresh())['phones']);
    }
}
