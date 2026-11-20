<?php

namespace Database\Factories;

use App\Models\ExStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExStudent>
 */
class ExStudentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'ssc_year' => fake()->numberBetween(1980, 2024),
            'mobile_number' => fake()->numerify('01#########'),
            'is_deceased' => false,
        ];
    }
}
