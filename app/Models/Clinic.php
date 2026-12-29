<?php

namespace App\Models;

use Database\Factories\ClinicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An outpatient clinic location. Visits optionally belong to one, which lets
 * the calendar be filtered per clinic and lets SMS reminders say where to go.
 */
#[Fillable(['name', 'address', 'phone', 'fax', 'email'])]
class Clinic extends Model
{
    /** @use HasFactory<ClinicFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return HasMany<Visit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'address', 'phone', 'fax', 'email'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('clinic');
    }
}
