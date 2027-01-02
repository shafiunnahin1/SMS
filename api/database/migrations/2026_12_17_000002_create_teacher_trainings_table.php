<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D244 CPD.1: one teacher's training - enrolled in a programme or self-reported (program_id empty); schema.sql `teacher_trainings`
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_trainings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('teacher_id');
            $t->unsignedBigInteger('program_id')->nullable();
            $t->string('title', 150)->nullable();
            $t->string('type', 50)->nullable();
            $t->date('completed_date')->nullable();
            $t->integer('duration_hours')->nullable();
            $t->string('certificate_path', 255)->nullable();
            $t->enum('status', ['planned', 'completed', 'cancelled'])->nullable()->default('planned');
            $t->text('notes')->nullable();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->foreign('teacher_id')->references('id')->on('teachers');
            $t->index(['teacher_id', 'status'], 'idx_trainings_teacher');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_trainings');
    }
};
