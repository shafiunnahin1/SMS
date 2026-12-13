<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D297 (2) EXG.1: an exam inside a group, with its own time; old exams keep NULL ("old exams")
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $t) {
            $t->unsignedBigInteger('exam_group_id')->nullable()->after('institution_id');
            $t->time('start_time')->nullable()->after('end_date');
            $t->time('end_time')->nullable()->after('start_time');
            $t->foreign('exam_group_id')->references('id')->on('exam_groups');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $t) {
            $t->dropForeign(['exam_group_id']);
            $t->dropColumn(['exam_group_id', 'start_time', 'end_time']);
        });
    }
};
