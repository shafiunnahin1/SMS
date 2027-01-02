<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, AcademicYear, Batch, Enrollment, FeeCategory, Program, Student, YearStudent};
use App\Services\{EnrollmentService, FeeService};
use App\Services\Academic\YearSwitchService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D399 YR.1: the whole class moves into the started year - without a section, with the admission fee unpaid, joined with what was done by
// hand, once after the admin's word in a year that had started before; the page tells who did not move and why
class YearMoveTest extends TestCase
{
    use RefreshDatabase;

    private array $n = [];

    private function school(string $sub = 'ymschool'): array
    {
        $this->travelTo('2026-12-20 10:00:00');
        $i = $this->makeInstitution($sub, 'school');
        $s = Tenancy::as($i, function () {
            $fee = FeeCategory::create(['name' => 'সেশন চার্জ', 'amount' => 1000, 'frequency' => 'yearly', 'completes_admission' => true]);
            $y26 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $y27 = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);
            [$five, $six] = [Program::create(['name' => 'Five', 'numeric_name' => 5]), Program::create(['name' => 'Six', 'numeric_name' => 6])];
            $old = Batch::create(['program_id' => $five->id, 'name' => 'A', 'academic_year_id' => $y26->id]);
            return compact('fee', 'y26', 'y27', 'five', 'six', 'old');
        });
        return [$i, $s];
    }

    private function student(array $s, int $n, ?Batch $in = null): Student
    {
        $st = Student::create(['student_id' => "M-$n", 'guardian_phone' => '01711111' . str_pad((string) $n, 3, '0', STR_PAD_LEFT)]);
        if ($in !== false) app(EnrollmentService::class)->enroll($st, $in ?? $s['old'], ['enrolled_at' => '2026-01-05', 'roll_no' => $n]);
        return $st;
    }

    private function place(array $s, Student $st, array $more = []): YearStudent
    {
        return YearStudent::create($more + ['academic_year_id' => $s['y27']->id, 'program_id' => $s['six']->id, 'student_id' => $st->id, 'source' => 'promotion', 'promoted_at' => '2026-12-01', 'admitted_at' => '2026-12-01', 'status' => 'waiting']);
    }

    private function active(Student $st): ?Enrollment { return Enrollment::with('batch')->where('student_id', $st->id)->where('status', 'active')->first(); }

    public function test_unpaid_and_without_section_moves_and_a_missing_roll_follows_the_last(): void
    {
        [$i, $s] = $this->school();
        [$a, $b] = Tenancy::as($i, function () use ($s) {
            [$a, $b] = [$this->student($s, 1), $this->student($s, 2)];
            $this->place($s, $a);                       // no roll
            $this->place($s, $b, ['roll_no' => 41]);
            return [$a, $b];
        });
        $this->travelTo('2027-01-01 09:25:00');
        $this->artisan('academic:switch-years')->expectsOutputToContain('switched=1 enrolled=2 waiting=0 failed=0');
        Tenancy::as($i, function () use ($s, $a, $b) {
            $this->assertSame([41, 42], [(int) $this->active($b)->roll_no, (int) $this->active($a)->roll_no]);
            $this->assertSame(1, Batch::where('whole_class', true)->count());
            $this->assertSame($this->active($a)->batch_id, $this->active($b)->batch_id);
            $this->assertSame(42, YearStudent::where('student_id', $a->id)->value('roll_no'));
            // the session charge is listed once, on the enrollment
            $lines = app(FeeService::class)->dueLines($a->fresh())->where('fee_category_id', $s['fee']->id)->values();
            $this->assertSame([['1000.00', '2027']], $lines->map(fn ($l) => [$l['amount'], $l['period']])->all());
        });
    }

    public function test_who_was_moved_by_hand_is_joined_and_never_enrolled_twice(): void
    {
        [$i, $s] = $this->school();
        $this->travelTo('2027-01-02 09:37:00');
        $this->actingAs($this->makeUser($i, 'admin'), 'sanctum');
        Tenancy::as($i, function () use ($s) {
            AcademicYear::whereKey($s['y26']->id)->update(['is_current' => false]);
            AcademicYear::whereKey($s['y27']->id)->update(['is_current' => true]);
            $hand = $this->student($s, 1); $other = $this->student($s, 2);
            $this->place($s, $hand, ['roll_no' => 9]); $this->place($s, $other, ['roll_no' => 10]);
            $sec = Batch::create(['program_id' => $s['six']->id, 'name' => 'A', 'academic_year_id' => $s['y27']->id]);
            app(\App\Services\Documents\PromotionService::class)->promote([$hand->id], $sec->id);
            $wrong = Batch::create(['program_id' => $s['five']->id, 'name' => 'Repeat', 'academic_year_id' => $s['y27']->id]);
            app(\App\Services\Documents\PromotionService::class)->promote([$other->id], $wrong->id);
            $e = $this->active($hand);
            $this->assertCount(1, app(FeeService::class)->dueLines($hand->fresh())->where('fee_category_id', $s['fee']->id), 'asked once before the join too');

            $this->assertSame(['enrolled' => 1, 'waiting' => 0, 'failed' => 1], app(YearSwitchService::class)->take($s['y27']->fresh()));
            $p = YearStudent::where('student_id', $hand->id)->first();
            $this->assertSame(['active', $e->id, $sec->id, 9], [$p->status, $p->enrollment_id, $p->batch_id, $p->roll_no]);
            $this->assertSame([(int) $e->roll_no, 1], [(int) $this->active($hand)->roll_no, Enrollment::where('student_id', $hand->id)->where('academic_year_id', $s['y27']->id)->count()]);
            $this->assertCount(1, app(FeeService::class)->dueLines($hand->fresh())->where('fee_category_id', $s['fee']->id));
            $this->assertSame('other_class', YearStudent::where('student_id', $other->id)->value('move_error'));
        });
    }

    public function test_a_year_that_had_started_waits_for_the_admin_and_the_page_tells_who_and_why(): void
    {
        [$i, $s] = $this->school('ymconfirm');
        $admin = $this->makeUser($i, 'admin');
        $url = "http://ymconfirm.schoolapp.com/api/v1/academic/years/{$s['y27']->id}/moves";
        $this->travelTo('2027-01-02 12:00:00');
        [$go, $new, $gone, $stay] = Tenancy::as($i, function () use ($s) {
            AcademicYear::whereKey($s['y26']->id)->update(['is_current' => false]);
            AcademicYear::whereKey($s['y27']->id)->update(['is_current' => true, 'needs_move_confirm' => true]);
            [$go, $gone, $stay] = [$this->student($s, 1), $this->student($s, 2), $this->student($s, 3)];
            $new = Student::create(['student_id' => 'M-4', 'guardian_phone' => '01711111004']);
            $this->place($s, $go, ['roll_no' => 1]); $this->place($s, $gone, ['roll_no' => 2]);
            $this->place($s, $new, ['roll_no' => 3, 'source' => 'admission', 'promoted_at' => null]);
            return [$go, $new, $gone, $stay];
        });
        $this->artisan('academic:switch-years')->expectsOutputToContain('switched=0 enrolled=0 waiting=3 failed=0');
        $d = $this->actingAs($admin, 'sanctum')->getJson($url)->assertOk()->json('data');
        $this->assertSame([true, true, 0, 2, 1, 1], [$d['started'], $d['needs_confirm'], $d['moved'], $d['ready'], $d['stuck'], $d['not_promoted_count']]);
        $this->assertSame('admission_fee', $d['classes'][0]['stuck'][0]['reason']);
        $this->assertSame(['Five', $stay->id], [$d['not_promoted'][0]['program']['name'], $d['not_promoted'][0]['students'][0]['id']]);

        $this->postJson($url, ['ready' => 5])->assertStatus(409)->assertJsonPath('error', 'year_moves_changed');
        $this->assertNull(Tenancy::as($i, fn () => $this->active($go)->batch->whole_class ?: null));
        Tenancy::as($i, fn () => Student::whereKey($gone->id)->update(['status' => 'inactive']));
        $this->postJson($url, ['ready' => 2])->assertStatus(202);
        Tenancy::as($i, function () use ($s, $go, $new, $gone, $stay) {
            $this->assertSame($s['six']->id, $this->active($go)->program_id);
            $this->assertNull($this->active($new), 'a newcomer who has not paid waits');
            $this->assertSame([$s['five']->id, 'student_not_active'], [$this->active($gone)->program_id, YearStudent::where('student_id', $gone->id)->value('move_error')]);
            $this->assertSame($s['five']->id, $this->active($stay)->program_id, 'not promoted: stays');
            // D399 YR.2: who has moved already can be put in a section too; the enrollment stays the same
            $sec = Batch::create(['program_id' => $s['six']->id, 'name' => 'A', 'academic_year_id' => $s['y27']->id]);
            $was = $this->active($go)->id;
            app(\App\Services\Academic\YearSectionService::class)->transfer($s['y27'], [$go->id], $sec->id);
            $this->assertSame([$was, $sec->id], [$this->active($go)->id, $this->active($go)->batch_id]);
        });
    }

    public function test_a_promotion_given_after_the_start_moves_at_once_and_a_paid_month_is_not_asked_again(): void
    {
        [$i, $s] = $this->school('ymlate');
        $admin = $this->makeUser($i, 'admin');
        [$st, $fee] = Tenancy::as($i, function () use ($s) {
            $fee = FeeCategory::create(['name' => 'মাসিক বেতন', 'amount' => 500, 'frequency' => 'monthly']);
            Enrollment::query()->update(['academic_year_id' => null]);
            return [$this->student($s, 1), $fee];
        });
        $this->travelTo('2027-02-10 10:00:00');
        $this->artisan('academic:switch-years')->expectsOutputToContain('switched=1 enrolled=0');
        Tenancy::as($i, function () use ($s, $st, $fee, $admin) {
            $this->assertTrue(collect(app(\App\Services\Academic\YearService::class)->list())->firstWhere('name', '2027')['promotions_due']);
            Enrollment::where('student_id', $st->id)->update(['academic_year_id' => null]);   // as on older rows
            $line = app(FeeService::class)->dueLines($st->fresh())->firstWhere('period', '2027-01');
            app(FeeService::class)->collect($st->fresh(), [['key' => $line['key'], 'paid_amount' => '500']], 'cash', []);
        });
        $this->actingAs($admin, 'sanctum')->postJson("http://ymlate.schoolapp.com/api/v1/academic/years/{$s['y27']->id}/promote", ['program_id' => $s['six']->id, 'student_ids' => [$st->id]])
            ->assertOk()->assertJsonPath('data.promoted', 1);
        Tenancy::as($i, function () use ($s, $st, $fee) {
            $e = $this->active($st);
            $this->assertSame([$s['six']->id, '2027-01-01', 1], [$e->program_id, $e->enrolled_at->toDateString(), (int) $e->roll_no]);
            $this->assertSame(['2027-02'], app(FeeService::class)->dueLines($st->fresh())->where('fee_category_id', $fee->id)->pluck('period')->values()->all());
            $this->assertFalse(collect(app(\App\Services\Academic\YearService::class)->list())->firstWhere('name', '2027')['promotions_due']);
        });
    }

    public function test_a_pending_admission_of_the_year_is_joined_and_a_full_section_stops_nobody_else(): void
    {
        [$i, $s] = $this->school('ymmix');
        $this->travelTo('2027-01-01 01:25:00');
        Tenancy::as($i, function () use ($s) {
            $full = Batch::create(['program_id' => $s['six']->id, 'name' => 'A', 'academic_year_id' => $s['y27']->id, 'max_capacity' => 1]);
            $new = Student::create(['student_id' => 'M-9', 'guardian_phone' => '01711111009']);
            $e = app(EnrollmentService::class)->enroll($new, $full, ['admission' => true, 'enrolled_at' => '2026-12-15']);
            $this->assertSame('pending', $e->status);
            $this->place($s, $new, ['source' => 'admission', 'promoted_at' => null, 'admitted_direct' => true, 'status' => 'confirmed', 'roll_no' => 1, 'batch_id' => $full->id]);
            [$a, $b] = [$this->student($s, 1), $this->student($s, 2)];
            $this->place($s, $a, ['roll_no' => 2, 'batch_id' => $full->id]);
            $this->place($s, $b, ['roll_no' => 3, 'program_id' => $s['five']->id, 'source' => 'repeat', 'promoted_at' => null]);
            AcademicYear::whereKey($s['y26']->id)->update(['is_current' => false]); AcademicYear::whereKey($s['y27']->id)->update(['is_current' => true]);
            $this->assertSame(['enrolled' => 2, 'waiting' => 0, 'failed' => 1], app(YearSwitchService::class)->take($s['y27']->fresh()));
            $this->assertSame([$e->id, 'active'], [$this->active($new)->id, $this->active($new)->status]);
            $this->assertSame('section_full', YearStudent::where('student_id', $a->id)->value('move_error'));
            $this->assertSame('A', $this->active($a)->batch->name); $this->assertSame($s['five']->id, $this->active($a)->program_id, 'nothing half done');
            $this->assertTrue($this->active($b)->batch->whole_class, 'the same class again, unpaid');
        });
    }

    public function test_last_years_examinees_do_not_hold_the_rolls_of_a_group_wide_sequence(): void
    {
        [$i, $s] = $this->school('ymgroup');
        Tenancy::as($i, function () use ($s, $i) {
            $i->update(['settings' => ['roll_scope' => 'group'] + ($i->settings ?? [])]);
            $ten = Program::create(['name' => 'Ten', 'numeric_name' => 10, 'has_groups' => true, 'board_stage' => 'ssc_final']);
            $sci = AcademicGroup::create(['code' => 'science', 'name' => 'Science', 'sort_order' => 1]);
            $old = Batch::create(['program_id' => $ten->id, 'group_id' => $sci->id, 'name' => 'A', 'academic_year_id' => $s['y26']->id]);
            $exam = $this->student($s, 1, $old); $up = $this->student($s, 2);
            $this->place($s, $up, ['program_id' => $ten->id, 'group_id' => $sci->id, 'roll_no' => 1]);
            $this->travelTo('2027-01-01 02:25:00');
            app(YearSwitchService::class)->run();
            $this->assertSame([1, true], [(int) $this->active($up)->roll_no, $this->active($up)->batch->whole_class]);
            $this->assertSame($old->id, $this->active($exam)->batch_id, 'the examinee stays');
            $this->assertSame(0, app(YearSwitchService::class)->report($s['y27']->fresh())['not_promoted_count']);
        });
    }

    public function test_the_admission_fee_of_the_new_year_is_asked_once_whatever_day_or_class_it_was_paid_in(): void
    {
        [$i, $s] = $this->school('ymonce');
        $this->actingAs($this->makeUser($i, 'admin'), 'sanctum');
        Tenancy::as($i, function () use ($s) {
            $fees = app(FeeService::class);
            $lines = fn (Student $st) => $fees->dueLines($st->fresh())->where('fee_category_id', $s['fee']->id)->map(fn ($l) => $l['period'] . '=' . $l['amount'])->sort()->values()->all();
            $pay = function (Student $st, string $period, string $amount, ?string $on = null) use ($fees) {
                $fees->collect($st->fresh(), [['key' => $fees->dueLines($st->fresh())->firstWhere('period', $period)['key'], 'paid_amount' => $amount]], 'cash', $on ? ['paid_on' => $on] : []);
            };
            [$dated, $late, $part, $old, $none, $hand, $handPaid] = array_map(fn ($n) => $this->student($s, $n), [1, 2, 3, 4, 5, 6, 7]);
            $new = Batch::create(['program_id' => $s['six']->id, 'name' => 'A', 'academic_year_id' => $s['y27']->id]);
            foreach ([$dated, $none, $hand, $handPaid] as $st) $this->place($s, $st, ['admitted_at' => '2026-12-10']);
            $this->assertSame(['2026=1000.00', '2027=1000.00'], $lines($dated), 'in December both years are their own');
            $pay($dated, '2027', '1000', '2026-12-05');   // an offline receipt from before the promotion was written
            $this->assertSame(['2026=1000.00'], $lines($dated));
            $pay($handPaid, '2027', '1000');
            $pay($old, '2026', '1000');   // the year before's fee never settles the new one

            $this->travelTo('2027-01-02 10:00:00');
            $s['y26']->update(['is_current' => false]); $s['y27']->update(['is_current' => true, 'needs_move_confirm' => true]);
            $this->assertSame([], $lines($dated));
            $this->assertSame(['2027=1000.00'], $lines($none), 'once, not for the old class too');
            $pay($late, '2027', '1000'); $pay($part, '2027', '400');   // taken in the old class, before the promotion
            foreach ([$late, $part, $old] as $st) $this->place($s, $st, ['admitted_at' => '2027-01-03']);
            foreach ([$hand, $handPaid] as $st) {   // moved by hand, the place still open
                $this->active($st)->update(['status' => 'promoted']);
                app(EnrollmentService::class)->enroll($st, $new, ['academic_year_id' => $s['y27']->id, 'enrolled_at' => '2027-01-02']);
            }
            $want = [[$hand, ['2027=1000.00']], [$handPaid, []], [$dated, []], [$late, []], [$part, ['2027=600.00']], [$old, ['2027=1000.00']], [$none, ['2027=1000.00']]];
            foreach ($want as [$st, $due]) $this->assertSame($due, $lines($st), "{$st->student_id} before the move");

            $s['y27']->update(['needs_move_confirm' => false]);
            $this->travelTo('2027-01-04 10:00:00');
            app(\App\Services\Academic\YearSwitchService::class)->run();
            foreach ($want as [$st, $due]) {
                $this->assertSame($s['six']->id, $this->active($st)->program_id);
                $this->assertSame($due, $lines($st), "{$st->student_id} after the move");
            }
            $this->assertSame('3400.00', number_format((float) \App\Models\FeePayment::where('month', '2027')->sum('paid_amount'), 2, '.', ''), 'no payment row changed');
        });
    }
}
