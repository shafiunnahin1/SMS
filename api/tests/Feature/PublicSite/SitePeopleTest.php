<?php

namespace Tests\Feature\PublicSite;

use App\Models\{Batch, Consent, Enrollment, Institution, Program, SiteAchiever, SitePerson, Student, Subject, Teacher, User};
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\TestCase;

// D286 / D292 (3) WEB.1: teacher cards, founders / committee / former staff, successful students and parent comments on the public
// site - each with its consent rule and a response allow-list (no student data except the achievers' name, achievement and year)
class SitePeopleTest extends TestCase
{
    use RefreshDatabase;

    private function site(string $slug): Institution
    {
        $i = $this->makeInstitution($slug);
        $i->forceFill(['settings' => ['public_site' => ['enabled' => true, 'contact' => ['email' => 'office@example.test']]],
            'enabled_modules' => ['public_site' => true]])->save();
        return $i->fresh();
    }

    private function teacher(Institution $i, string $name, array $t = [], array $u = []): Teacher
    {
        return Tenancy::as($i, function () use ($i, $name, $t, $u) {
            $user = User::create(array_merge(['institution_id' => $i->id, 'name' => $name, 'email' => strtolower($name) . '@example.test', 'phone' => '0171' . random_int(1000000, 9999999),
                'password' => 'Secret@1234', 'role' => 'teacher', 'is_active' => true], $u));
            return Teacher::create(['user_id' => $user->id, 'employee_id' => 'T-' . $user->id, 'designation' => 'Senior teacher', 'qualification' => 'MSc', 'status' => 'active'] + $t);
        });
    }

    public function test_teacher_cards_follow_consent_and_the_d292_field_rules(): void
    {
        $i = $this->site('web-t');
        $host = $this->hostOf($i);
        $this->teacher($i, 'Hidden');
        $this->assertSame([], $this->api('GET', $host, 'public/teachers')->assertOk()->json('data'), 'nobody is public by default');

        $a = $this->teacher($i, 'Amina', ['show_public' => true, 'public_bio' => 'Admin bio', 'gender' => 'female'], ['address' => 'Secret road 1', 'bio' => 'Own bio']);
        $b = $this->teacher($i, 'Babul', ['show_public' => true, 'public_fields' => ['qualification', 'bio', 'phone']], ['email' => null, 'bio' => 'Babul own bio']);
        Tenancy::as($i, fn () => Subject::create(['program_id' => Program::create(['name' => 'Six'])->id, 'teacher_id' => $a->id, 'name' => 'Maths']));
        $cards = collect($this->api('GET', $host, 'public/teachers')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['Amina', 'Babul'], $cards->keys()->sort()->values()->all());
        $amina = $cards['Amina'];
        $this->assertSame(['id', 'name', 'designation', 'subjects', 'email', 'photo_url', 'gender', 'qualification', 'bio', 'phone'], array_keys($amina));
        $this->assertSame(['Maths'], $amina['subjects']);
        $this->assertSame('amina@example.test', $amina['email']);
        $this->assertSame([null, 'Admin bio', null, null, 'female'], [$amina['qualification'], $amina['bio'], $amina['phone'], $amina['photo_url'], $amina['gender']]);
        $babul = $cards['Babul'];
        $this->assertSame(['office@example.test', 'MSc', 'Babul own bio'], [$babul['email'], $babul['qualification'], $babul['bio']]);
        $this->assertNotNull($babul['phone']);
        $raw = $this->api('GET', $host, 'public/teachers')->getContent();
        foreach (['Secret road', 'salary', 'employee_id', 'T-'] as $leak) $this->assertStringNotContainsString($leak, $raw);

        // the site switched off: 404; another institution sees only its own
        $other = $this->site('web-t2');
        $this->assertSame([], $this->api('GET', $this->hostOf($other), 'public/teachers')->json('data'));
        $i->forceFill(['settings' => ['public_site' => ['enabled' => false]]])->save();
        $this->api('GET', $host, 'public/teachers')->assertNotFound();
    }

