<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    use BelongsToOrganization;

    public const TYPES = [
        'cash',
        'pix',
        'credit_card',
        'debit_card',
        'bank_transfer',
        'boleto',
        'insurance',
        'other',
    ];

    protected $fillable = [
        'name',
        'type',
        'fee_percent',
        'settlement_days',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'fee_percent' => 'decimal:2',
            'settlement_days' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }
}
