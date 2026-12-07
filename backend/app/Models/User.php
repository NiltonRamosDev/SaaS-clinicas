<?php

namespace App\Models;

use App\Support\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'organization_id',
    'name',
    'email',
    'password',
    'role',
    'role_id',
    'status',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Cache em memória das permissões resolvidas para a instância atual.
     *
     * @var array<int, string>|null
     */
    private ?array $cachedPermissions = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function roleRelation(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class)
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where($this->qualifyColumn('organization_id'), $organizationId);
    }

    public function scopeForCurrentTenant(Builder $query): Builder
    {
        $context = app(TenantContext::class);

        if (!$context->hasOrganization()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($this->qualifyColumn('organization_id'), $context->organization()->id);
    }

    public function isActive(): bool
    {
        return ($this->status ?? 'active') === 'active';
    }

    public function clearPermissionCache(): void
    {
        $this->cachedPermissions = null;
    }

    public function resolveRole(): ?Role
    {
        if (!$this->organization_id) {
            return null;
        }

        if ($this->role_id !== null) {
            return Role::withoutGlobalScope('organization')
                ->where('id', $this->role_id)
                ->where('organization_id', $this->organization_id)
                ->with('permissions:id,name')
                ->first();
        }

        if ($this->role !== null) {
            return Role::withoutGlobalScope('organization')
                ->where('organization_id', $this->organization_id)
                ->where('slug', $this->role)
                ->with('permissions:id,name')
                ->first();
        }

        return null;
    }

    /**
     * Retorna a lista de nomes de permissões ativas do usuário.
     *
     * @return array<int, string>
     */
    public function permissionNames(): array
    {
        if ($this->cachedPermissions !== null) {
            return $this->cachedPermissions;
        }

        if (!$this->isActive()) {
            return $this->cachedPermissions = [];
        }

        $role = $this->resolveRole();

        if (!$role || $role->status !== 'active') {
            return $this->cachedPermissions = [];
        }

        return $this->cachedPermissions = $role->permissions
            ->pluck('name')
            ->values()
            ->all();
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionNames(), true);
    }

    /**
     * @param array<int, string> $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        $owned = $this->permissionNames();

        foreach ($permissions as $permission) {
            if (in_array($permission, $owned, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sincroniza as unidades vinculadas ao usuário preservando organization_id no pivô.
     *
     * @param array<int, int> $unitIds
     */
    public function syncUnits(array $unitIds): void
    {
        $syncData = [];

        foreach ($unitIds as $unitId) {
            $syncData[(int) $unitId] = [
                'organization_id' => $this->organization_id,
            ];
        }

        $this->units()->sync($syncData);
    }
}
