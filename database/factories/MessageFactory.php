<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'member_id' => Member::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
