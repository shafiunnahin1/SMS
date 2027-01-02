<?php

namespace Tests\Feature\Analytics;

use App\Models\{AcademicYear, Attendance, Exam, FeeCategory, FeePayment, Result, RiskFlag, Student, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D248 ANL.1: monthly and yearly analytics from existing data - student, batch, institution; published exams only, absent = 0 %,
// leave days not counted, weak below 40 %; the yearly view compares with the previous academic year. Access: the admin all,
// the accountant only the fee figures, a teacher only their own batches and students, a parent own children, a student themself.
class AnalyticsTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_figures_periods_and_access(): void
    {
        $this->travelTo('2026-11-14 10:00:00');
        $s = $this->school('anl');   // Karim teaches A (class teacher below); Mine and Other in A, Sister in B
        $h = $s['host'];
        $admin = $s['admin'];
        $karim = $s['karimUser'];
        $accountant = $this->makeUser($s['i'], 'accountant');
        [$mine, $other, $sister] = [$s['mine'], $s['other'], $s['sister']];
        $studentUser = User::find($mine->user_id);
        $studentUser->forceFill(['must_change_password' => false])->save();

        Tenancy::as($s['i'], function () use ($s, $mine, $other, $sister) {
            $s['a']->forceFill(['teacher_id' => \App\Models\Teacher::where('user_id', $s['karimUser']->id)->value('id')])->save();
            AcademicYear::forceCreate(['name' => '2025', 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'is_current' => false]);
            AcademicYear::forceCreate(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $mine->forceFill(['admission_date' => '2026-02-01'])->save();
            $other->forceFill(['admission_date' => '2026-02-01'])->save();
            $sister->forceFill(['admission_date' => '2025-03-01'])->save();

            $exam = fn ($name, $end, $status = 'published') => Exam::forceCreate(['name' => $name, 'program_id' => $s['p']->id, 'exam_type' => 'term', 'academic_year' => substr($end, 0, 4), 'start_date' => $end, 'end_date' => $end, 'status' => $status])->id;
            $res = fn ($e, $st, $sub, $pct, $pass, $absent = false) => Result::forceCreate(['exam_id' => $e, 'student_id' => $st->id, 'subject_id' => $sub->id, 'marks_obtained' => $pct, 'percentage' => $pct, 'is_pass' => $pass, 'is_absent' => $absent]);
            $e1 = $exam('Half yearly', '2026-03-10');
            $e2 = $exam('Annual', '2026-06-10');
            $e3 = $exam('Draft', '2026-03-12', 'completed');   // not published: never counted
            $e0 = $exam('Old', '2025-06-10');
            $res($e1, $mine, $s['bangla'], 80, true); $res($e1, $mine, $s['physics'], 30, false);
            $res($e2, $mine, $s['bangla'], 70, true); $res($e2, $mine, $s['physics'], 40, true);
            $res($e3, $mine, $s['bangla'], 0, false);
            $res($e0, $mine, $s['bangla'], 50, true); $res($e0, $mine, $s['physics'], 50, true);
            $res($e1, $other, $s['bangla'], 60, true); $res($e1, $other, $s['physics'], 0, false, true);   // absent: 0 %, not passed

            $att = fn ($st, $date, $status) => Attendance::forceCreate(['student_id' => $st->id, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'date' => $date, 'status' => $status]);
            foreach (['2026-03-01' => 'present', '2026-03-02' => 'present', '2026-03-03' => 'present', '2026-03-04' => 'late', '2026-03-05' => 'absent', '2026-03-08' => 'leave'] as $d => $st) $att($mine, $d, $st);
            $att($mine, '2025-05-01', 'present'); $att($mine, '2025-05-02', 'absent');

            $cat = FeeCategory::forceCreate(['name' => 'Tuition', 'frequency' => 'monthly', 'amount' => 0]);
            $pay = fn ($amt, $at, $no) => FeePayment::forceCreate(['student_id' => $mine->id, 'fee_category_id' => $cat->id, 'amount' => $amt, 'paid_amount' => $amt, 'receipt_no' => $no, 'paid_at' => $at, 'month' => substr($at, 0, 7)]);
            $pay('500.00', '2026-04-05 10:00:00', 'R-1'); $pay('300.00', '2025-04-01 10:00:00', 'R-0');

            RiskFlag::forceCreate(['student_id' => $other->id, 'batch_id' => $s['a']->id, 'kind' => 'attendance', 'level' => 'high', 'details' => [], 'status' => 'open', 'computed_on' => '2026-10-01']);
            RiskFlag::forceCreate(['student_id' => $mine->id, 'batch_id' => $s['a']->id, 'kind' => 'dues', 'level' => 'watch', 'details' => [], 'status' => 'resolved', 'computed_on' => '2025-10-01']);
        });

        // student, yearly: exams, subjects (Physics weak), attendance (leave not counted), the previous academic year
        $y = $this->api('GET', $h, "analytics/students/{$mine->id}?period=year", $admin)->assertOk()->json('data');
        $this->assertSame(['year', '2026-01-01', '2026-12-31', '2026', '2025'], [$y['period']['type'], $y['period']['from'], $y['period']['to'], $y['period']['label'], $y['period']['previous']['label']]);
        $this->assertSame([['Half yearly', 55, false], ['Annual', 55, true]], array_map(fn ($e) => [$e['name'], $e['avg_percentage'], $e['passed']], $y['results']['exams']));
        $subjects = collect($y['results']['subjects'])->keyBy('name');
        $this->assertSame([75, false, 70, 80], [$subjects['বাংলা']['avg_percentage'], $subjects['বাংলা']['weak'], $subjects['বাংলা']['lowest'], $subjects['বাংলা']['highest']]);
        $this->assertSame([35, true], [$subjects['পদার্থবিজ্ঞান']['avg_percentage'], $subjects['পদার্থবিজ্ঞান']['weak']]);
        $this->assertSame(['পদার্থবিজ্ঞান'], $y['results']['weak_subjects']);
        $this->assertSame([55, 80, 3, 1, 1, 1], [$y['results']['avg_percentage'], $y['attendance']['rate'], $y['attendance']['present'], $y['attendance']['late'], $y['attendance']['absent'], $y['attendance']['leave']]);
        $this->assertCount(12, $y['attendance']['series']);
        $this->assertSame(['2026-03', 80], [$y['attendance']['series'][2]['bucket'], $y['attendance']['series'][2]['rate']]);
        $this->assertSame([50, 50], [$y['previous']['avg_percentage'], $y['previous']['attendance_rate']]);

        // student, monthly: only March, a day series, no comparison
        $m = $this->api('GET', $h, "analytics/students/{$mine->id}?period=month&month=2026-03", $admin)->assertOk()->json('data');
        $this->assertSame(['Half yearly'], array_column($m['results']['exams'], 'name'));
        $this->assertCount(31, $m['attendance']['series']);
        $this->assertArrayNotHasKey('previous', $m);
        $this->assertNull($m['period']['previous']);
        $this->api('GET', $h, "analytics/students/{$mine->id}?period=week", $admin)->assertStatus(422);
        $this->api('GET', $h, "analytics/students/{$mine->id}?month=2026-13", $admin)->assertStatus(422);

        // batch A, yearly: average over both students, pass rate over exam sheets (Mine fails e1, passes e2; Other absent in e1)
        $b = $this->api('GET', $h, "analytics/batches/{$s['a']->id}?period=year", $karim)->assertOk()->json('data');
        $this->assertSame([2, 46.67, 33.33], [$b['students'], $b['results']['avg_percentage'], $b['results']['pass_rate']]);
        $this->assertSame([[$mine->id, 1], [$other->id, 2]], array_map(fn ($x) => [$x['id'], $x['roll_no']], $b['student_list']));   // ANL.2 drill-down
        $this->assertSame([['Half yearly', 42.5, 0, 2], ['Annual', 55, 100, 1]], array_map(fn ($e) => [$e['name'], $e['avg_percentage'], $e['pass_rate'], $e['students']], $b['results']['exams']));
        $this->assertSame([80, 50, 100], [$b['attendance']['rate'], $b['previous']['avg_percentage'], $b['previous']['pass_rate']]);

        // institution: the admin sees everything, the accountant only the fee figures, a teacher nothing
        $i = $this->api('GET', $h, 'analytics/institution?period=year', $admin)->assertOk()->json('data');
        $this->assertSame([3, 2, 1], [$i['students']['active'], $i['students']['admissions'], $i['previous']['admissions']]);
        $this->assertSame(2, collect($i['students']['admission_series'])->firstWhere('bucket', '2026-02')['value']);
        $this->assertSame([46.67, 33.33, 80], [$i['results']['avg_percentage'], $i['results']['pass_rate'], $i['attendance']['rate']]);
        $this->assertSame([1, 1, 0, 1], [$i['risk']['open']['attendance']['high'], $i['risk']['open_total'], $i['risk']['open']['dues']['watch'], $i['risk']['raised']]);
        $this->assertSame(['500.00', '300.00'], [$i['fees']['collected'], $i['previous']['collected']]);
        $this->assertSame('500.00', collect($i['fees']['series'])->firstWhere('bucket', '2026-04')['collected']);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $i['fees']['due']);
        $acc = $this->api('GET', $h, 'analytics/institution?period=month&month=2026-04', $accountant)->assertOk()->json('data');
        $this->assertSame(['period', 'fees'], array_keys($acc));
        $this->assertSame('500.00', $acc['fees']['collected']);
        $this->assertCount(30, $acc['fees']['series']);
        $this->api('GET', $h, 'analytics/institution', $karim)->assertForbidden();
        $this->api('GET', $h, "analytics/students/{$mine->id}", $accountant)->assertForbidden();

        // a teacher: only their own batch and its students
        $this->api('GET', $h, "analytics/batches/{$s['b']->id}", $karim)->assertNotFound();
        $this->api('GET', $h, "analytics/students/{$sister->id}", $karim)->assertNotFound();
        $this->api('GET', $h, "analytics/students/{$mine->id}?period=year", $karim)->assertOk()->assertJsonPath('data.results.avg_percentage', 55);

        // a parent: own children only; a student: themself
        $this->api('GET', $h, "parent/children/{$mine->id}/analytics?period=year", $s['parent'])->assertOk()->assertJsonPath('data.student.id', $mine->id);
        $this->api('GET', $h, "parent/children/{$other->id}/analytics", $s['parent'])->assertNotFound();
        $this->api('GET', $h, "analytics/students/{$mine->id}", $s['parent'])->assertForbidden();
        $this->api('GET', $h, 'student/analytics?period=year', $studentUser)->assertOk()->assertJsonPath('data.student.id', $mine->id)->assertJsonPath('data.results.avg_percentage', 55);
        $this->api('GET', $h, 'analytics/institution', $studentUser)->assertForbidden();

        // no academic year: the yearly view falls back to the calendar year
        Tenancy::as($s['i'], fn () => AcademicYear::query()->update(['is_current' => false]));
        $this->assertSame(['2026-01-01', '2025'], [($c = $this->api('GET', $h, 'student/analytics?period=year', $studentUser)->json('data.period'))['from'], $c['previous']['label']]);
    }
}
