<?php

namespace Database\Factories;

use App\Enums\SubCommittee;
use App\Models\CommitteeTerm;
use App\Models\SubCommitteeMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubCommitteeMember>
 */
class SubCommitteeMemberFactory extends Factory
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
            'committee' => SubCommittee::Sports,
            'name' => fake()->name(),
            'designation' => fake()->optional()->randomElement(['Convener', 'Member Secretary', 'Member']),
            'village' => fake()->optional()->city(),
            'mobile_number' => fake()->numerify('01#########'),
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
