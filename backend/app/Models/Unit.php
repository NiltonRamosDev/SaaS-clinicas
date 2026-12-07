<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Unit extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'name',
        'code',
        'phone',
        'email',
        'address',
        'status',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /**
     * Sincroniza os usuários vinculados à unidade preservando organization_id no pivô.
     *
     * @param array<int, int> $userIds
     */
    public function syncUsers(array $userIds): void
    {
        $syncData = [];

        foreach ($userIds as $userId) {
            $syncData[(int) $userId] = [
                'organization_id' => $this->organization_id,
            ];
        }

        $this->users()->sync($syncData);
    }
}
