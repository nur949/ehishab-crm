<?php

namespace App\Models;

use App\Enums\DealStatus;
use App\Enums\EngineerType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, RecordsActivity;

    protected $fillable = ['name', 'designation', 'email', 'phone', 'password', 'avatar', 'area', 'engineer_type', 'service_districts', 'address', 'emergency_contact', 'bkash_number', 'joined_on'];

    protected $hidden = ['password', 'remember_token', 'nid_number'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'nid_number' => 'encrypted',
            'joined_on' => 'date',
            'engineer_type' => EngineerType::class,
            'is_superadmin' => 'boolean',
            'removed_at' => 'datetime',
            'left_on' => 'date',
            'permissions' => 'array',
            'service_districts' => 'array',
        ];
    }

    public function soldDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'sold_by');
    }

    public function installs(): HasMany
    {
        return $this->hasMany(Deal::class, 'engineer_id');
    }

    /** Client reviews of installs this engineer did. */
    public function reviews(): HasMany
    {
        return $this->hasMany(InstallReview::class, 'engineer_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InstallAssignment::class, 'engineer_id');
    }

    public function scopeSellers(Builder $query): void
    {
        $query->whereNull('removed_at')->whereNull('left_on')->whereIn('role', [Role::Admin, Role::Manager, Role::HeadOfSales, Role::Sales]);
    }

    /** Who can be sent to an install: every engineer, and office staff with a working account. */
    public function scopeEngineers(Builder $query): void
    {
        $query->whereNull('removed_at')->whereNull('left_on')->where(fn ($q) => $q->where('role', Role::Engineer)
            ->orWhere(fn ($q) => $q->whereIn('role', [Role::Admin, Role::Manager])->where('is_active', true)));
    }

    /** @return list<Permission> what this person may do: their own list if the superadmin set one, else their role's */
    public function permissionList(): array
    {
        if ($this->is_superadmin) {
            return Permission::cases();
        }
        if (is_array($this->permissions)) {
            return array_values(array_filter(array_map(fn ($p) => Permission::tryFrom((string) $p), $this->permissions)));
        }

        return $this->role?->defaultPermissions() ?? [];
    }

    /** Has every permission the other person has: may edit them or view the CRM as them. */
    public function covers(User $other): bool
    {
        if ($this->is_superadmin) {
            return true;
        }
        if ($other->is_superadmin) {
            return false;
        }
        $mine = array_map(fn (Permission $p) => $p->value, $this->permissionList());

        return array_diff(array_map(fn (Permission $p) => $p->value, $other->permissionList()), $mine) === [];
    }

    /** May edit or remove this person: anyone they cover with Team, only sales staff with Sales staff. */
    public function manages(User $other): bool
    {
        if ($this->hasPermission(Permission::Team)) {
            return $this->covers($other);
        }

        return $this->hasPermission(Permission::SalesTeam) && $other->role === Role::Sales && $this->covers($other);
    }

    /** Roles this person may hand out: none that carry more than they have. */
    public function grantableRoles(): array
    {
        if (! $this->hasPermission(Permission::Team)) {
            return $this->hasPermission(Permission::SalesTeam) ? [Role::Sales] : [];
        }

        $mine = array_map(fn (Permission $p) => $p->value, $this->permissionList());

        return array_values(array_filter(Role::cases(), fn (Role $role) => $this->is_superadmin
            || array_diff(array_map(fn (Permission $p) => $p->value, $role->defaultPermissions()), $mine) === []));
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissionList(), true);
    }

    /** Office-level: sees and works on every sale, install and client. */
    public function isManager(): bool
    {
        return $this->hasPermission(Permission::SeeAll);
    }

    /** Reads everything they are allowed to see and changes nothing (EnsureViewOnly). */
    public function isViewOnly(): bool
    {
        return $this->role === Role::Accountant && ! $this->is_superadmin;
    }

    /** Gives out and steers installs, and looks after the engineers. Seeing every sale does not include this. */
    public function runsInstalls(): bool
    {
        return $this->hasPermission(Permission::Installs);
    }

    public function isSales(): bool
    {
        return in_array($this->role, [Role::Sales, Role::HeadOfSales], true);
    }

    public function isEngineer(): bool
    {
        return $this->role === Role::Engineer;
    }

    /** id => name list for the sold by and engineer selects, cached for the request. */
    public static function pickList(string $scope): array
    {
        // Once per request (once() is flushed between tests and Octane requests, a static was not).
        return once(fn () => static::query()->{$scope}()->orderBy('name')->pluck('name', 'id')->all());
    }

    /** Engineers to assign, each with the installs already on them, so work is spread fairly. */
    public static function engineerOptions(): array
    {
        return static::query()->engineers()
            ->withCount(['installs as open_jobs' => fn ($q) => $q->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])])
            ->orderBy('name')->get(['id', 'name', 'area', 'engineer_type', 'service_districts'])
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->placeLabel() ? ' ('.$u->placeLabel().')' : '')])
            ->all();
    }

    /** Where the engineer works, for the picker: a freelancer's districts, else the working area. */
    public function placeLabel(): ?string
    {
        $districts = $this->engineer_type === EngineerType::Freelance ? ($this->service_districts ?? []) : [];
        if ($districts) {
            return implode(', ', array_slice($districts, 0, 3)).(count($districts) > 3 ? ' +'.(count($districts) - 3) : '');
        }

        return filled($this->area) ? $this->area : null;
    }

    /** "Freelancer · Cumilla, Feni" or "Full-time · Dhaka north" for engineer lists. */
    public function workLabel(): string
    {
        $where = $this->engineer_type === EngineerType::Freelance && $this->service_districts
            ? implode(', ', $this->service_districts)
            : $this->area;

        return implode(' · ', array_filter([$this->engineer_type?->label(), $where])) ?: 'Type not set';
    }

    protected function activityName(): string
    {
        return 'user';
    }

    protected function activityNoun(): string
    {
        return 'team member';
    }

    protected function activityLabel(): string
    {
        return $this->name.($this->role ? ' ('.$this->role->label().')' : '');
    }
}
