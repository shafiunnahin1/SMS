<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.4: the examiner cancels one attempt (status cancelled, reason, who, when); answers and recordings are kept
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $t) {
            $t->enum('status', ['in_progress', 'submitted', 'graded', 'cancelled'])->nullable()->default('in_progress')->change();
            $t->string('cancel_reason', 500)->nullable();
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->timestamp('cancelled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $t) {
            $t->dropColumn(['cancel_reason', 'cancelled_by', 'cancelled_at']);
            $t->enum('status', ['in_progress', 'submitted', 'graded'])->nullable()->default('in_progress')->change();
        });
    }
};
