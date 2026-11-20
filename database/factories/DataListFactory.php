<?php

namespace Database\Factories;

use App\Models\DataList;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DataList>
 */
class DataListFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Test list '.Str::random(6);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'group' => 'Services',
            'sort_order' => 0,
        ];
    }
}
