<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityAllocation extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $allocation): void {
            if ($allocation->period?->status === 'finalized'
                && $allocation->isDirty(['rank', 'destination_type', 'community_id', 'district_id', 'allocation_group_id', 'batch_id', 'page_number', 'registration_code', 'allocated_at'])) {
                throw new \LogicException('Finalized community allocations cannot be changed.');
            }
        });
    }

    protected $fillable = [
        'period_id', 'enrollment_id', 'registration_id', 'edition', 'generation', 'snapshot_id',
        'rank', 'destination_type', 'community_id',
        'district_id', 'allocation_group_id', 'batch_id', 'page_number', 'registration_code', 'allocated_at',
    ];

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'generation' => 'integer',
            'page_number' => 'integer',
            'allocated_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(CommunityPeriod::class, 'period_id');
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(CommunityAllocationSnapshot::class, 'snapshot_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CommunityEnrollment::class, 'enrollment_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function allocationGroup(): BelongsTo
    {
        return $this->belongsTo(AllocationGroup::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
