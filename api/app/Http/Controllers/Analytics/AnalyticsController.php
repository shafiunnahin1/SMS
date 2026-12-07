<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Models\{Batch, Student, Teacher};
use App\Services\Analytics\AnalyticsService;
use App\Services\PdfService;
use Illuminate\Http\Request;

// D248 ANL.1: analytics, monthly or yearly. The admin sees everything; the accountant only the institution's fee figures;
// a teacher only their own batches and those batches' students; a parent their own children; a student themself.
class AnalyticsController extends Controller
{
    public function __construct(private AnalyticsService $analytics) {}

    /** GET /analytics/institution?period=month|year&month=YYYY-MM&academic_year_id= */
    public function institution(Request $request)
    {
        $admin = $request->user()->role === 'admin';
        return $this->ok($this->analytics->institution($this->period($request), $admin, true));
    }

    /** GET /analytics/batches/{id} */
    public function batch(Request $request, int $id)
    {
        $p = $this->period($request);
        return $this->ok($this->analytics->batch($this->findBatch($request, $id), $p));
    }

    /** GET /analytics/students/{id} */
    public function student(Request $request, int $id)
    {
        $p = $this->period($request);
        return $this->ok($this->analytics->student($this->findStudent($request, $id), $p));
    }

    /** GET /parent/children/{id}/analytics */
    public function child(Request $request, int $id)
    {
        $p = $this->period($request);
        return $this->ok($this->analytics->student($this->findChild($request, $id), $p));
    }

    /** GET /student/analytics */
    public function mine(Request $request)
    {
        $p = $this->period($request);
        $s = Student::where('user_id', $request->user()->id)->firstOrFail();
        return $this->ok($this->analytics->student($s, $p));
    }

    // ── D248 ANL.3: the same figures as a PDF report, monthly or yearly (same access as the JSON views) ──

    /** GET /analytics/institution.pdf */
    public function institutionPdf(Request $request)
    {
        $this->requirePeriod($request);
        $admin = $request->user()->role === 'admin';
        return $this->pdf('institution', $this->analytics->institution($this->period($request), $admin, true), 'institution');
    }

    /** GET /analytics/batches/{id}/report.pdf */
    public function batchPdf(Request $request, int $id)
    {
        $this->findBatch($request, $id);   // the tenant / teacher boundary answers 404 before validation
        $this->requirePeriod($request);
        return $this->pdf('batch', $this->batch($request, $id)->getData(true)['data'], 'batch-' . $id);
    }

    /** GET /analytics/students/{id}/report.pdf */
    public function studentPdf(Request $request, int $id)
    {
        $this->findStudent($request, $id);
        $this->requirePeriod($request);
        return $this->studentReport($this->student($request, $id)->getData(true)['data']);
    }

    /** GET /parent/children/{id}/analytics.pdf */
    public function childPdf(Request $request, int $id)
    {
        $this->findChild($request, $id);
        $this->requirePeriod($request);
        return $this->studentReport($this->child($request, $id)->getData(true)['data']);
    }

    /** GET /student/analytics.pdf */
    public function minePdf(Request $request)
    {
        $this->requirePeriod($request);
        return $this->studentReport($this->mine($request)->getData(true)['data']);
    }

    private function studentReport(array $data)
    {
        return $this->pdf('student', $data, 'student-' . $data['student']['student_id']);
    }

    /** a report names its period: `period` is required on the .pdf routes (the views default to this month) */
    private function requirePeriod(Request $request): void
    {
        $request->validate(['period' => 'required|in:month,year']);
    }

    private function pdf(string $kind, array $data, string $name)
    {
        $data = json_decode(json_encode($data), true);   // one shape (arrays) for the template, whatever the view returned
        $file = 'analytics-' . preg_replace('/[^A-Za-z0-9-]/', '', $name) . '-' . $data['period']['label'] . '.pdf';
        $pdf = app(PdfService::class)->render('pdf.analytics', ['kind' => $kind, 'data' => $data], 'a4');
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $file . '"', 'Cache-Control' => 'no-store']);
    }

    private function period(Request $request): array
    {
        $f = $request->validate(['period' => 'nullable|in:month,year', 'month' => 'nullable|date_format:Y-m', 'academic_year_id' => 'nullable|integer']);
        return $this->analytics->period($f);
    }

    private function findBatch(Request $request, int $id): Batch
    {
        $b = Batch::findOrFail($id);
        $teacher = $this->teacher($request);
        if ($teacher && !in_array($b->id, $this->analytics->teacherBatchIds($teacher), true)) abort(404);
        return $b;
    }

    private function findStudent(Request $request, int $id): Student
    {
        $s = Student::findOrFail($id);
        $teacher = $this->teacher($request);
        if ($teacher && !$this->analytics->teacherHasStudent($teacher, $s->id)) abort(404);
        return $s;
    }

    private function findChild(Request $request, int $id): Student
    {
        return Student::whereKey($id)->whereHas('parents', fn ($q) => $q->whereKey($request->user()->id))->firstOrFail();
    }

    private function teacher(Request $request): ?Teacher
    {
        return $request->user()->role === 'teacher' ? Teacher::where('user_id', $request->user()->id)->firstOrFail() : null;
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
