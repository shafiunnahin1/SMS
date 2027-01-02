<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D349 YE.4: a class's board-exam stage (SSC/HSC first or final year) and an enrollment's lasting session label (e.g. 2024-25)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $t) {
            $t->enum('board_stage', ['ssc_first', 'ssc_final', 'hsc_first', 'hsc_final'])->nullable()->after('has_groups');
        });
        Schema::table('enrollments', function (Blueprint $t) {
            $t->string('session_label', 20)->nullable()->after('academic_year_id');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $t) { $t->dropColumn('session_label'); });
        Schema::table('programs', function (Blueprint $t) { $t->dropColumn('board_stage'); });
    }
};
