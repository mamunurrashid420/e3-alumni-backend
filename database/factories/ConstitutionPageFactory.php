<?php

namespace Database\Factories;

use App\Models\ConstitutionPage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConstitutionPage>
 */
class ConstitutionPageFactory extends Factory
{
    protected $model = ConstitutionPage::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'title' => fake()->words(3, true),
            'slug' => fake()->unique()->slug(2),
            'content' => '<p>'.fake()->sentence().'</p>',
            'sort_order' => fake()->numberBetween(10, 100),
            'is_hidden' => false,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }

    public function childOf(ConstitutionPage $parent): static
    {
        return $this->state(['parent_id' => $parent->id]);
    }
}
