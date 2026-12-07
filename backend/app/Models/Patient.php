<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Patient extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'name',
        'social_name',
        'cpf',
        'birth_date',
        'phone',
        'email',
        'accepts_notifications',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'accepts_notifications' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function setCpfAttribute(?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->attributes['cpf'] = null;

            return;
        }

        $cpf = preg_replace('/\D/', '', $value);

        if (strlen($cpf) !== 11) {
            throw new \InvalidArgumentException(
                'O CPF deve conter exatamente 11 dígitos.'
            );
        }

        $this->attributes['cpf'] = $cpf;
    }
}