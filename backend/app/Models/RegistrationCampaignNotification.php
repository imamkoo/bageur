<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationCampaignNotification extends Model
{
    public const EVENT_PAYMENT_CANCELED = 'payment_canceled';

    protected $fillable = [
        'operation_id', 'registration_id', 'event_type', 'recipient', 'phone_number', 'status',
        'attempts', 'queued_at', 'sent_at', 'failed_at', 'failure_reason', 'message_payload', 'payload',
    ];

    protected function casts(): array
    {
        return [
            'operation_id' => 'integer',
            'registration_id' => 'integer',
            'attempts' => 'integer',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'message_payload' => 'array',
            'payload' => 'array',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(RegistrationCampaignCloseOperation::class, 'operation_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function isQueued(): bool
    {
        return $this->status === 'queued';
    }
}
