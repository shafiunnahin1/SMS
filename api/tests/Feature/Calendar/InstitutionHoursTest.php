<?php

namespace Tests\Feature\Calendar;

use App\Models\{AuditLog, PageGuide, Program};
use App\Services\Calendar\Hours;
use App\Services\Presence\{PresenceDay, PresenceSettings};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D386 (2) HRS.2: regular hours and special ones by date; "late" uses the start of that date; the reader sees the own hours
class InstitutionHoursTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    private function body(array $regular = [], array $special = []): array { return ['regular' => $regular ?: ['teacher_start' => null], 'special' => $special]; }

    public function test_the_hours_of_a_date(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $s = $this->school('hrs');
        [$h, $admin, $p] = [$s['host'], $s['admin'], $s['p']->id];
        // a start saved on the router page before is the regular one
        $s['i']->forceFill(['settings' => array_replace($s['i']->fresh()->settings ?? [], ['presence' => ['mode' => 'trial', 'teacher_start' => '08:00', 'late_minutes' => 5]])])->save();
        $this->assertSame('08:00', $this->api('GET', $h, 'institution-hours', $admin)->assertOk()->json('data.regular.teacher_start'));

        $winter = ['name' => 'শীতকাল', 'from' => '2026-12-01', 'to' => '2027-01-31', 'teacher_start' => '09:00', 'student_start' => '09:30', 'programs' => [['program_id' => $p, 'start' => '10:00', 'end' => null]]];
        $ramadan = ['name' => 'রমজান', 'from' => '2027-02-08', 'to' => '2027-03-09', 'student_end' => '12:00'];
        $regular = ['teacher_start' => '08:00', 'teacher_end' => '14:00', 'staff_start' => '07:30', 'student_start' => '08:15', 'student_end' => '13:00', 'programs' => [['program_id' => $p, 'start' => '08:45', 'end' => '12:30']]];
        $d = $this->api('PUT', $h, 'institution-hours', $admin, $this->body($regular, [$ramadan, $winter]))->assertOk()->json('data');
        $this->assertSame([['শীতকাল', true], ['রমজান', false]], array_map(fn ($x) => [$x['name'], $x['active']], $d['special']), 'by date; winter is on today');
        $this->assertSame([['program_id' => $p, 'start' => '08:45', 'end' => '12:30']], $d['regular']['programs']);
        $this->api('PUT', $h, 'institution-hours', $admin, $this->body($regular, [$ramadan, $winter]))->assertOk();
        $this->assertSame(1, Tenancy::as($s['i'], fn () => AuditLog::where('action', 'hours.updated')->count()), 'saved without a change: nothing written');
        $this->assertSame('trial', data_get($s['i']->fresh()->settings, 'presence.mode'));
        $this->assertSame(5, data_get($s['i']->fresh()->settings, 'presence.late_minutes'));

        Tenancy::as($s['i']->fresh(), function () use ($p) {
            $on = fn (...$a) => array_values(app(Hours::class)->on(...$a));
            $this->assertSame([null, '08:00', '14:00'], $on('teacher', '2026-11-30'));
            $this->assertSame(['শীতকাল', '09:00', '14:00'], $on('teacher', '2026-12-01'));
            $this->assertSame(['শীতকাল', '09:00', '14:00'], $on('teacher', '2027-01-31'));
            $this->assertSame([null, '08:00', '14:00'], $on('teacher', '2027-02-01'), 'back to the regular hours');
            $this->assertSame(['শীতকাল', '07:30', null], $on('staff', '2026-12-15'), 'left empty: the regular one');
            $this->assertSame(['শীতকাল', '10:00', '12:30'], $on('student', '2026-12-15', $p));
            $this->assertSame(['শীতকাল', '09:30', '13:00'], $on('student', '2026-12-15', $p + 1000));
            $this->assertSame(['রমজান', '08:45', '12:00'], $on('student', '2027-02-10', $p), 'the special set before the class of the regular one');

            $late = fn (string $date) => app(PresenceDay::class)->late('teacher', $date, '08:30:00');
            $this->assertSame([true, false], [$late('2026-11-30'), $late('2026-12-15')]);
            $this->assertSame('08:00', app(PresenceSettings::class)->start('teacher'));
        });
        $this->assertSame(['name' => 'শীতকাল', 'teacher_start' => '09:00', 'staff_start' => '07:30'], $this->api('GET', $h, 'presence/settings', $admin)->json('data.today'));

        // the own day of a teacher
        $me = $this->api('GET', $h, 'presence/me', $s['karimUser'])->assertOk()->json('data');
        $this->assertSame(['09:00', '14:00'], [$me['start'], $me['end']]);

        // the readers' calendar
        $hours = fn ($u, string $m) => array_map(fn ($r) => [$r['name'], $r['start'], $r['end']], $this->api('GET', $h, "calendar?month={$m}", $u)->assertOk()->json('data.hours'));
        $this->assertSame([[null, '08:00', '14:00'], ['শীতকাল', '09:00', '14:00']], $hours($s['karimUser'], '2026-12'));
        $this->assertSame([[null, '08:45', '12:30'], ['শীতকাল', '10:00', '12:30']], $hours($s['mine']->user, '2027-01'));
        $this->assertSame([[null, '08:45', '12:30']], $hours($s['mine']->user, '2026-10'));
        $this->assertSame([], $this->getJson("http://{$h}/api/v1/public/calendar?month=2026-12")->assertOk()->json('data.hours'));

        // a class that is gone does not come back
        $gone = Tenancy::as($s['i'], fn () => Program::create(['name' => 'Gone', 'code' => 'GONE'])->id);
        $this->api('PUT', $h, 'institution-hours', $admin, $this->body(['programs' => [['program_id' => $gone, 'start' => '09:00', 'end' => null]]] + $regular))->assertOk();
        Tenancy::as($s['i'], fn () => Program::whereKey($gone)->delete());
        $this->assertSame([], $this->api('GET', $h, 'institution-hours', $admin)->json('data.regular.programs'));
    }

    public function test_what_is_refused(): void
    {
        $s = $this->school('hrs2');
        $other = $this->school('hrs3');
        $bad = function (array $body, string $field) use ($s) {
            $r = $this->api('PUT', $s['host'], 'institution-hours', $s['admin'], $body)->assertStatus(422);
            $this->assertArrayHasKey($field, $r->json('errors'));
        };
        $x = ['name' => 'W', 'from' => '2026-12-01', 'to' => '2026-12-31', 'teacher_start' => '09:00'];
        $bad($this->body(['teacher_start' => '9']), 'regular.teacher_start');
        $bad($this->body(['teacher_start' => '09:00', 'teacher_end' => '09:00']), 'regular.teacher_end');
        $bad($this->body([], [['to' => '2026-11-30'] + $x]), 'special.0.to');
        $bad($this->body([], [$x, ['name' => 'Z', 'from' => '2026-12-31', 'to' => '2027-01-05'] + $x]), 'special.1.from');
        $bad($this->body([], [['teacher_start' => null] + $x]), 'special.0.name');
        $bad($this->body(['programs' => [['program_id' => $other['p']->id, 'start' => '09:00']]]), 'regular.programs.0.program_id');
        $bad($this->body(['programs' => array_fill(0, 2, ['program_id' => $s['p']->id, 'start' => '09:00'])]), 'regular.programs.1.program_id');
        $this->assertNull(data_get($s['i']->fresh()->settings, 'hours'));

        $s['i']->forceFill(['settings' => array_replace($s['i']->fresh()->settings ?? [], ['presence' => ['mode' => 'on', 'teacher_start' => '08:00']])])->save();
        $bad($this->body(['teacher_start' => null]), 'regular.teacher_start');
        $this->api('PUT', $s['host'], 'institution-hours', $s['admin'], $this->body(['teacher_start' => '08:30']))->assertOk();
        $this->assertSame(['on', '08:30'], [data_get($s['i']->fresh()->settings, 'presence.mode'), data_get($s['i']->fresh()->settings, 'presence.teacher_start')]);
    }

    public function test_the_guides_on_the_live_site_get_the_new_line_once(): void
    {
        PageGuide::query()->whereIn('page_key', ['admin/academic/calendar', 'admin/settings/presence'])->delete();
        $make = fn (string $key, string $bn, string $en) => PageGuide::create(['page_key' => $key, 'version' => 2, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => $bn, 'steps_en' => $en, 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        $make('admin/academic/calendar', "১\n২\n৩\n৪", "1\n2\n3\n4");
        $make('admin/settings/presence', "ক\nশুরুর সময় দিন। সাপ্তাহিক ছুটির দিন একাডেমিক ক্যালেন্ডারে দিতে হয়।", "a\nSet the start times. The weekly holiday is set in the academic calendar.");
        $m = require database_path('migrations/2027_02_08_000001_update_the_hours_page_guides.php');
        $m->up();
        $m->up();
        $c = PageGuide::where('page_key', 'admin/academic/calendar')->sole();
        $this->assertSame([3, 5, 5], [$c->version, count(explode("\n", $c->steps_bn)), count(explode("\n", $c->steps_en))]);
        $this->assertStringStartsWith("1\n2\n3\nIn the Hours tab", $c->steps_en);
        $p = PageGuide::where('page_key', 'admin/settings/presence')->sole();
        $this->assertSame([3, "a\nSet the start times and the weekly holiday in the academic calendar."], [$p->version, $p->steps_en]);
    }
}
