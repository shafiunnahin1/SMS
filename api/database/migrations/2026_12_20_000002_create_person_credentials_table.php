<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D249 ADV.1: a card UID / device user-ID / QR value bound to a student, teacher or staff member - NEVER a biometric template (D35)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_credentials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('person_type', 10);
            $t->unsignedBigInteger('person_id');
            $t->string('kind', 12);
            $t->string('value', 64);
            $t->boolean('is_active')->default(true);
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->unique(['institution_id', 'kind', 'value'], 'unique_credential');
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_credentials');
    }
};
