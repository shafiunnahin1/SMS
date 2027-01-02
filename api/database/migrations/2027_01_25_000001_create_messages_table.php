<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D374 (3) MSG.1: what a parent and a teacher write to each other. A sent message is never edited or deleted.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institution_id');
            $t->unsignedBigInteger('from_user_id');
            $t->unsignedBigInteger('to_user_id');
            $t->text('body');
            $t->boolean('is_read')->nullable()->default(false);
            $t->timestamp('created_at')->nullable()->useCurrent();
            $t->index(['to_user_id', 'created_at'], 'idx_messages_to');
            $t->index(['from_user_id', 'created_at'], 'idx_messages_from');
            // D374 (3): the two more indexes
            $t->index(['institution_id', 'from_user_id', 'to_user_id', 'id'], 'idx_messages_pair');        // one conversation, newest first
            $t->index(['institution_id', 'to_user_id', 'is_read', 'from_user_id'], 'idx_messages_unread');  // unread count for each sender
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
