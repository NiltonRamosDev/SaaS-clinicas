<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalRecord extends Model
{
    use BelongsToOrganization;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_FINALIZED = 'finalized';

    protected $fillable = [
        'unit_id',
        'patient_id',
        'professional_id',
        'appointment_id',
        'recorded_at',
        'status',
        'chief_complaint',
        'anamnesis',
        'vital_signs',
        'clinical_evolution',
        'diagnosis',
        'icd_code',
        'prescriptions',
        'exam_requests',
        'conduct_notes',
        'created_by_user_id',
        'updated_by_user_id',
        'finalized_by_user_id',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'finalized_at' => 'datetime',
            'vital_signs' => 'array',
            'prescriptions' => 'array',
            'exam_requests' => 'array',
        ];
    }

    public function isFinalized(): bool
    {
        return $this->status === self::STATUS_FINALIZED;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MedicalRecordAttachment::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(MedicalRecordAudit::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by_user_id');
    }
}
