<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            // Deleting a Category that still holds Channels is decided in Channel management (ticket 07).
            $table->foreignId('category_id')->constrained();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->index(['category_id', 'position']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            // Null means the Deleted Member author (ADR 0004, ticket 20).
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            // The raw Markdown as written; the client renders it.
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            // History is paged backwards by id within one Channel.
            $table->index(['channel_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('channels');
        Schema::dropIfExists('categories');
    }
};
