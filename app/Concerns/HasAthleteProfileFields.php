<?php

namespace App\Concerns;

use App\Models\Athlete;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The profile fields and uploads shared by the staff form and the form
 * athletes fill out from their private link. Use alongside WithFileUploads.
 */
trait HasAthleteProfileFields
{
    /** @var array<string, mixed> Newly chosen files, keyed by the athlete column that stores their path. */
    public array $uploads = [
        'id_photo_path' => null,
        'full_body_photo_path' => null,
        'action_photo_path' => null,
        'action_video_path' => null,
    ];

    /**
     * Rules for the fields an athlete may fill out, keyed by column. Height is
     * entered as `height_feet` and `height_inches`.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function athleteProfileRules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $longText = ['nullable', 'string', 'max:5000'];
        $email = ['nullable', 'email', 'max:255'];

        return [
            'filled_out_by' => ['nullable', Rule::in(Athlete::filledOutByOptions())],
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'phone' => $text,
            'email' => $email,
            'address' => $text,
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(Athlete::genders())],
            'height_feet' => ['nullable', 'required_with:form.height_inches', 'integer', 'between:1,8'],
            'height_inches' => ['nullable', 'integer', 'between:0,11'],
            'weight_lbs' => ['nullable', 'numeric', 'decimal:0,1', 'between:1,999'],
            'nationality' => $text,
            'occupation' => $text,
            'sport' => $text,
            'team' => $text,
            'position' => $text,
            'school' => $text,
            'athlete_level' => ['nullable', Rule::in(Athlete::levels())],
            'father_name' => $text,
            'father_phone' => $text,
            'father_email' => $email,
            'mother_name' => $text,
            'mother_phone' => $text,
            'mother_email' => $email,
            'guardian_name' => $text,
            'guardian_phone' => $text,
            'emergency_contact_name' => $text,
            'emergency_contact_relationship' => $text,
            'emergency_contact_phone' => $text,
            'emergency_contact_email' => $email,
            'short_term_goal' => $longText,
            'long_term_goal' => $longText,
            'target_performance' => $longText,
            'target_competition' => $text,
            'target_competition_date' => ['nullable', 'date'],
            'strengths' => $longText,
            'weaknesses' => $longText,
            'medical_notes' => $longText,
            'current_issues' => $longText,
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function athleteUploadRules(): array
    {
        $photo = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

        return [
            'uploads.id_photo_path' => $photo,
            'uploads.full_body_photo_path' => $photo,
            'uploads.action_photo_path' => $photo,
            'uploads.action_video_path' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm,video/x-m4v', 'max:102400'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function athleteUploadAttributes(): array
    {
        return [
            'uploads.id_photo_path' => 'ID photo',
            'uploads.full_body_photo_path' => 'full body photo',
            'uploads.action_photo_path' => 'action photo',
            'uploads.action_video_path' => 'video',
        ];
    }

    /**
     * Keep the newly chosen files, deleting the ones they replace.
     */
    private function saveUploads(Athlete $athlete): void
    {
        $replaced = [];

        foreach (Athlete::MEDIA as $column) {
            if ($this->uploads[$column] ?? null) {
                $replaced[] = $athlete->{$column};
                $athlete->{$column} = $this->uploads[$column]->store("athletes/{$athlete->id}", 'local');
            }
        }

        $athlete->save();

        Storage::disk('local')->delete(array_filter($replaced));
    }
}
