<?php

namespace Database\Factories;

use App\Models\Center;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Center>
 */
class CenterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lf_center_id' => fake()->unique()->numerify('#-##'),
            'pretty_name' => fake()->unique()->city().' Laser Tag',
            'short_name' => fake()->unique()->lexify('???'),
        ];
    }
}
