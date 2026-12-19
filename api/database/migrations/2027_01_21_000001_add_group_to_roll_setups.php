<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D351 RPG.1: a roll setup per class + group + year; NULL group = the whole class (every existing setup stays as it is)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roll_setups', function (Blueprint $t) {
            $t->foreignId('academic_group_id')->nullable()->after('program_id')->constrained('academic_groups');
            $t->unsignedBigInteger('group_key')->default(0)->after('academic_group_id');   // = academic_group_id or 0, set by RollSetup
            $t->unique(['academic_year_id', 'program_id', 'group_key'], 'uq_roll_setup_group');
        });
        Schema::table('roll_setups', fn (Blueprint $t) => $t->dropUnique('uq_roll_setup'));
    }

    public function down(): void
    {
        Schema::table('roll_setups', function (Blueprint $t) {
            $t->unique(['academic_year_id', 'program_id'], 'uq_roll_setup');
            $t->dropUnique('uq_roll_setup_group');
            $t->dropColumn('group_key');
            $t->dropConstrainedForeignId('academic_group_id');
        });
    }
};
