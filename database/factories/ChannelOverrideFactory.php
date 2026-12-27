<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelOverride>
 */
class ChannelOverrideFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'role_id' => Role::factory(),
            'allow' => [],
            'deny' => [],
        ];
    }
}
