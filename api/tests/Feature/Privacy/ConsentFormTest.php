<?php

namespace Tests\Feature\Privacy;

use App\Models\{Student, User};
use Tests\TestCase;

// D364 CONS.1: the paper consent form has a tick box for the data, SMS and health consents only; photos are one line of
// information; the draft / lawyer note is gone. Synthetic data, nothing saved.
class ConsentFormTest extends TestCase
{
    private const LINE = [
        'bn' => 'প্রতিষ্ঠান তার নিয়ম অনুযায়ী শিক্ষামূলক কাজ, অনুষ্ঠান ও অর্জনের ছবি ওয়েবসাইট ও প্রচারে প্রকাশ করতে পারে।',
        'en' => 'The institution may publish photos of educational work, events and achievements on its website and in its publicity, under its own rules.',
    ];

    public function test_photos_are_information_and_the_other_consents_keep_their_boxes(): void
    {
        $student = (new Student())->forceFill(['student_id' => 'S-1', 'guardian_phone' => '01700000000']);
        $student->setRelation('user', (new User())->forceFill(['name' => 'Fixture Student']));
        foreach (self::LINE as $locale => $line) {
            app()->setLocale($locale);
            $html = view('pdf.consent-form', ['student' => $student, 'locale' => $locale, 'dir' => 'ltr', 'institution' => null, 'theme' => app(\App\Services\ThemeService::class)->defaultTheme()])->render();
            $this->assertSame(3, substr_count($html, 'class="box"'));
            foreach (['data_processing', 'sms', 'health_data'] as $type) $this->assertStringContainsString(e(__("pdf.consent_form.types.{$type}.title")), $html);
            $this->assertStringContainsString($line, $html);
            foreach (['আইনজীবী', 'lawyer', 'pdf.consent_form'] as $gone) $this->assertStringNotContainsString($gone, $html);
        }
    }
}
