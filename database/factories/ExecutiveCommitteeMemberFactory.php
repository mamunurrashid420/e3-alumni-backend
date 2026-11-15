<?php

namespace Database\Factories;

use App\Models\CommitteeTerm;
use App\Models\ExecutiveCommitteeMember;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExecutiveCommitteeMember>
 */
class ExecutiveCommitteeMemberFactory extends Factory
{
    /**
     * A typed entry serving the whole of its term.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'committee_term_id' => CommitteeTerm::factory(),
            'member_type_id' => MemberType::factory(),
            'name' => fake()->name(),
            'served_from' => fn (array $attributes) => CommitteeTerm::findOrFail($attributes['committee_term_id'])->starts_on->toDateString(),
            'served_to' => fn (array $attributes) => CommitteeTerm::findOrFail($attributes['committee_term_id'])->ends_on->toDateString(),
            'show_in_archive' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * An entry linked to a member account, with no typed name.
     */
    public function linkedTo(User $user): static
    {
        return $this->state(fn () => ['user_id' => $user->id, 'name' => null]);
    }
}
