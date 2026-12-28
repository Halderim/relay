<?php

namespace Database\Seeders;

use App\Models\Member;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Member::factory(10)->create();

        Member::factory()->owner()->create([
            'username' => 'owner',
            'display_name' => 'Test Owner',
            'email' => 'test@example.com',
        ]);
    }
}
