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
        Schema::create('custom_emojis', function (Blueprint $table) {
            $table->id();
            // Written as :name: in Messages (ADR 0005), so it never changes.
            $table->string('name', 32)->unique();
            // The disk each was stored on, like Attachments: the storage Setting may change.
            $table->string('disk');
            $table->string('path');
            $table->string('mime', 32);
            // The first frame of an animated one.
            $table->string('still_path')->nullable();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_emojis');
    }
};
