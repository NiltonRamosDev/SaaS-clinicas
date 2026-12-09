<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'legal_name',
        'document',
        'email',
        'phone',
        'status',
        'asaas_customer_id',
    ];

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function setDocumentAttribute(?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->attributes['document'] = null;

            return;
        }

        $digits = preg_replace('/\D/', '', $value);

        $this->attributes['document'] = $digits !== '' ? $digits : null;
    }
}
