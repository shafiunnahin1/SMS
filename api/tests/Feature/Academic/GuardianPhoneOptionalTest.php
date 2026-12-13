<?php

namespace Tests\Feature\Academic;

use App\Jobs\SendSmsJob;
use App\Models\{Batch, ParentStudent, Program, SmsLog, Student, User};
use App\Services\Sms\SmsEventPolicy;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Queue, Storage};
use Tests\TestCase;

// D274 GPH.1: the guardian's mobile number is optional when the institution admits a student (form and import); it can be added later,
// which creates the parent link then; no number means no parent account and no SMS; the public website application still needs one.
class GuardianPhoneOptionalTest extends TestCase
{
    use RefreshDatabase;

    private function school(bool $fakeQueue = true): array
    {
        if ($fakeQueue) Queue::fake();
        Storage::fake('private');
        $i = $this->makeInstitution('gphschool', 'school');
        $batch = Tenancy::as($i, fn () => Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A']));
        return [$i, $this->makeUser($i, 'admin'), $this->hostOf($i), $batch];
    }

    public function test_admission_without_a_number_then_the_number_added_later_links_the_parent(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        $id = $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'No Phone Fixture', 'batch_id' => $batch->id])
            ->assertCreated()->assertJsonPath('data.guardian_phone', null)->json('data.id');
        Tenancy::as($i, function () use ($id) {
            $this->assertNull(Student::findOrFail($id)->guardian_phone);
            $this->assertSame(0, ParentStudent::where('student_id', $id)->count(), 'no number, no parent account');
            $this->assertSame(0, User::where('role', 'parent')->count());
        });
        // a number, when given, is still checked
        $this->api('POST', $host, 'students', $admin, ['gender' => 'male', 'religion' => 'islam', 'name' => 'Bad Phone Fixture', 'guardian_phone' => '12345', 'batch_id' => $batch->id])
            ->assertStatus(422)->assertJsonValidationErrors('guardian_phone');

        $this->api('PUT', $host, "students/{$id}", $admin, ['guardian_phone' => '01711220001'])->assertOk()->assertJsonPath('data.guardian_phone', '01711220001');
        Tenancy::as($i, function () use ($id) {
            $link = ParentStudent::where('student_id', $id)->sole();
            $this->assertTrue((bool) $link->is_primary);
            $this->assertSame('01711220001', User::findOrFail($link->parent_user_id)->phone);
        });
        // saving the profile again without touching the number leaves the link alone
        $this->api('PUT', $host, "students/{$id}", $admin, ['father_name' => 'Father Fixture'])->assertOk();
        $this->assertSame(1, Tenancy::as($i, fn () => ParentStudent::where('student_id', $id)->count()));
    }

    public function test_no_sms_is_sent_or_charged_for_a_student_without_a_number(): void
    {
        [$i, $admin, $host, $batch] = $this->school();
        $policy = app(SmsEventPolicy::class);
        Tenancy::as($i, function () use ($policy) {
            foreach (['attendance_absent', 'fee_paid'] as $event) {
                $this->assertSame('off', $policy->dispatch($event, null, 'text'), $event);
                $this->assertSame('off', $policy->dispatch($event, '  ', 'text'), $event);
            }
            $this->assertSame(0, SmsLog::count());
        });
        Queue::assertNotPushed(SendSmsJob::class);
    }

    public function test_import_accepts_rows_without_a_number_and_never_merges_them_by_an_empty_phone(): void
    {
        [$i, $admin, $host, $batch] = $this->school(false);   // the import runs its rows through the (sync) queue
        $csv = "name,guardian_phone,batch\nAsha,,A\nAsha,,A\nBadal,,A\nChampa,01711220002,A\n";
        $file = UploadedFile::fake()->createWithContent('students.csv', $csv);
        $job = $this->api('POST', $host, 'imports', $admin, ['kind' => 'students', 'file' => $file])->assertCreated()->json('data.id');
        $this->api('PUT', $host, "imports/{$job}/mapping", $admin, ['mapping' => ['name' => 'name', 'guardian_phone' => 'guardian_phone', 'batch' => 'batch']])->assertOk()
            ->assertJsonPath('data.status', 'mapped');
        $dry = $this->api('POST', $host, "imports/{$job}/dry-run", $admin)->assertOk()->json('data.summary');
        $this->assertSame([3, 1, 0], [$dry['ok'], $dry['error'], $dry['skipped']], 'the same name twice in one batch is one student');

        $this->api('POST', $host, "imports/{$job}/run", $admin)->assertOk();
        Tenancy::as($i, function () {
            $this->assertSame(3, Student::count());
            $this->assertSame(2, Student::whereNull('guardian_phone')->count());
            $this->assertSame(1, ParentStudent::count(), 'only the row with a number gets a parent');
        });

        // the same file again: the students without a number are found by name + batch
        $again = $this->api('POST', $host, 'imports', $admin, ['kind' => 'students', 'file' => UploadedFile::fake()->createWithContent('again.csv', "name,guardian_phone,batch\nBadal,,A\nDolon,,A\n")])->json('data.id');
        // the phone column need not be mapped at all
        $this->api('PUT', $host, "imports/{$again}/mapping", $admin, ['mapping' => ['name' => 'name', 'batch' => 'batch']])->assertOk();
        $dry = $this->api('POST', $host, "imports/{$again}/dry-run", $admin)->assertOk()->json('data.summary');
        $this->assertSame([1, 0, 1], [$dry['ok'], $dry['error'], $dry['skipped']]);
    }

    public function test_the_public_website_application_still_needs_a_number(): void
    {
        [$i, , $host] = $this->school();
        $i->forceFill(['settings' => array_replace($i->settings ?? [], ['public_site' => ['enabled' => true, 'admission_open' => true]])])->save();
        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.9'])->postJson("http://{$host}/api/v1/public/admission", ['name' => 'Applicant Fixture', 'consent' => true])
            ->assertStatus(422)->assertJsonValidationErrors('phone');
    }
}
