<?php

namespace Tests\Feature\Admin;

use App\Models\FeeCategory;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D328 CONT.1: the general settings keep the institution's address (bn / en), up to three phones and an email; the receipt and the
// website show them; while they are empty the old website contact is shown; a bad email or a fourth phone is 422; another
// institution is unchanged. Synthetic data only.
class InstitutionContactTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_contact_is_kept_in_the_general_settings_and_shown_everywhere(): void
    {
        Queue::fake();
        $s = $this->school('contact1');
        $o = $this->school('contact2');
        $h = $s['host'];
        foreach ([$s, $o] as $x) $this->api('PUT', $x['host'], 'admin/settings/website', $x['admin'],
            ['enabled' => true, 'contact' => ['phone' => '01700000009', 'address' => 'Old site address', 'email' => 'old@example.test', 'facebook_url' => 'https://example.test/fb']])->assertOk();

        // empty general contact: the old website values
        $this->api('GET', $h, 'admin/settings/general', $s['admin'])->assertOk()->assertJsonPath('data.contact', ['address_bn' => null, 'address_en' => null, 'phones' => [], 'email' => null]);
        $this->api('GET', $h, 'public/site')->assertJsonPath('data.settings.contact.phone', '01700000009')->assertJsonPath('data.settings.contact.address', 'Old site address');

        $bad = fn ($c) => $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['contact' => $c])->assertStatus(422);
        $bad(['email' => 'not-an-email'])->assertJsonValidationErrors('contact.email');
        $bad(['phones' => ['01700000001', '01700000002', '01700000003', '01700000004']])->assertJsonValidationErrors('contact.phones');
        $bad(['phones' => ['call me']])->assertJsonValidationErrors('contact.phones.0');

        $c = ['address_bn' => 'নমুনাপুর, নমুনা সদর', 'address_en' => 'Samplepur, Sample Sadar', 'phones' => ['01700000001', ' 01800000002 '], 'email' => 'info@example.test'];
        $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['contact' => $c])->assertOk()
            ->assertJsonPath('data.contact.phones', ['01700000001', '01800000002'])->assertJsonPath('data.contact.email', 'info@example.test');

        // the website: general contact, facebook stays from the website settings
        $this->api('GET', $h, 'public/site')->assertJsonPath('data.settings.contact.phone', '01700000001, 01800000002')
            ->assertJsonPath('data.settings.contact.phones', ['01700000001', '01800000002'])->assertJsonPath('data.settings.contact.email', 'info@example.test')
            ->assertJsonPath('data.settings.contact.address', 'নমুনাপুর, নমুনা সদর')->assertJsonPath('data.settings.contact.address_en', 'Samplepur, Sample Sadar')
            ->assertJsonPath('data.settings.contact.facebook_url', 'https://example.test/fb');

        // the receipt head
        Tenancy::as($s['i'], fn () => FeeCategory::create(['name' => 'Fixture fee', 'amount' => 300, 'frequency' => 'once']));
        $keys = array_column($this->api('GET', $h, "fees/dues?student_id={$s['mine']->id}", $s['admin'])->json('data.lines'), 'key');
        $r = $this->api('POST', $h, 'fees/collect', $s['admin'], ['student_id' => $s['mine']->id, 'payment_method' => 'cash', 'lines' => [['key' => $keys[0]]]])->assertCreated()->json('data');
        $this->api('GET', $h, "fees/receipt/{$r['id']}?format=json", $s['admin'])->assertOk()
            ->assertJsonPath('data.institution.address', 'নমুনাপুর, নমুনা সদর')->assertJsonPath('data.institution.phone', '01700000001, 01800000002')
            ->assertJsonPath('data.institution.email', 'info@example.test');
        $this->api('GET', $h, "fees/receipt/{$r['id']}", $s['admin'])->assertOk();   // the PDF renders with the contact

        // the other institution keeps its own (old website) contact
        $this->api('GET', $o['host'], 'admin/settings/general', $o['admin'])->assertJsonPath('data.contact.phones', []);
        $this->api('GET', $o['host'], 'public/site')->assertJsonPath('data.settings.contact.phone', '01700000009');
    }
}
