<?php

namespace Database\Factories;

use App\Models\PlanOfCareSheet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlanOfCareSheet>
 */
class PlanOfCareSheetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $patientName = fake()->name();
        $mdDiagnosis = 'Lumbar sprain / strain';
        $ptDiagnosis = 'Low back pain with decreased trunk mobility';

        return [
            'created_by' => User::factory(),
            'patient_name' => $patientName,
            'md_diagnosis' => $mdDiagnosis,
            'pt_diagnosis' => $ptDiagnosis,
            'data' => array_replace_recursive(PlanOfCareSheet::blankData(), [
                'patient_name' => $patientName,
                'dob' => now()->subYears(45)->toDateString(),
                'precautions' => 'Pacemaker',
                'md_diagnosis' => $mdDiagnosis,
                'pt_diagnosis' => $ptDiagnosis,
                'ie_date' => now()->toDateString(),
                'payer_type' => 'WORK COMP',
                'items' => [
                    'ube' => ['checked' => true, 'mins' => '10', 'side' => 'R', 'pace' => ['as tolerated']],
                    'theraball' => ['checked' => true, 'color' => 'red', 'mins' => '8'],
                    'pwb' => ['checked' => true, 'area' => 'right hand', 'mins' => '15'],
                    'es' => ['checked' => true, 'area' => 'lumbar', 'mins' => '15', 'pack' => 'HP'],
                ],
            ]),
        ];
    }
}
