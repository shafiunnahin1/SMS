<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D387 QBL.2: the reading time of a student's list (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qb_student_lists', function (Blueprint $t) {
            $t->timestamp('remind_at')->nullable()->after('is_favourite');
            $t->json('remind_days')->nullable()->after('remind_at');
            $t->index(['institution_id', 'remind_at'], 'idx_qb_student_lists_remind');
        });
    }

    public function down(): void
    {
        Schema::table('qb_student_lists', function (Blueprint $t) {
            $t->dropIndex('idx_qb_student_lists_remind');
            $t->dropColumn(['remind_at', 'remind_days']);
        });
    }
};
