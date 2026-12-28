<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D377 (10) DUE.2, as schema.sql: who is chosen for the automatic reminders of unpaid fees, and who is left out
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_reminder_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->enum('choice', ['include', 'exclude']);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->unique(['institution_id', 'student_id'], 'unique_fee_reminder_student');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_reminder_students');
    }
};
