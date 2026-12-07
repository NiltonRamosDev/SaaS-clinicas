<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Professional extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'user_id',
        'name',
        'cpf',
        'council_type',
        'council_number',
        'council_state',
        'phone',
        'email',
        'appointment_interval_minutes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'appointment_interval_minutes' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'professional_specialty')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'professional_service')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'professional_unit')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ProfessionalSchedule::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function setCpfAttribute(?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $this->attributes['cpf'] = null;

            return;
        }

        $cpf = preg_replace('/\D/', '', $value);

        if (strlen($cpf) !== 11) {
            throw new \InvalidArgumentException('O CPF do profissional deve conter 11 dígitos.');
        }

        $this->attributes['cpf'] = $cpf;
    }

    public function setCouncilStateAttribute(?string $value): void
    {
        $this->attributes['council_state'] = $value !== null
            ? strtoupper(trim($value))
            : null;
    }
}
