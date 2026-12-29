<?php

namespace Database\Factories;

use App\Models\CoverageOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CoverageOption>
 */
class CoverageOptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coverage_type' => CoverageOption::TYPE_HMO,
            'name' => fake()->unique()->company(),
        ];
    }
}
