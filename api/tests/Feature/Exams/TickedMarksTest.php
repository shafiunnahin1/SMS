<?php

namespace Tests\Feature\Exams;

use App\Models\{ExamMarkSubmission, ExamResultSms, Result};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Access\PanelRequests;
use Tests\TestCase;

// D353 (3) and D162: a person with the exams page ticked works on the admin's exam pages, but submitted marks stay the head's - the
// person asks for an update with a reason and the head decides; a published mark is corrected by the head only (D161 (3)).
class TickedMarksTest extends TestCase
{
    use RefreshDatabase, ExamFixture, PanelRequests;

    public function test_a_ticked_person_submits_and_asks_and_only_the_head_decides(): void
    {
        $s = $this->school('tickmarks');
        $exam = $this->exam($s);
        $h = $s['host'];
        $subject = $s['bangla']->id;
        $people = ['teacher' => $s['karimUser'], 'accountant' => $this->makeUser($s['i'], 'accountant'), 'institution_staff' => $this->makeUser($s['i'], 'institution_staff')];
        $flow = fn ($as, string $action, array $extra = []) => $this->panel('POST', $h, "exams/{$exam}/subjects/{$subject}/submission", $as, ['action' => $action] + $extra);
        $head = fn (string $action) => $this->api('POST', $h, "exams/{$exam}/subjects/{$subject}/submission", $s['admin'], ['action' => $action])->assertOk();
        $bulk = fn ($as, int $mark) => $this->panel('POST', $h, 'results/bulk', $as, ['exam_id' => $exam, 'subject_id' => $subject, 'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => $mark]]]);
        foreach (['sister', 'other'] as $who) {
            $this->api('POST', $h, 'results/bulk', $s['admin'], ['exam_id' => $exam, 'subject_id' => $subject, 'rows' => [['student_id' => $s[$who]->id, 'marks_obtained' => 40]]])->assertOk();
        }
        foreach ($people as $role => $u) {
            $this->tick($u, ['results' => 'edit', 'exams' => 'edit']);
            $told = $s['admin']->fresh()->notifications()->count();
            $bulk($u, 60)->assertOk();
            $flow($u, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted');
            $bulk($u, 61)->assertStatus(422)->assertJsonPath('error', 'marks_submitted');
            $rid = Tenancy::as($s['i'], fn () => Result::where('student_id', $s['mine']->id)->where('subject_id', $subject)->value('id'));
            $this->panel('PUT', $h, "results/{$rid}", $u, ['marks_obtained' => 61])->assertStatus(422)->assertJsonPath('error', 'marks_submitted');
            $this->panel('DELETE', $h, "results/{$rid}", $u)->assertStatus(422)->assertJsonPath('error', 'marks_submitted');
            foreach (['reopen', 'approve', 'reject'] as $action) $flow($u, $action)->assertStatus(422)->assertJsonPath('error', 'marks_submission_state');
            $flow($u, 'request')->assertStatus(422);   // a reason is required
            $flow($u, 'request', ['reason' => 'Roll 1 typed wrong'])->assertOk()->assertJsonPath('data.status', 'unlock_requested');
            foreach (['reopen', 'approve', 'reject'] as $action) $flow($u, $action)->assertStatus(422)->assertJsonPath('error', 'marks_submission_state');
            $this->assertSame($told + 2, $s['admin']->fresh()->notifications()->count(), "the head is told of the submission and the request ({$role})");
            $head('approve');
            $bulk($u, 62)->assertOk();
            $flow($u, 'submit')->assertOk();
            $head('reopen');   // the head may also return them to draft: the next person starts again
            if ($role === 'teacher') continue;   // a teacher may enter marks by their own role (D298)
            $this->tick($u, ['results' => 'view', 'exams' => 'view']);
            $bulk($u, 63)->assertForbidden();
        }
        $this->assertSame('draft', Tenancy::as($s['i'], fn () => ExamMarkSubmission::sole()->status));
    }

    public function test_a_published_mark_is_corrected_by_the_head_only(): void
    {
        $s = $this->school('tickmarks2');
        $exam = $this->exam($s);
        $h = $s['host'];
        $u = $this->tick($s['karimUser'], ['results' => 'edit', 'exams' => 'edit']);
        $this->panel('POST', $h, 'results/bulk', $u, ['exam_id' => $exam, 'subject_id' => $s['bangla']->id, 'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 60]]])->assertOk();
        $this->panel('POST', $h, "exams/{$exam}/publish", $u)->assertOk();   // D299: publishing is every teacher's
        $rid = Tenancy::as($s['i'], fn () => Result::where('student_id', $s['mine']->id)->where('subject_id', $s['bangla']->id)->value('id'));
        $this->panel('PUT', $h, "results/{$rid}", $u, ['marks_obtained' => 65])->assertStatus(422)->assertJsonPath('error', 'exam_published');
        Tenancy::as($s['i'], fn () => $this->assertSame([60.0, 0], [(float) Result::find($rid)->marks_obtained, ExamResultSms::count()]));
        // D340 (5): nor deleted, on its own, with its subject or with the exam
        foreach (["results/{$rid}", "exams/{$exam}/subjects/{$s['bangla']->id}/marks?confirm=1", "exams/{$exam}/subjects/{$s['bangla']->id}?confirm=1", "exams/{$exam}?confirm=1"] as $path) {
            $this->panel('DELETE', $h, $path, $u)->assertStatus(422)->assertJsonPath('error', 'exam_published');
        }
        $this->api('PUT', $h, "results/{$rid}", $s['admin'], ['marks_obtained' => 65])->assertOk();
        Tenancy::as($s['i'], fn () => $this->assertSame([65.0, 1], [(float) Result::find($rid)->marks_obtained, ExamResultSms::where('kind', 'correction')->count()]));
    }
}
