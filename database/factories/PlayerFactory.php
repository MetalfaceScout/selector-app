<?php

namespace Database\Factories;

use App\Models\Player;
use App\Models\User;
use App\PositionLock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    /**
     * Define the model's default state : manually added player
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'codename' => fake()->unique()->userName(),
        ];
    }

    /**
     * Indicate that the player was from lfstats
     */
    public function fromLfstats(): static
    {
        return $this->state(fn (array $attributes) => [
            'ipl_id' => '#'.fake()->unique()->regexify('[A-Za-z0-9]{6}'),
            'avg_mvp' => fake()->randomFloat(2, 0.6, 28),
            'games_played' => fake()->numberBetween(1, 500),
        ]);
    }

    /**
     * Indicate that the player sits in a team slot on the board.
     */
    public function onTeam(string $team, int $slot): static
    {
        return $this->state(fn (array $attributes) => [
            'zone' => $team,
            'slot' => $slot,
        ]);
    }

    /**
     * Indicate that the player is sitting out on the bench.
     */
    public function benched(): static
    {
        return $this->state(fn (array $attributes) => [
            'zone' => 'bench',
        ]);
    }

    /**
     * Indicate that the player plays every game they are not benched for.
     */
    public function vip(): static
    {
        return $this->state(fn (array $attributes) => [
            'vip' => true,
        ]);
    }

    /**
     * Indicate that the player is locked to a set of positions.
     */
    public function locked(PositionLock $lock): static
    {
        return $this->state(fn (array $attributes) => [
            'modifier' => $lock,
        ]);
    }
}
