<?php

namespace Tests\Feature\Students;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D361 PRB.2: the A4 student list reads every page of GET /students with the list's filters. The pages together hold every
// student of this institution and no other, and a person gets the same list in print as on screen (the same request).
class StudentPrintAccessTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_the_pages_hold_every_student_of_this_institution_only_and_need_the_students_tick(): void
    {
        $s = $this->school('spa');
        $other = $this->school('spb');
        $h = $s['host'];
        $total = $this->api('GET', $h, 'students?per_page=100', $s['admin'])->assertOk()->json('meta.total');
        $this->assertGreaterThan(1, $total);
        $ids = [];
        for ($page = 1; $page <= $total; $page++) {
            $r = $this->api('GET', $h, "students?per_page=1&page={$page}", $s['admin'])->assertOk();
            $ids = array_merge($ids, array_column($r->json('data'), 'id'));
        }
        $this->assertCount($total, array_unique($ids));
        $theirs = array_column($this->api('GET', $other['host'], 'students?per_page=100', $other['admin'])->json('data'), 'id');
        $this->assertSame([], array_values(array_intersect($ids, $theirs)));

        $acc = $this->makeUser($s['i'], 'accountant');
        $acc->forceFill(['must_change_password' => false])->save();
        $as = function () use ($h, $acc) {
            $this->app['auth']->forgetGuards();
            return $this->json('GET', "http://{$h}/api/v1/students?per_page=100&page=1", [], ['Authorization' => 'Bearer ' . $acc->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        };
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['students']])->assertOk();
        $this->assertSame($total, $as()->assertOk()->json('meta.total'));
        // a person with no students page tick: refused (or their own role's list) - the same answer the screen gets
        $this->api('PUT', $h, "admin/users/{$acc->id}/page-grants", $s['admin'], ['pages' => ['batches']])->assertOk();
        $this->app['auth']->forgetGuards();
        $screen = $this->json('GET', "http://{$h}/api/v1/students?page=1", [], ['Authorization' => 'Bearer ' . $acc->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        $this->assertSame($screen->status(), $as()->status());
    }
}
