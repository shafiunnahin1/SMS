<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D318 ACH.1: an achiever's result - a class 5 / 8 scholarship (talentpool, general or a kind typed in) or an SSC / HSC GPA and grade.
// The guardian's consent is no longer required for publishing (owner, D318), so its two columns may stay empty.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_achievers', function (Blueprint $t) {
            $t->enum('exam', ['scholarship_class5', 'scholarship_class8', 'ssc', 'hsc'])->nullable()->after('achievement');
            $t->string('scholarship_kind', 50)->nullable()->after('exam');
            $t->decimal('gpa', 3, 2)->nullable()->after('scholarship_kind');
            $t->string('grade', 5)->nullable()->after('gpa');
            $t->string('achievement', 200)->nullable()->change();
            $t->string('consent_guardian', 100)->nullable()->change();
            $t->timestamp('consent_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('site_achievers', fn (Blueprint $t) => $t->dropColumn(['exam', 'scholarship_kind', 'gpa', 'grade']));
    }
};
