<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D274 GPH.1 (docs/database/schema.sql): the guardian's mobile number is optional when the institution admits a student; it can be
// added later on the profile. Existing rows are unchanged.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->string('guardian_phone', 20)->nullable()->change());
    }

    // only possible while every student still has a number (a student admitted without one blocks it; no row is ever changed here)
    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->string('guardian_phone', 20)->nullable(false)->change());
    }
};
