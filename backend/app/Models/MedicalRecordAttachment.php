<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalRecordAttachment extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'medical_record_id',
        'uploaded_by_user_id',
        'original_name',
        'stored_path',
        'disk',
        'mime_type',
        'size_bytes',
        'sha256',
        'category',
        'notes',
    ];

    protected $hidden = [
        'stored_path',
        'disk',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
