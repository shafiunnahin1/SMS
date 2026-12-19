<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D283 PRS.1: `supplementary` (13 characters) needs payroll_runs.kind VARCHAR(16) (schema.sql); no row changes
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', fn (Blueprint $t) => $t->string('kind', 16)->default('regular')->change());
    }

    public function down(): void
    {
        Schema::table('payroll_runs', fn (Blueprint $t) => $t->string('kind', 12)->default('regular')->change());
    }
};
