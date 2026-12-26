<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D281 CDM.3: a domain bought or renewed through Cloudflare Registrar is a central-wallet ledger row of its own type `domain` (schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_credit_transactions', fn (Blueprint $t) => $t->enum('type', ['purchase', 'usage', 'adjustment', 'refund', 'qb_purchase', 'subscription', 'online_quiz', 'domain'])->change());
    }

    public function down(): void
    {
        Schema::table('sms_credit_transactions', fn (Blueprint $t) => $t->enum('type', ['purchase', 'usage', 'adjustment', 'refund', 'qb_purchase', 'subscription', 'online_quiz'])->change());
    }
};
