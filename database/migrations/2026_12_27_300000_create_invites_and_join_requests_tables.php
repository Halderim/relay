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
        Schema::create('invites', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // An Invite goes with the account of the Member who created it (ADR 0004).
            $table->foreignId('creator_id')->constrained('members')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // A Join Request holds an applicant's account data until it is approved (and
        // becomes a Member) or rejected. Rejected requests are kept, so logging in
        // tells the applicant, until an Administrator deletes them.
        Schema::create('join_requests', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('username')->unique();
            $table->string('display_name');
            $table->string('password');
            $table->string('status')->default('pending')->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('join_requests');
        Schema::dropIfExists('invites');
    }
};
