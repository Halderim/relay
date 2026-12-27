<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            // The disk the file was uploaded to (App\Attachments\AttachmentStorage).
            $table->string('disk', 32);
            $table->string('path');
            $table->string('thumbnail_path')->nullable();
            // The file name as uploaded, shown and offered for download.
            $table->string('name');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size');
            // Known for images, so the client can reserve their space.
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
