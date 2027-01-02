<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// D317 NYA.1: a place in a coming year is confirmed by its promotion and its admission payment, in either order
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE year_students MODIFY source ENUM('admission','promotion','repeat') NOT NULL");   // guard:allow(C7) schema change, no tenant data
            DB::statement("ALTER TABLE year_students MODIFY status ENUM('waiting','pending_paid','promoted_awaiting_admission','confirmed','active','cancelled') NOT NULL DEFAULT 'waiting'");   // guard:allow(C7)
        }
        Schema::table('year_students', function (Blueprint $t) {
            $t->timestamp('promoted_at')->nullable()->after('admitted_at');
            $t->unsignedBigInteger('promoted_by')->nullable()->after('promoted_at');
            $t->enum('promotion_kind', ['regular', 'special'])->nullable()->after('promoted_by');
            $t->string('special_reason', 500)->nullable()->after('promotion_kind');
            $t->foreign('promoted_by')->references('id')->on('users');
        });
        // a place given by promotion before D317 was a promotion
        DB::table('year_students')->where('source', 'promotion')->update(['promoted_at' => DB::raw('created_at'), 'promoted_by' => DB::raw('created_by'), 'promotion_kind' => 'regular']);   // guard:allow(C7) every tenant's rows, same-row copy
    }

    public function down(): void
    {
        Schema::table('year_students', function (Blueprint $t) { $t->dropForeign(['promoted_by']); $t->dropColumn(['promoted_at', 'promoted_by', 'promotion_kind', 'special_reason']); });
    }
};
