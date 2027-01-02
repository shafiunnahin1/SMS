<?php

namespace Tests\Feature\PublicSite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D326 WEBD.1: the home page design is classic by default; the admin chooses modern; an unknown value is refused; the public site
// carries the choice; the other institution keeps its own. Synthetic data only.
class HomeDesignTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_home_design_is_chosen_per_institution(): void
    {
        $s = $this->school('hdesign');
        $o = $this->school('hdesign2');
        foreach ([$s, $o] as $x) $this->api('PUT', $x['host'], 'admin/settings/website', $x['admin'], ['enabled' => true])->assertOk();
        $this->api('GET', $s['host'], 'admin/settings/website', $s['admin'])->assertJsonPath('data.home_design', 'classic');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'classic');

        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'fancy'])->assertStatus(422)->assertJsonValidationErrors('home_design');
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'modern'])->assertOk()->assertJsonPath('data.home_design', 'modern');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'modern');
        $this->api('GET', $o['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'classic');
        // D327 WEBD.6: the bright design
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'bright'])->assertOk()->assertJsonPath('data.home_design', 'bright');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'bright');
        // D327 WEBD.5: the glossy design
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'glossy'])->assertOk()->assertJsonPath('data.home_design', 'glossy');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'glossy');
        // D327 WEBD.4: the discover design
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'discover'])->assertOk()->assertJsonPath('data.home_design', 'discover');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'discover');
        // D327 WEBD.3: the atlas design
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'atlas'])->assertOk()->assertJsonPath('data.home_design', 'atlas');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'atlas');
        // D327 WEBD.2: the campus design
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'campus'])->assertOk()->assertJsonPath('data.home_design', 'campus');
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'campus');
        $this->api('GET', $o['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'classic');
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['home_design' => 'classic'])->assertOk();
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.home_design', 'classic');
    }

    // D364 WEBD.7: statistics, floating cards, office hours and FAQ are saved, empty ones dropped, limits kept, other institution unchanged
    public function test_glossy_settings_are_saved_and_public(): void
    {
        $s = $this->school('gset');
        $o = $this->school('gset2');
        foreach ([$s, $o] as $x) $this->api('PUT', $x['host'], 'admin/settings/website', $x['admin'], ['enabled' => true])->assertOk();
        $this->api('GET', $s['host'], 'public/site')->assertJsonPath('data.settings.stats', [])->assertJsonPath('data.settings.faq', [])->assertJsonPath('data.settings.office_hours', '');
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], [
            'stats' => [['value' => '৮০০+', 'label' => 'শিক্ষার্থী'], ['value' => '', 'label' => '']],
            'float_cards' => [['value' => '০১-১০', 'label' => 'শ্রেণি']],
            'office_hours' => 'শনি-বৃহস্পতি সকাল ৮টা-২টা',
            'faq' => [['q' => 'ভর্তি কবে?', 'a' => 'জানুয়ারিতে।']],
        ])->assertOk()->assertJsonPath('data.stats', [['value' => '৮০০+', 'label' => 'শিক্ষার্থী']]);
        $this->api('GET', $s['host'], 'public/site')
            ->assertJsonPath('data.settings.stats.0.value', '৮০০+')->assertJsonPath('data.settings.float_cards.0.label', 'শ্রেণি')
            ->assertJsonPath('data.settings.office_hours', 'শনি-বৃহস্পতি সকাল ৮টা-২টা')->assertJsonPath('data.settings.faq.0.q', 'ভর্তি কবে?');
        $five = array_fill(0, 5, ['value' => '1', 'label' => 'x']);
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['stats' => $five])->assertStatus(422)->assertJsonValidationErrors('stats');
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['float_cards' => array_fill(0, 3, ['value' => '1'])])->assertStatus(422);
        $this->api('PUT', $s['host'], 'admin/settings/website', $s['admin'], ['faq' => array_fill(0, 11, ['q' => 'q', 'a' => 'a'])])->assertStatus(422);
        $this->api('GET', $o['host'], 'public/site')->assertJsonPath('data.settings.stats', [])->assertJsonPath('data.settings.faq', []);
    }
}
