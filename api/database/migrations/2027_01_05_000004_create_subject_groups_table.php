<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// D308 SGRP.1: the groups of a subject (one subject may be in several groups); no row = common to every group.
// Existing subjects.group_id values are copied in; the column stays (it keeps the single group when there is exactly one).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_groups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('subject_id');
            $t->unsignedBigInteger('group_id');
            $t->unique(['subject_id', 'group_id'], 'uq_subject_group');
            $t->index(['institution_id', 'group_id'], 'idx_subject_groups_group');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('subject_id')->references('id')->on('subjects');
            $t->foreign('group_id')->references('id')->on('academic_groups');
        });
        // guard:allow(G8) one-time copy across every institution; each row keeps its own institution_id
        DB::statement('INSERT INTO subject_groups (institution_id, subject_id, group_id) SELECT institution_id, id, group_id FROM subjects WHERE group_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_groups');
    }
};
