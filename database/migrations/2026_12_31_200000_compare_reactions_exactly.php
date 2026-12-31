<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->collate('utf8mb4_bin');

        // Deleting a Custom Emoji looks for its Reactions on all Messages.
        Schema::table('reactions', fn (Blueprint $table) => $table->index('emoji'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reactions', fn (Blueprint $table) => $table->dropIndex(['emoji']));

        $this->collate((string) config('database.connections.'.DB::getDefaultConnection().'.collation'));
    }

    /**
     * utf8mb4_unicode_ci takes most emoji for the same character, so a Member
     * could add only one of them to a Message. SQLite compares exactly anyway.
     */
    private function collate(string $collation): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('reactions', fn (Blueprint $table) => $table->string('emoji', 64)->collation($collation)->change());
        }
    }
};
