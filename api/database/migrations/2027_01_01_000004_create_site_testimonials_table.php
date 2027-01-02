<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D286 (4) WEB.1: parent comments, shown publicly only after the admin approves
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_testimonials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('parent_user_id');
            $t->unsignedBigInteger('student_id');
            $t->string('class_label', 100);
            $t->string('comment', 500);
            $t->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'status'], 'idx_site_testimonials_status');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('parent_user_id')->references('id')->on('users');
            $t->foreign('student_id')->references('id')->on('students');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_testimonials');
    }
};
