<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Exam, Institution, OfficialLetter, User};
use App\Services\InstitutionNames;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Access\PanelRequests;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// CONT.1 (owner, 2026-12-27): the institution's name has one place, the general settings. Only the real admin changes it, only their
// own institution's; it is never empty, every change is logged, every page shows the new one at once, papers issued before keep theirs.
class InstitutionRenameTest extends TestCase
{
    use ExamFixture, PanelRequests, RefreshDatabase;

    private const OLD = 'নমুনা পুরোনো স্কুল';
    private const NEW = 'নমুনা নতুন স্কুল';

    private Institution $i;
    private User $admin;
    private string $host;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->i = $this->makeInstitution('renamed', 'school');
        $this->i->forceFill(['name' => self::OLD, 'settings' => ['name_en' => 'Sample School', 'fee_proration' => 'half_after_15', 'public_site' => ['enabled' => true,
            'headline' => self::OLD, 'about' => self::OLD . ' ১৯৯০ সালে শুরু।', 'tagline' => 'আলোর পথে']]])->save();
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->host = $this->hostOf($this->i);
    }

    private function save(array $data, ?User $as = null)
    {
        return $this->api('PUT', $this->host, 'admin/settings/general', $as ?? $this->admin, $data);
    }

    public function test_the_admin_renames_and_every_page_shows_the_new_name_at_once(): void
    {
        // both caches are warm with the old name
        $boot = fn () => $this->getJson("http://{$this->host}/api/v1/bootstrap")->assertOk()->json('data.institution');
        $site = fn () => $this->getJson("http://{$this->host}/api/v1/public/site")->assertOk()->json('data');
        $this->assertSame([self::OLD, 'Sample School'], [$boot()['name'], $boot()['name_en']]);
        $this->assertSame(self::OLD, $site()['name']);

        $r = $this->save(['name' => '  ' . self::NEW . ' ', 'name_en' => 'Sample School'])->assertOk()->json('data');
        $this->assertSame([self::NEW, 'Sample School'], [$r['name'], $r['name_en']]);

        $this->assertSame([self::NEW, 'Sample School'], [$boot()['name'], $boot()['name_en']]);
        $s = $site();
        $this->assertSame([self::NEW, self::NEW, self::NEW . ' ১৯৯০ সালে শুরু।', 'আলোর পথে'], [$s['name'], $s['settings']['headline'], $s['settings']['about'], $s['settings']['tagline']]);
        $this->assertStringContainsString('<title>' . self::NEW, $this->get("http://{$this->host}/")->getContent());   // the browser tab
        $this->assertSame(self::NEW, $this->getJson("http://{$this->host}/api/v1/public/manifest")->json("name"));

        // the address, the type and the other settings stay
        $f = $this->i->fresh();
        $this->assertSame(['renamed', 'school', 'half_after_15'], [$f->slug, $f->institution_type, $f->settings['fee_proration']]);
        $this->assertStringNotContainsString(self::OLD, json_encode($boot(), JSON_UNESCAPED_UNICODE), 'the history never leaves the server');
    }

    public function test_every_change_is_logged_with_who_when_from_and_to(): void
    {
        $this->save(['name' => self::NEW])->assertOk();
        $this->save(['name' => self::NEW, 'name_en' => 'Sample School'])->assertOk();   // nothing new: no second line
        $log = AuditLog::anyInstitution()->where('action', 'institution.renamed')->get();
        $this->assertCount(1, $log);
        $this->assertSame([$this->i->id, $this->admin->id], [$log[0]->institution_id, $log[0]->user_id]);
        $this->assertSame([['name' => self::OLD], ['name' => self::NEW]], [$log[0]->new_data['old'], $log[0]->new_data['new']]);
        $this->assertNotNull($log[0]->created_at);
        $shown = $this->api('GET', $this->host, 'admin/settings/general', $this->admin)->assertOk()->json('data.name_log');
        $this->assertSame([$this->admin->name, self::OLD, self::NEW], [$shown[0]['by'], $shown[0]['old']['name'], $shown[0]['new']['name']]);
    }

    public function test_a_name_is_never_empty(): void
    {
        foreach (['', '   ', null] as $empty) {
            $this->save(['name' => $empty])->assertStatus(422)->assertJsonValidationErrors(['name']);
            $this->save(['name_en' => $empty])->assertStatus(422)->assertJsonValidationErrors(['name_en']);
            $this->api('PUT', $this->host, 'settings', $this->admin, ['name' => $empty])->assertStatus(422)->assertJsonValidationErrors(['name']);
        }
        $this->save(['name' => str_repeat('ক', 151)])->assertStatus(422);
        $f = $this->i->fresh();
        $this->assertSame([self::OLD, 'Sample School'], [$f->name, $f->settings['name_en']]);
    }

    public function test_nobody_but_the_admin_can(): void
    {
        foreach (['teacher', 'accountant', 'institution_staff', 'student', 'parent'] as $role) {
            $people[$role] = $u = $this->makeUser($this->i, $role);
            $this->save(['name' => self::NEW], $u)->assertForbidden();
            $this->api('PUT', $this->host, 'settings', $u, ['name' => self::NEW])->assertForbidden();
        }
        // a person with the page ticked "edit" may save the rest of the page, not a name (nor the second name of the madrasa page)
        $t = $this->tick($people['teacher'], ['general' => 'edit', 'madrasa' => 'edit']);
        $this->panel('PUT', $this->host, 'admin/settings/general', $t, ['name' => self::NEW])->assertForbidden();
        $this->panel('PUT', $this->host, 'admin/settings/general', $t, ['name_en' => 'Other'])->assertForbidden();
        $this->panel('PUT', $this->host, 'admin/settings/general', $t, ['alt_name_locale' => 'en', 'name_alt' => 'Other'])->assertForbidden();
        $this->panel('PUT', $this->host, 'settings', $t, ['name' => self::NEW])->assertForbidden();
        $this->panel('PUT', $this->host, 'admin/settings/general', $t, ['use_gpa' => true, 'name' => self::OLD])->assertOk()->assertJsonMissingPath('data.name_log');
        $this->assertSame(self::OLD, $this->i->fresh()->name);
        $this->assertSame(0, AuditLog::anyInstitution()->where('action', 'institution.renamed')->count());
    }

    public function test_another_institution_is_never_touched(): void
    {
        $b = $this->makeInstitution('neighbour', 'school');
        $b->forceFill(['name' => self::OLD, 'settings' => ['public_site' => ['headline' => self::OLD]]])->save();
        $before = $b->fresh()->getAttributes();
        $this->save(['name' => self::NEW, 'id' => $b->id, 'institution_id' => $b->id])->assertOk();
        $this->assertSame($before, $b->fresh()->getAttributes());
        // this admin at the other institution's address: refused, nothing changes there
        $this->assertContains($this->api('PUT', $this->hostOf($b), 'admin/settings/general', $this->admin, ['name' => self::NEW])->status(), [401, 403, 404]);
        $this->assertSame($before, $b->fresh()->getAttributes());
        $this->assertSame(self::OLD, $this->api('GET', $this->hostOf($b), 'admin/settings/general', $this->makeUser($b, 'admin'))->assertOk()->json('data.name'));
    }

    public function test_the_second_name_on_papers_is_the_same_english_name(): void
    {
        $this->save(['alt_name_locale' => 'en'])->assertOk()->assertJsonPath('data.name_alt', 'Sample School');
        $this->save(['name_en' => 'Sample High School'])->assertOk()->assertJsonPath('data.name_alt', 'Sample High School');
        $this->save(['alt_name_locale' => 'ar', 'name_ar' => 'المدرسة'])->assertOk()->assertJsonPath('data.name_alt', 'المدرسة')->assertJsonPath('data.name_en', 'Sample High School');
        // an institution that had written it on the madrasa page only: the same name is its English name
        $this->i->fresh()->forceFill(['settings' => ['alt_name_locale' => 'en', 'name_alt' => 'Older Name']])->save();
        $this->api('GET', $this->host, 'admin/settings/general', $this->admin)->assertJsonPath('data.name_en', 'Older Name');
    }

    public function test_papers_issued_before_keep_the_old_name_and_new_ones_carry_the_new(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $letter = fn ($no) => Tenancy::as($this->i, fn () => OfficialLetter::create(['memo_no' => $no, 'subject' => 'X', 'recipient' => 'Y', 'body' => 'Z', 'issued_date' => today(), 'issued_by' => $this->admin->id]));
        $this->pdf();
        $old = $letter('1');
        $this->travelTo('2026-12-20 10:00:00');
        $this->save(['name' => self::NEW])->assertOk();
        $this->travelTo('2026-12-21 10:00:00');
        $new = $letter('2');
        $html = fn ($l) => $this->html($this->api('GET', $this->host, "letters/{$l->id}/pdf", $this->admin));
        $this->assertStringContainsString('<h1>' . self::OLD . '</h1>', $html($old));
        $this->assertStringNotContainsString(self::NEW, $html($old));
        $this->assertStringContainsString('<h1>' . self::NEW . '</h1>', $html($new));
        $this->assertStringNotContainsString(self::OLD, $html($new));
        // a third name later: each paper keeps its own
        $this->travelTo('2026-12-22 10:00:00');
        $this->save(['name' => 'তৃতীয় নাম'])->assertOk();
        $this->assertStringContainsString(self::OLD, $html($old));
        $this->assertStringContainsString(self::NEW, $html($new));
    }

    public function test_a_receipt_a_published_result_and_an_open_admit_card_keep_the_old_name(): void
    {
        $names = app(InstitutionNames::class);
        $s = $this->school('renamed2');
        $s['i']->forceFill(['name' => self::OLD])->save();
        $h = $this->hostOf($s['i']);
        $mk = fn (string $name, string $status, bool $admit) => Tenancy::as($s['i'], function () use ($s, $name, $status, $admit) {
            $e = Exam::create(['name' => $name, 'program_id' => $s['p']->id, 'batch_id' => $s['a']->id, 'academic_year' => '2026', 'start_date' => '2026-06-01']);
            $e->forceFill(['status' => $status, 'admit_card_available' => $admit])->save();
            return $e;
        });
        [$out, $open] = [$mk('First', 'published', true), $mk('Second', 'upcoming', false)];
        $this->travelTo('2026-12-20 10:00:00');
        $this->api('PUT', $h, 'admin/settings/general', $s['admin'], ['name' => self::NEW])->assertOk();
        $i = $s['i']->fresh();
        Tenancy::as($i, function () use ($names, $i, $out, $open) {
            foreach (['results', 'admit'] as $what) {
                $this->assertSame(self::OLD, $names->onExam($i, $out->fresh(), $what)['name'], $what);
                $this->assertNull($names->onExam($i, $open->fresh(), $what), $what);
            }
            $open->fresh()->forceFill(['status' => 'published', 'admit_card_available' => true])->save();
            $this->assertNull($names->onExam($i, $open->fresh(), 'results'), 'published after the rename: the new name');
            $receipt = app(\App\Http\Controllers\Fees\FeeController::class);
            $pdf = app(\App\Services\PdfService::class);
            $this->assertSame(self::OLD, $receipt->receiptInstitution($pdf, ['paid_at' => '2026-12-19T10:00:00+06:00'])['name']);
            $this->assertSame(self::NEW, $receipt->receiptInstitution($pdf, ['paid_at' => '2026-12-21T10:00:00+06:00'])['name']);
        });
        // the paper itself
        $this->pdf();
        $this->assertStringContainsString('<h1>' . self::OLD . '</h1>', $this->html($this->api('GET', $h, "exams/{$out->id}/merit-list?format=pdf", $s['admin'])));
        $this->assertStringContainsString('<h1>' . self::NEW . '</h1>', $this->html($this->api('GET', $h, "exams/{$open->id}/merit-list?format=pdf", $s['admin'])));
    }

    public function test_address_phone_and_email_come_from_the_general_settings_everywhere(): void
    {
        $this->save(['contact' => ['address_bn' => 'নমুনাপুর', 'phones' => ['01700000001', '01800000002'], 'email' => 'office@example.test']])->assertOk();
        $boot = $this->getJson("http://{$this->host}/api/v1/bootstrap")->assertOk()->json('data.institution');   // the privacy page
        $this->assertSame(['01700000001, 01800000002', 'office@example.test'], [$boot['phone'], $boot['email']]);
        $site = $this->getJson("http://{$this->host}/api/v1/public/site")->assertOk()->json('data.settings.contact');
        $this->assertSame(['নমুনাপুর', 'office@example.test'], [$site['address'], $site['email']]);
    }

    /** the PDF engine replaced by the page it would print */
    private function pdf(): void
    {
        $this->app->bind(\App\Services\PdfService::class, fn () => new class extends \App\Services\PdfService {
            public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait', bool $qbankFigures = false): string
            {
                return view($view, $data + ['institution' => Tenancy::current(), 'theme' => app(\App\Services\ThemeService::class)->getTheme(Tenancy::current()), 'locale' => app()->getLocale(), 'dir' => 'ltr', 'logo' => null])->render();
            }
        });
    }

    private function html($response): string { return $response->assertOk()->getContent(); }
}
