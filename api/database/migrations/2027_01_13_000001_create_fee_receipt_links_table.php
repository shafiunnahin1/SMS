<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D324 FEE.4: the receipt's QR opens the same receipt, view only, without login, at an unguessable link - a long random code per
// receipt (never the receipt no). One row per receipt; nothing about the receipt itself is stored here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_receipt_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('receipt_no', 50);
            $t->string('code', 64);
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['institution_id', 'code'], 'unique_fee_receipt_link_code');
            $t->unique(['institution_id', 'receipt_no'], 'unique_fee_receipt_link_receipt');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_receipt_links');
    }
};
