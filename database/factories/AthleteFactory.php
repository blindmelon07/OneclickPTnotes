<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'name' => fake()->name(),
            'date_of_birth' => now()->subYears(22)->toDateString(),
            'phone' => '555-555-0100',
            'sport' => fake()->randomElement(['Basketball', 'Track', 'Soccer']),
            'session_rate' => 50,
            'status' => Athlete::STATUS_ACTIVE,
            'sms_reminders_opt_in' => false,
        ];
    }
}
