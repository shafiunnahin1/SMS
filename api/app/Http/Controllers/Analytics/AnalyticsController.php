<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Models\{Batch, Student, Teacher};
use App\Services\Analytics\AnalyticsService;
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
        $b = Batch::findOrFail($id);
        $teacher = $this->teacher($request);
        if ($teacher && !in_array($b->id, $this->analytics->teacherBatchIds($teacher), true)) abort(404);
        return $this->ok($this->analytics->batch($b, $p));
    }

    /** GET /analytics/students/{id} */
    public function student(Request $request, int $id)
    {
        $p = $this->period($request);
        $s = Student::findOrFail($id);
        $teacher = $this->teacher($request);
        if ($teacher && !$this->analytics->teacherHasStudent($teacher, $s->id)) abort(404);
        return $this->ok($this->analytics->student($s, $p));
    }

    /** GET /parent/children/{id}/analytics */
    public function child(Request $request, int $id)
    {
        $p = $this->period($request);
        $s = Student::whereKey($id)->whereHas('parents', fn ($q) => $q->whereKey($request->user()->id))->firstOrFail();
        return $this->ok($this->analytics->student($s, $p));
    }

    /** GET /student/analytics */
    public function mine(Request $request)
    {
        $p = $this->period($request);
        $s = Student::where('user_id', $request->user()->id)->firstOrFail();
        return $this->ok($this->analytics->student($s, $p));
    }

    private function period(Request $request): array
    {
        $f = $request->validate(['period' => 'nullable|in:month,year', 'month' => 'nullable|date_format:Y-m', 'academic_year_id' => 'nullable|integer']);
        return $this->analytics->period($f);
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