    public function test_people_need_consent_and_photos_are_re_encoded(): void
    {
        Storage::fake('public');
        $i = $this->site('web-p');
        $host = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $this->api('POST', $host, 'admin/site/people', $admin, ['kind' => 'founder', 'name' => 'Founder A'])->assertStatus(422)->assertJsonValidationErrors('consent_confirmed');
        $photo = UploadedFile::fake()->image('me.jpg', 40, 40);
        $p = $this->api('POST', $host, 'admin/site/people', $admin, ['kind' => 'former_staff', 'name' => 'Old Teacher', 'position' => 'Head teacher',
            'year_from' => 1990, 'year_to' => 2010, 'consent_confirmed' => true, 'photo' => $photo])->assertCreated()->json('data');
        $path = Tenancy::as($i, fn () => SitePerson::findOrFail($p['id'])->photo_path);
        $this->assertMatchesRegularExpression("#^institutions/{$i->id}/site/people/[0-9a-f-]{36}\\.jpg$#", $path);
        Storage::disk('public')->assertExists($path);
        $this->api('POST', $host, 'admin/site/people', $admin, ['kind' => 'committee', 'name' => 'Chair', 'consent_confirmed' => true, 'year_from' => 2020, 'year_to' => 2010])->assertStatus(422);
        $this->api('POST', $host, 'admin/site/people', $admin, ['kind' => 'committee', 'name' => 'Chair', 'consent_confirmed' => true])->assertCreated();

        $former = $this->api('GET', $host, 'public/people', null, ['kind' => 'former_staff'])->assertOk()->json('data');
        $this->assertSame(['Old Teacher'], array_column($former, 'name'));
        $this->assertSame(['id', 'kind', 'name', 'position', 'year_from', 'year_to', 'bio', 'photo_url'], array_keys($former[0]));
        $this->assertCount(2, $this->api('GET', $host, 'public/people')->json('data'));

        $this->api('POST', $host, "admin/site/people/{$p['id']}", $admin, ['is_public' => false])->assertOk();
        $this->assertSame([], $this->api('GET', $host, 'public/people', null, ['kind' => 'former_staff'])->json('data'));
        $this->api('DELETE', $host, "admin/site/people/{$p['id']}", $admin)->assertOk();
        Storage::disk('public')->assertMissing($path);
        $other = $this->site('web-p2');
        $this->api('DELETE', $this->hostOf($other), 'admin/site/people/' . $p['id'], $this->makeUser($other, 'admin'))->assertNotFound();
        $this->api('GET', $host, 'admin/site/people', $this->makeUser($i, 'teacher'))->assertForbidden();
    }

