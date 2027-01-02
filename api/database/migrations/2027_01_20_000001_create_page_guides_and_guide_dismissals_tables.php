<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D350 GDE.2: page guide texts (one platform-wide set the Super Admin edits; no institution_id, like platform_settings) and
// each user's "do not show this page automatically" choice, kept on the server per user and page.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_guides', function (Blueprint $t) {
            $t->id();
            $t->string('page_key', 60)->unique();   // the menu page's path without the leading slash, e.g. admin/students
            $t->string('title_bn', 150);
            $t->string('title_en', 150);
            $t->text('steps_bn');                   // one step per line
            $t->text('steps_en');
            $t->text('mistakes_bn');                // one common mistake per line
            $t->text('mistakes_en');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('guide_dismissals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('page_key', 60);
            $t->string('text_version', 16);         // the guide version the user turned off; a newer version shows once again
            $t->timestamps();
            $t->unique(['user_id', 'page_key']);
            $t->index(['institution_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_dismissals');
        Schema::dropIfExists('page_guides');
    }
};
