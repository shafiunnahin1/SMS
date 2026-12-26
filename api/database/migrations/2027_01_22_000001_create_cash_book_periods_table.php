<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D357 CASHC.1: one row per cash book period close (and one per undo). Rows are never changed or deleted (D32): a mistaken close is
// undone by a later `reopen` row that points at it. The settlement brings the period's cash (income - expense, D356) to zero.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_book_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->enum('kind', ['close', 'reopen'])->default('close');
            $t->unsignedBigInteger('reverses_id')->nullable();         // reopen: the close row it undoes
            $t->date('period_start')->nullable();                      // null = from the first entry
            $t->date('closed_on');
            $t->decimal('income_total', 12, 2)->default(0);
            $t->decimal('expense_total', 12, 2)->default(0);
            $t->decimal('settlement', 12, 2)->default(0);              // always >= 0
            $t->enum('direction', ['none', 'deposit', 'withdraw'])->default('none');   // deposit: surplus to a bank; withdraw: shortfall brought in
            $t->enum('source', ['none', 'bank', 'other'])->default('none');
            $t->string('account_code', 20)->nullable();                // accounting ledger account (bank, or the other source)
            $t->string('account_name', 120)->nullable();
            $t->unsignedBigInteger('voucher_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->index(['institution_id', 'closed_on']);
            $t->unique(['institution_id', 'reverses_id']);
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_book_periods');
    }
};
