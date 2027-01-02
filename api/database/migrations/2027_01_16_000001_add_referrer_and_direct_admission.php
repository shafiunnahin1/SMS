<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D332/D333 NYA.4: the teacher or staff member who referred a new student (null = none); a coming-year place made by the new
// admission form, kept confirmed while its fee is unpaid
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $t) {
            $t->unsignedBigInteger('referred_by')->nullable()->after('status');
            $t->foreign('referred_by')->references('id')->on('users');
        });
        Schema::table('year_students', function (Blueprint $t) {
            $t->boolean('admitted_direct')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('year_students', function (Blueprint $t) {
            $t->dropColumn('admitted_direct');
        });
        Schema::table('students', function (Blueprint $t) {
            $t->dropForeign(['referred_by']);
            $t->dropColumn('referred_by');
        });
    }
};
