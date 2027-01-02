<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.1: an online exam's questions (schema.sql `exam_questions` with the D247 min_marks / time_limit_seconds)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_questions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('online_exam_id');
            $t->text('question');
            $t->enum('type', ['mcq', 'true_false', 'short_answer'])->nullable()->default('mcq');
            $t->json('options')->nullable();
            $t->string('correct_answer', 255);
            $t->integer('marks')->nullable()->default(1);
            $t->text('explanation')->nullable();
            $t->integer('min_marks')->nullable();
            $t->integer('time_limit_seconds')->nullable();
            $t->foreign('online_exam_id')->references('id')->on('online_exams');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_questions');
    }
};
