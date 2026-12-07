<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    use BelongsToOrganization;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    public const TYPE_CREATED = 'appointment_created';
    public const TYPE_CONFIRMED = 'appointment_confirmed';
    public const TYPE_REMINDER = 'appointment_reminder';
    public const TYPE_CANCELLED = 'appointment_cancelled';
    public const TYPE_RESCHEDULED = 'appointment_rescheduled';

    public const TYPES = [
        self::TYPE_CREATED,
        self::TYPE_CONFIRMED,
        self::TYPE_REMINDER,
        self::TYPE_CANCELLED,
        self::TYPE_RESCHEDULED,
    ];

    protected $fillable = [
        'unit_id',
        'appointment_id',
        'patient_id',
        'type',
        'channel',
        'recipient',
        'subject',
        'body',
        'status',
        'error',
        'attempts',
        'sent_at',
        'dedupe_key',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
