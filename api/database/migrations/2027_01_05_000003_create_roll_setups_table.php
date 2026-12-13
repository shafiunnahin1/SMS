<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D300 (5) AY.3: how a class of a coming year gets its rolls - exam groups of the previous year, each with a percentage (sum 100).
// One setup per class per year; applying it writes year_students.roll_no.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roll_setups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('academic_year_id');
            $t->unsignedBigInteger('program_id');
            $t->json('weights');
            $t->timestamp('applied_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['academic_year_id', 'program_id'], 'uq_roll_setup');
            $t->index(['institution_id', 'academic_year_id'], 'idx_roll_setups_year');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('academic_year_id')->references('id')->on('academic_years');
            $t->foreign('program_id')->references('id')->on('programs');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roll_setups');
    }
};
