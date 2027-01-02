<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicYear, Batch, Enrollment, Program, Student};
use App\Services\EnrollmentService;
use App\Support\{SessionLabel, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D349 YE.4: SSC/HSC session labels - started in class 9 / 11, kept in class 10 / 12, Y-1 for a direct class-10 admission,
// none without a board stage; a class-10 student kept after the year switch is an SSC examinee.
class SessionLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_labels_and_the_examinee_mark(): void
    {
        Queue::fake();
        $this->travelTo('2026-03-10 10:00:00');
        $i = $this->makeInstitution('sessions', 'school');
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $ids = Tenancy::as($i, function () {
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            $p = fn ($n, $stage) => Program::create(['name' => "Class $n", 'numeric_name' => $n, 'board_stage' => $stage]);
            [$c8, $c9, $c10, $c11] = [$p(8, null), $p(9, 'ssc_first'), $p(10, 'ssc_final'), $p(11, 'hsc_first')];
            $b = fn ($prog, $y) => Batch::create(['program_id' => $prog->id, 'name' => 'A', 'academic_year_id' => $y->id]);
            return ['y26' => $y26, 'y27' => $y27, 'b8' => $b($c8, $y26), 'b9' => $b($c9, $y26), 'b10_26' => $b($c10, $y26), 'b10_27' => $b($c10, $y27), 'b11' => $b($c11, $y26)];
        });
        $svc = app(EnrollmentService::class);
        $label = fn (Enrollment $e) => $e->refresh()->session_label;
        Tenancy::as($i, function () use ($svc, $ids, $label) {
            $st = fn ($n) => Student::create(['student_id' => "S-$n", 'guardian_phone' => "0171111113$n"]);
            $a = $st(1); $b = $st(2); $c = $st(3); $d = $st(4);
            $this->assertNull($label($svc->enroll($a, $ids['b8'], ['enrolled_at' => '2026-01-05'])));                     // no board stage
            $e9 = $svc->enroll($b, $ids['b9'], ['enrolled_at' => '2026-01-05']);
            $this->assertSame('2026-27', $label($e9));                                                                    // SSC from the year
            $svc->end($e9, 'promoted');
            $this->assertSame('2026-27', $label($svc->enroll($b, $ids['b10_27'], ['enrolled_at' => '2027-01-01'])));    // kept in class 10
            $this->assertSame('2025-26', $label($svc->enroll($c, $ids['b10_26'], ['enrolled_at' => '2026-01-05'])));    // direct class 10: Y-1
            $this->assertSame('2026-27', $label($svc->enroll($d, $ids['b11'], ['enrolled_at' => '2026-07-20'])));       // HSC from the admission date
            $this->assertSame(['label' => '2025-26', 'exam' => 'ssc', 'examinee' => false], SessionLabel::forStudent($c));
        });
        // after the year switch the class-10 student without a next-year place is an SSC examinee
        Tenancy::as($i, function () use ($ids) {
            $ids['y26']->update(['is_current' => false]); $ids['y27']->update(['is_current' => true]);
        });
        $c = Tenancy::as($i, fn () => Student::where('student_id', 'S-3')->first());
        $this->api('GET', $host, "students/{$c->id}", $admin)->assertOk()->assertJsonPath('data.session.label', '2025-26')->assertJsonPath('data.session.examinee', true);
        // the class setting is saved and shown
        $prog = Tenancy::as($i, fn () => Program::where('numeric_name', 8)->first());
        $this->api('PUT', $host, "programs/{$prog->id}", $admin, ['board_stage' => 'hsc_final'])->assertOk()->assertJsonPath('data.board_stage', 'hsc_final');
        $this->api('PUT', $host, "programs/{$prog->id}", $admin, ['board_stage' => 'bad'])->assertStatus(422);
    }
}
