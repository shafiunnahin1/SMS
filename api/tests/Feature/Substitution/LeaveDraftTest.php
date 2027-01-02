<?php

namespace Tests\Feature\Substitution;

use App\Jobs\{SendBellJob, SendSubstitutionSmsJob};
use App\Models\{AuditLog, LeaveApplication, LeaveSubstitutionEvent, LeaveSubstitutionSlot, LeaveType, Routine, Teacher, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D366 LCR.1: a teacher keeps a leave as a draft only they see, asks free teachers for each period, who accept or decline before
// anything is approved, and then hands it in. A draft uses no balance and claims nothing; an agreement on a leave that is not
// approved gives no class; nobody but the people concerned hears of it, and never the reason.
class LeaveDraftTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

    private array $s;
    private Teacher $free;
    private User $freeUser;
    private LeaveType $type;
    private Routine $sun;
    private Routine $mon;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_policy.own_work_gate' => true]);
        $this->travelTo('2030-01-01 08:00:00');
        $s = $this->s = $this->school('lcr');
        Tenancy::as($s['i'], function () use ($s) {
            $this->freeUser = User::create(['institution_id' => $s['i']->id, 'name' => 'Free teacher', 'email' => 'free@example.test', 'phone' => '01811111111', 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
            $this->free = Teacher::create(['user_id' => $this->freeUser->id, 'employee_id' => 'T-F']);
            $this->type = LeaveType::create(['name' => 'Casual', 'max_days_per_year' => 2, 'is_paid' => true]);
            $mk = fn ($day) => Routine::create(['program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'subject_id' => $s['bangla']->id, 'teacher_id' => Teacher::where('user_id', $s['karimUser']->id)->value('id'), 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '09:45']);
            [$this->sun, $this->mon] = [$mk('sun'), $mk('mon')];
        });
    }

    private function draft(array $more = [], ?User $as = null)
    {
        return $this->api('POST', $this->s['host'], 'teacher/leave', $as ?? $this->s['karimUser'], $more + ['leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-07', 'reason' => 'SECRET-REASON', 'draft' => true]);
    }

    private function slots(int $leave, ?User $as = null): array
    {
        return $this->api('GET', $this->s['host'], "hr/leaves/{$leave}/substitution-slots", $as ?? $this->s['karimUser'])->assertOk()->json('data.slots');
    }

    private function act(User $as, string $method, string $suffix, array $slot, array $body = [])
    {
        $this->withHeader('Idempotency-Key', 'k-' . uniqid('', true));
        try { return $this->api($method, $this->s['host'], "hr/leaves/{$slot['leave_id']}/substitution-slots/{$slot['id']}/{$suffix}", $as, $body + ['expected_versions' => ['slot' => $slot['version'], 'source' => $slot['source']]]); }
        finally { $this->flushHeaders(); }
    }

    private function bell(User $u, string $type): int
    {
        return $u->fresh()->notifications()->where('data->type', $type)->count();
    }

    public function test_a_draft_is_asked_for_answered_and_handed_in(): void
    {
        Queue::fake([SendSubstitutionSmsJob::class]);
        [$s, $h, $karim, $admin, $freeUser] = [$this->s, $this->s['host'], $this->s['karimUser'], $this->s['admin'], $this->freeUser];
        $id = $this->draft()->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->draft()->assertStatus(422);                                                    // one draft for a day

        // seen by its applicant alone
        $this->api('GET', $h, 'teacher/leave', $karim)->assertJsonPath('data.0.status', 'draft');
        $this->api('GET', $h, 'hr/leaves', $admin)->assertOk()->assertJsonCount(0, 'data');
        foreach ([$admin, $s['otherUser']] as $u) $this->api('GET', $h, "hr/leaves/{$id}/substitution-slots", $u)->assertNotFound();
        foreach (['approve', 'reject', 'cancel'] as $a) $this->api('PATCH', $h, "hr/leaves/{$id}/{$a}", $admin, ['reason' => 'x'])->assertNotFound();
        $this->assertSame([0, 0], [$this->bell($admin, 'staff_leave'), Tenancy::as($s['i'], fn () => AuditLog::where('model', 'LeaveApplication')->count())]);

        // the applicant sees who is free and asks; the asked teacher is told at once, without the reason and without an SMS
        [$a, $b] = $this->slots($id);
        $this->assertContains($this->free->id, array_column($this->api('GET', $h, "hr/leaves/{$id}/substitution-slots/{$a['id']}/candidates", $karim)->assertOk()->json('data'), 'id'));
        $ask = ['substitute_teacher_id' => (string) $this->free->id];
        $this->act($admin, 'PUT', 'offer', $a, $ask)->assertNotFound();
        $this->act($karim, 'PUT', 'nomination', $a, $ask)->assertOk()->assertJsonPath('data.events.0.result_status', 'offered');
        $this->act($karim, 'PUT', 'nomination', $b, $ask)->assertOk();
        $offers = $this->api('GET', $h, 'teacher/substitution-offers', $freeUser)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.leave_approved', false);
        $this->assertStringNotContainsString('SECRET-REASON', $offers->getContent() . $freeUser->fresh()->notifications()->get()->toJson());
        $this->assertSame(2, $this->bell($freeUser, 'leave_substitution'));
        Queue::assertNotPushed(SendSubstitutionSmsJob::class);

        // one is declined and asked of the same teacher again; the other is accepted, and then cannot be given back by the teacher
        [$a, $b] = $offers->json('data');
        $this->act($freeUser, 'PATCH', 'accept', $a)->assertOk();
        $this->act($freeUser, 'PATCH', 'decline', $b)->assertOk();
        $this->assertSame(2, $this->bell($karim, 'leave_substitution'));
        [$a, $b] = $this->slots($id);
        $this->assertSame(['confirmed', 'unassigned', 'offer_declined'], [$a['status'], $b['status'], $b['latest_event']]);
        $this->act($freeUser, 'PATCH', 'decline', $a)->assertStatus(409)->assertJsonPath('error', 'substitution_state_conflict');
        $this->act($karim, 'PUT', 'nomination', $b, $ask)->assertOk();

        // handed in with one agreed and one waiting: the answers stay, the approver sees them and is told once
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $s['otherUser'])->assertNotFound();
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertStatus(409);
        $this->api('GET', $h, 'hr/leaves?status=pending', $admin)->assertJsonCount(1, 'data');
        $this->assertSame(['confirmed', 'offered'], array_column($this->slots($id, $admin), 'status'));
        $this->assertSame(1, $this->bell($admin, 'staff_leave'));
        $this->act($freeUser, 'PATCH', 'accept', $this->slots($id)[1])->assertOk();         // answered while pending

        // agreed but not approved: no class, no attendance
        $this->tick($freeUser, ['period-att' => 'edit']);                                     // not for want of the page
        $this->travelTo('2030-01-06 09:10:00');
        $att = ['routine_id' => $this->sun->id, 'date' => '2030-01-06', 'records' => [['student_id' => $s['mine']->id, 'status' => 'present']]];
        $this->assertSame([], $this->api('GET', $h, 'teacher/periods/today', $freeUser)->assertOk()->json('data.periods'));
        $this->api('POST', $h, 'period-attendance', $freeUser, $att)->assertForbidden();

        // the applicant takes the second one back; the teacher is told; rejecting the leave ends the rest
        $this->act($karim, 'DELETE', 'nomination', $this->slots($id)[1])->assertOk();
        $before = $this->bell($freeUser, 'leave_substitution');
        $this->assertSame(4, $before);                                                        // asked twice, asked again, taken back
        Tenancy::as($s['i'], fn () => LeaveSubstitutionSlot::all()->each(fn ($x) => $this->assertSame($x->version, LeaveSubstitutionEvent::where('leave_substitution_slot_id', $x->id)->count())));
    }

    public function test_a_draft_claims_nothing_and_can_be_thrown_away(): void
    {
        [$s, $h, $karim, $admin] = [$this->s, $this->s['host'], $this->s['karimUser'], $this->s['admin']];
        $ask = ['substitute_teacher_id' => (string) $this->free->id];
        $id = $this->draft()->assertCreated()->json('data.id');
        $this->act($karim, 'PUT', 'nomination', $this->slots($id)[0], $ask)->assertOk();

        // the applicant is still free for others, and the office may enter the same days for them
        $theirs = $this->api('POST', $h, 'teacher/leave', $this->freeUser, ['leave_type_id' => $this->type->id, 'from_date' => '2030-01-08', 'to_date' => '2030-01-08', 'draft' => true])->assertCreated()->json('data.id');
        $this->assertNotNull($theirs);
        $entered = $this->api('POST', $h, 'hr/leaves', $admin, ['user_id' => $karim->id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-01-06', 'to_date' => '2030-01-07'])->assertCreated()->json('data.id');
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertStatus(422);    // the days are asked for already
        $this->assertCount(2, $this->slots($entered, $admin));

        // thrown away without a reason: the asked teacher is told, the office never sees it
        $this->api('PATCH', $h, "hr/leaves/{$id}/cancel", $s['otherUser'])->assertNotFound();
        $told = $this->bell($this->freeUser, 'leave_substitution');
        $this->api('PATCH', $h, "hr/leaves/{$id}/cancel", $karim)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame($told + 1, $this->bell($this->freeUser, 'leave_substitution'));
        $this->assertSame(['cancelled', 'cancelled'], array_column($this->slots($id), 'status'));
        $this->assertSame([$entered], array_column($this->api('GET', $h, 'hr/leaves', $admin)->json('data'), 'id'));
        $this->api('GET', $h, "hr/leaves/{$id}/substitution-slots", $admin)->assertNotFound();

        // the yearly limit is looked at again when it is handed in; a draft is the teacher's own only, and only on their own page
        $this->api('PATCH', $h, "hr/leaves/{$entered}/approve", $admin)->assertOk();
        $this->draft(['from_date' => '2030-01-13', 'to_date' => '2030-01-13'])->assertStatus(422);
        $this->api('POST', $h, 'hr/leaves', $admin, ['user_id' => $karim->id, 'leave_type_id' => $this->type->id, 'from_date' => '2030-02-03', 'to_date' => '2030-02-03', 'draft' => true])->assertStatus(422);
        $this->assertSame(1, Tenancy::as($s['i'], fn () => LeaveApplication::where('status', 'draft')->count()));   // Free's
    }

    public function test_a_period_added_meanwhile_gets_its_place_when_the_draft_is_handed_in(): void
    {
        [$s, $h, $karim] = [$this->s, $this->s['host'], $this->s['karimUser']];
        $id = $this->draft()->assertCreated()->json('data.id');
        Tenancy::as($s['i'], fn () => Routine::create(['program_id' => $s['p']->id, 'batch_id' => $s['b']->id, 'subject_id' => $s['bangla']->id, 'teacher_id' => $this->sun->teacher_id, 'day_of_week' => 'sun', 'start_time' => '11:00', 'end_time' => '11:45']));
        $this->withHeader('Idempotency-Key', 'hand-in');
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertOk();
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertOk();          // the same request again
        $this->flushHeaders();
        $this->assertCount(3, $this->slots($id));
        Queue::assertPushed(SendBellJob::class, 1);                                          // the approvers are told once
    }

    public function test_the_address_during_the_leave_is_seen_by_the_applicant_and_the_approvers_only(): void
    {
        ['host' => $h, 'karimUser' => $karim, 'admin' => $admin] = $this->s;
        $this->draft(['leave_address' => str_repeat('x', 256)])->assertUnprocessable()->assertJsonValidationErrors('leave_address');
        $id = $this->draft(['leave_address' => 'SECRET-ADDRESS'])->assertCreated()->assertJsonPath('data.leave_address', 'SECRET-ADDRESS')->json('data.id');
        $this->api('GET', $h, 'teacher/leave', $karim)->assertJsonPath('data.0.leave_address', 'SECRET-ADDRESS');
        $slot = $this->slots($id)[0];
        $this->act($karim, 'PUT', 'nomination', $slot, ['substitute_teacher_id' => (string) $this->free->id])->assertSuccessful();
        $this->api('PATCH', $h, "teacher/leave/{$id}/submit", $karim)->assertOk();
        $this->api('GET', $h, 'hr/leaves', $admin)->assertOk()->assertJsonPath('data.0.leave_address', 'SECRET-ADDRESS');

        // the one who is asked to take the class reads nothing of it, and it stands in no notice and no log
        foreach (['teacher/substitution-offers', 'teacher/leave', 'notifications'] as $path)
            $this->assertStringNotContainsString('SECRET-ADDRESS', $this->api('GET', $h, $path, $this->freeUser)->assertOk()->getContent(), $path);
        $this->api('GET', $h, 'hr/leaves', $this->freeUser)->assertForbidden();
        $this->api('PATCH', $h, "hr/leaves/{$id}/approve", $admin, ['leave_address' => 'Elsewhere'])->assertUnprocessable();   // not changed after handing in
        $this->api('PATCH', $h, "hr/leaves/{$id}/approve", $admin)->assertOk();
        Tenancy::as($this->s['i'], function () {
            foreach (['audit_logs', 'notifications', 'sms_logs', 'leave_substitution_operations', 'leave_substitution_events'] as $table)
                $this->assertStringNotContainsString('SECRET-ADDRESS', json_encode(\Illuminate\Support\Facades\DB::table($table)->get()), $table);
            $this->assertSame('SECRET-ADDRESS', LeaveApplication::sole()->leave_address);
        });
    }
}
