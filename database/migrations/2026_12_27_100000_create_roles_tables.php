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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Higher ranks above lower ones. Everyone is always 0, every other Role is 1 or more.
            $table->unsignedInteger('rank');
            // Permission values (App\Access\Permission).
            $table->json('permissions');
            // True for the Everyone Role, null otherwise; the unique index allows only one.
            $table->boolean('is_everyone')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('member_role', function (Blueprint $table) {
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['member_id', 'role_id']);
        });

        // Everyone exists from the start, before Setup, so every Member always holds it.
        DB::table('roles')->insert([
            'name' => 'Everyone',
            'rank' => 0,
            'permissions' => json_encode([
                'view_channel',
                'post_messages',
                'add_reactions',
                'attach_files',
                'start_direct_conversations',
            ]),
            'is_everyone' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_role');
        Schema::dropIfExists('roles');
    }
};
