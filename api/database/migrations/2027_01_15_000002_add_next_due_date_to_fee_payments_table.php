<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D325 RCT.4: when a balance is left, the date the rest is due (null = any time); the same on every line of the receipt, printed on it
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $t) {
            $t->date('next_due_date')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('fee_payments', function (Blueprint $t) {
            $t->dropColumn('next_due_date');
        });
    }
};
