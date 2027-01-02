<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D399 YR.2: a section shows the main roll (the default), or its own rolls from 1 in the order of the main roll
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->boolean('own_rolls')->default(false)->after('whole_class'));
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn('own_rolls'));
    }
};
