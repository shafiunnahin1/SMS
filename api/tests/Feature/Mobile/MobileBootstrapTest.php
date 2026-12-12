<?php

namespace Tests\Feature\Mobile;

// D273 RM.2 (mobile-app.md sections 2ka, 8, 16): "is this your institution?" before sign-in, and the app's bootstrap after it.
class MobileBootstrapTest extends MobileTestCase
{
    public function test_public_bootstrap_shows_only_what_the_login_page_shows(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $this->user($i, 'teacher', ['email' => 'secret-teacher@d.test']);

        $res = $this->mobile('GET', $this->hostOf($i), 'bootstrap/public')->assertOk()
            ->assertJsonPath('data.institution.name', 'Dhanmondi')
            ->assertJsonPath('data.canonical_host', $this->hostOf($i))
            ->assertJsonPath('data.min_app_version', (string) config('mobile.min_app_version'))
            ->assertJsonPath('data.locales.default', 'bn');
        $this->assertSame(['institution', 'logo_url', 'locales', 'min_app_version', 'canonical_host'], array_keys($res->json('data')));
        $this->assertStringNotContainsString('secret-teacher', $res->getContent());
        $this->assertArrayNotHasKey('id', $res->json('data.institution'));
    }

    public function test_public_bootstrap_needs_an_institution_host(): void
    {
        $this->makeInstitution('dhanmondi');
        $this->mobile('GET', self::CENTRAL, 'bootstrap/public')->assertNotFound();
        $this->mobile('GET', 'nowhere.' . config('tenancy.base_domain'), 'bootstrap/public')->assertNotFound()->assertJsonPath('error', 'institution_not_found');
        $this->mobile('GET', $this->hostOf($this->makeInstitution('closed', 'school', 'suspended')), 'bootstrap/public')->assertForbidden();
    }

    public function test_public_bootstrap_still_answers_an_old_app(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        config(['mobile.min_app_version' => '3.0.0']);
        $this->mobile('GET', $this->hostOf($i), 'bootstrap/public', null, [], ['X-App-Version' => '1.0.0'])->assertOk()
            ->assertJsonPath('data.min_app_version', '3.0.0');   // so the app can say "please update" before anything else
    }

    public function test_bootstrap_gives_modules_terms_branding_time_and_this_roles_entities(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $teacher = $this->user($i, 'teacher', ['email' => 't@d.test']);
        $token = $this->phoneToken($i, 't@d.test');

        $res = $this->mobile('GET', $this->hostOf($i), 'bootstrap', $token)->assertOk()
            ->assertJsonPath('data.institution.id', $i->id)
            ->assertJsonPath('data.user.id', $teacher->id)
            ->assertJsonPath('data.user.role', 'teacher')
            ->assertJsonPath('data.canonical_host', $this->hostOf($i))
            ->assertJsonPath('data.sync_entities', ['programs', 'batches', 'subjects', 'students', 'enrollments', 'attendances', 'notices']);   // no Teacher record: no exams
        foreach (['modules', 'terms', 'locales', 'theme', 'min_app_version', 'server_time'] as $key) $this->assertArrayHasKey($key, $res->json('data'));
        $this->assertArrayHasKey('primary_color', $res->json('data.theme'));

        $this->mobile('GET', $this->hostOf($i), 'bootstrap')->assertUnauthorized();
        $web = $teacher->createToken('web')->plainTextToken;
        $this->mobile('GET', $this->hostOf($i), 'bootstrap', $web)->assertUnauthorized();
    }

    public function test_bootstrap_on_another_institutions_host_is_refused(): void
    {
        $i = $this->makeInstitution('dhanmondi');
        $other = $this->makeInstitution('mirpur');
        $this->user($i, 'teacher', ['email' => 't@d.test']);
        $token = $this->phoneToken($i, 't@d.test');
        $this->assertContains($this->mobile('GET', $this->hostOf($other), 'bootstrap', $token)->status(), [401, 403]);   // as RM.1's sign-in check
    }
}
