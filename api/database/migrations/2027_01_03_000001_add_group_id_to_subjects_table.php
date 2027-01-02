<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D296 GRP.3: a subject of a class with groups may belong to one group (NULL = every group of the class)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $t) {
            $t->unsignedBigInteger('group_id')->nullable()->after('program_id');
            $t->foreign('group_id')->references('id')->on('academic_groups');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $t) {
            $t->dropForeign(['group_id']);
            $t->dropColumn('group_id');
        });
    }
};
