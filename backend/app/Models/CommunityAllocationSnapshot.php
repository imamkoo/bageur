<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityAllocationSnapshot extends Model
{
    protected $fillable = [
        'period_id',
        'edition',
        'generation',
        'status',
        'allocation_count',
        'finalized_at',
        'finalized_by',
        'superseded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'generation' => 'integer',
            'allocation_count' => 'integer',
            'finalized_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommunityPeriod::class, 'period_id');
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
