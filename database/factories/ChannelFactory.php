<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->unique()->word(),
            'description' => null,
            'position' => fake()->unique()->numberBetween(0, 10_000),
        ];
    }
}
