<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D296 (1) GRP.1: the institution's own group list (বিজ্ঞান / ব্যবসায় শিক্ষা / মানবিক by default; more may be added)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_groups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('name', 60);
            $t->string('code', 20)->nullable();          // science | business | humanities | general for the defaults; NULL for the institution's own
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['institution_id', 'name'], 'uq_academic_groups_name');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_groups');
    }
};
