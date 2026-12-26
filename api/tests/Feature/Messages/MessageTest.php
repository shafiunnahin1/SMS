<?php

namespace Tests\Feature\Messages;

use App\Models\{AuditLog, Batch, BatchTeacher, Enrollment, Message, Program, SmsLog, Student, Teacher, User};
use App\Services\StudentService;
use App\Support\Tenancy;
use Database\Seeders\PageGuideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// D374 (3), D375 MSG.1: a parent and a teacher who teaches their child now write to each other; nobody else; a sent message never changes;
// an old conversation is readable but not answerable; bell without the text, no SMS; one switch closes it for both sides; after a complaint
// the institution's own admin opens one conversation with a reason, which both sides see by date and the audit log keeps without the text.
class MessageTest extends TestCase
{
    use RefreshDatabase;

    private function teacher($i, string $code): array
    {
        $u = User::create(['institution_id' => $i->id, 'name' => "Teacher {$code}", 'email' => strtolower($code) . "-{$i->id}@example.test", 'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true]);
        $u->forceFill(['must_change_password' => false])->save();
        return [$u, Tenancy::as($i, fn () => Teacher::create(['user_id' => $u->id, 'employee_id' => $code, 'status' => 'active']))];
    }

    /** Rafi in A (Teacher T-A teaches a subject, T-C is in charge), Mitu in B (T-B) */
    private function school(string $slug = 'msg1'): array
    {
        $i = $this->makeInstitution($slug, 'school');
        [$ta, $a1] = $this->teacher($i, 'T-A');
        [$tb, $b1] = $this->teacher($i, 'T-B');
        [$tc, $c1] = $this->teacher($i, 'T-C');
        return Tenancy::as($i, function () use ($i, $ta, $tb, $tc, $a1, $b1, $c1) {
            $p = Program::create(['name' => 'Class 8']);
            $a = Batch::create(['program_id' => $p->id, 'name' => 'A', 'teacher_id' => $c1->id]);
            $b = Batch::create(['program_id' => $p->id, 'name' => 'B']);
            BatchTeacher::create(['batch_id' => $a->id, 'teacher_id' => $a1->id, 'subject_id' => 0]);
            BatchTeacher::create(['batch_id' => $b->id, 'teacher_id' => $b1->id, 'subject_id' => 0]);
            $svc = app(StudentService::class);
            $rafi = $svc->create(['name' => 'Rafi', 'guardian_phone' => '01711111111'], $a);
            $mitu = $svc->create(['name' => 'Mitu', 'guardian_phone' => '01722222222'], $b);
            foreach ([$rafi, $mitu] as $s) $s->parents()->first()->forceFill(['must_change_password' => false])->save();
            return ['i' => $i, 'h' => $this->hostOf($i), 'admin' => $this->makeUser($i, 'admin'), 'ta' => $ta, 'tb' => $tb, 'tc' => $tc, 'rafi' => $rafi, 'mitu' => $mitu, 'a' => $a, 'b' => $b, 'a1' => $a1,
                'pr' => User::find($rafi->parents()->first()->id), 'pm' => User::find($mitu->parents()->first()->id)];
        });
    }

    public function test_only_a_parent_and_a_teacher_of_the_child_write_to_each_other(): void
    {
        $s = $this->school(); $h = $s['h'];
        $names = fn (User $u) => collect($this->api('GET', $h, 'messages', $u)->assertOk()->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Teacher T-A', 'Teacher T-C'], $names($s['pr']));
        $this->assertSame(['Teacher T-B'], $names($s['pm']));
        $row = $this->api('GET', $h, 'messages', $s['ta'])->json('data.0');
        $this->assertSame([$s['pr']->id, ['Rafi'], true, 0, null], [$row['user_id'], $row['children'], $row['can_write'], $row['unread'], $row['last_at']]);

        $sms = SmsLog::anyInstitution()->count();
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => 'Secret words about Rafi'])->assertCreated()->assertJsonPath('data.mine', true);
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => 'One more'])->assertCreated();
        $bell = $s['ta']->notifications()->get();
        $this->assertCount(1, $bell, 'quick messages ring once');
        $this->assertSame('message_new', $bell[0]->data['type']);
        $this->assertStringNotContainsString('Secret', json_encode($bell[0]->data));
        $this->assertSame($sms, SmsLog::anyInstitution()->count(), 'never an SMS');