    public function test_achievers_need_the_guardians_written_consent_and_show_only_name_achievement_year(): void
    {
        Storage::fake('public');
        $i = $this->site('web-a');
        $host = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $student = Tenancy::as($i, fn () => Student::create(['student_id' => 'S-77', 'guardian_phone' => '01711111111', 'name_bn' => 'রাফি']));
        // D318 (owner): the guardian's consent is no longer required to publish; without one no consent is recorded
        $noConsent = $this->api('POST', $host, 'admin/site/achievers', $admin, ['name' => 'Rafi', 'achievement' => 'GPA 5 in SSC', 'year' => 2026, 'student_id' => $student->id])
            ->assertCreated()->json('data');
        $this->assertNull($noConsent['consent_guardian']);
        $this->assertFalse(Tenancy::as($i, fn () => Consent::where('student_id', $student->id)->exists()));
        $this->api('DELETE', $host, "admin/site/achievers/{$noConsent['id']}", $admin)->assertOk();
        $a = $this->api('POST', $host, 'admin/site/achievers', $admin, ['name' => 'Rafi', 'achievement' => 'GPA 5 in SSC', 'year' => 2026, 'student_id' => $student->id,
            'consent_confirmed' => true, 'consent_guardian' => 'Father of Rafi'])->assertCreated()->json('data');
        $this->assertSame('granted', Tenancy::as($i, fn () => Consent::where('student_id', $student->id)->where('type', 'photo')->value('status')));

        $rows = $this->api('GET', $host, 'public/achievers')->assertOk()->json('data');
        $this->assertSame([['id' => $a['id'], 'name' => 'Rafi', 'achievement' => 'GPA 5 in SSC', 'exam' => null, 'scholarship_kind' => null, 'gpa' => null, 'grade' => null,
            'year' => 2026, 'photo_url' => null]], $rows);   // D318 adds the result fields (empty for a free-text achievement)
        foreach (['S-77', '01711111111', 'student_id', 'Father of Rafi'] as $leak) $this->assertStringNotContainsString($leak, $this->api('GET', $host, 'public/achievers')->getContent());

        $this->api('DELETE', $host, "admin/site/achievers/{$a['id']}", $admin)->assertOk();
        $this->assertSame([], $this->api('GET', $host, 'public/achievers')->json('data'));
        $other = $this->site('web-a2');
        $this->api('POST', $this->hostOf($other), 'admin/site/achievers', $this->makeUser($other, 'admin'), ['name' => 'X', 'achievement' => 'Y', 'year' => 2026,
            'student_id' => $student->id, 'consent_confirmed' => true, 'consent_guardian' => 'G'])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_parent_comments_wait_for_approval_and_never_name_the_child(): void
    {
        $i = $this->site('web-c');
        $host = $this->hostOf($i);
        $admin = $this->makeUser($i, 'admin');
        $parent = $this->makeUser($i, 'parent');
        [$child, $stranger] = Tenancy::as($i, function () use ($parent) {
            $b = Batch::create(['program_id' => ($p = Program::create(['name' => 'Class Seven']))->id, 'name' => 'B']);
            $c = Student::create(['student_id' => 'S-1', 'guardian_phone' => '01711111112', 'name_bn' => 'ChildName']);
            Enrollment::create(['student_id' => $c->id, 'program_id' => $p->id, 'batch_id' => $b->id, 'is_primary' => true, 'status' => 'active', 'enrolled_at' => now()->toDateString()]);
            DB::table('parent_student')->insert(['institution_id' => $parent->institution_id, 'parent_user_id' => $parent->id, 'student_id' => $c->id, 'relationship' => 'father', 'is_primary' => 1]);
            return [$c, Student::create(['student_id' => 'S-2', 'guardian_phone' => '01711111113'])];
        });
        $this->api('POST', $host, 'parent/testimonials', $parent, ['student_id' => $stranger->id, 'comment' => 'A very good school indeed.'])->assertNotFound();
        $t = $this->api('POST', $host, 'parent/testimonials', $parent, ['student_id' => $child->id, 'comment' => '<b>A very good school</b> indeed.'])->assertCreated()->json('data');
        $this->assertSame('pending', $t['status']);
        $this->assertSame([], $this->api('GET', $host, 'public/testimonials')->json('data'), 'nothing shows before the admin approves');

        $this->api('PATCH', $host, "admin/site/testimonials/{$t['id']}", $admin, ['status' => 'approved'])->assertOk();
        $shown = $this->api('GET', $host, 'public/testimonials')->assertOk()->json('data');
        $this->assertSame([['id' => $t['id'], 'class_label' => 'Class Seven', 'comment' => 'A very good school indeed.']], $shown);
        $this->assertStringNotContainsString('ChildName', $this->api('GET', $host, 'public/testimonials')->getContent());
        $this->assertSame('approved', $this->api('GET', $host, 'parent/testimonials', $parent)->json('data.0.status'));

        $this->api('PATCH', $host, "admin/site/testimonials/{$t['id']}", $admin, ['status' => 'rejected'])->assertOk();
        $this->assertSame([], $this->api('GET', $host, 'public/testimonials')->json('data'));
        $this->api('POST', $host, 'parent/testimonials', $this->makeUser($i, 'teacher'), ['student_id' => $child->id, 'comment' => 'A very good school indeed.'])->assertForbidden();
    }
}
