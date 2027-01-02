<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D286 (2) WEB.1: founders, managing committee and former teachers/staff on the public site (shown only with consent_confirmed)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_people', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->enum('kind', ['founder', 'committee', 'former_staff']);
            $t->string('name', 100);
            $t->string('position', 100)->nullable();
            $t->unsignedSmallInteger('year_from')->nullable();
            $t->unsignedSmallInteger('year_to')->nullable();
            $t->string('photo_path', 255)->nullable();
            $t->string('bio', 500)->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('consent_confirmed')->default(false);
            $t->boolean('is_public')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['institution_id', 'kind', 'sort_order'], 'idx_site_people_kind');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_people');
    }
};
