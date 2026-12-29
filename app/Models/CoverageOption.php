<?php

namespace App\Models;

use Database\Factories\CoverageOptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A staff-entered choice under an outpatient's coverage type: a workers comp
 * company, HMO group, PPO, law firm, or (self pay) where the patient found us.
 */
#[Fillable(['coverage_type', 'name'])]
class CoverageOption extends Model
{
    /** @use HasFactory<CoverageOptionFactory> */
    use HasFactory, LogsActivity;

    public const TYPE_MEDICARE = 'medicare';

    public const TYPE_WORKERS_COMP = 'workers_comp';

    public const TYPE_HMO = 'hmo';

    public const TYPE_PPO = 'ppo';

    public const TYPE_PERSONAL_INJURY = 'personal_injury';

    public const TYPE_SELF_PAY = 'self_pay';

    /**
     * Every selectable coverage type, keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_MEDICARE => 'Medicare',
            self::TYPE_WORKERS_COMP => 'Workers comp',
            self::TYPE_HMO => 'HMO',
            self::TYPE_PPO => 'PPO',
            self::TYPE_PERSONAL_INJURY => 'Personal injury',
            self::TYPE_SELF_PAY => 'Self pay',
        ];
    }

    /**
     * What the follow-up list holds for a type, or null when it has none.
     */
    public static function listLabel(?string $type): ?string
    {
        return match ($type) {
            self::TYPE_WORKERS_COMP => 'Workers comp company',
            self::TYPE_HMO => 'IPA / medical group',
            self::TYPE_PPO => 'PPO insurance',
            self::TYPE_PERSONAL_INJURY => 'Law firm or lawyer',
            self::TYPE_SELF_PAY => 'Where did they find us?',
            default => null,
        };
    }

    /**
     * Add a name to a type's list, or return the entry already there under any
     * capitalization so the same company never splits into two.
     */
    public static function findOrAdd(string $type, string $name): self
    {
        $name = Str::squish($name);

        return self::query()
            ->where('coverage_type', $type)
            ->whereRaw('lower(name) = ?', [Str::lower($name)])
            ->first() ?? self::createOrFirst(['coverage_type' => $type, 'name' => $name]);
    }

    /**
     * @return HasMany<Patient, $this>
     */
    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['coverage_type', 'name'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('coverage_option');
    }
}
