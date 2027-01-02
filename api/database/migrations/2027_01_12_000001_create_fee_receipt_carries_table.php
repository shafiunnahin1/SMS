<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D324 FEE.2: an unpaid balance of an earlier receipt carried into a new receipt; the earlier receipt is then closed.
// A new record only: the receipts' own rows are never edited (D32).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_receipt_carries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('student_id');
            $t->string('from_receipt_no', 50);
            $t->string('to_receipt_no', 50);
            $t->decimal('amount', 10, 2);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['institution_id', 'from_receipt_no'], 'idx_fee_receipt_carries_from');
            $t->index(['institution_id', 'to_receipt_no'], 'idx_fee_receipt_carries_to');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('student_id')->references('id')->on('students');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_receipt_carries');
    }
};
