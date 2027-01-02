<?php

namespace Tests\Feature\Exams;

use App\Models\{AuditLog, ExamMarkSubmission, ExamSubject, Result};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D340 DEL.1: a draft (or an empty row) never blocks deleting a subject or an exam; real marks need ?confirm=1 and are audited;
// one mark and all marks of a subject can be deleted; a published exam is deleted by admin only; another institution is 404.
class ExamDeleteTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_a_draft_never_blocks_and_marks_need_a_confirmation(): void
    {
        $s = $this->school('dl1');
        $id = $this->exam($s);
        $es = Tenancy::as($s['i'], fn () => ExamSubject::where('exam_id', $id)->where('subject_id', $s['physics']->id)->first());
        // a draft saved without any mark: a submission row and an empty result row
        Tenancy::as($s['i'], function () use ($es, $id, $s) {
            ExamMarkSubmission::create(['exam_subject_id' => $es->id, 'status' => 'draft']);
            Result::create(['exam_id' => $id, 'student_id' => $s['mine']->id, 'subject_id' => $s['physics']->id, 'is_absent' => false]);
        });
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['physics']->id}", $s['karimUser'])->assertOk();
        $this->assertSame([0, 0], Tenancy::as($s['i'], fn () => [ExamMarkSubmission::count(), Result::count()]));

        // real marks: refused without confirm, deleted with it, audited without amounts
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 40], ['student_id' => $s['sister']->id, 'is_absent' => true]]])->assertOk();
        $this->api('DELETE', $s['host'], "exams/{$id}", $s['admin'])->assertStatus(422)->assertJsonPath('error', 'in_use');
        $this->api('DELETE', $s['host'], "exams/{$id}?confirm=1", $s['admin'])->assertOk();
        Tenancy::as($s['i'], function () use ($id) {
            $this->assertSame([0, 0], [ExamSubject::where('exam_id', $id)->count(), Result::where('exam_id', $id)->count()]);
            $log = AuditLog::where('action', 'exam.deleted')->firstOrFail();
            $this->assertSame(2, $log->new_data['marks']);
        });
    }

    public function test_one_mark_and_all_marks_of_a_subject_are_deleted(): void
    {
        $s = $this->school('dl2');
        $id = $this->exam($s);
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 40], ['student_id' => $s['sister']->id, 'marks_obtained' => 50], ['student_id' => $s['other']->id, 'marks_obtained' => 60]]])->assertOk();
        $rid = Tenancy::as($s['i'], fn () => Result::where('student_id', $s['mine']->id)->value('id'));
        $this->api('DELETE', $s['host'], "results/{$rid}", $s['karimUser'])->assertOk();
        $this->assertSame(2, Tenancy::as($s['i'], fn () => Result::count()));
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['bangla']->id}/marks", $s['karimUser'])->assertStatus(422)->assertJsonPath('error', 'confirm_delete');
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['bangla']->id}/marks?confirm=1", $s['karimUser'])->assertOk()->assertJsonPath('data.deleted', 2);
        $this->assertSame(0, Tenancy::as($s['i'], fn () => Result::count()));
        // the cell is empty again: a mark can be entered
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 45]]])->assertOk();
    }

    public function test_a_published_exam_is_deleted_by_admin_only_and_other_institutions_get_404(): void
    {
        $s = $this->school('dl3');
        $id = $this->exam($s);
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['mine']->id, 'marks_obtained' => 40]]])->assertOk();
        $this->api('POST', $s['host'], "exams/{$id}/publish", $s['admin'])->assertOk();
        $rid = Tenancy::as($s['i'], fn () => Result::value('id'));

        $this->api('DELETE', $s['host'], "results/{$rid}", $s['karimUser'])->assertStatus(422)->assertJsonPath('error', 'exam_published');
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['physics']->id}?confirm=1", $s['karimUser'])->assertStatus(422)->assertJsonPath('error', 'exam_published');
        $this->api('DELETE', $s['host'], "exams/{$id}?confirm=1", $s['karimUser'])->assertStatus(422)->assertJsonPath('error', 'exam_published');
        // admin: a published subject without marks still needs the confirmation
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['physics']->id}", $s['admin'])->assertStatus(422)->assertJsonPath('error', 'subject_has_marks');
        $this->api('DELETE', $s['host'], "exams/{$id}/subjects/{$s['physics']->id}?confirm=1", $s['admin'])->assertOk();
        // nobody may enter marks after publishing (D159), deleting does not reopen it
        $this->api('POST', $s['host'], 'results/bulk', $s['admin'], ['exam_id' => $id, 'subject_id' => $s['bangla']->id,
            'rows' => [['student_id' => $s['sister']->id, 'marks_obtained' => 45]]])->assertStatus(422)->assertJsonPath('error', 'exam_published');

        $o = $this->school('dl4');
        $this->api('DELETE', $o['host'], "exams/{$id}?confirm=1", $o['admin'])->assertNotFound();
        $this->api('DELETE', $o['host'], "results/{$rid}", $o['admin'])->assertNotFound();
        $this->api('DELETE', $s['host'], "exams/{$id}?confirm=1", $s['admin'])->assertOk();
        $this->assertSame(0, Tenancy::as($s['i'], fn () => Result::count()));
    }
}
