<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D325 RCT.3: a cancelled (or corrected) receipt - the receipt no, the reversal receipt that took its lines back (D32: the original
// rows never change), the reason, the new receipt when it was corrected (null = cancelled only), who and when. One row per receipt.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_receipt_cancellations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('receipt_no', 50);
            $t->string('reversal_receipt_no', 50);
            $t->string('reason', 500);
            $t->string('new_receipt_no', 50)->nullable();
            $t->unsignedBigInteger('cancelled_by');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['institution_id', 'receipt_no'], 'unique_fee_receipt_cancellation');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('cancelled_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_receipt_cancellations');
    }
};
