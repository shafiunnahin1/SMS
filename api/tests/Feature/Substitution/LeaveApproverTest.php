<?php

namespace Tests\Feature\Substitution;

use App\Jobs\SendSubstitutionSmsJob;
use App\Models\{AuditLog, LeaveApplication, LeaveSubstitutionEvent, LeaveSubstitutionSlot, LeaveType, Routine, StaffMember, Teacher, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Access\PanelRequests;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D366 LCR.2: an approval keeps what was agreed and what still waits; an approver's own choice is confirmed at once, before and
// after the approval; a leave asked for by phone is entered with its substitutes in one step; nobody does it for themselves; the
// requests before approval have an SMS switch of their own.
class LeaveApproverTest extends TestCase
{
    use RefreshDatabase, ExamFixture, PanelRequests;

    private array $s;
    private Teacher $free;
    private Teacher $second;
    private LeaveType $type;
    private Routine $sun;
    private Routine $mon;
    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_policy.own_work_gate' => true]);
        $this->travelTo('2030-01-01 08:00:00');
        $s = $this->s = $this->school('lap');
        Tenancy::as($s['i'], function () use ($s) {
            $mk = function (string $name, string $phone) use ($s) {
                $u = User::create(['institution_id' => $s['i']->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'phone' => $phone, 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
                return Teacher::create(['user_id' => $u->id, 'employee_id' => 'T-' . $name]);
            };
            [$this->free, $this->second] = [$mk('Free', '01811111111'), $mk('Second', '01811111112')];
            $this->type = LeaveType::create(['name' => 'Casual', 'max_days_per_year' => 5, 'is_paid' => true]);
            $period = fn ($day) => Routine::create(['program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'subject_id' => $s['bangla']->id, 'teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id'), 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '09:45']);
            [$this->sun, $this->mon] = [$period('sun'), $period('mon')];
        });
        $this->approver = $this->tick($this->makeUser($s['i'], 'institution_staff'), ['leave' => 'edit']);
    }

    private function slots(int $leave): array
    {
        return $this->api('GET', $this->s['host'], "hr/leaves/{$leave}/substitution-slots", $this->s['admin'])->assertOk()->json('data.slots');
    }

    private function act(User $as, string $method, string $suffix, array $slot, array $body = [])
    {
        $this->withHeader('Idempotency-Key', 'k-' . uniqid('', true));
        try { return $this->{$as->is($this->approver) ? 'panel' : 'api'}($method, $this->s['host'], "hr/leaves/{$slot['leave_id']}/substitution-slots/{$slot['id']}/{$suffix}", $as, $body + ['expected_versions' => ['slot' => $slot['version'], 'source' => $slot['source']]]); }
        finally { $this->flushHeaders(); }
    }

    /** a leave of two periods, handed in: Free was asked for both and agreed to the first */
    private function asked(): int
    {
        $karim = $this->s['karimUser'];
        $id = $this->api('POST', $this->s['host'], 'teacher/leave', $karim, ['leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-07', 'reason' => 'SECRET-REASON'])->assertCreated()->json('data.id');
        foreach ($this->slots($id) as $x) $this->act($karim, 'PUT', 'nomination', $x, ['substitute_teacher_id' => (string) $this->free->id])->assertOk();
        $this->act($this->free->user, 'PATCH', 'accept', $this->slots($id)[0])->assertOk();
        return $id;
    }

    private function told(User $u): array
    {
        return $u->fresh()->notifications()->where('data->type', 'leave_substitution')->get()->map(fn ($n) => $n->data)->all();
    }

    private function brief(int $leave): array
    {
        return array_map(fn ($x) => [$x['status'], $x['substitute']['id'] ?? null, $x['latest_event']], $this->slots($leave));
    }

    public function test_an_approval_keeps_what_was_agreed_and_what_still_waits(): void
    {
        $id = $this->asked();
        $before = count($this->told($this->free->user));
        $this->panel('PATCH', $this->s['host'], "hr/leaves/{$id}/approve", $this->approver)->assertOk()->assertJsonMissingPath('cover_gaps');
        $this->assertSame([['confirmed', $this->free->id, 'leave_approved'], ['offered', $this->free->id, 'leave_approved']], $this->brief($id));
        $this->assertCount($before + 1, $this->told($this->free->user));                      // the class is theirs now; the open request is not told again
        $this->assertStringNotContainsString('SECRET-REASON', json_encode($this->told($this->free->user)));
        $this->act($this->free->user, 'PATCH', 'accept', $this->slots($id)[1])->assertOk();

        // the agreed teacher has the class without a second acceptance
        $this->tick($this->free->user, ['period-att' => 'edit']);
        $this->travelTo('2030-01-06 09:10:00');
        $this->api('POST', $this->s['host'], 'period-attendance', $this->free->user, ['routine_id' => $this->sun->id, 'date' => '2030-01-06', 'records' => [['student_id' => $this->s['mine']->id, 'status' => 'present']]])->assertCreated();
        Tenancy::as($this->s['i'], fn () => LeaveSubstitutionSlot::all()->each(fn ($x) => $this->assertSame($x->version, LeaveSubstitutionEvent::where('leave_substitution_slot_id', $x->id)->count())));
    }

    public function test_an_agreed_teacher_who_is_no_longer_free_becomes_a_gap(): void
    {
        $id = $this->asked();
        Tenancy::as($this->s['i'], fn () => LeaveApplication::create(['user_id' => $this->free->user_id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-06', 'total_days' => 1, 'status' => 'approved']));
        $this->api('PATCH', $this->s['host'], "hr/leaves/{$id}/approve", $this->s['admin'])->assertOk()
            ->assertJsonPath('cover_gaps', [['routine_id' => $this->sun->id, 'occurrence_date' => '2030-01-06', 'reason' => 'target_on_leave']]);
        $this->assertSame([['unassigned', null, 'cover_cleared'], ['offered', $this->free->id, 'leave_approved']], $this->brief($id));
    }

    public function test_an_approver_chooses_before_with_and_after_the_approval(): void
    {
        $id = $this->asked();
        $to = ['substitute_teacher_id' => (string) $this->second->id];

        // before approval: the open request goes to another teacher at once, both are told; an agreed one needs a reason
        $this->act($this->approver, 'PUT', 'offer', $this->slots($id)[1], $to)->assertOk()->assertJsonPath('data.events.0.result_status', 'confirmed');
        $this->assertSame(['confirmed', $this->second->id, 'cover_assigned'], $this->brief($id)[1]);
        $this->assertCount(1, $this->told($this->second->user));
        $this->act($this->approver, 'PUT', 'offer', $this->slots($id)[0], $to)->assertStatus(422);
        $this->act($this->second->user, 'PATCH', 'decline', $this->slots($id)[1])->assertStatus(409);

        // with it: one kept, one changed
        $choice = fn (Routine $r, string $date, Teacher $t) => ['routine_id' => $r->id, 'occurrence_date' => $date, 'substitute_teacher_id' => $t->id];
        $this->panel('PATCH', $this->s['host'], "hr/leaves/{$id}/approve", $this->approver, ['cover_choices' => [$choice($this->sun, '2030-01-06', $this->second), $choice($this->mon, '2030-01-07', $this->second)]])->assertOk();
        $this->assertSame([['confirmed', $this->second->id, 'cover_replaced'], ['confirmed', $this->second->id, 'leave_approved']], $this->brief($id));

        // after it
        $this->act($this->approver, 'PUT', 'offer', $this->slots($id)[0], ['substitute_teacher_id' => (string) $this->free->id, 'reason' => 'Second is needed elsewhere'])->assertOk();
        $this->act($this->approver, 'DELETE', 'offer', $this->slots($id)[1], ['reason' => 'x'])->assertOk();
        $this->assertSame([['confirmed', $this->free->id, 'cover_replaced'], ['unassigned', null, 'cover_cleared']], $this->brief($id));

        // the leave page to look at only decides nothing
        $this->tick($this->approver, ['leave' => 'view']);
        $this->act($this->approver, 'PUT', 'offer', $this->slots($id)[1], $to)->assertForbidden();
    }

    public function test_a_period_whose_routine_changed_twice_does_not_stop_the_approval(): void
    {
        $id = $this->asked();
        $edit = fn (string $from, string $till) => $this->api('PUT', $this->s['host'], "routines/{$this->sun->id}", $this->s['admin'], ['program_id' => $this->s['p']->id, 'batch_id' => $this->s['a']->id, 'subject_id' => $this->s['bangla']->id,
            'teacher_id' => $this->sun->teacher_id, 'day_of_week' => 'sun', 'start_time' => $from, 'end_time' => $till, 'room_no' => null])->assertOk();
        $edit('09:10', '09:55');
        $this->assertSame('cancelled', $this->brief($id)[0][0]);
        $this->api('PATCH', $this->s['host'], "hr/leaves/{$id}/approve", $this->s['admin'], ['cover_choices' => [['routine_id' => $this->mon->id, 'occurrence_date' => '2030-01-07', 'substitute_teacher_id' => $this->free->id]]])->assertOk();
        $this->assertSame([['unassigned', null, 'source_refreshed'], ['offered', $this->free->id, 'leave_approved']], $this->brief($id));
        $this->assertSame('09:10', substr($this->slots($id)[0]['source_start_time'], 0, 5));
    }

    public function test_a_leave_asked_for_by_phone_is_entered_with_its_substitutes_in_one_step(): void
    {
        [$h, $karim] = [$this->s['host'], $this->s['karimUser']];
        $plan = $this->panel('GET', $h, "hr/leaves/cover-plan?user_id={$karim->id}&from_date=2030-01-06&to_date=2030-01-07", $this->approver)->assertOk()->json('data.periods');
        $this->assertSame([[$this->sun->id, '2030-01-06', '09:00'], [$this->mon->id, '2030-01-07', '09:00']], array_map(fn ($p) => [$p['routine_id'], $p['occurrence_date'], $p['source_start_time']], $plan));
        $who = fn (string $date) => $this->panel('GET', $h, "hr/leaves/cover-plan/candidates?user_id={$karim->id}&routine_id={$this->sun->id}&occurrence_date={$date}", $this->approver);
        $this->assertContains($this->free->id, array_column($who('2030-01-06')->assertOk()->json('data'), 'id'));
        $this->assertNotContains($this->sun->teacher_id, array_column($who('2030-01-06')->json('data'), 'id'));
        $who('2030-01-07')->assertNotFound();                                                 // not a period of that day
        $this->panel('GET', $h, "hr/leaves/cover-plan?user_id={$karim->id}&from_date=2030-01-06&to_date=2031-01-07", $this->approver)->assertStatus(422);

        // never a teacher of another institution
        $theirs = $this->school('lapx')['karimUser']->id;
        $this->panel('GET', $h, "hr/leaves/cover-plan?user_id={$theirs}&from_date=2030-01-06&to_date=2030-01-07", $this->approver)->assertNotFound();
        $this->panel('GET', $h, "hr/leaves/cover-plan/candidates?user_id={$theirs}&routine_id={$this->sun->id}&occurrence_date=2030-01-06", $this->approver)->assertNotFound();

        $choice = fn (Routine $r, string $date, ?Teacher $t) => ['routine_id' => $r->id, 'occurrence_date' => $date, 'substitute_teacher_id' => $t?->id];
        $body = ['user_id' => $karim->id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-07', 'reason' => 'SECRET-REASON', 'approve' => true,
            'cover_choices' => [$choice($this->sun, '2030-01-06', $this->free), $choice($this->mon, '2030-01-07', null)]];
        $rows = fn () => Tenancy::as($this->s['i'], fn () => LeaveApplication::count());
        // nothing is kept when the choices are wrong
        $this->panel('POST', $h, 'hr/leaves', $this->approver, ['cover_choices' => [$body['cover_choices'][0]]] + $body)->assertStatus(422);
        $this->assertSame(0, $rows());

        $enter = function () use ($h, $body) {
            $this->withHeader('Idempotency-Key', 'phone-1');
            try { return $this->panel('POST', $h, 'hr/leaves', $this->approver, $body); } finally { $this->flushHeaders(); }
        };
        $id = $enter()->assertCreated()->assertJsonPath('data.status', 'approved')->json('data.id');
        $this->assertSame([$id, 1], [$enter()->assertCreated()->json('data.id'), $rows()]);   // the same request again
        $this->assertSame([['confirmed', $this->free->id], ['unassigned', null]], array_map(fn ($x) => array_slice($x, 0, 2), $this->brief($id)));
        $this->assertCount(1, $this->told($this->free->user));
        $log = Tenancy::as($this->s['i'], fn () => AuditLog::where('model', 'LeaveApplication')->where('model_id', $id)->orderBy('id')->get());
        $this->assertSame([['leave.requested', $this->approver->id], ['leave.approved', $this->approver->id]], $log->map(fn ($l) => [$l->action, $l->user_id])->all());

        // a staff member's leave too; `approve` is not a field of a teacher's own request
        $staff = Tenancy::as($this->s['i'], fn () => StaffMember::create(['name' => 'Office', 'designation' => 'Clerk', 'employee_id' => 'S-9', 'joining_date' => '2029-01-01', 'status' => 'active']));
        $this->panel('POST', $h, 'hr/leaves', $this->approver, ['staff_id' => $staff->id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-01-08', 'to_date' => '2030-01-08', 'approve' => true])->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->api('POST', $h, 'teacher/leave', $karim, ['leave_type_id' => $this->type->id, 'from_date' => '2030-01-09', 'to_date' => '2030-01-09', 'approve' => true])->assertStatus(422);
    }

    public function test_nobody_enters_or_approves_their_own_leave(): void
    {
        $h = $this->s['host'];
        $this->approver = $this->tick($this->second->user, ['leave' => 'edit']);              // a teacher who has the leave page
        $body = ['leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-06'];
        foreach ([true, false] as $approve) $this->panel('POST', $h, 'hr/leaves', $this->approver, $body + ['user_id' => $this->approver->id] + ($approve ? ['approve' => true] : []))->assertForbidden();
        $id = $this->api('POST', $h, 'teacher/leave', $this->approver, $body)->assertCreated()->json('data.id');
        $this->panel('PATCH', $h, "hr/leaves/{$id}/approve", $this->approver)->assertForbidden();
        $this->api('PATCH', $h, "hr/leaves/{$id}/approve", $this->s['admin'])->assertOk();
    }

    public function test_requests_before_approval_go_by_sms_only_when_the_admin_switches_them_on(): void
    {
        Queue::fake([SendSubstitutionSmsJob::class]);
        $h = $this->s['host'];
        $this->api('GET', $h, 'admin/settings/sms-events', $this->s['admin'])->assertOk()->assertJsonPath('data.events.cover_request', 'off');
        $id = $this->asked();
        Queue::assertNotPushed(SendSubstitutionSmsJob::class);
        $this->api('PATCH', $h, "hr/leaves/{$id}/cancel", $this->s['karimUser'], ['reason' => 'Not needed'])->assertOk();
        Queue::assertPushed(SendSubstitutionSmsJob::class, 2);                                // the end of the covers: the switch of every other cover notice
        $this->api('PUT', $h, 'admin/settings/sms-events', $this->s['admin'], ['events' => ['cover_request' => 'auto']])->assertOk();
        $this->asked();
        Queue::assertPushed(SendSubstitutionSmsJob::class, 4);                                // two requests; the applicant has no phone
    }

    public function test_the_application_on_paper_names_the_substitutes_and_is_only_for_the_applicant_and_the_approvers(): void
    {
        [$h, $karim, $admin] = [$this->s['host'], $this->s['karimUser'], $this->s['admin']];
        $id = $this->asked();
        $data = fn (int $leave) => Tenancy::as($this->s['i'], fn () => app(\App\Services\Hr\LeaveApplicationPdf::class)->data(LeaveApplication::with(['user', 'staff', 'type'])->findOrFail($leave)));
        $covers = fn (int $leave) => array_map(fn ($c) => [$c['name'], $c['state'], count($c['periods'])], $data($leave)['covers']);
        [$free, $second] = [$this->free->user->name, $this->second->user->name];
        $this->assertSame([[$free, 'accepted', 1], [$free, 'waiting', 1]], $covers($id));

        // the applicant's own and an approver's: a real file; nobody else's
        foreach ([$this->api('GET', $h, "teacher/leave/{$id}/application.pdf", $karim), $this->api('GET', $h, "hr/leaves/{$id}/application.pdf", $admin), $this->panel('GET', $h, "hr/leaves/{$id}/application.pdf", $this->approver)] as $r)
            $this->assertStringStartsWith('%PDF-', $r->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->api('GET', $h, "teacher/leave/{$id}/application.pdf", $this->free->user)->assertNotFound();
        $this->api('GET', $h, "hr/leaves/{$id}/application.pdf", $karim)->assertForbidden();
        $this->api('GET', $h, 'teacher/leave', $karim)->assertOk()->assertJsonPath('data.0.printable', true);

        // the approver gives the second period to another teacher; the leave days are those of today
        $this->panel('PATCH', $h, "hr/leaves/{$id}/approve", $this->approver)->assertOk();
        $this->act($this->approver, 'PUT', 'offer', $this->slots($id)[1], ['substitute_teacher_id' => (string) $this->second->id])->assertOk();
        $this->assertEqualsCanonicalizing([[$free, 'accepted', 1], [$second, 'given', 1]], $covers($id));
        $this->assertSame([5, 2, 3], array_values(\Illuminate\Support\Arr::only($data($id)['balances'][2030][0], ['allowed', 'used', 'remaining'])));

        // a cancelled one says so and names no substitute
        $this->api('PATCH', $h, "hr/leaves/{$id}/cancel", $admin, ['reason' => 'Plans changed'])->assertOk();
        $this->assertSame([true, null], [$data($id)['over'], $data($id)['covers']]);
        $html = Tenancy::as($this->s['i'], fn () => view('pdf.leave-application', $data($id) + ['institution' => $this->s['i'], 'theme' => ['primary_color' => '#000000'], 'logo' => null, 'locale' => 'bn', 'dir' => 'ltr'])->render());
        $this->assertStringContainsString('<div class="void">' . __('hr.form.cancelled') . '</div>', $html);

        // a draft has no paper, before or after it is thrown away
        $draft = $this->api('POST', $h, 'teacher/leave', $karim, ['leave_type_id' => $this->type->id, 'from_date' => '2030-02-03', 'to_date' => '2030-02-03', 'draft' => true])->assertCreated()->json('data.id');
        foreach ([false, true] as $thrown) {
            if ($thrown) $this->api('PATCH', $h, "hr/leaves/{$draft}/cancel", $karim, ['reason' => 'Not needed'])->assertOk();
            $this->api('GET', $h, "teacher/leave/{$draft}/application.pdf", $karim)->assertNotFound();
            $this->api('GET', $h, "hr/leaves/{$draft}/application.pdf", $admin)->assertNotFound();
            $this->api('GET', $h, 'teacher/leave', $karim)->assertOk()->assertJsonPath('data.0.printable', false);
        }

        // a staff member: empty lines for the names
        $staff = Tenancy::as($this->s['i'], fn () => StaffMember::create(['name' => 'Office', 'designation' => 'Clerk', 'employee_id' => 'S-9', 'joining_date' => '2029-01-01', 'status' => 'active']));
        $theirs = $this->api('POST', $h, 'hr/leaves', $admin, ['staff_id' => $staff->id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-01-08', 'to_date' => '2030-01-08'])->assertCreated()->json('data.id');
        $this->assertSame([[], 'Office', 'Clerk'], [$data($theirs)['covers'], $data($theirs)['name'], $data($theirs)['designation']]);
        $this->assertStringStartsWith('%PDF-', $this->api('GET', $h, "hr/leaves/{$theirs}/application.pdf", $admin)->assertOk()->getContent());
    }
}
