<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationCampaignState extends Model
{
    public const GLOBAL_KEY = 'global';

    protected $fillable = [
        'key',
        'is_open',
        'opened_at',
        'closed_at',
        'opened_by',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return (bool) $this->is_open;
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(
            ['key' => self::GLOBAL_KEY],
            ['is_open' => true, 'opened_at' => now()],
        );
    }
}
