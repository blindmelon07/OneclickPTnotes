<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $disabled_at
 * @property string $calendar_color
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'calendar_color'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const ROLE_PT = 'PT';

    public const ROLE_PT_ASSISTANT = 'PT Assistant';

    /**
     * Restriction permissions — unlike the `resource.action` grants, these take
     * access *away* from the roles that hold them, so a role without any of
     * them keeps the practice-wide access the app has always had. Toggle them
     * per role at /admin/roles.
     */
    public const RESTRICT_OWN_CASELOAD = 'patients.own-caseload-only';

    public const HIDE_DASHBOARD = 'dashboard.hidden';

    public const HIDE_CALENDAR = 'calendar.hidden';

    public const HIDE_DIRECTORIES = 'directories.hidden';

    /**
     * Every restriction permission, in the order the admin panel lists them.
     *
     * @var array<int, string>
     */
    public const RESTRICTIONS = [
        self::RESTRICT_OWN_CASELOAD,
        self::HIDE_DASHBOARD,
        self::HIDE_CALENDAR,
        self::HIDE_DIRECTORIES,
    ];

    /**
     * Mirrors the `calendar_color` column's database default so a freshly
     * created/unsaved instance behaves the same as one just fetched from the
     * database, before any round-trip has happened.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'calendar_color' => 'red',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'disabled_at' => 'datetime',
        ];
    }

    /**
     * Users holding the given role. Unlike Spatie's `role()` scope this returns
     * an empty result instead of throwing `RoleDoesNotExist` when the role has
     * not been seeded yet — a page listing PT Assistants should come up empty,
     * not 500.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function havingRole(Builder $query, string $role): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role));
    }

    /**
     * Add a PT Assistant by name only, or return the one already there under
     * any capitalization. With no email they cannot log in until an admin sets
     * up a login at /admin/users.
     */
    public static function findOrAddPtAssistant(string $name): self
    {
        $name = Str::squish($name);

        $existing = static::query()
            ->havingRole(self::ROLE_PT_ASSISTANT)
            ->whereRaw('lower(name) = ?', [Str::lower($name)])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($name): self {
            $user = static::create(['name' => $name, 'password' => Str::random(64)]);
            $user->assignRole(self::ROLE_PT_ASSISTANT);

            activity('user')
                ->performedOn($user)
                ->withProperties(['roles' => [self::ROLE_PT_ASSISTANT]])
                ->log('user created');

            return $user;
        });
    }

    /**
     * Whether this account can sign in at all, or is only a name on a care team.
     */
    public function hasLogin(): bool
    {
        return $this->email !== null;
    }

    /**
     * Users who can be a patient's assigned PT. Admins are included because
     * the practice's own PT runs the admin account.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function physicalTherapists(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', [self::ROLE_PT, 'admin']));
    }

    /**
     * Who performs the first and last visit when a patient has no assigned PT.
     * The longest-standing admin account, so the choice is stable as staff
     * accounts come and go.
     */
    public static function supervisingAdmin(): ?self
    {
        return static::query()->havingRole('admin')->orderBy('id')->first();
    }

    /**
     * Human-readable label for a restriction, for the admin role editor.
     */
    public static function restrictionLabel(string $restriction): string
    {
        return match ($restriction) {
            self::RESTRICT_OWN_CASELOAD => __('Only see patients assigned to them'),
            self::HIDE_DASHBOARD => __('Hide the Dashboard'),
            self::HIDE_CALENDAR => __('Hide the Calendar'),
            self::HIDE_DIRECTORIES => __('Hide Doctors, HHAs, Insurance and Clinics'),
            default => $restriction,
        };
    }

    /**
     * Whether this user only sees the patients assigned to their own account.
     */
    public function isRestrictedToAssignedPatients(): bool
    {
        return $this->can(self::RESTRICT_OWN_CASELOAD);
    }

    /**
     * A disabled account can no longer authenticate — see the `Login` event
     * listener in AppServiceProvider that enforces this at login time, and
     * the `sessions` table cleared by the admin panel when disabling.
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * Whether a page guarded by the given restriction is hidden from this user.
     */
    public function isPageHidden(string $restriction): bool
    {
        return $this->can($restriction);
    }

    /**
     * The route this user lands on after logging in, and whenever they hit a
     * page a restriction hides from them.
     */
    public function landingRoute(): string
    {
        return $this->isPageHidden(self::HIDE_DASHBOARD) ? 'patients.index' : 'dashboard';
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('user');
    }
}
