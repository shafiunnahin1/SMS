<?php

namespace Tests\Feature\Fees;

use App\Models\{Batch, Enrollment, FeeCategory, Program};
use App\Services\StudentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// D275 ADF.1: the schema for admission-completing fees, the incomplete-admission marker and the discount history
class AdmissionFeeSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_d275_columns_exist_with_safe_defaults(): void
    {
        $this->assertTrue(Schema::hasColumn('fee_categories', 'completes_admission'));
        foreach (['institution_id', 'student_id', 'fee_category_id', 'waiver_type', 'waiver_amount', 'waiver_percentage', 'reason', 'status', 'approved_by',
            'approved_at', 'created_at', 'period', 'valid_from', 'valid_until', 'requested_by', 'rejection_reason', 'closed_at', 'closed_by', 'updated_at'] as $c) {
            $this->assertTrue(Schema::hasColumn('fee_waivers', $c), $c);
        }

        \Illuminate\Support\Facades\Queue::fake();
        $i = $this->makeInstitution('adfschema', 'school');
        Tenancy::as($i, function () use ($i) {
            // an existing fee head does not start to block admissions
            $fee = FeeCategory::create(['name' => 'Tuition', 'amount' => '500.00']);
            $this->assertSame(0, (int) $fee->fresh()->completes_admission);

            $batch = Batch::create(['program_id' => Program::create(['name' => 'Class 6'])->id, 'name' => 'A']);
            $student = app(StudentService::class)->create(['name' => 'Schema Fixture'], $batch);
            $e = Enrollment::where('student_id', $student->id)->firstOrFail();
            $this->assertSame('active', $e->status, 'existing admissions stay complete');
            $e->forceFill(['status' => 'pending'])->save();   // the schema accepts the D275 marker
            $this->assertSame('pending', Enrollment::find($e->id)->status);
        });
    }
}
