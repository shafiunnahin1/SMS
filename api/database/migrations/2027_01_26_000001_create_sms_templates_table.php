<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D374 (4) CPL.1, as schema.sql: the SMS texts an institution has reworded (is_system) and its own ones. No row = the text goes as before.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained();
            $t->string('code', 40);
            $t->string('name', 100);
            $t->string('category', 14)->default('transactional');
            $t->json('body');
            $t->boolean('is_system')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unique(['institution_id', 'code'], 'unique_sms_template');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_templates');
    }
};
