<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D249 ADV.1 (attendance-devices.md section 2): a device of the institution; `secret` is encrypted and shown once. No fingerprint is ever stored (D35).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('name', 100);
            $t->string('kind', 12)->default('generic');
            $t->string('location', 100)->nullable();
            $t->string('key_id', 24);
            $t->text('secret');
            $t->integer('utc_offset_minutes')->default(360);
            $t->enum('status', ['active', 'disabled'])->default('active');
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->unique('key_id', 'unique_device_key');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_devices');
    }
};
