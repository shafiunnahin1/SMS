<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D294 SAF.1: every field of the paper admission form on the student profile; all nullable (no field is required)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->string('name_en', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('study_group', 50)->nullable();
            $t->enum('marital_status', ['unmarried', 'married'])->nullable();
            $t->string('nationality', 50)->nullable();
            $t->json('board_results')->nullable();
            $t->string('father_name_en', 100)->nullable();
            $t->string('father_phone', 20)->nullable();
            $t->string('father_occupation', 100)->nullable();
            $t->decimal('father_monthly_income', 12, 2)->nullable();
            $t->string('mother_name_en', 100)->nullable();
            $t->string('mother_phone', 20)->nullable();
            $t->string('mother_occupation', 100)->nullable();
            $t->decimal('mother_monthly_income', 12, 2)->nullable();
            $t->enum('guardian_type', ['father', 'mother', 'other'])->nullable();
            $t->string('guardian_name', 100)->nullable();
            $t->string('guardian_relation', 50)->nullable();
            $t->json('permanent_address')->nullable();
            $t->json('present_address')->nullable();
            $t->unsignedTinyInteger('birth_order')->nullable();
            $t->unsignedTinyInteger('siblings_total')->nullable();
            $t->json('siblings')->nullable();
            $t->text('desired_program')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->dropColumn(['name_en', 'phone', 'study_group', 'marital_status', 'nationality', 'board_results', 'father_name_en', 'father_phone',
                'father_occupation', 'father_monthly_income', 'mother_name_en', 'mother_phone', 'mother_occupation', 'mother_monthly_income',
                'guardian_type', 'guardian_name', 'guardian_relation', 'permanent_address', 'present_address', 'birth_order', 'siblings_total',
                'siblings', 'desired_program']);
        });
    }
};
