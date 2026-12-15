<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D341 EXF.3: an exam group is a main exam or a continuous assessment; every existing group is main
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_groups', function (Blueprint $t) {
            $t->enum('kind', ['main', 'continuous'])->default('main')->after('academic_year');
        });
    }

    public function down(): void
    {
        Schema::table('exam_groups', function (Blueprint $t) {
            $t->dropColumn('kind');
        });
    }
};
