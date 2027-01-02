<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

// D296 (2) GRP.1: 'this class has groups'; groups begin at class 9, so existing classes 9-12 start with it on
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $t) {
            $t->boolean('has_groups')->default(false);
        });
        DB::table('programs')->whereBetween('numeric_name', [9, 12])->update(['has_groups' => true]);   // every institution: a schema default, no tenant data read
    }

    public function down(): void
    {
        Schema::table('programs', fn (Blueprint $t) => $t->dropColumn('has_groups'));
    }
};
