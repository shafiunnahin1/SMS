<?php

namespace Tests\Feature\Calendar;

use App\Models\{Attendance, AuditLog, PageGuide};
use App\Services\ReportService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D386 (1) HRS.1: one weekly holiday for everybody, entered in the academic calendar; Friday is never taken by itself; student
// attendance on that day is warned about, not blocked
class WeeklyHolidayTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_the_admin_sets_it_and_everything_reads_it(): void
    {
        $this->travelTo('2026-11-13 10:00:00');   // a Friday
        $s = $this->school('wkh');
        [$h, $admin] = [$s['host'], $s['admin']];
        $other = $this->school('wkh2');
        $this->assertSame([], $this->api('GET', $h, 'holidays/weekly', $admin)->assertOk()->json('data.days'));
        $sheet = fn () => $this->api('GET', $h, "attendance?batch_id={$s['a']->id}&date=2026-11-13", $admin)->assertOk()->json('data.weekly_holiday');
        $this->assertFalse($sheet());

        foreach ([[8], [5, 5], ['x'], [1, 2, 3, 4, 5, 6, 7]] as $bad) $this->api('PUT', $h, 'holidays/weekly', $admin, ['days' => $bad])->assertStatus(422);
        $this->api('PUT', $h, 'holidays/weekly', $admin)->assertStatus(422);
        $this->assertSame([5, 6], $this->api('PUT', $h, 'holidays/weekly', $admin, ['days' => [6, 5]])->assertOk()->json('data.days'));
        $this->api('PUT', $h, 'holidays/weekly', $admin, ['days' => [5, 6]])->assertOk();
        $this->assertSame([5, 6], data_get($s['i']->fresh()->settings, 'hr.weekly_holidays'));
        $this->assertNull(data_get($other['i']->fresh()->settings, 'hr.weekly_holidays'));
        $this->assertSame(1, Tenancy::as($s['i'], fn () => AuditLog::where('action', 'holiday.weekly')->count()), 'saved without a change: nothing written');
        $this->assertSame('calendar', \App\Services\Notifications\LedgerAnnouncer::SETTING_PAGES['holiday.weekly'], 'the message to the admins opens the calendar');
        $this->assertSame([5, 6], $this->api('GET', $h, 'calendar?month=2026-11', $admin)->json('data.weekly_holidays'));

        // attendance: a warning, and it is still saved
        $this->assertTrue($sheet());
        $this->api('POST', $h, 'attendance', $admin, ['batch_id' => $s['a']->id, 'date' => '2026-11-13', 'records' => [['student_id' => $s['mine']->id, 'status' => 'present']]])->assertCreated();
        $row = Tenancy::as($s['i']->fresh(), fn () => app(ReportService::class)->build('attendance', ['batch_id' => $s['a']->id, 'month' => '2026-11']))['rows'][0];
        $this->assertSame(['', 'H', 'H', ''], [$row[2 + 4], $row[2 + 5], $row[2 + 6], $row[2 + 7]], '6 and 7 November');
        $this->assertSame('P', $row[2 + 12], 'a mark taken on the 13th stays');

        $this->assertSame([], $this->api('PUT', $h, 'holidays/weekly', $admin, ['days' => []])->assertOk()->json('data.days'));
    }

    public function test_it_cannot_be_emptied_while_attendance_by_the_router_is_on(): void
    {
        $s = $this->school('wkh3');
        $s['i']->forceFill(['settings' => array_replace($s['i']->fresh()->settings ?? [], ['hr' => ['weekly_holidays' => [5]], 'presence' => ['mode' => 'on']])])->save();
        $this->api('PUT', $s['host'], 'holidays/weekly', $s['admin'], ['days' => []])->assertStatus(422)->assertJsonValidationErrors('days');
        $this->api('PUT', $s['host'], 'holidays/weekly', $s['admin'], ['days' => [6]])->assertOk();
    }

    public function test_the_guides_on_the_live_site_get_the_new_line_once(): void
    {
        PageGuide::query()->whereIn('page_key', ['admin/academic/calendar', 'admin/settings/presence'])->delete();
        $make = fn (string $key, string $bn, string $en) => PageGuide::create(['page_key' => $key, 'version' => 1, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => $bn, 'steps_en' => $en, 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        $make('admin/academic/calendar', "১\n২\n৩", "1\n2\n3");
        $make('admin/settings/presence', "ক\nসাপ্তাহিক ছুটির দিন ও শুরুর সময় দিন।", "a\nSet the weekly holidays and the start times.");
        $m = require database_path('migrations/2027_02_07_000001_update_the_weekly_holiday_page_guides.php');
        $m->up();
        $m->up();
        $c = PageGuide::where('page_key', 'admin/academic/calendar')->sole();
        $this->assertSame([2, 4, 4], [$c->version, count(explode("\n", $c->steps_bn)), count(explode("\n", $c->steps_en))]);
        $this->assertStringStartsWith("1\n2\nOn top of the Holidays tab", $c->steps_en);
        $p = PageGuide::where('page_key', 'admin/settings/presence')->sole();
        $this->assertSame([2, "a\nSet the start times. The weekly holiday is set in the academic calendar."], [$p->version, $p->steps_en]);
    }
}