        $this->assertSame(2, $this->api('GET', $h, 'messages', $s['ta'])->json('data.0.unread'));
        $c = $this->api('GET', $h, "messages/{$s['pr']->id}", $s['ta'])->assertOk()->json('data');
        $this->assertSame([['Secret words about Rafi', 'One more'], true, [], false], [array_column($c['messages'], 'body'), $c['can_write'], $c['opened_by_admin'], $c['more']]);
        $this->assertSame(0, $this->api('GET', $h, 'messages', $s['ta'])->json('data.0.unread'));
        $this->api('POST', $h, 'messages', $s['ta'], ['to_user_id' => $s['pr']->id, 'body' => 'An answer'])->assertCreated();
        $this->assertCount(1, $s['pr']->notifications()->get());

        // not the teacher of the child, not another parent, not oneself, an admin or a student
        foreach ([[$s['pr'], $s['tb']], [$s['tb'], $s['pr']], [$s['pr'], $s['pm']], [$s['pr'], $s['admin']], [$s['ta'], $s['tb']], [$s['pr'], $s['pr']]] as [$from, $to])
            $this->api('POST', $h, 'messages', $from, ['to_user_id' => $to->id, 'body' => 'x'])->assertForbidden()->assertJsonPath('error', 'message_not_allowed');
        $this->api('GET', $h, "messages/{$s['pr']->id}", $s['tb'])->assertNotFound();
        $student = User::find($s['rafi']->user_id); $student->forceFill(['must_change_password' => false])->save();
        foreach ([$student, $s['admin']] as $u) $this->api('GET', $h, 'messages', $u)->assertForbidden();

        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => '   '])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => str_repeat('ক', 1001)])->assertStatus(422);
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => str_repeat('ক', 1000)])->assertCreated();
    }

    public function test_an_old_conversation_is_read_but_not_answered_and_nothing_sent_changes(): void
    {
        $s = $this->school(); $h = $s['h'];
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => 'Before'])->assertCreated();
        Tenancy::as($s['i'], fn () => BatchTeacher::where('teacher_id', $s['a1']->id)->delete());
        foreach ([[$s['pr'], $s['ta']], [$s['ta'], $s['pr']]] as [$me, $other]) {
            $this->api('GET', $h, "messages/{$other->id}", $me)->assertOk()->assertJsonPath('data.can_write', false)->assertJsonPath('data.messages.0.body', 'Before');
            $this->api('POST', $h, 'messages', $me, ['to_user_id' => $other->id, 'body' => 'After'])->assertForbidden();
            $row = collect($this->api('GET', $h, 'messages', $me)->json('data'))->firstWhere('user_id', $other->id);
            $this->assertSame([false, []], [$row['can_write'], $row['children']]);
        }
        // the child leaves: the teacher in charge is no contact either
        Tenancy::as($s['i'], fn () => Enrollment::where('student_id', $s['rafi']->id)->update(['status' => 'dropped']));
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['tc']->id, 'body' => 'x'])->assertForbidden();

        Tenancy::as($s['i'], function () {
            $m = Message::first();
            foreach ([fn () => $m->update(['body' => 'Changed']), fn () => $m->delete()] as $try) {
                try { $try(); $this->fail('a sent message changed'); } catch (\LogicException) {}
            }
            $this->assertSame('Before', $m->fresh()->body);
        });
    }

    public function test_the_long_conversation_comes_in_parts(): void
    {
        $s = $this->school(); $h = $s['h'];
        Tenancy::as($s['i'], function () use ($s) { foreach (range(1, 60) as $n) Message::create(['from_user_id' => $s['pr']->id, 'to_user_id' => $s['ta']->id, 'body' => "m{$n}", 'is_read' => true]); });
        $c = $this->api('GET', $h, "messages/{$s['ta']->id}", $s['pr'])->json('data');
        $this->assertSame([50, 'm11', 'm60', true], [count($c['messages']), $c['messages'][0]['body'], $c['messages'][49]['body'], $c['more']]);
        $c = $this->api('GET', $h, "messages/{$s['ta']->id}?before={$c['messages'][0]['id']}", $s['pr'])->json('data');
        $this->assertSame([10, 'm1', false], [count($c['messages']), $c['messages'][0]['body'], $c['more']]);
    }

    public function test_one_switch_closes_it_for_both_sides_and_view_lets_a_parent_only_read(): void
    {
        $s = $this->school(); $h = $s['h'];
        $mode = fn (string $m) => $this->api('PUT', $h, 'admin/portal-pages/parent', $s['admin'], ['modes' => ['messages' => $m]])->assertOk();
        $mode('off');
        foreach ([[$s['pr'], $s['ta']], [$s['ta'], $s['pr']]] as [$me, $other]) {
            $this->api('GET', $h, 'messages', $me)->assertForbidden()->assertJsonPath('error', 'portal_page_off');
            $this->api('POST', $h, 'messages', $me, ['to_user_id' => $other->id, 'body' => 'x'])->assertForbidden();
            $this->assertSame('off', $this->api('GET', $h, 'auth/me', $me)->json('data.user.portal_pages.messages'));
        }
        $mode('view');
        $this->api('GET', $h, 'messages', $s['pr'])->assertOk();
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => 'x'])->assertForbidden()->assertJsonPath('error', 'portal_page_view_only');
        $this->api('POST', $h, 'messages', $s['ta'], ['to_user_id' => $s['pr']->id, 'body' => 'x'])->assertCreated();
        $this->assertNull($this->api('GET', $h, 'auth/me', $s['ta'])->json('data.user.portal_pages.messages'));
    }

    public function test_after_a_complaint_the_admin_opens_one_conversation_with_a_reason(): void
    {
        $s = $this->school(); $h = $s['h'];
        $this->travelTo('2026-12-26 10:00:00');
        $this->api('POST', $h, 'messages', $s['pr'], ['to_user_id' => $s['ta']->id, 'body' => 'Private words'])->assertCreated();
        $body = ['parent_user_id' => $s['pr']->id, 'teacher_user_id' => $s['ta']->id, 'reason' => 'The parent complained'];

        $people = $this->api('GET', $h, 'admin/messages/people?search=Rafi', $s['admin'])->assertOk()->json('data');
        $this->assertSame([$s['pr']->id], array_column($people['parents'], 'user_id'));
        $this->assertSame(['Teacher T-A', 'Teacher T-B', 'Teacher T-C'], array_column($this->api('GET', $h, 'admin/messages/people?search=Teacher', $s['admin'])->json('data.teachers'), 'name'));

        $this->api('POST', $h, 'admin/messages/open', $s['admin'], ['reason' => ' '] + $body)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->api('POST', $h, 'admin/messages/open', $s['admin'], ['reason' => str_repeat('a', 256)] + $body)->assertStatus(422);
        $this->api('POST', $h, 'admin/messages/open', $s['admin'], ['parent_user_id' => $s['ta']->id] + $body)->assertStatus(422)->assertJsonValidationErrors('parent_user_id');
        $audit = fn () => Tenancy::as($s['i'], fn () => AuditLog::where('institution_id', $s['i']->id)->where('action', 'messages.opened')->orderBy('id')->get());
        $this->assertCount(0, $audit());

        $this->api('POST', $h, 'admin/messages/open', $s['admin'], $body)->assertOk()->assertJsonPath('data.messages.0.body', 'Private words')->assertJsonPath('data.messages.0.from', 'parent');
        $this->travelTo('2026-12-28 10:00:00');
        $this->api('POST', $h, 'admin/messages/open', $s['admin'], $body)->assertOk();
        $this->assertFalse(Tenancy::as($s['i'], fn () => (bool) Message::first()->is_read), 'the admin reading it is not the teacher reading it');
        $rows = $audit();
        $this->assertCount(2, $rows, 'every opening is kept');
        $this->assertEquals([$s['admin']->id, $body], [$rows[0]->user_id, array_intersect_key($rows[0]->new_data, $body)]);
        $this->assertStringNotContainsString('Private words', json_encode($rows));

        foreach ([[$s['pr'], $s['ta']], [$s['ta'], $s['pr']]] as [$me, $other]) {
            $c = $this->api('GET', $h, "messages/{$other->id}", $me)->assertOk();
            $this->assertSame(['2026-12-26', '2026-12-28'], $c->json('data.opened_by_admin'));
            $this->assertStringNotContainsString('complained', $c->getContent());
        }
        $this->assertSame([], $this->api('GET', $h, "messages/{$s['tc']->id}", $s['pr'])->json('data.opened_by_admin'), 'the other conversation of the same parent was not opened');
    }

    public function test_nobody_else_opens_a_conversation(): void
    {
        $s = $this->school(); $h = $s['h'];
        $body = ['parent_user_id' => $s['pr']->id, 'teacher_user_id' => $s['ta']->id, 'reason' => 'x'];
        $this->api('PUT', $h, "admin/users/{$s['tb']->id}/page-grants", $s['admin'], ['pages' => ['notices' => 'edit', 'people-access' => 'edit']]);
        foreach ([$s['tb'], $s['ta'], $s['pr'], $this->makeUser($s['i'], 'accountant')] as $u) {
            $this->api('POST', $h, 'admin/messages/open', $u, $body)->assertForbidden();
            $this->api('GET', $h, 'admin/messages/people?search=Rafi', $u)->assertForbidden();
        }
        $o = $this->school('msg2');   // another institution
        $this->api('POST', $o['h'], 'admin/messages/open', $o['admin'], $body)->assertStatus(422);
        $this->api('GET', $o['h'], "messages/{$s['pr']->id}", $o['ta'])->assertNotFound();
        $this->api('POST', $o['h'], 'messages', $o['ta'], ['to_user_id' => $s['pr']->id, 'body' => 'x'])->assertForbidden();
        $this->assertSame([], $this->api('GET', $o['h'], 'admin/messages/people?search=' . $s['rafi']->student_id . 'zz', $o['admin'])->json('data.parents'));
    }

    public function test_the_page_guides_say_how_and_an_edited_one_is_kept(): void
    {
        DB::table('page_guides')->whereIn('page_key', ['teacher/messages', 'parent/messages'])->delete();
        $old = ['title_bn' => 'x', 'title_en' => 'x', 'steps_bn' => 'old', 'steps_en' => 'old', 'mistakes_bn' => 'old', 'mistakes_en' => 'old', 'created_at' => now(), 'updated_at' => now()];
        DB::table('page_guides')->insert([['page_key' => 'teacher/messages', 'version' => 1] + $old, ['page_key' => 'parent/messages', 'version' => 3] + $old]);
        (require database_path('migrations/2027_01_25_000002_update_the_messages_page_guides.php'))->up();
        $now = DB::table('page_guides')->pluck('steps_en', 'page_key');
        $this->assertSame('old', $now['parent/messages']);
        $this->assertSame(implode("\n", PageGuideSeeder::texts()['teacher/messages']['steps_en']), $now['teacher/messages']);
        $this->assertSame(implode("\n", PageGuideSeeder::texts()['teacher/messages']['steps_bn']), DB::table('page_guides')->where('page_key', 'teacher/messages')->value('steps_bn'));
    }
}
