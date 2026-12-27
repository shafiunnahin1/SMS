<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D383 (11), (12) WIFI.6: a teacher's or staff member's request for the own attendance of a day; `void` marks a day whose entry was
// cancelled by hand, so that no router, button or device fills it again
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_attendance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('teacher_id')->nullable();
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->date('date');
            $t->enum('kind', ['request', 'void'])->default('request');
            $t->time('check_in')->nullable();
            $t->time('check_out')->nullable();
            $t->string('reason', 255)->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'status', 'date'], 'idx_staff_attendance_requests_status');
            $t->index(['institution_id', 'teacher_id', 'date'], 'idx_staff_attendance_requests_teacher');
            $t->index(['institution_id', 'staff_id', 'date'], 'idx_staff_attendance_requests_staff');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('teacher_id')->references('id')->on('teachers');
            $t->foreign('staff_id')->references('id')->on('staff_members');
            $t->foreign('decided_by')->references('id')->on('users');
        });
    }

    public function down(): void { Schema::dropIfExists('staff_attendance_requests'); }
};
