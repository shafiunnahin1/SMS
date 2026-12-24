<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D364 GAL.1: the public site's photo gallery, exactly as docs/database/schema.sql
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_albums', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->string('title', 150);
            $t->string('description', 500)->nullable();
            $t->unsignedBigInteger('event_id')->nullable();
            $t->boolean('is_public')->default(true);
            $t->integer('sort_order')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->foreign('institution_id')->references('id')->on('institutions');
        });
        Schema::create('gallery_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('album_id');
            $t->string('file_path', 255);                  // public disk; the 400px thumbnail lies beside it (GalleryImage)
            $t->string('caption', 255)->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->foreign('institution_id')->references('id')->on('institutions');
            $t->foreign('album_id')->references('id')->on('gallery_albums');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_items');
        Schema::dropIfExists('gallery_albums');
    }
};
