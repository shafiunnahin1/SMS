<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D383 (1) WIFI.1 (mobile-app.md section 9, schema.sql): the institution's Wi-Fi routers, the phones' joining and leaving, and the gaps
// in the middle of a day. `mobile_sync_operation_id` gets its foreign key when RM builds `mobile_sync_operations`.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presence_networks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->char('bssid', 17);
            $t->string('ssid', 64)->nullable();
            $t->string('label', 100)->nullable();
            $t->unsignedBigInteger('registered_by');
            $t->timestamp('registered_at')->useCurrent();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->string('last_ipv4', 45)->nullable();
            $t->timestamp('last_ipv4_at')->nullable();
            $t->string('last_ipv6', 45)->nullable();
            $t->timestamp('last_ipv6_at')->nullable();
            $t->unique(['institution_id', 'bssid'], 'unique_presence_network');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('registered_by')->references('id')->on('users');
            $t->foreign('revoked_by')->references('id')->on('users');
        });

        Schema::create('presence_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id');
            $t->enum('event', ['in', 'out']);
            $t->timestamp('occurred_at')->useCurrent();
            $t->timestamp('received_at')->useCurrent();
            $t->enum('source', ['wifi', 'correction', 'button', 'browser'])->default('wifi');
            $t->unsignedBigInteger('presence_network_id')->nullable();
            $t->unsignedBigInteger('mobile_sync_operation_id')->nullable();
            $t->unsignedBigInteger('mobile_device_id')->nullable();
            $t->char('client_uuid', 36)->nullable();
            $t->boolean('within_area')->nullable();
            $t->boolean('clock_suspect')->default(false);
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['institution_id', 'user_id', 'client_uuid'], 'unique_presence_event');
            $t->index(['institution_id', 'user_id', 'occurred_at'], 'idx_presence_events_user_time');
            $t->index(['institution_id', 'received_at'], 'idx_presence_events_received');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('presence_network_id')->references('id')->on('presence_networks');
            $t->foreign('mobile_device_id')->references('id')->on('mobile_devices');
            $t->foreign('recorded_by')->references('id')->on('users');
        });

        Schema::create('presence_gaps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id');
            $t->date('date');
            $t->timestamp('out_at')->useCurrent();
            $t->timestamp('in_at')->nullable();
            $t->enum('kind', ['gap', 'network_down'])->default('gap');
            $t->string('reason', 255)->nullable();
            $t->enum('status', ['pending', 'approved', 'rejected', 'auto_counted'])->default('pending');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->unsignedBigInteger('supersedes_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['institution_id', 'date', 'status'], 'idx_presence_gaps_day');
            $t->index(['institution_id', 'user_id', 'date'], 'idx_presence_gaps_user');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('decided_by')->references('id')->on('users');
            $t->foreign('supersedes_id')->references('id')->on('presence_gaps');
        });
    }

    public function down(): void
    {
        foreach (['presence_gaps', 'presence_events', 'presence_networks'] as $table) Schema::dropIfExists($table);
    }
};
