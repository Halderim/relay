<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A Block goes with either account (ADR 0004).
        Schema::create('blocks', function (Blueprint $table) {
            $table->foreignId('blocker_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('members')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
    }
};
