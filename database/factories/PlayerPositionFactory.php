<?php

namespace Database\Factories;

use App\Models\Player;
use App\Models\PlayerPosition;
use App\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlayerPosition>
 */
class PlayerPositionFactory extends Factory
{
    /**
     * Define the model's default state: a rating observed in lfstats games.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'player_id' => Player::factory(),
            'position' => fake()->randomElement(Position::cases()),
            'avg_mvp' => fake()->randomFloat(2, 0.6, 28),
            'avg_accuracy' => fake()->randomFloat(3, 0, 1),
            'games' => fake()->numberBetween(1, 200),
        ];
    }

    /**
     * Indicate that an operator entered the rating by hand: no games observed and no accuracy.
     */
    public function manualEstimate(): static
    {
        return $this->state(fn (array $attributes) => [
            'games' => 0,
            'avg_accuracy' => null,
        ]);
    }
}
