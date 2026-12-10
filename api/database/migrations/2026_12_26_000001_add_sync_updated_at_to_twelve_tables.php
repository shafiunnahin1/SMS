<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D276 (amends D273 (4)): the RM change feed needs `updated_at` on the twelve tables the phone syncs.
// MySQL keeps it (DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) on every write - Eloquent, DB:: or TenantBulk -
// so no model manages it and no existing code changes. Index (institution_id, updated_at) per table. docs/database/schema.sql.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', fn (Blueprint $t) => self::add($t, 'programs'));
        Schema::table('batches', fn (Blueprint $t) => self::add($t, 'batches'));
        Schema::table('subjects', fn (Blueprint $t) => self::add($t, 'subjects'));
        Schema::table('students', fn (Blueprint $t) => self::add($t, 'students'));
        Schema::table('attendances', fn (Blueprint $t) => self::add($t, 'attendances'));
        Schema::table('exams', fn (Blueprint $t) => self::add($t, 'exams'));
        Schema::table('exam_subjects', fn (Blueprint $t) => self::add($t, 'exam_subjects'));
        Schema::table('results', fn (Blueprint $t) => self::add($t, 'results'));
        Schema::table('notices', fn (Blueprint $t) => self::add($t, 'notices'));
        Schema::table('fee_categories', fn (Blueprint $t) => self::add($t, 'fee_categories'));
        Schema::table('fee_structures', fn (Blueprint $t) => self::add($t, 'fee_structures'));
        Schema::table('cash_book_closings', fn (Blueprint $t) => self::add($t, 'cash_book_closings'));
    }

    public function down(): void
    {
        Schema::table('programs', fn (Blueprint $t) => self::drop($t, 'programs'));
        Schema::table('batches', fn (Blueprint $t) => self::drop($t, 'batches'));
        Schema::table('subjects', fn (Blueprint $t) => self::drop($t, 'subjects'));
        Schema::table('students', fn (Blueprint $t) => self::drop($t, 'students'));
        Schema::table('attendances', fn (Blueprint $t) => self::drop($t, 'attendances'));
        Schema::table('exams', fn (Blueprint $t) => self::drop($t, 'exams'));
        Schema::table('exam_subjects', fn (Blueprint $t) => self::drop($t, 'exam_subjects'));
        Schema::table('results', fn (Blueprint $t) => self::drop($t, 'results'));
        Schema::table('notices', fn (Blueprint $t) => self::drop($t, 'notices'));
        Schema::table('fee_categories', fn (Blueprint $t) => self::drop($t, 'fee_categories'));
        Schema::table('fee_structures', fn (Blueprint $t) => self::drop($t, 'fee_structures'));
        Schema::table('cash_book_closings', fn (Blueprint $t) => self::drop($t, 'cash_book_closings'));
    }

    private static function add(Blueprint $t, string $table): void
    {
        $t->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        $t->index(['institution_id', 'updated_at'], "idx_{$table}_sync");
    }

    private static function drop(Blueprint $t, string $table): void
    {
        $t->dropIndex("idx_{$table}_sync");
        $t->dropColumn('updated_at');
    }
};
