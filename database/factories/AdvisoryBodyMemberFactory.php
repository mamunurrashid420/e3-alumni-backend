<?php

namespace Database\Factories;

use App\Models\AdvisoryBodyMember;
use App\Models\CommitteeTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdvisoryBodyMember>
 */
class AdvisoryBodyMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'committee_term_id' => CommitteeTerm::factory(),
            'name' => fake()->name(),
            'mobile_number' => fake()->optional()->numerify('01########'),
            'designation' => fake()->optional()->jobTitle(),
            'occupation' => fake()->optional()->jobTitle(),
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
