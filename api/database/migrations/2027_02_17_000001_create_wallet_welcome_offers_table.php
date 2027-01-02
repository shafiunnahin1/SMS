<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D390 (3) GIFT.3: opening balances for new accounts (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_welcome_offers', function (Blueprint $t) {
            $t->id();
            $t->enum('audience', ['institution', 'teacher', 'student']);
            $t->decimal('amount', 10, 2);
            $t->date('first_day');
            $t->date('last_day');
            $t->decimal('budget', 12, 2);
            $t->decimal('spent', 12, 2)->default(0);
            $t->unsignedInteger('given_count')->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['audience', 'is_active', 'first_day'], 'idx_wallet_welcome_offers_find');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_welcome_offers');
    }
};
