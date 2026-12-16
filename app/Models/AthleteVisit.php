<?php

namespace App\Models;

use Database\Factories\AthleteVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One training session. `amount` is the athlete's rate at check-in, so
 * changing the rate later never changes what past sessions cost.
 */
#[Fillable(['athlete_id', 'clinic_id', 'checked_in_by', 'checked_in_at', 'checked_out_at', 'amount', 'paid_at'])]
class AthleteVisit extends Model
{
    /** @use HasFactory<AthleteVisitFactory> */
    use HasFactory, LogsActivity;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /**
     * @return BelongsTo<Clinic, $this>
     */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * @return HasMany<AthleteNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(AthleteNote::class);
    }

    /**
     * Sessions still owed for; a free session never is.
     *
     * @param  Builder<AthleteVisit>  $query
     */
    public function scopeUnpaid(Builder $query): void
    {
        $query->whereNull('paid_at')->where('amount', '>', 0);
    }

    /**
     * Sessions started today and not finished. One left open overnight drops off by itself.
     *
     * @param  Builder<AthleteVisit>  $query
     */
    public function scopeOnBoard(Builder $query): void
    {
        $query->whereNull('checked_out_at')->where('checked_in_at', '>=', Athlete::startOfToday());
    }

    public function isFree(): bool
    {
        return (float) $this->amount === 0.0;
    }

    /**
     * A mistaken check-in can be removed, but never one with a payment or notes on it.
     */
    public function isRemovable(): bool
    {
        return $this->paid_at === null && $this->notes()->doesntExist();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['athlete_id', 'clinic_id', 'checked_in_at', 'checked_out_at', 'amount', 'paid_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('athlete_visit');
    }
}
