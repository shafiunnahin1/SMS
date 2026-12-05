<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.1: online exams (extended-features.md section 4; schema.sql `online_exams` with the R6 batch_id and the D247 columns)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_exams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('program_id');
            $t->unsignedBigInteger('batch_id')->nullable();
            $t->unsignedBigInteger('subject_id');
            $t->string('title', 150);
            $t->text('description')->nullable();
            $t->integer('duration_minutes')->default(60);
            $t->integer('total_marks')->nullable()->default(100);
            $t->integer('pass_marks')->nullable()->default(33);
            $t->timestamp('start_time');
            $t->timestamp('end_time');
            $t->boolean('shuffle_questions')->nullable()->default(true);
            $t->boolean('show_result_instantly')->nullable()->default(false);
            $t->enum('status', ['draft', 'published', 'live', 'ended'])->nullable()->default('draft');
            $t->unsignedBigInteger('created_by');
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->boolean('timed_scoring')->default(false);
            $t->integer('questions_per_page')->nullable();
            $t->boolean('auto_advance')->default(false);
            $t->boolean('no_back')->default(false);
            $t->boolean('require_fullscreen')->default(false);
            $t->enum('proctor_mode', ['none', 'photo', 'video'])->default('none');
            $t->decimal('charged_amount', 10, 2)->nullable();
            $t->index(['program_id', 'status'], 'idx_online_exam_program');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_exams');
    }
};
