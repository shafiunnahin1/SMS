<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D400 (4) PRL.4: a late day of a teacher or staff member can be excused: who, when and why. The status and the times stay as they were.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['teacher_attendances', 'staff_attendances'] as $table) Schema::table($table, function (Blueprint $t) {
            $t->unsignedBigInteger('late_excused_by')->nullable()->after('marked_by');
            $t->timestamp('late_excused_at')->nullable()->after('late_excused_by');
            $t->string('late_excuse_reason', 255)->nullable()->after('late_excused_at');
        });
    }

    public function down(): void
    {
        foreach (['teacher_attendances', 'staff_attendances'] as $table) Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['late_excused_by', 'late_excused_at', 'late_excuse_reason']));
    }
};
