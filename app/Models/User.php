<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Enums\ProjectPermissionEnum;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, \Illuminate\Contracts\Translation\HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, HasRoles, TwoFactorAuthenticatable;

    protected array $auditExclude = [
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'profile_photo_path',
        'password',
        'is_active',
        'can_access_admin',
        'area_id',
        'country_id',
        'primary_company_id',
        'job_title_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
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
            'is_active' => 'boolean',
            'can_access_admin' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->is_active
            && $this->can_access_admin;
    }

    public function preferredLocale(): string
    {
        $preference = $this->preferences()->where('key', 'locale')->first()?->value;
        $locale = is_array($preference) ? ($preference['locale'] ?? null) : $preference;

        return array_key_exists((string) $locale, config('locales.supported', []))
            ? $locale
            : config('locales.default', config('app.locale', 'en'));
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if (
                $user->isDirty('is_active')
                && ! (bool) $user->is_active
                && (int) auth()->id() === (int) $user->getKey()
            ) {
                throw ValidationException::withMessages([
                    'is_active' => __('You cannot disable your own account. Another administrator must do it.'),
                ]);
            }


            if (
                $user->isDirty('can_access_admin')
                && (int) auth()->id() === (int) $user->getKey()
            ) {
                throw ValidationException::withMessages([
                    'can_access_admin' => __('You cannot change your own admin access. Another administrator must do it.'),
                ]);
            }
        });
    }

    public function profilePhotoUrl(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        $version = $this->updated_at?->getTimestamp() ?? time();

        return '/storage/' . ltrim($this->profile_photo_path, '/') . '?v=' . $version;
    }

    /**
     * Relación directa entre usuarios y compañías.
     *
     * Esta relación solamente debe utilizarse si realmente
     * asignas compañías mediante la tabla pivote company_user.
     */
    public function companies()
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    /**
     * Área asignada al usuario.
     */
    public function country(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function primaryCompany(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class, 'primary_company_id');
    }

    public function jobTitle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(JobTitle::class);
    }

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Proyectos creados por el usuario.
     */
    public function createdProjects()
    {
        return $this->hasMany(Project::class, 'created_by');
    }

    /**
     * Proyectos de los que el usuario es responsable.
     */
    public function responsibleProjects()
    {
        return $this->hasMany(Project::class, 'responsible_id');
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserPreference::class);
    }

    public function assignedPlanificationActivities(): Builder
    {
        return ProjectWeeklyActivity::query()->where('assigned_to', $this->id)
            ->whereNull('executed_at')
            ->whereHas('project', fn ($query) => $query->whereIn('company_id',
                $this->companiesForPermissionQuery(ProjectPermissionEnum::View)->select('companies.id')->reorder()));
    }

    public function unreadPlanificationAssignments(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->planificationAssignments()->whereNull('read_at');
    }

    public function planificationAssignments(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->notifications()->where('type', \App\Notifications\PlanificationActivityAssigned::class)
            ->whereIn('data->activity_id', $this->assignedPlanificationActivities()->select('id'));
    }

    /**
     * Retorna la consulta de las compañías permitidas
     * para el usuario mediante sus roles.
     */
    public function availableCompaniesQuery(): Builder
    {
        $companyIds = $this->roles()
            ->whereNotNull('company_id')
            ->select('company_id');

        return Company::query()
            ->whereIn('id', $companyIds)
            ->orderBy('company_name');
    }

    /**
     * Retorna las compañías permitidas para el usuario.
     */
    public function availableCompanies(): Collection
    {
        return $this->availableCompaniesQuery()
            ->get([
                'id',
                'company_name',
                'company_code',
            ]);
    }

    /**
     * Retorna solamente los códigos de las compañías
     * permitidas para el usuario.
     *
     * @return array<int, string>
     */
    public function availableCompanyCodes(): array
    {
        return $this->availableCompaniesQuery()
            ->whereNotNull('company_code')
            ->pluck('company_code')
            ->map(
                fn(mixed $companyCode): string => (string) $companyCode
            )
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Verifica si el usuario tiene acceso a una compañía
     * mediante el ID.
     */
    public function canAccessCompany(int $companyId): bool
    {
        return $this->availableCompaniesQuery()
            ->whereKey($companyId)
            ->exists();
    }

    /**
     * Verifica si el usuario tiene acceso a una compañía
     * mediante su código.
     */
    public function canAccessCompanyCode(string $companyCode): bool
    {
        return $this->availableCompaniesQuery()
            ->where('company_code', $companyCode)
            ->exists();
    }

    public function companiesForPermissionQuery(
        ProjectPermissionEnum|string $permission
    ): Builder {
        $permissionName = $permission instanceof ProjectPermissionEnum
            ? $permission->value
            : $permission;

        $companyIds = $this->roles()
            ->whereNotNull('company_id')
            ->whereHas(
                'permissions',
                fn(Builder $query): Builder => $query->where(
                    'name',
                    $permissionName
                )
            )
            ->select('company_id');

        return Company::query()
            ->whereIn('id', $companyIds)
            ->orderBy('company_name');
    }

    public function companiesForPermission(
        ProjectPermissionEnum|string $permission
    ): Collection {
        return $this->companiesForPermissionQuery($permission)
            ->get(['id', 'company_name', 'company_code']);
    }

    /** @return array<int, int> */
    public function companyIdsForPermission(
        ProjectPermissionEnum|string $permission
    ): array {
        return $this->companiesForPermissionQuery($permission)
            ->pluck('id')
            ->map(fn(mixed $id): int => (int) $id)
            ->all();
    }

    public function hasPermissionInCompany(
        ProjectPermissionEnum|string $permission,
        int $companyId
    ): bool {
        return $this->companiesForPermissionQuery($permission)
            ->whereKey($companyId)
            ->exists();
    }
}
