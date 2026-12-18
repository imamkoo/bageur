<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AllocationGroup extends Model
{
    protected $fillable = [
        'type',
        'canonical_key',
        'display_name',
        'district_id',
        'education_level',
        'parent_id',
    ];

    protected function casts(): array
    {
        return [
            'district_id' => 'integer',
            'parent_id' => 'integer',
        ];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function communityAllocations(): HasMany
    {
        return $this->hasMany(CommunityAllocation::class);
    }
}
