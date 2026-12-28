<?php

namespace Database\Factories;

use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DirectConversation>
 */
class DirectConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [];
    }

    /**
     * With these participants.
     */
    public function between(Member ...$members): static
    {
        return $this->afterCreating(function (DirectConversation $conversation) use ($members): void {
            $conversation->participants()->attach(collect($members)->mapWithKeys(fn (Member $member): array => [$member->id => ['joined_at' => now()]])->all());
        });
    }
}
