<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * At most one pending Join Request per email address and per username, enforced
 * by the database so two requests sent at once can't both pass validation.
 * Rejected requests may repeat (ticket 26): the generated columns hold the value
 * only while pending, and unique indexes let NULLs repeat on MariaDB and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_requests', function (Blueprint $table) {
            $table->string('pending_email')->nullable()->virtualAs("case when status = 'pending' then email end")->unique();
            $table->string('pending_username')->nullable()->virtualAs("case when status = 'pending' then username end")->unique();
        });
    }

    public function down(): void
    {
        Schema::table('join_requests', function (Blueprint $table) {
            $table->dropUnique(['pending_email']);
            $table->dropUnique(['pending_username']);
            $table->dropColumn(['pending_email', 'pending_username']);
        });
    }
};
