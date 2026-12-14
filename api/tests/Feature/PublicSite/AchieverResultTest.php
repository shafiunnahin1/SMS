<?php

namespace Tests\Feature\PublicSite;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;

// D318 ACH.1: an achiever's result - a class 5 / 8 scholarship (talentpool, general or a typed kind) or an SSC / HSC GPA and grade;
// published on the public page without roll / phone / address, hidden or removed at any time
class AchieverResultTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_scholarship_and_public_exam_results(): void
    {
        $s = $this->school('achres');
        $h = $s['host'];
        $s['i']->forceFill(['settings' => array_merge($s['i']->settings ?? [], ['public_site' => ['enabled' => true]]),
            'enabled_modules' => array_merge($s['i']->enabled_modules ?? [], ['public_site' => true])])->save();
        $base = ['name' => 'Rafi', 'year' => 2026];
        $this->api('POST', $h, 'admin/site/achievers', $s['admin'], $base)->assertStatus(422)->assertJsonValidationErrors('achievement');
        $this->api('POST', $h, 'admin/site/achievers', $s['admin'], $base + ['exam' => 'scholarship_class5'])->assertStatus(422)->assertJsonValidationErrors('scholarship_kind');
        $this->api('POST', $h, 'admin/site/achievers', $s['admin'], $base + ['exam' => 'ssc', 'gpa' => '5.5', 'grade' => 'A++'])->assertStatus(422)
            ->assertJsonValidationErrors(['gpa', 'grade']);
        $this->api('POST', $h, 'admin/site/achievers', $s['admin'], $base + ['exam' => 'scholarship_class5', 'scholarship_kind' => 'talentpool', 'gpa' => '4.00'])->assertCreated()
            ->assertJsonPath('data.scholarship_kind', 'talentpool')->assertJsonPath('data.gpa', null);   // a scholarship keeps no GPA
        $this->api('POST', $h, 'admin/site/achievers', $s['admin'], ['name' => 'Mim', 'year' => 2025, 'exam' => 'scholarship_class8', 'scholarship_kind' => 'উপজেলা বৃত্তি'])->assertCreated();
        $id = $this->api('POST', $h, 'admin/site/achievers', $s['admin'], ['name' => 'Sadia', 'year' => 2026, 'exam' => 'ssc', 'gpa' => '5', 'grade' => 'A+', 'is_public' => true])
            ->assertCreated()->assertJsonPath('data.gpa', '5.00')->json('data.id');

        $rows = collect($this->api('GET', $h, 'public/achievers')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['ssc', '5.00', 'A+'], [$rows['Sadia']['exam'], $rows['Sadia']['gpa'], $rows['Sadia']['grade']]);
        $this->assertSame('উপজেলা বৃত্তি', $rows['Mim']['scholarship_kind']);

        $this->api('POST', $h, "admin/site/achievers/{$id}", $s['admin'], ['is_public' => false])->assertOk();   // hidden at any time
        $this->assertArrayNotHasKey('Sadia', collect($this->api('GET', $h, 'public/achievers')->json('data'))->keyBy('name')->all());
        $this->api('POST', $h, "admin/site/achievers/{$id}", $s['admin'], ['exam' => 'hsc', 'gpa' => '4.5', 'grade' => 'A'])->assertOk()->assertJsonPath('data.exam', 'hsc');
    }
}
