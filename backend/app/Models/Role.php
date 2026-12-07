<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_system',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /**
     * Sincroniza as permissões do perfil garantindo organization_id na tabela pivô.
     *
     * @param array<int, int> $permissionIds
     */
    public function syncPermissions(array $permissionIds): void
    {
        $syncData = [];

        foreach ($permissionIds as $permissionId) {
            $syncData[(int) $permissionId] = [
                'organization_id' => $this->organization_id,
            ];
        }

        $this->permissions()->sync($syncData);
    }
}
