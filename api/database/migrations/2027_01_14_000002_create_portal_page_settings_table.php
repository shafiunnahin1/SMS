<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D322 (6) ACC.7: one setting per student-portal / parent-portal page for the whole institution (not per person).
// No row = respond (everything on, as before). off = gone from the menu and refused (403); view = read only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_page_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->enum('portal', ['student', 'parent']);
            $t->string('page_key', 40);
            $t->enum('mode', ['off', 'view', 'respond'])->default('respond');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['institution_id', 'portal', 'page_key'], 'uq_portal_page_setting');
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('updated_by')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_page_settings');
    }
};
