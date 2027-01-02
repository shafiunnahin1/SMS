<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D383 WIFI.1, D12: a unique key of a tenant table starts with the institution
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_devices', function (Blueprint $t) {
            $t->dropUnique('unique_mobile_device_attendance_key');
            $t->unique(['institution_id', 'attendance_key_hash'], 'unique_mobile_device_attendance_key');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_devices', function (Blueprint $t) {
            $t->dropUnique('unique_mobile_device_attendance_key');
            $t->unique('attendance_key_hash', 'unique_mobile_device_attendance_key');
        });
    }
};
