<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D249 ADV.1: one signed punch from a device, stored in UTC; idempotent on (device, credential, time)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_punches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('device_id');
            $t->string('credential_value', 64);
            $t->dateTime('punched_at');
            $t->string('direction', 4)->default('auto');
            $t->json('raw')->nullable();
            $t->enum('status', ['pending', 'matched', 'unmatched', 'duplicate', 'processed', 'ignored'])->default('pending');
            $t->string('person_type', 10)->nullable();
            $t->unsignedBigInteger('person_id')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->unique(['device_id', 'credential_value', 'punched_at'], 'unique_punch');
            $t->index(['institution_id', 'status', 'punched_at'], 'idx_punches_status');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('device_id')->references('id')->on('attendance_devices');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_punches');
    }
};
