<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D286 (3) WEB.1: successful students, entered by hand with the guardian's written photo/publishing consent
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_achievers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('student_id')->nullable();
            $t->string('name', 100);
            $t->string('achievement', 200);
            $t->unsignedSmallInteger('year');
            $t->string('photo_path', 255)->nullable();
            $t->string('consent_guardian', 100);
            $t->unsignedBigInteger('recorded_by');
            $t->timestamp('consent_at');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_public')->default(true);
            $t->timestamps();
            $t->index(['institution_id', 'year'], 'idx_site_achievers_year');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('student_id')->references('id')->on('students');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_achievers');
    }
};
