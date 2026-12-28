<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D378 (5) WPUSH.3: browsers of the platform's own people (writers, moderators, the Super Admin) that take push on the central host.
// They belong to no institution, so there is no institution_id and nothing of this is in a tenant's rows.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_push_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->char('device_uuid', 36);
            $t->string('app_version', 20);
            $t->string('push_token', 255)->nullable();
            $t->timestamp('push_token_updated_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'device_uuid'], 'unique_platform_push_device');
            $t->foreign('user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_push_devices');
    }
};
