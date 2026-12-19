<?php

namespace Tests\Feature\OnlineQuiz;

use App\Models\{AuditLog, Batch, ExamAttempt, ExamAttemptRecording, Institution, Program, Student, Subject, Teacher, User};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// D247 OQZ.4: camera parts uploaded during the student's own running attempt (photo exams take images only; a retried part is not stored
// twice); only the examiner who made the exam and the admin list them, each view audited; the examiner cancels an attempt with a reason
// (score 0, out of the ranking, the student and parents told, answers and recordings kept) and only the admin restores it; recordings
// are deleted 30 days after the exam ends; another institution 404.
class OnlineExamProctorTest extends TestCase
{
    use RefreshDatabase;

    private function studentUser(Institution $i, Student $s): User
    {
        $u = User::find(Tenancy::as($i, fn () => Student::find($s->id)->user_id));
        $u->forceFill(['must_change_password' => false])->save();
        return $u;
    }

    public function test_recordings_cancel_restore_and_purge(): void
    {
        Queue::fake();
        Storage::fake('private');
        $this->travelTo('2026-12-05 09:00:00');
        $i = $this->makeInstitution('oqp1', 'school');
        $i->forceFill(['enabled_modules' => null, 'sms_balance' => '500.00'])->save();
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $mk = function (string $name) use ($i) {
            $u = User::create(['institution_id' => $i->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            $u->forceFill(['must_change_password' => false])->save();
            return [$u, Tenancy::as($i, fn () => Teacher::create(['user_id' => $u->id, 'employee_id' => "T-{$name}", 'status' => 'active']))];
        };
        [$rina, $rt] = $mk('Rina');
        [$kamal] = $mk('Kamal');
        $d = Tenancy::as($i, function () use ($rt) {
            $p = Program::create(['name' => 'Class 8']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $sub = Subject::create(['name' => 'Math', 'program_id' => $p->id, 'teacher_id' => $rt->id]);
            $svc = app(StudentService::class);
            return ['p' => $p, 'sub' => $sub, 'rafi' => $svc->create(['name' => 'Rafi', 'guardian_phone' => '01711111111'], $a), 'mitu' => $svc->create(['name' => 'Mitu', 'guardian_phone' => '01722222222'], $a)];
        });
        $e = $this->api('POST', $host, 'online-exams', $rina, ['program_id' => $d['p']->id, 'subject_id' => $d['sub']->id, 'title' => 'Watched', 'duration_minutes' => 30,
            'start_time' => '2026-12-05 10:00:00', 'end_time' => '2026-12-05 11:00:00', 'proctor_mode' => 'photo', 'show_result_instantly' => true])->assertCreated()->json('data');
        $q = $this->api('POST', $host, "online-exams/{$e['id']}/questions", $rina, ['question' => '2+2', 'type' => 'mcq', 'options' => ['3', '4'], 'correct_answer' => 'B', 'marks' => 5])->assertCreated()->json('data');
        $this->api('POST', $host, "online-exams/{$e['id']}/publish", $rina)->assertOk();

        $this->travelTo('2026-12-05 10:00:00');
        $rafi = $this->studentUser($i, $d['rafi']);
        $mitu = $this->studentUser($i, $d['mitu']);
        $img = fn () => UploadedFile::fake()->image('p.jpg', 160, 120);
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => $img(), 'sequence' => 1])->assertNotFound();   // not started
        foreach ([$rafi, $mitu] as $u) $this->api('POST', $host, "online-exams/{$e['id']}/start", $u)->assertOk();
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => UploadedFile::fake()->create('v.webm', 100, 'video/webm'), 'sequence' => 1])->assertStatus(422);
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => $img(), 'sequence' => 1])->assertCreated();
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => $img(), 'sequence' => 1])->assertOk();   // a retried part
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => $img(), 'sequence' => 2])->assertCreated();
        $parts = Tenancy::as($i, fn () => ExamAttemptRecording::orderBy('sequence')->get());
        $this->assertSame([[1, 'photo'], [2, 'photo']], $parts->map(fn ($r) => [$r->sequence, $r->kind])->all());
        Storage::disk('private')->assertExists($parts[0]->path);
        foreach ([$rafi, $mitu] as $u) {
            $this->api('POST', $host, "online-exams/{$e['id']}/answers", $u, ['answers' => [$q['id'] => 'B']])->assertOk();
            $this->api('POST', $host, "online-exams/{$e['id']}/submit", $u)->assertOk();
        }
        $this->api('POST', $host, "online-exams/{$e['id']}/recordings", $rafi, ['file' => $img(), 'sequence' => 3])->assertStatus(422);   // submitted
        $attempt = Tenancy::as($i, fn () => ExamAttempt::where('student_id', $d['rafi']->id)->value('id'));

        // only the examiner and the admin see the recordings, each view audited
        $this->api('GET', $host, "exam-attempts/{$attempt}/recordings", $kamal)->assertNotFound();
        $this->assertCount(2, $this->api('GET', $host, "exam-attempts/{$attempt}/recordings", $rina)->assertOk()->json('data'));
        $this->api('GET', $host, "exam-attempts/{$attempt}/recordings", $admin)->assertOk();
        $this->assertSame(2, Tenancy::as($i, fn () => AuditLog::where('action', 'online_exam.recordings_viewed')->count()));
        $this->api('GET', $host, "exam-attempts/{$attempt}/recordings", $rafi)->assertForbidden();

        // cancel: score 0, out of the ranking, told; the teacher cannot restore, the admin can
        $before = $rafi->notifications()->count();
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/cancel", $rina, ['reason' => ''])->assertStatus(422);
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/cancel", $kamal, ['reason' => 'Phone seen on camera'])->assertNotFound();
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/cancel", $rina, ['reason' => 'Phone seen on camera'])->assertOk()->assertJsonPath('data.score', 0);
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/cancel", $rina, ['reason' => 'Again'])->assertStatus(422);
        $this->assertSame($before + 1, $rafi->notifications()->count());
        $parent = Tenancy::as($i, fn () => Student::find($d['rafi']->id)->parents()->first());
        $this->assertSame(1, $parent->notifications()->get()->where('data.type', 'online_exam_cancelled')->count());
        $this->api('GET', $host, "online-exams/{$e['id']}/my-result", $rafi)->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.visible', false);
        $this->assertSame(['Mitu'], collect($this->api('GET', $host, "online-exams/{$e['id']}/leaderboard", $rina)->json('data'))->pluck('name')->all());
        $this->assertSame('Phone seen on camera', $this->api('GET', $host, "exam-attempts/{$attempt}", $rina)->assertOk()->json('data.cancel_reason'));
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/restore", $rina)->assertForbidden();
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/restore", $admin)->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', 5);
        $this->assertCount(2, $this->api('GET', $host, "online-exams/{$e['id']}/leaderboard", $admin)->json('data'));

        // another institution
        $j = $this->makeInstitution('oqp2', 'school');
        $this->api('GET', $this->hostOf($j), "exam-attempts/{$attempt}/recordings", $this->makeUser($j, 'admin'))->assertNotFound();
        $other = Tenancy::as($j, fn () => app(StudentService::class)->create(['name' => 'X', 'guardian_phone' => '01799999999'], Batch::create(['program_id' => Program::create(['name' => 'P'])->id, 'name' => 'B'])));
        $this->api('POST', $this->hostOf($j), "online-exams/{$e['id']}/recordings", $this->studentUser($j, $other), ['file' => $img(), 'sequence' => 9])->assertNotFound();

        // the purge: kept for 30 days after the exam ends, then deleted with the file
        $this->travelTo('2027-01-03 12:00:00');
        $this->artisan('online-exams:purge-recordings')->assertSuccessful();
        $this->assertSame(2, Tenancy::as($i, fn () => ExamAttemptRecording::count()));
        $this->travelTo('2027-01-05 12:00:00');
        $this->artisan('online-exams:purge-recordings')->assertSuccessful();
        $this->assertSame(0, Tenancy::as($i, fn () => ExamAttemptRecording::count()));
        Storage::disk('private')->assertMissing($parts[0]->path);
        $this->assertSame(2, Tenancy::as($i, fn () => ExamAttempt::count()), 'attempts stay');
    }
}
