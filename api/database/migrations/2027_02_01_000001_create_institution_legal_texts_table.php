<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D379 (4) LGL.1, as schema.sql: the institution's own privacy policy and terms of service, a draft and the published text per language
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_legal_texts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained();
            $t->enum('doc', ['privacy', 'terms']);
            $t->enum('locale', ['bn', 'en']);
            $t->text('draft')->nullable();
            $t->text('published')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['institution_id', 'doc', 'locale'], 'unique_institution_legal_text');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_legal_texts');
    }
};
