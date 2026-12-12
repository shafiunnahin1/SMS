<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D286 (1) WEB.1: without a photo the public teacher card shows a blank picture for this gender (a neutral one when unknown)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $t) {
            $t->enum('gender', ['male', 'female', 'other'])->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teachers', fn (Blueprint $t) => $t->dropColumn('gender'));
    }
};
