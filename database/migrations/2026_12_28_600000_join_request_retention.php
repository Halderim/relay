<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_requests', function (Blueprint $table) {
            // Only a pending request reserves an email and a username (MemberValidationRules),
            // so a rejected person can apply again or join through an Invite.
            $table->dropUnique(['email']);
            $table->dropUnique(['username']);
            $table->index('email');
            $table->index('username');
            // Erased when the request is rejected (ADR 0004).
            $table->string('password')->nullable()->change();
        });

        DB::table('join_requests')->where('status', 'rejected')->update(['password' => null]);
    }

    public function down(): void
    {
        DB::table('join_requests')->whereNull('password')->delete();

        Schema::table('join_requests', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropIndex(['username']);
            $table->unique('email');
            $table->unique('username');
            $table->string('password')->nullable(false)->change();
        });
    }
};
