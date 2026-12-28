<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('banned_at')->nullable();
            $table->timestamp('timeout_until')->nullable();
        });

        // Who did what to whom, and why. Never the moderated content (ADR 0004).
        Schema::create('moderation_log', function (Blueprint $table) {
            $table->id();
            // Null once that account is deleted: the entry stays, the person doesn't.
            $table->foreignId('actor_id')->nullable()->constrained('members')->nullOnDelete();
            $table->foreignId('target_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('action', 32);
            $table->string('reason', 500)->nullable();
            // The end of a Timeout.
            $table->timestamp('until')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_log');

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['banned_at', 'timeout_until']);
        });
    }
};
