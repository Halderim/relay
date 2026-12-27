<?php

namespace Database\Factories;

use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JoinRequest>
 */
class JoinRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'username' => fake()->unique()->regexify('[a-z]{10}'),
            'display_name' => fake()->name(),
            'password' => 'password',
            'status' => JoinRequestStatus::Pending,
        ];
    }

    public function rejected(): static
    {
        return $this->state(['status' => JoinRequestStatus::Rejected, 'decided_at' => now(), 'password' => null]);
    }
}
