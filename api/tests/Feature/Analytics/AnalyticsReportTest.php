<?php

namespace Tests\Feature\Analytics;

use App\Models\{AcademicYear, Attendance, Exam, FeeCategory, FeePayment, Result, User};
use App\Services\PdfService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D248 ANL.3: the analytics PDF reports, monthly and yearly - the same figures and the same access as the views (ANL.1).
class AnalyticsReportTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_reports_figures_and_access(): void
    {
        $this->travelTo('2026-11-14 10:00:00');
        $s = $this->school('anr');
        $h = $s['host'];
        [$admin, $karim, $mine, $other, $sister] = [$s['admin'], $s['karimUser'], $s['mine'], $s['other'], $s['sister']];
        $accountant = $this->makeUser($s['i'], 'accountant');
        $studentUser = User::find($mine->user_id);
        $studentUser->forceFill(['must_change_password' => false])->save();
        Tenancy::as($s['i'], function () use ($s, $mine) {
            $s['a']->forceFill(['teacher_id' => \App\Models\Teacher::where('user_id', $s['karimUser']->id)->value('id')])->save();
            AcademicYear::forceCreate(['name' => '2025', 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'is_current' => false]);
            AcademicYear::forceCreate(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $e = Exam::forceCreate(['name' => 'Half yearly', 'program_id' => $s['p']->id, 'exam_type' => 'term', 'academic_year' => 2026, 'start_date' => '2026-03-10', 'end_date' => '2026-03-10', 'status' => 'published'])->id;
            Result::forceCreate(['exam_id' => $e, 'student_id' => $mine->id, 'subject_id' => $s['bangla']->id, 'percentage' => 80, 'is_pass' => true]);
            Result::forceCreate(['exam_id' => $e, 'student_id' => $mine->id, 'subject_id' => $s['physics']->id, 'percentage' => 30, 'is_pass' => false]);
            foreach (['2026-03-01' => 'present', '2026-03-02' => 'absent'] as $d => $st) Attendance::forceCreate(['student_id' => $mine->id, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'date' => $d, 'status' => $st]);
            $cat = FeeCategory::forceCreate(['name' => 'Tuition', 'frequency' => 'monthly', 'amount' => 0]);
            FeePayment::forceCreate(['student_id' => $mine->id, 'fee_category_id' => $cat->id, 'amount' => '500.00', 'paid_amount' => '500.00', 'receipt_no' => 'R-1', 'paid_at' => '2026-03-05 10:00:00', 'month' => '2026-03']);
        });

        // one real print: a PDF comes back
        $pdf = $this->api('GET', $h, 'analytics/institution.pdf?period=year', $admin)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('analytics-institution-2026.pdf', $pdf->headers->get('Content-Disposition'));

        // the rest through a recording printer: what each report holds
        $this->withHeader('Accept-Language', 'en');   // the figures are checked in English
        $seen = [];
        $this->mock(PdfService::class, function ($m) use (&$seen) {
            $m->shouldReceive('render')->andReturnUsing(function ($view, $data) use (&$seen) {
                $seen[] = view($view, $data + ['institution' => \App\Support\Tenancy::current(), 'theme' => ['primary_color' => '#000000'] + app(\App\Services\ThemeService::class)->defaultTheme(), 'logo' => null, 'locale' => 'en', 'dir' => 'ltr'])->render();
                return '%PDF-fake';
            });
        });
        $html = function (string $role, $user, string $path) use ($h, &$seen) {
            $this->api('GET', $h, $path, $user)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
            return strip_tags(array_pop($seen));
        };

        $yearly = $html('admin', $admin, 'analytics/institution.pdf?period=year');
        foreach (['Institution analytics', 'Yearly 2026', 'compared with 2025', 'Average marks', '55%', 'Pass rate', '0%', 'Attendance rate', '50%', 'Fees collected', '500.00', 'Open risk flags', 'Month by month', '2026-03'] as $text) $this->assertStringContainsString($text, $yearly);
        $acc = $html('accountant', $accountant, 'analytics/institution.pdf?period=month&month=2026-03');
        $this->assertStringContainsString('Monthly 2026-03', $acc);
        $this->assertStringContainsString('500.00', $acc);
        $this->assertStringContainsString('2026-03-05', $acc);   // day by day, only days with something
        $this->assertStringNotContainsString('2026-03-06', $acc);
        foreach (['Average marks', 'Open risk flags', 'Attendance rate'] as $text) $this->assertStringNotContainsString($text, $acc);   // fee figures only

        $batch = $html('teacher', $karim, "analytics/batches/{$s['a']->id}/report.pdf?period=month&month=2026-03");
        foreach (['Batch analytics', 'Half yearly', '55%', 'Students'] as $text) $this->assertStringContainsString($text, $batch);
        $student = $html('teacher', $karim, "analytics/students/{$mine->id}/report.pdf?period=year");
        foreach (['Student analytics', 'Mine', 'Not passed', 'Weak', '30–30', 'present 1 · late 0 · absent 1 · leave 0'] as $text) $this->assertStringContainsString($text, $student);
        $this->assertStringContainsString('Student analytics', $html('parent', $s['parent'], "parent/children/{$mine->id}/analytics.pdf?period=month&month=2026-03"));
        $this->assertStringContainsString('Mine', $html('student', $studentUser, 'student/analytics.pdf?period=year'));

        // access: as the views
        $this->api('GET', $h, 'analytics/institution.pdf', $karim)->assertForbidden();
        $this->api('GET', $h, "analytics/batches/{$s['b']->id}/report.pdf?period=year", $karim)->assertNotFound();
        $this->api('GET', $h, "analytics/students/{$sister->id}/report.pdf?period=year", $karim)->assertNotFound();
        $this->api('GET', $h, "analytics/students/{$mine->id}/report.pdf", $accountant)->assertForbidden();
        $this->api('GET', $h, "parent/children/{$other->id}/analytics.pdf?period=year", $s['parent'])->assertNotFound();
        $this->api('GET', $h, 'student/analytics.pdf', $s['parent'])->assertForbidden();
        $this->api('GET', $h, 'analytics/institution.pdf?period=week', $admin)->assertStatus(422);
        $this->api('GET', $h, 'analytics/institution.pdf', $admin)->assertStatus(422);   // a report names its period
        $this->assertSame([], $seen);
    }
}
