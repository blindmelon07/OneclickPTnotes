<?php

namespace App\Models;

use Database\Factories\AthleteNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A progress note typed while an athlete trains, e.g. "Treadmill: 10 mins at 6 mph".
 */
#[Fillable(['athlete_visit_id', 'created_by', 'activity', 'body'])]
class AthleteNote extends Model
{
    /** @use HasFactory<AthleteNoteFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return BelongsTo<AthleteVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(AthleteVisit::class, 'athlete_visit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Suggestions only; any activity can be typed.
     *
     * @return array<int, string>
     */
    public static function suggestedActivities(): array
    {
        return ['Treadmill', 'Bike', 'Elliptical', 'Strength', 'Agility', 'Balance', 'Plyometrics', 'Stretching'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['athlete_visit_id', 'activity', 'body'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('athlete_note');
    }
}
