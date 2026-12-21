<?php

namespace Database\Factories;

use App\Models\Lineup;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lineup>
 */
class LineupFactory extends Factory
{
    /**
     * Define the model's default state. Like a run in the app, the lineup joins its
     * user's current session, or starts one.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'play_session_id' => fn (array $attributes) => PlaySession::query()
                ->where('user_id', $attributes['user_id'])
                ->current()
                ->latest('id')
                ->value('id') ?? PlaySession::factory()->state(['user_id' => $attributes['user_id']]),
            'gametype' => 'sm5-6v6',
        ];
    }
}
