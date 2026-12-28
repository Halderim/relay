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
        Schema::table('messages', function (Blueprint $table) {
            // Deleting the original erases it (ADR 0004); the Reply then shows that it
            // answered a deleted Message, which is_reply remembers.
            $table->foreignId('reply_to_id')->nullable()->after('member_id')->constrained('messages')->nullOnDelete();
            $table->boolean('is_reply')->default(false)->after('reply_to_id');
        });

        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('emoji', 64);
            $table->timestamps();

            $table->unique(['message_id', 'member_id', 'emoji']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reactions');

        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_id');
            $table->dropColumn('is_reply');
        });
    }
};
