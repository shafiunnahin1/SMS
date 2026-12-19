<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D296 (3) GRP.1: a section belongs to a group when its class has groups
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $t) {
            $t->unsignedBigInteger('group_id')->nullable()->after('program_id');
            $t->foreign('group_id')->references('id')->on('academic_groups');
            $t->index(['institution_id', 'program_id', 'group_id'], 'idx_batches_group');
        });
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $t) {
            $t->dropForeign(['group_id']);
            $t->dropIndex('idx_batches_group');
            $t->dropColumn('group_id');
        });
    }
};
