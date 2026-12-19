<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityEnrollment extends Model
{
    use HasFactory;

    protected $fillable = ['registration_id', 'community_id', 'period_id', 'reconciled_at', 'reconciliation_status'];

    protected function casts(): array
    {
        return ['reconciled_at' => 'datetime'];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommunityPeriod::class, 'period_id');
    }
}
