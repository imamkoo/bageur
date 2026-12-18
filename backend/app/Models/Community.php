<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Community extends Model
{
    protected $fillable = ['name', 'normalized_name', 'base_district_id', 'is_active'];

    protected static function booted(): void
    {
        static::saving(function (self $community): void {
            $community->name = preg_replace('/\s+/u', ' ', trim($community->name));
            $community->normalized_name = mb_strtolower($community->name);
        });
    }

    public function baseDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'base_district_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CommunityEnrollment::class);
    }

    public function successCount(?int $periodId): int
    {
        return $this->enrollments()
            ->where('period_id', $periodId)
            ->whereHas('registration', fn ($query) => $query->where('payment_status', 'success'))
            ->count();
    }

    public function progress(?int $periodId): array
    {
        $successCount = $this->successCount($periodId);

        return [
            'success_count' => $successCount,
            'full_mushafs' => intdiv($successCount, 603),
            'remainder' => $successCount % 603,
        ];
    }
}
