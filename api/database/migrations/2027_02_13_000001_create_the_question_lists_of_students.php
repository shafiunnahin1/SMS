<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D387 QBL.1: a student's own lists of questions, and the questions marked read (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_student_lists', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('student_user_id');
            $t->string('name', 60);
            $t->boolean('is_favourite')->default(false);
            $t->timestamps();
            $t->unique(['student_user_id', 'name'], 'unique_qb_student_list_name');
            $t->index(['institution_id', 'student_user_id'], 'idx_qb_student_lists_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('student_user_id')->references('id')->on('users');
        });
        Schema::create('qb_student_list_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('qb_student_list_id');
            $t->unsignedBigInteger('qb_question_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['qb_student_list_id', 'qb_question_id'], 'unique_qb_student_list_item');
            $t->index('institution_id', 'idx_qb_student_list_items_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('qb_student_list_id')->references('id')->on('qb_student_lists')->cascadeOnDelete();
            $t->foreign('qb_question_id')->references('id')->on('qb_questions')->cascadeOnDelete();
        });
        Schema::create('qb_question_reads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('student_user_id');
            $t->unsignedBigInteger('qb_question_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['student_user_id', 'qb_question_id'], 'unique_qb_question_read');
            $t->index('institution_id', 'idx_qb_question_reads_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('student_user_id')->references('id')->on('users');
            $t->foreign('qb_question_id')->references('id')->on('qb_questions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_question_reads');
        Schema::dropIfExists('qb_student_list_items');
        Schema::dropIfExists('qb_student_lists');
    }
};
