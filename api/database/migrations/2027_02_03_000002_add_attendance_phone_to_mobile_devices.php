<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D383 (1), (3) WIFI.1: the approval of a phone as its person's attendance phone, the hash of its attendance key and what the phone last said of itself
return new class extends Migration
{
    private const COLUMNS = ['attendance_status', 'attendance_status_at', 'attendance_decided_by', 'attendance_key_hash', 'attendance_salt', 'attendance_permission', 'attendance_location_on', 'attendance_state_at', 'attendance_seen_at'];

    public function up(): void
    {
        Schema::table('mobile_devices', function (Blueprint $t) {
            $t->string('attendance_status', 10)->nullable();
            $t->timestamp('attendance_status_at')->nullable();
            $t->unsignedBigInteger('attendance_decided_by')->nullable();
            $t->char('attendance_key_hash', 64)->nullable();
            $t->char('attendance_salt', 32)->nullable();
            $t->string('attendance_permission', 12)->nullable();
            $t->boolean('attendance_location_on')->nullable();
            $t->timestamp('attendance_state_at')->nullable();
            $t->timestamp('attendance_seen_at')->nullable();
            $t->unique('attendance_key_hash', 'unique_mobile_device_attendance_key');
            $t->foreign('attendance_decided_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_devices', function (Blueprint $t) {
            $t->dropForeign(['attendance_decided_by']);
            $t->dropUnique('unique_mobile_device_attendance_key');
            $t->dropColumn(self::COLUMNS);
        });
    }
};
