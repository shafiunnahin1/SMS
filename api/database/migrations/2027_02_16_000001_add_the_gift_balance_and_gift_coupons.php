<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D390 (2)-(3) GIFT.2: a gift balance beside the real one, its own ledger, and gift coupons (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', fn (Blueprint $t) => $t->decimal('gift_balance', 10, 2)->default(0));
        Schema::table('user_wallets', fn (Blueprint $t) => $t->decimal('gift_balance', 10, 2)->default(0));
        Schema::table('payments', fn (Blueprint $t) => $t->decimal('gift_amount', 10, 2)->default(0));
        Schema::create('wallet_gift_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->enum('type', ['coupon', 'welcome', 'purchase', 'refund']);
            $t->decimal('amount', 10, 2);
            $t->decimal('balance_after', 10, 2);
            $t->string('reference', 100)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['institution_id', 'user_id', 'id'], 'idx_wallet_gift_txn_wallet');
            $t->index(['institution_id', 'reference'], 'idx_wallet_gift_txn_reference');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
        });
        Schema::create('wallet_gift_coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30);
            $t->decimal('amount', 10, 2);
            $t->unsignedInteger('max_redemptions');
            $t->unsignedInteger('redeemed_count')->default(0);
            $t->date('last_day');
            $t->enum('audience', ['institution', 'teacher', 'student', 'all']);
            $t->string('note', 255)->nullable();
            $t->timestamp('stopped_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique('code', 'unique_wallet_gift_coupon_code');
        });
        Schema::create('wallet_gift_redemptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('wallet_gift_coupon_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('wallet_key', 30);
            $t->unsignedBigInteger('wallet_gift_transaction_id');
            $t->unsignedBigInteger('redeemed_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['wallet_gift_coupon_id', 'wallet_key'], 'unique_wallet_gift_redemption');
            $t->index('institution_id', 'idx_wallet_gift_redemptions_inst');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('wallet_gift_coupon_id')->references('id')->on('wallet_gift_coupons');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('wallet_gift_transaction_id')->references('id')->on('wallet_gift_transactions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_gift_redemptions');
        Schema::dropIfExists('wallet_gift_coupons');
        Schema::dropIfExists('wallet_gift_transactions');
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('gift_amount'));
        Schema::table('user_wallets', fn (Blueprint $t) => $t->dropColumn('gift_balance'));
        Schema::table('institutions', fn (Blueprint $t) => $t->dropColumn('gift_balance'));
    }
};
