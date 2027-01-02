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
}
