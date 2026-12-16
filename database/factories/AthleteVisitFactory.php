<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\AthleteVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AthleteVisit>
 */
class AthleteVisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'athlete_id' => Athlete::factory(),
            'checked_in_by' => User::factory(),
            'checked_in_at' => now(),
            'amount' => 50,
        ];
    }
}
