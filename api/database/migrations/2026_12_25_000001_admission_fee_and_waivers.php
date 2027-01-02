<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

// D275 ADF.1 (docs/modules/fees-advanced.md "Admission fee and discounts (D275)", docs/database/schema.sql):
// - fee_categories.completes_admission: paying (or a 100% waiver of) this once/yearly fee completes an admission
// - enrollments.status 'pending': admission incomplete until those fees are paid or waived (existing rows stay as they are)
// - fee_waivers: every discount or discount request; ended, never deleted (D32)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_categories', fn (Blueprint $t) => $t->boolean('completes_admission')->default(0));

        Schema::table('enrollments', fn (Blueprint $t) => $t->enum('status', ['active', 'completed', 'dropped', 'transferred', 'promoted', 'pending'])
            ->nullable()->default('active')->change());

        Schema::create('fee_waivers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('fee_category_id');
            $table->enum('waiver_type', ['full', 'partial', 'sibling_discount'])->nullable()->default('partial');
            $table->decimal('waiver_amount', 8, 2)->nullable();
            $table->decimal('waiver_percentage', 5, 2)->nullable();
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->nullable()->default('pending');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->string('period', 7)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(['institution_id', 'student_id', 'fee_category_id', 'status'], 'idx_waivers_student');
            $table->index(['institution_id', 'status'], 'idx_waivers_inst_status');
            $table->foreign('student_id')->references('id')->on('students');
        });
    }

    // the waivers table holds discount history (D32): it is only dropped while it is empty
    public function down(): void
    {
        if (DB::table('fee_waivers')->exists()) throw new \RuntimeException('fee_waivers holds discount history (D32); not dropped');
        Schema::dropIfExists('fee_waivers');
        Schema::table('enrollments', fn (Blueprint $t) => $t->enum('status', ['active', 'completed', 'dropped', 'transferred', 'promoted'])
            ->nullable()->default('active')->change());
        Schema::table('fee_categories', fn (Blueprint $t) => $t->dropColumn('completes_admission'));
    }
};
