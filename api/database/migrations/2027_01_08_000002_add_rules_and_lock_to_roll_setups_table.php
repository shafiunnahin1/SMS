<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D317 RSU.1: the absent and tie rules of a class's roll setup, its lock, and hand-set rolls
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roll_setups', function (Blueprint $t) {
            $t->enum('absent_rule', ['zero', 'last'])->default('zero')->after('weights');
            $t->enum('tie_rule', ['old_roll', 'last_exam_then_old_roll'])->default('old_roll')->after('absent_rule');
            $t->timestamp('locked_at')->nullable()->after('applied_at');
            $t->unsignedBigInteger('locked_by')->nullable()->after('locked_at');
            $t->foreign('locked_by')->references('id')->on('users');
        });
        Schema::table('year_students', function (Blueprint $t) {
            $t->boolean('roll_manual')->default(false)->after('roll_no');
        });
    }

    public function down(): void
    {
        Schema::table('year_students', fn (Blueprint $t) => $t->dropColumn('roll_manual'));
        Schema::table('roll_setups', function (Blueprint $t) { $t->dropForeign(['locked_by']); $t->dropColumn(['absent_rule', 'tie_rule', 'locked_at', 'locked_by']); });
    }
};
