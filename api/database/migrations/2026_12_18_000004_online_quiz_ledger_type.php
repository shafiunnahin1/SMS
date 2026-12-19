<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.1: the camera fee of an online exam is a central-wallet ledger row of its own type `online_quiz` (schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_credit_transactions', fn (Blueprint $t) => $t->enum('type', ['purchase', 'usage', 'adjustment', 'refund', 'qb_purchase', 'subscription', 'online_quiz'])->change());
    }

    public function down(): void
    {
        Schema::table('sms_credit_transactions', fn (Blueprint $t) => $t->enum('type', ['purchase', 'usage', 'adjustment', 'refund', 'qb_purchase', 'subscription'])->change());
    }
};
