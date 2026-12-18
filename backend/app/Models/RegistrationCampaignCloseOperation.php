<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistrationCampaignCloseOperation extends Model
{
    use HasFactory;

    protected $fillable = [
        'status', 'triggered_by', 'processed_count', 'total_count', 'canceled_count',
        'late_settlement_count', 'cursor_registration_id', 'error_summary', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'triggered_by' => 'integer',
            'processed_count' => 'integer',
            'total_count' => 'integer',
            'canceled_count' => 'integer',
            'late_settlement_count' => 'integer',
            'cursor_registration_id' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(RegistrationCampaignNotification::class, 'operation_id');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['completed', 'failed'], true);
    }
}
