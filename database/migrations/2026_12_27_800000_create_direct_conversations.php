<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_conversations', function (Blueprint $table) {
            $table->id();
            // For the sidebar order: the newest Message, or the start.
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('direct_conversation_member', function (Blueprint $table) {
            $table->foreignId('direct_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            // When the Member joined: earlier Messages don't count as unread for them.
            $table->timestamp('joined_at');

            $table->primary(['direct_conversation_id', 'member_id']);
            $table->index('member_id');
        });

        // A Message belongs to exactly one Channel or Direct Conversation.
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('channel_id')->nullable()->change();
            $table->foreignId('direct_conversation_id')->nullable()->after('channel_id')->constrained()->cascadeOnDelete();
        });

        // A read marker per Member per Channel or Direct Conversation.
        Schema::table('read_markers', function (Blueprint $table) {
            $table->foreignId('channel_id')->nullable()->change();
            $table->foreignId('direct_conversation_id')->nullable()->after('channel_id')->constrained()->cascadeOnDelete();
            $table->unique(['member_id', 'direct_conversation_id']);
        });
    }

    public function down(): void
    {
        Schema::table('read_markers', function (Blueprint $table) {
            $table->dropUnique(['member_id', 'direct_conversation_id']);
            $table->dropConstrainedForeignId('direct_conversation_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('direct_conversation_id');
        });

        Schema::dropIfExists('direct_conversation_member');
        Schema::dropIfExists('direct_conversations');
    }
};
