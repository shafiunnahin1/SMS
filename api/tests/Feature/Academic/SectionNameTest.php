<?php

namespace Tests\Feature\Academic;

use App\Models\{AcademicGroup, AcademicYear, Batch, Enrollment, Program, Student};
use App\Services\Academic\YearSwitchService;
use App\Services\EnrollmentService;
use App\Support\{SectionName, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// D401 NAM.1: a school's or college's section is named "class — group — section — session"; a coaching's keeps its batch name
class SectionNameTest extends TestCase
{
    use RefreshDatabase;

    private $i; private $admin; private string $host; private AcademicYear $y;

    private function open(string $type = 'school'): void
    {
        $this->travelTo('2027-01-10 10:00:00');
        $this->i = $this->makeInstitution('namedschool', $type);
        $this->admin = $this->makeUser($this->i, 'admin');
        $this->host = $this->hostOf($this->i);
        $this->bindTenant($this->i);
        $this->y = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true]);
    }

    private function section(Program $p, ?string $name, ?int $group = null, bool $year = true, array $more = []): Batch
    {
        return Batch::create(['program_id' => $p->id, 'name' => (string) $name, 'group_id' => $group, 'academic_year_id' => $year ? $this->y->id : null] + $more);
    }

    public function test_the_name_follows_the_class_group_section_and_session(): void
    {
        $this->open();
        $sci = AcademicGroup::firstOrCreate(['code' => 'science'], ['name' => 'বিজ্ঞান']);
        $one = Program::create(['name' => 'প্রথম', 'numeric_name' => 1]);
        $class = fn (string $n, int $k, string $stage) => tap(Program::create(['name' => $n, 'numeric_name' => $k]), fn ($p) => $p->forceFill(['board_stage' => $stage])->save());
        $want = [
            'প্রথম — ক — ২০২৭' => $this->section($one, 'ক'),
            'প্রথম — ২০২৭' => $this->section($one, ''),
            'প্রথম — খ' => $this->section($one, 'খ', null, false),
            'নবম — ' . $sci->name . ' — ক — ২০২৭-২৮' => $this->section($class('নবম', 9, 'ssc_first'), 'ক', $sci->id),
            'দশম — ' . $sci->name . ' — ক — ২০২৬-২৭' => $this->section($class('দশম', 10, 'ssc_final'), 'ক', $sci->id),
            'একাদশ — ' . $sci->name . ' — ২০২৭-২৮' => $this->section($class('একাদশ', 11, 'hsc_first'), '', $sci->id),
            'দ্বাদশ — ২০২৬-২৭' => $this->section($class('দ্বাদশ', 12, 'hsc_final'), 'পুরো শ্রেণি', null, true, ['whole_class' => true]),
        ];
        app()->setLocale('bn');
        foreach ($want as $name => $b) {
            $this->assertSame($name, $b->label());
            $this->assertSame($name, SectionName::title($b));
            $this->assertSame(substr($name, strlen($b->program->name . ' — ')) ?: null, SectionName::short($b));
        }
        app()->setLocale('en');
        $this->assertSame('প্রথম — ক — 2027', SectionName::title(array_values($want)[0]));
        // a new name shows at once, and the written name is not touched
        $one->update(['name' => 'One']);
        $this->assertSame('One — ক — 2027', SectionName::title(array_values($want)[0]));
        $this->assertSame('পুরো শ্রেণি', array_values($want)[6]->fresh()->name);
        // all the names together ask the database once per table
        app(SectionName::class)->forget();
        DB::enableQueryLog();
        foreach ($want as $b) SectionName::title($b);
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_a_coaching_centre_keeps_its_batch_name(): void
    {
        $this->open('coaching');
        $p = Program::create(['name' => 'HSC']);
        $b = $this->section($p, 'Morning A');
        $this->assertSame(['short' => 'Morning A', 'title' => 'Morning A'], SectionName::shown($b));
        $this->assertSame('HSC — Morning A', $b->label());
        $this->api('POST', $this->host, 'batches', $this->admin, ['program_id' => $p->id, 'name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_one_list_without_a_name_in_a_year_class_and_group(): void
    {
        $this->open();
        $p = Program::create(['name' => 'Six', 'numeric_name' => 6]);
        $post = fn (array $d) => $this->api('POST', $this->host, 'batches', $this->admin, $d + ['program_id' => $p->id, 'academic_year_id' => $this->y->id]);
        $b = $post(['name' => ''])->assertCreated()->assertJsonPath('data.title', 'Six — ২০২৭')->json('data');
        $post(['name' => ' '])->assertStatus(422)->assertJsonValidationErrors('name')->assertJsonFragment(['name' => [__('messages.section_unnamed_taken', [], 'bn')]]);
        $post(['name' => 'ক'])->assertCreated();
        $this->bindTenant($this->i);
        $next = AcademicYear::create(['name' => '2028', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31']);
        $post(['name' => '', 'academic_year_id' => $next->id])->assertCreated();   // another year
        $this->api('PUT', $this->host, "batches/{$b['id']}", $this->admin, ['name' => '', 'room' => '12'])->assertOk()->assertJsonPath('data.room', '12');

        // the list without sections has no name to show either
        $this->bindTenant($this->i);
        $q = Program::create(['name' => 'Seven', 'numeric_name' => 7]);
        $whole = YearSwitchService::whole($this->y, $q->id, null);
        $post(['program_id' => $q->id, 'name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $row = collect($this->api('GET', $this->host, "batches?program_id={$q->id}", $this->admin)->json('data'))->firstWhere('id', $whole->id);
        $this->assertSame(['Seven — ২০২৭', '২০২৭', 'Seven — ২০২৭'], [$row['title'], $row['short'], $row['label']]);
    }

    public function test_a_students_own_page_shows_the_students_own_board_session(): void
    {
        $this->open();
        $ten = tap(Program::create(['name' => 'দশম', 'numeric_name' => 10, 'has_groups' => false]), fn ($p) => $p->forceFill(['board_stage' => 'ssc_final'])->save());
        $b = $this->section($ten, 'ক');
        $user = $this->makeUser($this->i, 'student');
        $s = Student::create(['student_id' => 'IR-1', 'user_id' => $user->id, 'guardian_phone' => '01711111111']);
        app(EnrollmentService::class)->enroll($s, $b, ['roll_no' => 1]);
        Enrollment::where('student_id', $s->id)->update(['session_label' => '2025-26']);

        $this->assertSame('দশম — ক — ২০২৫-২৬', $this->api('GET', $this->host, "students/{$s->id}/enrollments", $this->admin)->assertOk()->json('data.0.label'));
        $this->assertSame('ক — ২০২৫-২৬', $this->api('GET', $this->host, 'student/dashboard', $user)->assertOk()->json('data.batch'));
        // the section in a list keeps its own session
        $this->assertSame('ক — ২০২৬-২৭', $this->api('GET', $this->host, 'students', $this->admin)->assertOk()->json('data.0.batch.short'));
        $this->assertSame('ক', $b->fresh()->name);
    }

    /** NAM.2: reports, papers and the register show the same name; an SMS has the class and the section, never the session */
    public function test_papers_reports_and_messages_use_the_same_name(): void
    {
        $this->open();
        app()->setLocale('bn');
        $ten = tap(Program::create(['name' => 'দশম', 'numeric_name' => 10, 'has_groups' => false]), fn ($p) => $p->forceFill(['board_stage' => 'ssc_final'])->save());
        $b = $this->section($ten, 'ক');
        $whole = $this->section(Program::create(['name' => 'প্রথম', 'numeric_name' => 1]), 'পুরো শ্রেণি', null, true, ['whole_class' => true]);
        $s = Student::create(['student_id' => 'PP-1', 'user_id' => $this->makeUser($this->i, 'student')->id, 'guardian_phone' => '01711111111']);
        app(EnrollmentService::class)->enroll($s, $b, ['roll_no' => 1]);
        Enrollment::where('student_id', $s->id)->update(['session_label' => '2025-26']);

        $this->assertSame(['দশম ক', 'ক', 'প্রথম', null], [SectionName::sms($b), SectionName::sms($b, false), SectionName::sms($whole), SectionName::sms($whole, false)]);
        $this->assertSame(['ক', null], [SectionName::own($b), SectionName::own($whole)]);

        $report = app(\App\Services\ReportService::class);
        $this->assertSame('দশম — ক — ২০২৬-২৭', $report->build('students', ['batch_id' => $b->id])['rows'][0][0]);
        $byClass = $report->build('students', ['program_id' => $ten->id]);
        $this->assertSame('ক — ২০২৬-২৭', $byClass['rows'][0][0]);   // the class is in the line above
        $this->assertStringContainsString('দশম — ক — ২০২৬-২৭', $report->build('attendance', ['batch_id' => $b->id, 'month' => '2027-01'])['filters']);

        // a student's own paper: the own board session
        $pdf = new class extends \App\Services\PdfService {
            public array $seen = [];
            public function __construct() {}
            public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait', bool $qbankFigures = false): string { $this->seen = $data; return '%PDF'; }
        };
        $this->app->instance(\App\Services\PdfService::class, $pdf);
        $this->api('GET', $this->host, "students/{$s->id}/card", $this->admin)->assertOk();
        $this->assertSame('দশম — ক — ২০২৫-২৬', $pdf->seen['cards'][0]['class']);
        $this->bindTenant($this->i);
        $sub = \App\Models\Subject::create(['program_id' => $ten->id, 'name' => 'বাংলা']);
        \App\Models\Routine::create(['program_id' => $ten->id, 'batch_id' => $b->id, 'subject_id' => $sub->id, 'teacher_id' => \App\Models\Teacher::create(['user_id' => $this->makeUser($this->i, 'teacher')->id, 'employee_id' => 'T-1'])->id, 'day_of_week' => 'sun', 'start_time' => '09:00', 'end_time' => '09:45']);
        $this->api('GET', $this->host, "routines/{$ten->id}/print", $this->admin)->assertOk();
        $this->assertSame('ক — ২০২৬-২৭', $pdf->seen['grid']['sun']['09:00–09:45'][0]['batch']);

        $this->bindTenant($this->i);
        $head = \App\Models\FeeCategory::create(['name' => 'বেতন', 'amount' => '500.00', 'frequency' => 'monthly']);
        $pay = \App\Models\FeePayment::create(['student_id' => $s->id, 'enrollment_id' => Enrollment::where('student_id', $s->id)->value('id'), 'batch_id' => $b->id, 'fee_category_id' => $head->id, 'month' => '2027-01',
            'amount' => '500.00', 'discount' => '0.00', 'paid_amount' => '500.00', 'status' => 'paid', 'receipt_no' => 'RCP-2027-00001', 'line_no' => 1, 'paid_at' => now(), 'payment_method' => 'cash']);
        app()->setLocale('bn');
        $receipt = app(\App\Http\Controllers\Fees\FeeController::class)->receiptData($pay->receipt_no);
        $this->assertSame(['দশম — ক — ২০২৫-২৬', 'দশম', 'ক'], [$receipt['place'], $receipt['class'], $receipt['section']]);
        $html = view('pdf.receipt', ['receipt' => $receipt, 'copies' => ['single'], 'issued' => null, 'qr' => '', 'qrUrl' => '', 'bw' => false] + ['institution' => $this->i, 'theme' => app(\App\Services\ThemeService::class)->getTheme($this->i), 'logo' => null, 'locale' => 'bn', 'dir' => 'ltr'])->render();
        $this->assertSame(1, substr_count($html, 'দশম'), 'the class stands once on a receipt');
    }

    public function test_the_absence_message_names_the_class_in_the_bell_and_without_the_session_in_the_sms(): void
    {
        $this->open();
        $b = $this->section(Program::create(['name' => 'ষষ্ঠ', 'numeric_name' => 6]), 'ক');
        $mom = $this->makeUser($this->i, 'parent', ['phone' => '01711111111']);
        $s = Student::create(['student_id' => 'AB-1', 'user_id' => $this->makeUser($this->i, 'student')->id, 'guardian_phone' => '01711111111']);
        $s->parents()->attach($mom->id, ['institution_id' => $this->i->id, 'is_primary' => true]);
        app(EnrollmentService::class)->enroll($s, $b, ['roll_no' => 1]);
        $sent = [];
        $this->mock(\App\Services\Sms\SmsEventPolicy::class)->shouldIgnoreMissing()->shouldReceive('dispatch')->andReturnUsing(function ($e, $p, $text) use (&$sent) { $sent[] = $text; return 'auto'; });
        \App\Models\Attendance::create(['student_id' => $s->id, 'batch_id' => $b->id, 'program_id' => $b->program_id, 'date' => '2027-01-10', 'status' => 'absent']);
        app(\App\Services\AttendanceService::class)->notifyAbsentParents([$s->id], '2027-01-10', $b);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('ষষ্ঠ ক', $sent[0]);
        $this->assertStringNotContainsString('২০২৭-', $sent[0]);
        $this->assertStringNotContainsString('— ২০২৭', $sent[0]);
        $this->assertStringContainsString('ষষ্ঠ — ক — ২০২৭', $mom->notifications()->where('data->type', 'attendance_absent')->firstOrFail()->data['body']);
    }

    public function test_an_import_file_may_name_the_section_as_it_is_shown(): void
    {
        $this->open();
        app()->setLocale('bn');
        $p = Program::create(['name' => 'Six', 'numeric_name' => 6]);
        [$a, $none] = [$this->section($p, 'A'), $this->section($p, '')];
        $this->assertSame([[$a->id, 'Six — A — ২০২৭'], [$none->id, 'Six — ২০২৭']], collect((new \App\Exports\StudentImportTemplate())->sheets()[1]->array())->sortBy(0)->values()->all());
        $find = new \App\Imports\Lookup();
        foreach (['A', 'A — ২০২৭', 'Six — A — 2027', 'six - a - 2027'] as $v) $this->assertSame($a->id, $find->batch($p, $v)?->id, $v);
        $this->assertSame($none->id, $find->batch($p, 'Six — ২০২৭')?->id);
        $this->assertNull($find->batch($p, 'B'));
        $row = ['name' => 'Kid', 'guardian_phone' => '01711111111', 'batch' => 'Six — ২০২৭'];
        $this->assertSame('ok', app(\App\Imports\StudentRowImporter::class)->check($row)['status']);
    }
}
