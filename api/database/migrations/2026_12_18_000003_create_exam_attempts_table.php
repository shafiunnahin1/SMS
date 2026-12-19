<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.1: one student's attempt (schema.sql `exam_attempts` with the D247 proctor_events)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('online_exam_id');
            $t->unsignedBigInteger('student_id');
            $t->json('answers')->nullable();
            $t->integer('score')->nullable()->default(0);
            $t->decimal('percentage', 5, 2)->nullable();
            $t->timestamp('started_at')->nullable()->useCurrent();
            $t->timestamp('submitted_at')->nullable();
            $t->integer('time_taken_seconds')->nullable();
            $t->enum('status', ['in_progress', 'submitted', 'graded'])->nullable()->default('in_progress');
            $t->json('proctor_events')->nullable();
            $t->unique(['online_exam_id', 'student_id'], 'unique_attempt');
            $t->foreign('online_exam_id')->references('id')->on('online_exams');
            $t->index(['online_exam_id', 'student_id'], 'idx_exam_attempts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempts');
    }
};
