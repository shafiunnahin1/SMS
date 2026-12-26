<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D374 (5) CPL.2, as schema.sql: one SMS written by the admin for many people. sms_logs.campaign_id and its index are there since 2026_10_06_000015.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained();
            $t->string('kind', 10)->default('campaign');
            $t->string('title', 120);
            $t->unsignedBigInteger('template_id')->nullable();
            $t->text('body');
            $t->json('audience');
            $t->enum('status', ['draft', 'scheduled', 'sending', 'done', 'cancelled'])->default('draft');
            $t->timestamp('scheduled_at')->nullable();
            $t->integer('total_recipients')->default(0);
            $t->integer('sent_count')->default(0);
            $t->integer('failed_count')->default(0);
            $t->integer('segments_total')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_campaigns');
    }
};
