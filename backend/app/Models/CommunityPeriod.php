<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunityPeriod extends Model
{
    public static bool $allowReopen = false;

    protected $fillable = ['name', 'status', 'open_slot', 'closed_at', 'frozen_at', 'finalized_at', 'closed_by'];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'frozen_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $period): void {
            if (! self::$allowReopen && $period->getOriginal('status') === 'finalized' && $period->isDirty('status') && $period->status !== 'finalized') {
                throw new \LogicException('A finalized community period cannot be reopened.');
            }
        });

        static::saving(function (self $period): void {
            $period->open_slot = $period->status === 'open' ? 1 : null;
        });
    }

    public function reopenForRegistration(): void
    {
        if (! in_array($this->status, ['closing', 'frozen', 'finalized'], true)) {
            throw new \LogicException('Only a closed community period can be reopened.');
        }

        self::$allowReopen = true;

        try {
            $this->forceFill([
                'status' => 'open',
                'frozen_at' => null,
            ])->save();
        } finally {
            self::$allowReopen = false;
        }
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(CommunityAllocationSnapshot::class, 'period_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CommunityEnrollment::class, 'period_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CommunityAllocation::class, 'period_id');
    }

    public function unresolvedEnrollments(): HasMany
    {
        return $this->enrollments()
            ->where(function ($query): void {
                $query->whereHas('registration', fn ($registration) => $registration->where('payment_status', 'pending'))
                    ->orWhere('reconciliation_status', 'uncertain');
            })
            ->where(function ($query): void {
                $query->whereNull('reconciliation_status')
                    ->orWhereNotIn('reconciliation_status', ['settlement', 'expire', 'cancel', 'deny', 'failure']);
            });
    }
}
