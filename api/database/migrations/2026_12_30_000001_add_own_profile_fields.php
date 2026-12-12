<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D292 PRF.1: own-profile fields (schema.sql); all nullable, no row changes
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('address')->nullable();
            $t->text('qualification')->nullable();
            $t->text('bio')->nullable();
        });
        Schema::table('otp_tokens', function (Blueprint $t) {
            $t->string('purpose', 20)->nullable();
            $t->string('target', 100)->nullable();
        });
        Schema::table('teachers', fn (Blueprint $t) => $t->json('public_fields')->nullable());
    }

    public function down(): void
    {
        Schema::table('teachers', fn (Blueprint $t) => $t->dropColumn('public_fields'));
        Schema::table('otp_tokens', fn (Blueprint $t) => $t->dropColumn(['purpose', 'target']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['address', 'qualification', 'bio']));
    }
};
