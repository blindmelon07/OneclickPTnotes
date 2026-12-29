<?php

namespace App\Models;

use Database\Factories\CoachFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An athlete's coach, added by name while registering an athlete. Not a User:
 * coaches have no login.
 */
#[Fillable(['name', 'phone', 'email'])]
class Coach extends Model
{
    /** @use HasFactory<CoachFactory> */
    use HasFactory, LogsActivity;

    /**
     * Add a coach, or return the one already listed under any capitalization
     * so the same coach never splits into two.
     */
    public static function findOrAdd(string $name): self
    {
        $name = Str::squish($name);

        return self::query()
            ->whereRaw('lower(name) = ?', [Str::lower($name)])
            ->first() ?? self::createOrFirst(['name' => $name]);
    }

    /**
     * @return BelongsToMany<Athlete, $this>
     */
    public function athletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class)->withPivot('slot');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'phone', 'email'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('coach');
    }
}
