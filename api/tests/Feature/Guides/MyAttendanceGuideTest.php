<?php

namespace Tests\Feature\Guides;

use App\Models\PageGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// D383 (4) WIFI.2: the live site gets the new lines of the own attendance guide once; an edited text stays as it is
class MyAttendanceGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_untouched_texts_get_the_new_lines(): void
    {
        PageGuide::query()->whereIn('page_key', ['teacher/my-attendance', 'staff/my-attendance'])->delete();
        $make = fn (string $key, int $version) => PageGuide::create(['page_key' => $key, 'version' => $version, 'updated_by' => null, 'title_bn' => 'ক', 'title_en' => 'A', 'steps_bn' => 'পুরোনো', 'steps_en' => 'Old', 'mistakes_bn' => 'খ', 'mistakes_en' => 'B']);
        $make('teacher/my-attendance', 1);
        $make('staff/my-attendance', 3);
        $m = require database_path('migrations/2027_02_06_000001_update_the_my_attendance_page_guides.php');
        $m->up();
        $m->up();
        $g = PageGuide::where('page_key', 'teacher/my-attendance')->sole();
        $this->assertSame([2, 4, 4], [$g->version, count(explode("\n", $g->steps_bn)), count(explode("\n", $g->steps_en))]);
        $this->assertStringStartsWith("Old\nIn the app", $g->steps_en);
        $this->assertSame('পুরোনো', PageGuide::where('page_key', 'staff/my-attendance')->sole()->steps_bn);
    }
}
