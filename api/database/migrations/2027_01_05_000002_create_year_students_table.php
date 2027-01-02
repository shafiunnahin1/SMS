<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D300 (2)(3) AY.2: a student's place in a class of a coming academic year - by admission (staff) or by promotion (principal).
// It waits ('waiting') until the year starts; the roll (AY.3) and the section (AY.4) are set on it; at the year switch (AY.5)
// it becomes the enrollment ('active'). One place per student per year.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_students', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('academic_year_id');
            $t->unsignedBigInteger('program_id');
            $t->unsignedBigInteger('group_id')->nullable();
            $t->unsignedBigInteger('student_id');
            $t->enum('source', ['admission', 'promotion']);
            $t->unsignedInteger('roll_no')->nullable();
            $t->unsignedBigInteger('batch_id')->nullable();
            $t->unsignedBigInteger('enrollment_id')->nullable();
            $t->enum('status', ['waiting', 'active', 'cancelled'])->default('waiting');
            $t->date('admitted_at');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['academic_year_id', 'student_id'], 'uq_year_student');
            $t->index(['institution_id', 'academic_year_id', 'program_id'], 'idx_year_students_class');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('academic_year_id')->references('id')->on('academic_years');
            $t->foreign('program_id')->references('id')->on('programs');
            $t->foreign('group_id')->references('id')->on('academic_groups');
            $t->foreign('student_id')->references('id')->on('students');
            $t->foreign('batch_id')->references('id')->on('batches');
            $t->foreign('enrollment_id')->references('id')->on('enrollments');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_students');
    }
};
