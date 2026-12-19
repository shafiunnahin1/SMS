<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D297 (1) EXG.1: an exam group (1st term, half-yearly, annual, weekly ...) and the classes in it
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_groups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('name', 100);
            $t->year('academic_year');
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'academic_year'], 'idx_exam_groups_year');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
        Schema::create('exam_group_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('exam_group_id');
            $t->unsignedBigInteger('program_id');
            $t->unique(['exam_group_id', 'program_id'], 'uq_exam_group_program');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('exam_group_id')->references('id')->on('exam_groups');
            $t->foreign('program_id')->references('id')->on('programs');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_group_programs');
        Schema::dropIfExists('exam_groups');
    }
};
