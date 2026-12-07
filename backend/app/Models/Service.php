<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Service extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'specialty_id',
        'name',
        'code',
        'description',
        'duration_minutes',
        'price',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'service_unit')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function professionals(): BelongsToMany
    {
        return $this->belongsToMany(Professional::class, 'professional_service')
            ->withPivot('organization_id')
            ->withTimestamps();
    }
}
