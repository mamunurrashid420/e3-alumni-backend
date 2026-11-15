<?php

namespace Database\Factories;

use App\Enums\ProgramIcon;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Program>
 */
class ProgramFactory extends Factory
{
    protected $model = Program::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'icon' => fake()->randomElement(ProgramIcon::cases()),
            'photo' => null,
            'is_visible' => true,
            'sort_order' => fake()->numberBetween(10, 100),
        ];
    }
}
