<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D244 CPD.1: teacher training programmes (advanced-features.md section 10; schema.sql `training_programs`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('title', 150);
            $t->string('provider', 150)->nullable();
            $t->enum('type', ['workshop', 'seminar', 'online', 'conference', 'certification'])->nullable()->default('workshop');
            $t->date('start_date');
            $t->date('end_date');
            $t->integer('duration_hours')->nullable();
            $t->string('venue', 150)->nullable();
            $t->decimal('cost', 10, 2)->nullable()->default(0);
            $t->enum('funded_by', ['institution', 'teacher', 'external'])->nullable()->default('institution');
            $t->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_programs');
    }
};
