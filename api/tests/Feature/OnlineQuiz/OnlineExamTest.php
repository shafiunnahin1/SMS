<?php

namespace Tests\Feature\OnlineQuiz;

use App\Models\{Batch, ExamAttempt, Institution, OnlineExam, PlatformSetting, Program, SmsCreditTransaction, Student, Subject, Teacher, User};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D247 OQZ.1 (extended-features.md section 4): the teacher's own exams for a program / batch and subject they teach; questions until the
// first start; publishing (checks, the camera fee from the central wallet, 422 on too little balance, one in-app notice each); one attempt
// in the window; pages served by the server, no way back, a page's own time; timed scoring min + (max - min) x (1 - seconds / limit);
// answers never leave before the result; short answers marked by hand; ranks (own rank only for the student); staff keys; the Super
// Admin fees; another institution 404.
class OnlineExamTest extends TestCase
{
    use RefreshDatabase;

    private function setUpSchool(string $slug): array
    {
        Queue::fake();
        $this->travelTo('2026-12-05 09:00:00');
        $i = $this->makeInstitution($slug, 'school');
        $i->forceFill(['enabled_modules' => null])->save();
        $admin = $this->makeUser($i, 'admin');
        $tu = User::create(['institution_id' => $i->id, 'name' => 'Rina', 'email' => "rina-{$slug}@example.test", 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
        $tu->forceFill(['must_change_password' => false])->save();
        $d = Tenancy::as($i, function () use ($tu) {
            $t = Teacher::create(['user_id' => $tu->id, 'employee_id' => 'T-1', 'status' => 'active']);
            $p = Program::create(['name' => 'Class 8']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A']);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'B']);
            $math = Subject::create(['name' => 'Math', 'program_id' => $p->id, 'teacher_id' => $t->id]);
            $eng = Subject::create(['name' => 'English', 'program_id' => $p->id]);
            $svc = app(StudentService::class);
            return ['t' => $t, 'p' => $p, 'a' => $a, 'b' => $b, 'math' => $math, 'eng' => $eng,
                'rafi' => $svc->create(['name' => 'Rafi', 'guardian_phone' => '01711111111'], $a),
                'mitu' => $svc->create(['name' => 'Mitu', 'guardian_phone' => '01722222222'], $a),
                'nila' => $svc->create(['name' => 'Nila', 'guardian_phone' => '01733333333'], $b)];
        });
        return [$i, $admin, $tu, $d, $this->hostOf($i)];
    }

    private function studentUser(Institution $i, Student $s): User
    {
        $u = User::find(Tenancy::as($i, fn () => Student::find($s->id)->user_id));
        $u->forceFill(['must_change_password' => false])->save();
        return $u;
    }

    public function test_timed_paged_exam_from_publishing_to_ranks(): void
    {
        [$i, $admin, $tu, $d, $host] = $this->setUpSchool('oqz1');
        $base = ['program_id' => $d['p']->id, 'batch_id' => $d['a']->id, 'subject_id' => $d['math']->id, 'title' => 'Speed quiz', 'duration_minutes' => 30,
            'start_time' => '2026-12-05 10:00:00', 'end_time' => '2026-12-05 12:00:00', 'timed_scoring' => true, 'questions_per_page' => 1, 'no_back' => true,
            'shuffle_questions' => false, 'show_result_instantly' => true, 'pass_marks' => 5];
        // the teacher: only a subject they teach, the batch must be in the program, end after start
        $this->api('POST', $host, 'online-exams', $tu, ['subject_id' => $d['eng']->id] + $base)->assertStatus(422)->assertJsonValidationErrors('subject_id');
        $this->api('POST', $host, 'online-exams', $tu, ['end_time' => '2026-12-05 09:30:00'] + $base)->assertStatus(422)->assertJsonValidationErrors('end_time');
        $e = $this->api('POST', $host, 'online-exams', $tu, $base)->assertCreated()->json('data');

        // timed scoring: mcq / true_false only, each with lowest marks and a time
        $this->api('POST', $host, "online-exams/{$e['id']}/questions", $tu, ['question' => 'Why?', 'type' => 'short_answer', 'correct_answer' => 'x', 'marks' => 5])->assertStatus(422);
        $this->api('POST', $host, "online-exams/{$e['id']}/questions", $tu, ['question' => '2+2', 'type' => 'mcq', 'options' => ['3', '4'], 'correct_answer' => 'B', 'marks' => 10])->assertStatus(422);
        $this->api('POST', $host, "online-exams/{$e['id']}/questions", $tu, ['question' => '2+2', 'type' => 'mcq', 'options' => ['3', '4'], 'correct_answer' => 'C', 'marks' => 10, 'min_marks' => 2, 'time_limit_seconds' => 60])->assertStatus(422);
        $q1 = $this->api('POST', $host, "online-exams/{$e['id']}/questions", $tu, ['question' => '2+2', 'type' => 'mcq', 'options' => ['3', '4'], 'correct_answer' => 'b', 'marks' => 10, 'min_marks' => 2, 'time_limit_seconds' => 60, 'explanation' => 'Count'])->assertCreated()->json('data');
        $q2 = $this->api('POST', $host, "online-exams/{$e['id']}/questions", $tu, ['question' => 'Sky is blue', 'type' => 'true_false', 'correct_answer' => 'True', 'marks' => 4, 'min_marks' => 1, 'time_limit_seconds' => 30])->assertCreated()->json('data');

        // publishing: no fee without the camera; one in-app notice each in the audience (batch A only)
        $this->api('POST', $host, "online-exams/{$e['id']}/publish", $tu)->assertOk()->assertJsonPath('data.status', 'published');
        $rafi = $this->studentUser($i, $d['rafi']);
        $mitu = $this->studentUser($i, $d['mitu']);
        $nila = $this->studentUser($i, $d['nila']);
        $this->assertSame([1, 0], [$rafi->notifications()->count(), $nila->notifications()->count()]);
        $this->assertSame(0, Tenancy::as($i, fn () => SmsCreditTransaction::count()));
        $this->api('GET', $host, 'student/online-exams', $nila)->assertOk()->assertJsonCount(0, 'data');
        $this->api('POST', $host, "online-exams/{$e['id']}/start", $nila)->assertNotFound();
        $this->api('POST', $host, "online-exams/{$e['id']}/start", $rafi)->assertStatus(422);   // not open yet

        // Rafi: page 1 served at 10:00:00, answered right after 32 s -> 30 s counted of 60 -> 2 + round(8 x 0.5) = 6
        $this->travelTo('2026-12-05 10:00:00');
        $s = $this->api('POST', $host, "online-exams/{$e['id']}/start", $rafi)->assertOk()->json('data');
        $this->assertSame([2, 1], [$s['pages'], $s['page']['number']]);
        $this->assertArrayNotHasKey('correct_answer', $s['page']['questions'][0]);
        $this->assertStringNotContainsString('Count', json_encode($s));
        $this->travelTo('2026-12-05 10:00:32');
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $rafi, ['answers' => [$q1['id'] => 'B', $q2['id'] => 'true']])->assertOk()
            ->assertJsonPath('data.refused', [$q2['id']]);   // page 2 not served yet
        $this->api('POST', $host, "online-exams/{$e['id']}/page", $rafi, ['page' => 2])->assertOk();
        $this->api('POST', $host, "online-exams/{$e['id']}/page", $rafi, ['page' => 1])->assertStatus(422);   // no way back
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $rafi, ['answers' => [$q1['id'] => 'A']])->assertOk()->assertJsonPath('data.refused', [$q1['id']]);
        $this->travelTo('2026-12-05 10:01:20');   // 48 s on a 30 s question -> 0
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $rafi, ['answers' => [$q2['id'] => 'true']])->assertOk();
        $this->api('POST', $host, "online-exams/{$e['id']}/events", $rafi, ['type' => 'fullscreen_exit'])->assertOk();
        $r = $this->api('POST', $host, "online-exams/{$e['id']}/submit", $rafi)->assertOk()->json('data');
        $this->assertSame([true, 6, 14, 'graded', 1, 1], [$r['visible'], $r['score'], $r['total_marks'], $r['status'], $r['rank'], $r['of']]);
        $this->api('POST', $host, "online-exams/{$e['id']}/start", $rafi)->assertStatus(422);   // once

        // Mitu starts and never submits: closed at start + 30 min + grace; whatever was saved counts
        $this->api('POST', $host, "online-exams/{$e['id']}/start", $mitu)->assertOk();
        $this->travelTo('2026-12-05 10:00:05');
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $mitu, ['answers' => [$q1['id'] => 'B']])->assertOk();
        $this->travelTo('2026-12-05 11:00:00');
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $mitu, ['answers' => [$q1['id'] => 'A']])->assertStatus(422);
        $m = $this->api('GET', $host, "online-exams/{$e['id']}/my-result", $mitu)->assertOk()->json('data');
        $this->assertSame([10, 1, 2], [$m['score'], $m['rank'], $m['of']]);
        $this->assertArrayNotHasKey('leaderboard', $m);

        // the teacher / admin: everyone in the audience, the full ranking; a student cannot see it
        $res = $this->api('GET', $host, "online-exams/{$e['id']}/results", $tu)->assertOk()->json('data');
        $this->assertSame([2, ['Mitu', 'Rafi']], [$res['sat'], collect($res['students'])->pluck('name')->all()]);
        $this->assertSame(1, collect($res['students'])->firstWhere('name', 'Rafi')['exits']);
        $this->assertSame([10, 6], collect($this->api('GET', $host, "online-exams/{$e['id']}/leaderboard", $admin)->assertOk()->json('data'))->pluck('score')->all());
        $this->api('GET', $host, "online-exams/{$e['id']}/leaderboard", $rafi)->assertForbidden();
        // questions are frozen once someone started; only a draft can be deleted
        $this->api('PUT', $host, "online-exam-questions/{$q1['id']}", $tu, ['question' => 'x', 'type' => 'mcq', 'options' => ['3', '4'], 'correct_answer' => 'A', 'marks' => 10, 'min_marks' => 2, 'time_limit_seconds' => 60])->assertStatus(422);
        $this->api('DELETE', $host, "online-exams/{$e['id']}", $tu)->assertStatus(422);

        // another institution 404
        $j = $this->makeInstitution('oqz9', 'school');
        $this->api('GET', $this->hostOf($j), "online-exams/{$e['id']}", $this->makeUser($j, 'admin'))->assertNotFound();
        $jStudent = Tenancy::as($j, fn () => app(StudentService::class)->create(['name' => 'Other', 'guardian_phone' => '01799999999'], Batch::create(['program_id' => Program::create(['name' => 'P'])->id, 'name' => 'X'])));
        foreach (['start', 'page', 'answers', 'events', 'submit'] as $verb) $this->api('POST', $this->hostOf($j), "online-exams/{$e['id']}/{$verb}", $this->studentUser($j, $jStudent), ['page' => 1, 'answers' => ['1' => 'A'], 'type' => 'page_hidden'])->assertNotFound();
        $this->api('GET', $this->hostOf($j), "online-exams/{$e['id']}/my-result", $this->studentUser($j, $jStudent))->assertNotFound();
    }

    public function test_short_answers_camera_fee_staff_keys_and_super_fees(): void
    {
        [$i, $admin, $tu, $d, $host] = $this->setUpSchool('oqz2');
        $super = $this->makeUser(null, 'super_admin');
        $central = 'admin.' . config('tenancy.base_domain');
        $this->api('PUT', $central, 'super/online-quiz-fees', $super, ['photo' => '50.555', 'video' => '100'])->assertStatus(422);
        $this->api('PUT', $central, 'super/online-quiz-fees', $super, ['photo' => '50.5', 'video' => '100'])->assertOk()->assertJsonPath('data.photo', '50.50')->assertJsonPath('data.video', '100.00');

        $e = $this->api('POST', $host, 'online-exams', $admin, ['program_id' => $d['p']->id, 'subject_id' => $d['eng']->id, 'title' => 'Essay', 'duration_minutes' => 20,
            'start_time' => '2026-12-05 10:00:00', 'end_time' => '2026-12-05 11:00:00', 'proctor_mode' => 'video'])->assertCreated()->json('data');
        $this->api('POST', $host, "online-exams/{$e['id']}/publish", $admin)->assertStatus(422);   // no questions
        $bulk = "1. Capital of Bangladesh?\nA. Dhaka\nB. Khulna\nAnswer: A\n2. Write about rain.";
        $this->api('POST', $host, "online-exams/{$e['id']}/questions/bulk", $admin, ['text' => $bulk])->assertOk();
        $this->api('GET', $host, "online-exams/{$e['id']}/questions", $admin)->assertJsonCount(0, 'data');   // the preview saves nothing
        $this->api('POST', $host, "online-exams/{$e['id']}/questions", $admin, ['question' => 'Capital?', 'type' => 'mcq', 'options' => ['Dhaka', 'Khulna'], 'correct_answer' => 'A', 'marks' => 2])->assertCreated();
        $short = $this->api('POST', $host, "online-exams/{$e['id']}/questions", $admin, ['question' => 'Write about rain', 'type' => 'short_answer', 'correct_answer' => 'free', 'marks' => 8])->assertCreated()->json('data');

        // the camera fee from the central wallet: too little = 422 and nothing published; then charged once
        $i->forceFill(['sms_balance' => '99.99'])->save();
        $this->api('POST', $host, "online-exams/{$e['id']}/publish", $admin)->assertStatus(422)->assertJsonPath('error', 'wallet_balance_too_low');
        $this->assertSame('draft', Tenancy::as($i, fn () => OnlineExam::find($e['id'])->status));
        $i->forceFill(['sms_balance' => '150.00'])->save();
        $this->api('POST', $host, "online-exams/{$e['id']}/publish", $admin)->assertOk()->assertJsonPath('data.charged_amount', '100.00');
        $this->assertSame('50.00', (string) $i->fresh()->sms_balance);
        $tx = Tenancy::as($i, fn () => SmsCreditTransaction::latest('id')->first());
        $this->assertSame(['online_quiz', '-100.00'], [$tx->type, (string) $tx->amount]);

        // the whole program sits; the short answer waits for the teacher
        $this->travelTo('2026-12-05 10:00:00');
        $nila = $this->studentUser($i, $d['nila']);
        $s = $this->api('POST', $host, "online-exams/{$e['id']}/start", $nila)->assertOk()->json('data');
        $ids = collect($s['page']['questions'])->pluck('id');
        $mcq = $ids->first(fn ($id) => $id !== $short['id']);
        $this->api('POST', $host, "online-exams/{$e['id']}/answers", $nila, ['answers' => [$mcq => 'A', $short['id'] => 'Rain is water.']])->assertOk()->assertJsonPath('data.refused', []);
        $r = $this->api('POST', $host, "online-exams/{$e['id']}/submit", $nila)->assertOk()->json('data');
        $this->assertSame(['submitted', false], [$r['status'], $r['visible']]);   // results only after end_time
        $this->assertArrayNotHasKey('score', $r);
        $attempt = Tenancy::as($i, fn () => ExamAttempt::where('online_exam_id', $e['id'])->value('id'));
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/grade", $admin, ['marks' => [$short['id'] => 9]])->assertStatus(422);
        $this->api('PATCH', $host, "exam-attempts/{$attempt}/grade", $admin, ['marks' => [$short['id'] => 6]])->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', 8);
        $this->api('GET', $host, "exam-attempts/{$attempt}", $tu)->assertNotFound();   // not the teacher's exam

        // staff keys
        $i->forceFill(['staff_department_mode' => 'department'])->save();
        $staff = function (string $name, array $keys) use ($i, $admin) {
            $u = User::create(['institution_id' => $i->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'Secret@1234', 'role' => 'institution_staff', 'is_active' => true]);
            $u->forceFill(['must_change_password' => false])->save();
            $dep = Tenancy::as($i, function () use ($u, $name, $keys, $admin) {
                $svc = app(\App\Services\DepartmentService::class);
                $dep = $svc->create($admin, ['name' => "Dept {$name}"]);
                $m = $svc->addMember($admin, $dep->id, ['user_id' => $u->id]);
                $svc->assignDuties($admin, $m->id, ['duty_ids' => [$svc->createDuty($admin, $dep->id, ['code' => strtoupper($name), 'name' => $name, 'permission_keys' => $keys])->id]]);
                return $dep->id;
            });
            return [$u, $dep];
        };
        $as = function (User $u, int $dep, string $method, string $path, array $body = []) use ($host) {
            $this->app['auth']->forgetGuards();
            return $this->json($method, "http://{$host}/api/v1/{$path}", $body, ['Authorization' => 'Bearer ' . $u->createToken('t')->plainTextToken, 'X-Department-Id' => (string) $dep]);
        };
        [$reader, $rd] = $staff('QuizReader', ['staff.online_quiz.read']);
        $as($reader, $rd, 'GET', "online-exams/{$e['id']}/results")->assertOk();
        $as($reader, $rd, 'DELETE', "online-exams/{$e['id']}")->assertForbidden();
    }
}
