<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An athlete who trains at the clinic and pays per session. Separate from
 * Patient: athletes have no clinical notes, insurance or agency.
 */
#[Fillable([
    'created_by', 'name', 'date_of_birth', 'phone', 'email', 'address', 'sport', 'team', 'position',
    'guardian_name', 'guardian_phone', 'emergency_contact_name', 'emergency_contact_phone',
    'medical_notes', 'goals', 'session_rate', 'status', 'sms_reminders_opt_in', 'payment_reminder_sent_at',
])]
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory, LogsActivity;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'session_rate' => 'decimal:2',
            'sms_reminders_opt_in' => 'boolean',
            'payment_reminder_sent_at' => 'datetime',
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
     * @return array<int, string>
     */
    public static function statuses(): array
    {
        return [self::STATUS_ACTIVE, self::STATUS_INACTIVE];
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
     * Where payment texts go: a minor's guardian when there is one, else the athlete.
     */
    public function reminderPhone(): ?string
    {
        return $this->isMinor()
            ? ($this->guardian_phone ?: $this->phone)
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
                'name', 'date_of_birth', 'phone', 'email', 'address', 'sport', 'team', 'position',
                'guardian_name', 'guardian_phone', 'emergency_contact_name', 'emergency_contact_phone',
                'medical_notes', 'goals', 'session_rate', 'status', 'sms_reminders_opt_in', 'payment_reminder_sent_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('athlete');
    }
}
