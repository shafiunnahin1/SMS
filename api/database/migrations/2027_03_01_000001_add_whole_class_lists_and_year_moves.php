<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

// D399 YR.1: the whole-class list (one batches row per class, group and year), why a place could not move, and the one confirmation
// of a year that was already current before this release
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->boolean('whole_class')->default(false)->after('status'));
        Schema::table('year_students', fn (Blueprint $t) => $t->string('move_error', 40)->nullable()->after('status'));
        Schema::table('academic_years', fn (Blueprint $t) => $t->boolean('needs_move_confirm')->default(false)->after('is_current'));
        DB::table('academic_years')->where('is_current', true)
            ->whereIn('id', DB::table('year_students')->whereIn('status', ['waiting', 'pending_paid', 'promoted_awaiting_admission', 'confirmed'])->select('academic_year_id'))
            ->update(['needs_move_confirm' => true]);
    }

    public function down(): void
    {
        Schema::table('academic_years', fn (Blueprint $t) => $t->dropColumn('needs_move_confirm'));
        Schema::table('year_students', fn (Blueprint $t) => $t->dropColumn('move_error'));
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn('whole_class'));
    }
};
