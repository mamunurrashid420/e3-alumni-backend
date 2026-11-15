<?php

namespace Database\Factories;

use App\Models\CommitteeTerm;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<CommitteeTerm>
 */
class CommitteeTermFactory extends Factory
{
    /**
     * A term that contains today: started a year ago, ends in two years.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return $this->range(today()->subYear(), today()->addYears(2));
    }

    /**
     * A term that ended last month.
     */
    public function past(): static
    {
        return $this->state(fn () => $this->range(today()->subMonth()->subYears(3), today()->subMonth()));
    }

    /**
     * A term that starts next month.
     */
    public function upcoming(): static
    {
        return $this->state(fn () => $this->range(today()->addMonth(), today()->addMonth()->addYears(3)));
    }

    /**
     * @return array{label: string, starts_on: string, ends_on: string}
     */
    private function range(Carbon $startsOn, Carbon $endsOn): array
    {
        return [
            'label' => $startsOn->year.'–'.$endsOn->year,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
        ];
    }
}
