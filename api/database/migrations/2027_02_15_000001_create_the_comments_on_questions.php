<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D387 (3) QBL.3: comments on a question, shared by all institutions, and the reports about them (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_question_comments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('qb_question_id');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('author_role', 10);
            $t->unsignedBigInteger('qb_class_level_id')->nullable();
            $t->string('body', 1000)->nullable();
            $t->timestamp('hidden_at')->nullable();
            $t->unsignedBigInteger('hidden_by')->nullable();
            $t->unsignedInteger('cleared_reports')->default(0);
            $t->timestamps();
            $t->index(['qb_question_id', 'parent_id', 'id'], 'idx_qb_question_comments_question');
            $t->index(['institution_id', 'id'], 'idx_qb_question_comments_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $t->foreign('qb_question_id')->references('id')->on('qb_questions')->cascadeOnDelete();
            $t->foreign('parent_id')->references('id')->on('qb_question_comments')->nullOnDelete();
            $t->foreign('qb_class_level_id')->references('id')->on('qb_class_levels')->nullOnDelete();
            $t->foreign('hidden_by')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('qb_question_comment_reports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('qb_question_comment_id');
            $t->unsignedBigInteger('user_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['qb_question_comment_id', 'user_id'], 'unique_qb_question_comment_report');
            $t->index('institution_id', 'idx_qb_question_comment_reports_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('qb_question_comment_id')->references('id')->on('qb_question_comments')->cascadeOnDelete();
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qb_question_comment_reports');
        Schema::dropIfExists('qb_question_comments');
    }
};
