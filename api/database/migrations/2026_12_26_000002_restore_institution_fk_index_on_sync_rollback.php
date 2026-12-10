<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D276 RM.2, rollback only. 2026_12_26_000001 added (institution_id, updated_at) to twelve tables. Where institution_id has a
// foreign key, MySQL then silently drops the key's own index, because the new one can serve it - and refuses to drop the new
// one later ("needed in a foreign key constraint", error 1553), so that migration's down() failed. This down() runs first in a
// rollback and gives such a key its own index back, under the name MySQL gave it, so the earlier down() works and the table
// ends exactly as before. up() changes nothing: the schema stays as docs/database/schema.sql. (G6: the earlier file is not edited.)
return new class extends Migration
{
    private const TABLES = ['programs', 'batches', 'subjects', 'students', 'attendances', 'exams', 'exam_subjects', 'results',
        'notices', 'fee_categories', 'fee_structures', 'cash_book_closings'];

    public function up(): void
    {
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $sync = "idx_{$table}_sync";
            $own = collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] !== $sync && ($i['columns'][0] ?? null) === 'institution_id');
            if ($own) continue;
            foreach (Schema::getForeignKeys($table) as $fk) {
                if ($fk['columns'] === ['institution_id']) {
                    Schema::table($table, fn (Blueprint $t) => $t->index('institution_id', $fk['name']));
                }
            }
        }
    }
};
