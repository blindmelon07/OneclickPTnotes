<?php

namespace Database\Factories;

use App\Models\AthleteNote;
use App\Models\AthleteVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AthleteNote>
 */
class AthleteNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'athlete_visit_id' => AthleteVisit::factory(),
            'created_by' => User::factory(),
            'activity' => 'Treadmill',
            'body' => '10 mins at 6 mph, no pain.',
        ];
    }
}
