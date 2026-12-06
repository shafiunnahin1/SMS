<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D247 OQZ.4: camera parts of an attempt on the private disk (photo or low-quality video, uploaded during the exam), deleted 30 days after the exam ends
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempt_recordings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('exam_attempt_id');
            $t->enum('kind', ['photo', 'video']);
            $t->string('path', 500);
            $t->integer('sequence');
            $t->integer('size_bytes');
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->unique(['exam_attempt_id', 'sequence'], 'unique_recording_part');
            $t->foreign('exam_attempt_id')->references('id')->on('exam_attempts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_recordings');
    }
};
