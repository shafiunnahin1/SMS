<?php

namespace Tests\Feature\Access;

use App\Models\{PortalPageSetting, Student, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D322 (6) ACC.7: the admin sets each student / parent portal page off / view / respond for everyone; no setting = respond (as
// before); off = 403 portal_page_off and listed in the session so the menu hides it; view = reads only; other institution untouched.
class PortalPagesTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_off_view_and_respond_per_portal_page(): void
    {
        $s = $this->school('ppg');
        $o = $this->school('ppg2');
        $h = $s['host'];
        $student = Tenancy::as($s['i'], function () use ($s) {
            $u = User::create(['institution_id' => $s['i']->id, 'name' => 'Pupil', 'username' => 'PPG-1', 'role' => 'student', 'password' => 'Student-pass-26', 'is_active' => true]);
            Student::whereKey($s['mine']->id)->update(['user_id' => $u->id]);
            return $u;
        });

        // default: everything respond, nothing in the session
        $pages = collect($this->api('GET', $h, 'admin/portal-pages/student', $s['admin'])->assertOk()->json('data.pages'));
        $this->assertSame('respond', $pages->firstWhere('key', 'attendance')['mode']);
        $this->api('GET', $h, 'student/attendance', $student)->assertOk();
        $this->assertSame([], $this->api('GET', $h, 'auth/me', $student)->json('data.user.portal_pages'));

        // off: refused and in the session
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['admin'], ['modes' => ['attendance' => 'off']])->assertOk();
        $this->api('GET', $h, 'student/attendance', $student)->assertForbidden()->assertJsonPath('error', 'portal_page_off');
        $this->api('GET', $h, 'auth/me', $student)->assertJsonPath('data.user.portal_pages', ['attendance' => 'off']);
        $this->api('GET', $h, 'student/dashboard', $student)->assertOk();   // other pages unchanged
        $this->api('GET', $h, 'student/attendance', $s['admin'])->assertJsonMissing(['error' => 'portal_page_off']);   // only students

        // view: a read passes, a change is refused (the gate runs before the page's own checks)
        $this->api('PUT', $h, 'admin/portal-pages/parent', $s['admin'], ['modes' => ['testimonial' => 'view']])->assertOk();
        $this->api('POST', $h, 'parent/testimonials', $s['parent'], ['body' => 'x'])->assertForbidden()->assertJsonPath('error', 'portal_page_view_only');
        $this->api('PUT', $h, 'admin/portal-pages/parent', $s['admin'], ['modes' => ['testimonial' => 'respond']])->assertOk();
        $this->assertNotSame('portal_page_view_only', $this->api('POST', $h, 'parent/testimonials', $s['parent'], ['body' => 'x'])->json('error'));

        // back on
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['admin'], ['modes' => ['attendance' => 'respond']])->assertOk();
        $this->api('GET', $h, 'student/attendance', $student)->assertOk();

        // only the admin; unknown page or mode refused; other institution untouched
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['karimUser'], ['modes' => ['fees' => 'off']])->assertForbidden();
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['admin'], ['modes' => ['nope' => 'off']])->assertStatus(422);
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['admin'], ['modes' => ['fees' => 'hidden']])->assertStatus(422);
        $this->api('PUT', $h, 'admin/portal-pages/student', $s['admin'], ['modes' => ['fees' => 'off']])->assertOk();
        Tenancy::as($o['i'], fn () => $this->assertSame(0, PortalPageSetting::count()));
        Tenancy::as($s['i'], fn () => $this->assertSame('off', PortalPageSetting::where('portal', 'student')->where('page_key', 'fees')->value('mode')));
    }
}
