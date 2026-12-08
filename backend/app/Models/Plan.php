<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly',
        'price_yearly',
        'max_users',
        'max_units',
        'trial_days',
        'features',
        'is_default',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'max_users' => 'integer',
            'max_units' => 'integer',
            'trial_days' => 'integer',
            'features' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function priceForCycle(string $billingCycle): float
    {
        return $billingCycle === 'yearly'
            ? (float) $this->price_yearly
            : (float) $this->price_monthly;
    }
}
