<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An athlete who trains at the clinic and pays per session. Separate from
 * Patient: athletes have no clinical notes, insurance or agency.
 */
#[Fillable([
    'created_by',
    'name', 'first_name', 'last_name', 'filled_out_by', 'date_enrolled', 'date_of_birth',
    'gender', 'height_inches', 'weight_lbs', 'nationality', 'occupation', 'phone', 'email', 'address', 'sport',
    'team', 'position', 'school', 'athlete_level', 'father_name', 'father_phone', 'father_email', 'mother_name',
    'mother_phone', 'mother_email', 'guardian_name', 'guardian_phone', 'emergency_contact_name',
    'emergency_contact_relationship', 'emergency_contact_phone', 'emergency_contact_email', 'medical_notes',
    'current_issues', 'strengths', 'weaknesses', 'goals', 'short_term_goal', 'long_term_goal',
    'target_performance', 'target_competition', 'target_competition_date', 'baseline_assessment', 'id_photo_path',
    'full_body_photo_path', 'action_photo_path', 'action_video_path', 'session_rate', 'status',
    'sms_reminders_opt_in', 'payment_reminder_sent_at',
])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory, LogsActivity;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /** Upload slots on the profile, keyed by URL name, with the column holding each file's path. */
    public const MEDIA = [
        'id-photo' => 'id_photo_path',
        'full-body-photo' => 'full_body_photo_path',
        'action-photo' => 'action_photo_path',
        'action-video' => 'action_video_path',
    ];

    /**
     * Number each new athlete, and keep the full name, which every list sorts
     * and searches on, in step with the first and last names the form asks for.
     */
    protected static function booted(): void
    {
        static::creating(function (self $athlete): void {
            $athlete->athlete_number ??= (int) self::query()->lockForUpdate()->max('athlete_number') + 1;
        });

        static::saving(function (self $athlete): void {
            if ($athlete->isDirty(['first_name', 'last_name'])) {
                $athlete->name = Str::squish("{$athlete->first_name} {$athlete->last_name}");
            } elseif ($athlete->isDirty('name')) {
                $name = Str::squish($athlete->name);
                $athlete->first_name = str_contains($name, ' ') ? Str::beforeLast($name, ' ') : $name;
                $athlete->last_name = str_contains($name, ' ') ? Str::afterLast($name, ' ') : null;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_enrolled' => 'date',
            'target_competition_date' => 'date',
            'athlete_number' => 'integer',
            'height_inches' => 'integer',
            'weight_lbs' => 'decimal:1',
            'baseline_assessment' => 'array',
            'session_rate' => 'decimal:2',
            'sms_reminders_opt_in' => 'boolean',
            'payment_reminder_sent_at' => 'datetime',
            'profile_link_expires_at' => 'datetime',
            'profile_link_submitted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AthleteVisit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(AthleteVisit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Up to two coaches, in the order they were entered.
     *
     * @return BelongsToMany<Coach, $this>
     */
    public function coaches(): BelongsToMany
    {
        return $this->belongsToMany(Coach::class)->withPivot('slot')->orderByPivot('slot');
    }

    public function coachNames(): ?string
    {
        return $this->coaches->isEmpty() ? null : __('Coach :name', ['name' => $this->coaches->pluck('name')->implode(', ')]);
    }

    /**
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return [self::STATUS_ACTIVE, self::STATUS_INACTIVE];
    }

    /**
     * @return array<int, string>
     */
    public static function levels(): array
    {
        return [
            'Age Grouper', 'Weekend Warrior', 'Club', 'Collegiate Varsity', 'High School Varsity', 'Tournament',
            'Elite Amateur', 'Competitive Amateur', 'Semi Pro', 'Professional', 'Recreational Athlete', 'Masters Athlete',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function genders(): array
    {
        return ['Male', 'Female'];
    }

    /**
     * Who can fill out the profile.
     *
     * @return array<int, string>
     */
    public static function filledOutByOptions(): array
    {
        return ['Athlete', 'Coach'];
    }

    /**
     * The baseline physical assessment, each with how it is measured. BMI is
     * not listed because it is worked out from height and weight.
     *
     * @return array<string, array{label: string, measure: string}>
     */
    public static function baselineMeasures(): array
    {
        return [
            'body_fat' => ['label' => 'Body fat', 'measure' => '%'],
            'lean_mass' => ['label' => 'Lean mass', 'measure' => 'lbs'],
            'fat_mass' => ['label' => 'Fat mass', 'measure' => 'lbs'],
            'resting_heart_rate' => ['label' => 'Resting heart rate', 'measure' => 'BPM'],
            'blood_pressure' => ['label' => 'Blood pressure', 'measure' => 'mmHg'],
            'resting_respiratory_rate' => ['label' => 'Resting respiratory rate', 'measure' => 'Breaths/min'],
            'resting_metabolic_rate' => ['label' => 'Resting metabolic rate', 'measure' => 'kcal/day'],
            'vo2_max' => ['label' => 'VO₂max', 'measure' => 'mL/kg/min'],
            'range_of_motion' => ['label' => 'Range of motion', 'measure' => 'Degrees'],
            'muscle_strength' => ['label' => 'Muscle strength', 'measure' => 'Dynamometry or standardized testing'],
            'grip_strength_right' => ['label' => 'Grip strength', 'measure' => 'Right'],
            'grip_strength_left' => ['label' => 'Grip strength', 'measure' => 'Left'],
            'muscle_flexibility' => ['label' => 'Muscle flexibility', 'measure' => 'Degrees or distance'],
            'balance' => ['label' => 'Balance', 'measure' => 'Single-leg stance'],
            'functional_movement' => ['label' => 'Functional movement', 'measure' => 'Movement quality'],
            'postural_assessment' => ['label' => 'Postural assessment', 'measure' => 'Anterior, posterior and lateral'],
            'gait_assessment' => ['label' => 'Gait assessment', 'measure' => 'Walking and running mechanics'],
            'limb_asymmetry' => ['label' => 'Limb asymmetry', 'measure' => 'Right vs. left difference'],
            'previous_injury_deficits' => ['label' => 'Previous injury deficits', 'measure' => 'Objective measurements'],
        ];
    }

    /**
     * Body mass index from inches and pounds, or null until both are known.
     */
    public static function calculateBmi(float $heightInches, float $weightLbs): ?float
    {
        return $heightInches > 0 && $weightLbs > 0
            ? round(703 * $weightLbs / $heightInches ** 2, 1)
            : null;
    }

    public function bmi(): ?float
    {
        return self::calculateBmi((float) $this->height_inches, (float) $this->weight_lbs);
    }

    /**
     * How long until a competition date, counted in clinic days.
     */
    public static function countdownTo(?string $date): ?string
    {
        if (blank($date)) {
            return null;
        }

        $timezone = config('athletes.timezone');
        $days = (int) CarbonImmutable::now($timezone)->startOfDay()->diffInDays(CarbonImmutable::parse($date, $timezone)->startOfDay());

        return match (true) {
            $days > 0 => trans_choice('{1} :count day to go|[2,*] :count days to go', $days),
            $days === 0 => __('Today'),
            default => __('Date has passed'),
        };
    }

    /**
     * Link to an uploaded photo or video. The version changes with the file, so
     * a replaced photo is never shown from the browser's cache.
     */
    public function mediaUrl(string $slot): ?string
    {
        $path = $this->{self::MEDIA[$slot]};

        return $path ? route('athletes.media', [$this, $slot, 'v' => substr(md5($path), 0, 8)]) : null;
    }

    /**
     * Make a private link that lets this athlete fill out their own profile
     * without a login. Only a hash is stored, so the link can be shown just
     * once, and making a new one stops the old one working.
     */
    public function createProfileLink(): string
    {
        $token = Str::random(48);

        $this->forceFill([
            'profile_link_hash' => hash('sha256', $token),
            'profile_link_expires_at' => now()->addDays(config('athletes.profile_link_days')),
        ])->save();

        activity('athlete')->performedOn($this)->log('private profile link created');

        return route('athletes.profile-link', $token);
    }

    public function turnOffProfileLink(): void
    {
        $this->forceFill(['profile_link_hash' => null, 'profile_link_expires_at' => null])->save();

        activity('athlete')->performedOn($this)->log('private profile link turned off');
    }

    public function hasWorkingProfileLink(): bool
    {
        return $this->profile_link_hash !== null && $this->profile_link_expires_at?->isFuture() === true;
    }

    /**
     * The athlete a private link belongs to, while it still works.
     */
    public static function findByProfileLink(string $token): ?self
    {
        return self::query()
            ->where('profile_link_hash', hash('sha256', $token))
            ->where('profile_link_expires_at', '>', now())
            ->first();
    }

    /**
     * Midnight today at the clinic, as a UTC instant for querying.
     */
    public static function startOfToday(): CarbonImmutable
    {
        return CarbonImmutable::now(config('athletes.timezone'))->startOfDay()->utc();
    }

    /**
     * Load what each athlete owes as `balance`.
     *
     * @param  Builder<Athlete>  $query
     */
    public function scopeWithBalance(Builder $query): void
    {
        $query->withSum(['visits as balance' => fn (Builder $query) => $query->unpaid()], 'amount');
    }

    /**
     * Active, opted-in athletes owing for a session old enough to remind about,
     * who haven't been reminded within the repeat interval. Compares whole
     * clinic days, so the daily run's exact second never skips a day.
     *
     * @param  Builder<Athlete>  $query
     */
    public function scopeDueForPaymentReminder(Builder $query): void
    {
        $unpaidBefore = self::startOfToday()->subDays(config('athletes.reminders.after_days') - 1);
        $remindedBefore = self::startOfToday()->subDays(config('athletes.reminders.repeat_days') - 1);

        $query
            ->where('status', self::STATUS_ACTIVE)
            ->where('sms_reminders_opt_in', true)
            ->whereHas('visits', fn (Builder $query) => $query->unpaid()->where('checked_in_at', '<', $unpaidBefore))
            ->where(fn (Builder $query) => $query
                ->whereNull('payment_reminder_sent_at')
                ->orWhere('payment_reminder_sent_at', '<', $remindedBefore));
    }

    public function isMinor(): bool
    {
        return $this->date_of_birth !== null && $this->date_of_birth->age < 18;
    }

    /**
     * Where payment texts go: a minor's guardian or parent when there is one, else the athlete.
     */
    public function reminderPhone(): ?string
    {
        return $this->isMinor()
            ? ($this->guardian_phone ?: $this->father_phone ?: $this->mother_phone ?: $this->phone)
            : ($this->phone ?: $this->guardian_phone);
    }

    /**
     * Put the athlete on today's board at their current rate. If they're
     * already on it, the same visit is returned rather than charged twice.
     */
    public function checkIn(?User $staff, ?int $clinicId = null): AthleteVisit
    {
        return DB::transaction(function () use ($staff, $clinicId): AthleteVisit {
            $athlete = self::query()->lockForUpdate()->findOrFail($this->id);

            return $athlete->visits()->onBoard()->first() ?? $athlete->visits()->create([
                'clinic_id' => $clinicId,
                'checked_in_by' => $staff?->id,
                'checked_in_at' => now(),
                'amount' => $athlete->session_rate,
            ]);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name', 'first_name', 'last_name', 'filled_out_by', 'athlete_number', 'date_enrolled',
                'date_of_birth', 'gender', 'height_inches', 'weight_lbs', 'nationality', 'occupation', 'phone',
                'email', 'address', 'sport', 'team', 'position', 'school', 'athlete_level', 'father_name',
                'father_phone', 'father_email', 'mother_name', 'mother_phone', 'mother_email', 'guardian_name',
                'guardian_phone', 'emergency_contact_name', 'emergency_contact_relationship',
                'emergency_contact_phone', 'emergency_contact_email', 'medical_notes', 'current_issues',
                'strengths', 'weaknesses', 'goals', 'short_term_goal', 'long_term_goal', 'target_performance',
                'target_competition', 'target_competition_date', 'baseline_assessment', 'id_photo_path',
                'full_body_photo_path', 'action_photo_path', 'action_video_path', 'session_rate', 'status',
                'sms_reminders_opt_in', 'payment_reminder_sent_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('athlete');
    }
}
