<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D312 DLG.1: the admin menu pages a teacher / accountant / staff member may work on as admin (schema.sql `admin_page_grants`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_page_grants', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('user_id');
            $t->string('page_key', 40);
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->timestamps();
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('user_id')->references('id')->on('users');
            $t->foreign('granted_by')->references('id')->on('users');
            $t->unique(['institution_id', 'user_id', 'page_key'], 'uq_admin_page_grant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_page_grants');
    }
};
