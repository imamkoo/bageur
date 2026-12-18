<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;

class PageReservation extends Model
{
    protected $fillable = ['batch_id', 'registration_id', 'page_number', 'status', 'active_slot', 'held_at', 'expires_at', 'released_at', 'release_reason', 'released_by'];

    protected $casts = ['held_at' => 'datetime', 'expires_at' => 'datetime', 'released_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (self $reservation): void {
            if (! $reservation->exists || $reservation->isDirty('page_number')) {
                Validator::make(
                    ['page_number' => $reservation->page_number],
                    ['page_number' => ['required', 'integer', 'between:1,603']],
                )->validate();
            }
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
