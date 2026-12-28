<?php

namespace Database\Factories;

use App\Models\Invite;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invite>
 */
class InviteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'creator_id' => Member::factory(),
            'expires_at' => null,
            'max_uses' => null,
            'uses' => 0,
            'revoked_at' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()->subMinute()]);
    }

    public function usedUp(): static
    {
        return $this->state(['max_uses' => 1, 'uses' => 1]);
    }
}
