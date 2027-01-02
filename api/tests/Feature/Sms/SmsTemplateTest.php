<?php

namespace Tests\Feature\Sms;

use App\Jobs\SendSmsJob;
use App\Models\{AuditLog, SmsLog, SmsTemplate};
use App\Services\AttendanceService;
use App\Services\Sms\{SmsEventPolicy, SmsTemplates};
use App\Support\{SmsSegments, SmsTextCatalog, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Lang, Queue};
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D374 (4) CPL.1: until a text is changed every SMS goes out exactly as before; a changed one goes out in its new words, per language;
// a required word cannot be left out, an unknown one is refused, the parts are counted before saving; own texts can be added.
class SmsTemplateTest extends TestCase
{
    use RefreshDatabase, ExamFixture, \Tests\Feature\Access\PanelRequests;

    private function save(array $s, string $code, array $body, ?object $as = null)
    {
        return $this->api('PUT', $s['host'], "sms/templates/{$code}", $as ?? $s['admin'], $body);
    }

    public function test_every_text_is_the_one_of_before_until_it_is_changed(): void
    {
        $s = $this->school('tplsame');
        Tenancy::as($s['i'], function () {
            $t = app(SmsTemplates::class);
            foreach (SmsTextCatalog::TEXTS as $code => [$event, $line, $words, $required]) {
                $this->assertTrue($event === null || in_array($event, SmsEventPolicy::keys(), true), "{$code}: event");
                $this->assertSame([], array_diff($required, array_keys($words)), "{$code}: a required word it does not have");
                $this->assertLessThanOrEqual(40, strlen($code));
                foreach (['bn', 'en'] as $loc) {
                    $this->assertTrue(Lang::hasForLocale($line, $loc), "{$code}: {$line} in {$loc}");
                    $this->assertTrue(Lang::hasForLocale("sms_templates.names.{$code}", $loc), "{$code}: name in {$loc}");
                    $vars = array_combine(array_values($words), array_map(fn ($v) => "<{$v}>", array_values($words)));
                    $this->assertSame(__($line, $vars, $loc), $t->text($code, $vars, $loc), "{$code} {$loc}");
                    // the words the admin sees are exactly those of the text
                    $original = SmsTextCatalog::original($code, $loc);
                    preg_match_all('/\{(\w+)\}/', $original, $m);
                    $this->assertEqualsCanonicalizing(array_keys($words), array_unique($m[1]), "{$code} {$loc}: words");
                    $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $original, "{$code} {$loc}: a word is not in the catalogue");
                    foreach (array_keys($words) as $w) $this->assertTrue(Lang::hasForLocale("sms_templates.words.{$w}", $loc), "{$w} in {$loc}");
                }
            }
            foreach (['bn', 'en'] as $loc) foreach (SmsTextCatalog::OWN_WORDS as $w) $this->assertTrue(Lang::hasForLocale("sms_templates.words.{$w}", $loc), "{$w} in {$loc}");
        });
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsTemplate::count()));
    }

    public function test_a_changed_text_goes_out_in_its_language_and_the_change_can_be_taken_back(): void
    {
        $s = $this->school('tplchange');
        $absent = fn () => Tenancy::as($s['i'], fn () => app(AttendanceService::class)->notifyAbsentParents([$s['mine']->id], '2030-01-05', $s['a']));
        $name = Tenancy::as($s['i'], fn () => $s['mine']->user->name);
        $class = Tenancy::as($s['i'], fn () => \App\Support\SectionName::sms($s['a']->id));   // D401 (3)
        $before = __('sms.absent', ['name' => $name, 'date' => '05/01/2030', 'batch' => $class], 'bn');
        $absent();
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->message === $before);

        // only English is changed: the Bangla SMS stays
        $this->save($s, 'absent_alert', ['body' => ['en' => '{student_name} is not in class today ({date}).']])->assertOk()->assertJsonPath('data.body.en.changed', true)->assertJsonPath('data.body.bn.changed', false);
        Queue::fake();
        $absent();
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->message === $before);

        $this->save($s, 'absent_alert', ['body' => ['bn' => "{student_name} আজ আসেনি ({date})।"]])->assertOk()->assertJsonPath('data.body.en.changed', true);
        Queue::fake();
        $absent();
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->message === "{$name} আজ আসেনি (05/01/2030)।" && $j->eventKey === 'attendance_absent');

        // another institution is not touched
        $o = $this->school('tplother');
        $this->assertSame($before, Tenancy::as($o['i'], fn () => app(SmsTemplates::class)->text('absent_alert', ['name' => $name, 'date' => '05/01/2030', 'batch' => $class], 'bn')));

        // an emptied language is the text of before again; without any change no row is left
        $this->save($s, 'absent_alert', ['body' => ['bn' => '', 'en' => null]])->assertOk()->assertJsonPath('data.body.bn.changed', false)->assertJsonPath('data.body.bn.text', SmsTextCatalog::original('absent_alert', 'bn'));
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsTemplate::count()));
        Queue::fake();
        $absent();
        Queue::assertPushed(SendSmsJob::class, fn ($j) => $j->message === $before);
        $logs = Tenancy::as($s['i'], fn () => AuditLog::where('action', 'sms_template.updated')->orderBy('id')->get());
        $this->assertCount(3, $logs);
        $this->assertEquals(['code' => 'absent_alert', 'languages' => []], $logs->last()->new_data);
    }

    public function test_a_word_in_a_value_is_never_filled_again(): void
    {
        $s = $this->school('tplvalue');
        $this->save($s, 'homework_new', ['body' => ['bn' => '{title} - {subject}']])->assertOk();
        $this->assertSame('{subject} :date - Math', Tenancy::as($s['i'], fn () => app(SmsTemplates::class)->text('homework_new', ['title' => '{subject} :date', 'subject' => 'Math', 'date' => 'x'], 'bn')));
    }

    public function test_wrong_words_and_long_texts_are_refused(): void
    {
        $s = $this->school('tplwords');
        $bad = ['{student_name} {date} {phone}', '{student_name} {date} {', 'আজ {date}', '{student_name}', '{student_name} {date} <b>x</b>', '{student_name} {date} ' . str_repeat('ক', 260)];
        foreach ($bad as $text) $this->save($s, 'absent_alert', ['body' => ['bn' => $text]])->assertStatus(422)->assertJsonValidationErrors('body.bn');
        $this->save($s, 'absent_alert', ['body' => ['fr' => '{student_name} {date}']])->assertStatus(422);
        $this->save($s, 'no_such_text', ['body' => ['bn' => 'x']])->assertNotFound();
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsTemplate::count()));
        // the text of before can always be saved again, however long
        foreach (array_keys(SmsTextCatalog::TEXTS) as $code) $this->save($s, $code, ['body' => ['bn' => SmsTextCatalog::original($code, 'bn') . '।']])->assertOk();
    }

    public function test_preview_counts_the_parts_of_what_the_phone_gets(): void
    {
        $s = $this->school('tplprev');
        $r = $this->api('POST', $s['host'], 'sms/templates/preview', $s['admin'], ['code' => 'absent_alert', 'locale' => 'bn', 'text' => '{student_name} {date}'])->assertOk()->json('data');
        $this->assertStringContainsString('রাহিম উদ্দিন 15/01/2027', $r['text']);
        $this->assertStringContainsString($s['i']->name, $r['text']);   // the platform's sender adds the institution's name
        $this->assertSame([SmsSegments::billable($r['text']), 'unicode', 3], [$r['parts'], $r['encoding'], $r['max_parts']]);
        $this->assertSame(0, Tenancy::as($s['i'], fn () => SmsTemplate::count() + SmsLog::count()));
        $this->api('POST', $s['host'], 'sms/templates/preview', $s['admin'], ['code' => 'absent_alert', 'locale' => 'bn', 'text' => 'x'])->assertStatus(422);
        $this->api('POST', $s['host'], 'sms/templates/preview', $s['admin'], ['locale' => 'en', 'text' => 'Dear {guardian_name}'])->assertOk()->assertJsonPath('data.parts', 1);
    }

    public function test_own_texts_and_who_may_open_the_page(): void
    {
        $s = $this->school('tplown');
        $own = ['name' => 'Fee camp', 'category' => 'promotional', 'body' => ['bn' => 'প্রিয় {guardian_name}, বকেয়া {due_amount} টাকা।', 'en' => '']];
        $code = $this->api('POST', $s['host'], 'sms/templates', $s['admin'], $own)->assertCreated()->assertJsonPath('data.is_active', true)->json('data.code');
        $this->save($s, $code, ['is_active' => false, 'name' => 'Fees'] + $own)->assertOk()->assertJsonPath('data.is_active', false);
        $list = $this->api('GET', $s['host'], 'sms/templates', $s['admin'])->assertOk()->json('data');
        $this->assertCount(count(SmsTextCatalog::TEXTS), $list['system']);
        $this->assertSame(['Fees'], array_column($list['own'], 'name'));
        $this->api('POST', $s['host'], 'sms/templates', $s['admin'], ['category' => 'transactional'] + $own)->assertStatus(422);
        $this->api('POST', $s['host'], 'sms/templates', $s['admin'], ['body' => ['bn' => ' ']] + $own)->assertStatus(422);
        $this->api('POST', $s['host'], 'sms/templates', $s['admin'], ['body' => ['bn' => '{receipt_no}']] + $own)->assertStatus(422);

        $o = $this->school('tplown2');
        $this->save($o, $code, $own)->assertNotFound();
        $this->assertSame([], $this->api('GET', $o['host'], 'sms/templates', $o['admin'])->json('data.own'));

        // a teacher only with the page ticked; "view" reads and changes nothing
        $teacher = $this->tick($s['karimUser'], ['sms' => 'edit']);
        $this->panel('GET', $s['host'], 'sms/templates', $teacher)->assertForbidden();
        $this->tick($teacher, ['sms-templates' => 'view']);
        $this->panel('GET', $s['host'], 'sms/templates', $teacher)->assertOk();
        $this->panel('PUT', $s['host'], 'sms/templates/absent_alert', $teacher, ['body' => ['bn' => '{student_name} {date}']])->assertForbidden();
        $this->tick($teacher, ['sms-templates' => 'edit']);
        $this->panel('PUT', $s['host'], 'sms/templates/absent_alert', $teacher, ['body' => ['bn' => '{student_name} {date}']])->assertOk();
    }
}
