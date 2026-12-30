<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D390 (4) TCH.2: what a self-registered teacher bought from the own wallet, and the writer's share of that sale (docs/database/schema.sql)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qb_teacher_unlocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained();
            $t->foreignId('teacher_user_id')->constrained('users');
            $t->enum('item_type', ['question', 'concept', 'resource']);
            $t->unsignedBigInteger('item_id');
            $t->decimal('price', 10, 2);
            $t->enum('reason', ['paid', 'free', 'partial_free']);
            $t->unsignedBigInteger('qb_price_rule_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['teacher_user_id', 'item_type', 'item_id'], 'unique_qb_teacher_unlock');
            $t->index(['institution_id', 'teacher_user_id'], 'idx_qb_teacher_unlocks_inst');
        });
        Schema::table('qb_writer_earnings', fn (Blueprint $t) => $t->enum('source', ['institution_unlock', 'student_unlock', 'quiz_package', 'teacher_unlock'])->change());
    }

    public function down(): void
    {
        Schema::table('qb_writer_earnings', fn (Blueprint $t) => $t->enum('source', ['institution_unlock', 'student_unlock', 'quiz_package'])->change());
        Schema::dropIfExists('qb_teacher_unlocks');
    }
};
