<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D263 WQR.1: a Bangla QR top-up may be filed with the receipt alone - the payer's account number is kept when given, and the
// amount (entered by the Super Admin on approval) and the transaction reference may be empty (schema.sql `wallet_recharge_requests`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_recharge_requests', function (Blueprint $t) {
            $t->decimal('amount', 10, 2)->nullable()->change();
            $t->string('trx_reference', 100)->nullable()->change();
            $t->string('payer_account', 30)->nullable()->after('trx_reference');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_recharge_requests', function (Blueprint $t) {
            $t->dropColumn('payer_account');
        });
    }
};
