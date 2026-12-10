<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D273 RM.1 (mobile-app.md section 3, schema.sql D268 section): one row per phone a user signed in on. The Sanctum token issued to
// the phone is named `mobile:<device_uuid>`; the token itself and the push token are never returned by the API.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id');
            $t->char('device_uuid', 36);
            $t->enum('platform', ['android', 'ios'])->default('android');
            $t->string('app_version', 20);
            $t->string('push_token', 255)->nullable();
            $t->timestamp('push_token_updated_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->timestamps();
            $t->unique(['institution_id', 'user_id', 'device_uuid'], 'unique_mobile_device');
            $t->index(['institution_id', 'user_id', 'revoked_at'], 'idx_mobile_devices_user_active');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('revoked_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_devices');
    }
};
