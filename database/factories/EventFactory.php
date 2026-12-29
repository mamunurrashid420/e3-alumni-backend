<?php

namespace Database\Factories;

use App\Enums\EventFeeType;
use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $eventAt = fake()->dateTimeBetween('+1 month', '+1 year');
        $regOpensAt = now()->copy()->subDays(fake()->numberBetween(1, 14));
        $regClosesAt = (clone $eventAt)->modify('-1 day');

        return [
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->paragraph(),
            'short_description' => fake()->optional()->sentence(12),
            'location' => fake()->city().', '.fake()->country(),
            'event_at' => $eventAt,
            'registration_opens_at' => $regOpensAt,
            'registration_closes_at' => $regClosesAt,
            'status' => EventStatus::Open,
            'kind' => EventKind::OtherGathering,
            'cover_photo' => null,
        ];
    }

    /**
     * Set the Member and Guest amounts and add participant types (name => amount) after them.
     * Only "Ex-student" asks for a batch.
     *
     * @param  array<string, float|int>  $extras
     */
    public function withFees(float $member = 500, float $guest = 1000, array $extras = []): static
    {
        return $this->afterCreating(function (Event $event) use ($member, $guest, $extras): void {
            $event->fees()->where('type', EventFeeType::Member)->update(['amount' => $member]);
            $event->fees()->where('type', EventFeeType::Guest)->update(['amount' => $guest]);

            $sortOrder = 2;
            foreach ($extras as $name => $amount) {
                $event->fees()->create([
                    'type' => EventFeeType::Extra,
                    'name' => $name,
                    'amount' => $amount,
                    'needs_batch' => $name === 'Ex-student',
                    'sort_order' => $sortOrder++,
                ]);
            }

            $event->unsetRelation('fees');
        });
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EventStatus::Draft]);
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EventStatus::Open]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EventStatus::Closed]);
    }
}
