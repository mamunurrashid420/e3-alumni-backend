<?php

namespace Database\Factories;

use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Teacher>
 */
class TeacherFactory extends Factory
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
            'post' => fake()->randomElement(['Head Teacher', 'Assistant Teacher', 'Office Assistant']),
            'department' => fake()->optional()->randomElement(['Science', 'Arts', 'Commerce']),
            'mobile_number' => fake()->numerify('01#########'),
            'is_current' => true,
            'is_deceased' => false,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
