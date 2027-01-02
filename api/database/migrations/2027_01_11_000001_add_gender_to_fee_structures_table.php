<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D324 FEE.1: a class fee amount may differ for boys and girls; `all` = everyone (every existing row stays `all`).
// The new unique key is added before the old one is dropped (the program_id foreign key needs an index at every moment).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_structures', function (Blueprint $t) {
            $t->enum('gender', ['all', 'male', 'female'])->default('all')->after('academic_year_id');
            $t->unique(['program_id', 'batch_id', 'fee_category_id', 'academic_year_id', 'gender'], 'unique_fee_structure_gender');
        });
        Schema::table('fee_structures', fn (Blueprint $t) => $t->dropUnique('unique_fee_structure'));
    }

    public function down(): void
    {
        Schema::table('fee_structures', fn (Blueprint $t) => $t->unique(['program_id', 'batch_id', 'fee_category_id', 'academic_year_id'], 'unique_fee_structure'));
        Schema::table('fee_structures', function (Blueprint $t) {
            $t->dropUnique('unique_fee_structure_gender');
            $t->dropColumn('gender');
        });
    }
};
