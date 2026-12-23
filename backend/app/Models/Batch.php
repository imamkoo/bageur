<?php

namespace App\Models;

use App\Models\Concerns\ResolvesSafeRouteBinding;
use App\Support\RegistrationIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class Batch extends Model
{
    use HasFactory, ResolvesSafeRouteBinding, SoftDeletes;

    /** Awalan nama batch global Mushaf Uji Coba. */
    public const TRIAL_PREFIX = 'Mushaf Uji Coba';

    /** Awalan nama batch global VIP. */
    public const VIP_PREFIX = 'Mushaf VIP';

    protected string $routeSlugColumn = 'slug';

    protected $fillable = [
        'allocation_group_id', 'community_period_id', 'district_id', 'name', 'slug', 'batch_number',
        'education_level', 'institution_type', 'max_capacity', 'is_full',
    ];

    protected function casts(): array
    {
        return [
            'district_id' => 'integer',
            'max_capacity' => 'integer',
            'is_full' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $batch): void {
            if ($batch->isDirty('max_capacity')) {
                Validator::make(
                    ['max_capacity' => $batch->getAttributes()['max_capacity']],
                    ['max_capacity' => ['required', 'integer', 'between:1,603']],
                )->validate();
            }

            if (blank($batch->district_id)) {
                $batch->education_level = null;
                $batch->institution_type = null;

                return;
            }

            if (filled($batch->institution_type) && $batch->institution_type !== 'SEKOLAH') {
                $batch->education_level = 'UMUM';
            }
        });
    }

    public function scopeWithActiveRegistrationsCount(Builder $query): Builder
    {
        $batchTable = $query->getModel()->getTable();
        $subquery = $this->getActiveRegistrationsCountSubquery($query);

        if ($query->getQuery()->columns === null) {
            $query->select($batchTable.'.*');
        }

        return $query->selectRaw("({$subquery}) as registrations_count");
    }

    public function scopeWhereFullByOccupancy(Builder $query, bool $isFull = true): Builder
    {
        $batchTable = $query->getModel()->getTable();
        $operator = $isFull ? '>=' : '<';

        return $query->whereRaw(
            $this->getActiveRegistrationsCountSubquery($query)." {$operator} {$batchTable}.max_capacity"
        );
    }

    public function scopeWhereOccupancyBetween(
        Builder $query,
        ?float $minRatio = null,
        ?float $maxRatio = null,
    ): Builder {
        $batchTable = $query->getModel()->getTable();
        $activeRegistrationsCount = $this->getActiveRegistrationsCountSubquery($query);

        $query->where("{$batchTable}.max_capacity", '>', 0);

        if ($minRatio !== null) {
            $query->whereRaw("{$activeRegistrationsCount} >= {$batchTable}.max_capacity * ?", [$minRatio]);
        }

        if ($maxRatio !== null) {
            $query->whereRaw("{$activeRegistrationsCount} < {$batchTable}.max_capacity * ?", [$maxRatio]);
        }

        return $query;
    }

    public function scopeWhereUmum(Builder $query): Builder
    {
        return $query->where('education_level', 'UMUM');
    }

    public function scopeWhereNonUmum(Builder $query): Builder
    {
        return $query
            ->whereNotNull('education_level')
            ->where('education_level', '!=', 'UMUM');
    }

    public function scopeWhereGlobalOrNull(Builder $query): Builder
    {
        return $query->whereNull('education_level');
    }

    public function scopeOrderByOccupancy(Builder $query, string $direction = 'desc'): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return $query->orderByRaw($this->getOccupancyRatioExpression($query)." {$direction}");
    }

    public function activeRegistrationsCount(): int
    {
        $row = $this->newQuery()
            ->whereKey($this->getKey())
            ->selectRaw('('.$this->getActiveRegistrationsCountSubquery($this->newQuery()).') as active_count')
            ->toBase()
            ->first();

        return (int) ($row->active_count ?? 0);
    }

    public function occupancyRatio(?int $registrationsCount = null): float
    {
        if ($this->max_capacity <= 0) {
            return 0.0;
        }

        $registrationsCount ??= $this->registrations_count !== null
            ? (int) $this->registrations_count
            : $this->activeRegistrationsCount();

        return $registrationsCount / $this->max_capacity;
    }

    public function fillPercentage(?int $registrationsCount = null): int
    {
        return (int) min(100, round($this->occupancyRatio($registrationsCount) * 100));
    }

    public function isFullByOccupancy(?int $registrationsCount = null): bool
    {
        $registrationsCount ??= $this->registrations_count !== null
            ? (int) $this->registrations_count
            : $this->activeRegistrationsCount();

        return $registrationsCount >= $this->max_capacity;
    }

    public function syncFullness(?int $registrationsCount = null): bool
    {
        $isFull = $this->isFullByOccupancy($registrationsCount);

        if ($this->is_full !== $isFull) {
            $this->forceFill(['is_full' => $isFull])->saveQuietly();
        }

        $this->is_full = $isFull;

        return $isFull;
    }

    public function setNameAttribute($value)
    {
        $this->attributes['name'] = $value;
        $this->attributes['slug'] = Str::slug($value);
    }

    public function allocationGroup(): BelongsTo
    {
        return $this->belongsTo(AllocationGroup::class);
    }

    public function communityPeriod(): BelongsTo
    {
        return $this->belongsTo(CommunityPeriod::class, 'community_period_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function isVipGlobal(): bool
    {
        return $this->district_id === null && str_starts_with((string) $this->name, self::VIP_PREFIX);
    }

    public function isTrialGlobal(): bool
    {
        return $this->district_id === null && str_starts_with((string) $this->name, self::TRIAL_PREFIX);
    }

    /**
     * Label batch global untuk dashboard. Batch lintas kecamatan lama tanpa
     * awalan khusus tetap dianggap VIP Global agar tampilan lama tidak berubah.
     */
    public function globalLabel(): ?string
    {
        if ($this->district_id !== null) {
            return null;
        }

        return $this->isTrialGlobal() ? 'Uji Coba Global' : 'VIP Global';
    }

    /**
     * @param  Builder<Batch>  $query
     * @return Builder<Batch>
     */
    public function scopeVipGlobal(Builder $query): Builder
    {
        return $query->whereNull('district_id')->where('name', 'like', self::VIP_PREFIX.'%');
    }

    /**
     * @param  Builder<Batch>  $query
     * @return Builder<Batch>
     */
    public function scopeTrialGlobal(Builder $query): Builder
    {
        return $query->whereNull('district_id')->where('name', 'like', self::TRIAL_PREFIX.'%');
    }

    public function getActiveRegistrationsCountSubquery(Builder $query): string
    {
        $batchTable = $query->getModel()->getTable();
        $registrationTable = (new Registration)->getTable();
        $holdingStatuses = self::holdingPaymentStatusesSql();
        $cutoff = self::occupancyCutoffSql('pr_rg');
        $legacyCutoff = self::occupancyCutoffSql('rg');

        // Kursi aktif: reservasi yang masih memegang active_slot milik pendaftaran
        // yang masih memblokir (pending yang belum lewat tenggat, lunas, atau
        // perlu tinjauan), ditambah baris lama tanpa reservasi dengan status
        // yang sama. Pendaftaran batal, gagal, atau kedaluwarsa tidak dihitung.
        return "(select count(*) from page_reservations pr left join {$registrationTable} pr_rg on pr_rg.id = pr.registration_id where pr.batch_id = {$batchTable}.id and pr.active_slot is not null and pr.status in ('held', 'paid') and (pr.registration_id is null or (pr_rg.deleted_at is null and pr_rg.payment_status in ({$holdingStatuses}) and (pr_rg.payment_status != 'pending' or {$cutoff})))) + (select count(*) from {$registrationTable} rg where rg.batch_id = {$batchTable}.id and rg.deleted_at is null and rg.payment_status in ({$holdingStatuses}) and (rg.payment_status != 'pending' or {$legacyCutoff}) and not exists (select 1 from page_reservations pr2 where pr2.registration_id = rg.id))";
    }

    /**
     * Status pembayaran yang masih memegang kursi.
     *
     * @return list<string>
     */
    public static function holdingPaymentStatuses(): array
    {
        return RegistrationIdentity::BLOCKING_STATUSES;
    }

    public static function holdingPaymentStatusesSql(): string
    {
        return implode(', ', array_map(
            fn (string $status): string => "'".str_replace("'", "''", $status)."'",
            self::holdingPaymentStatuses(),
        ));
    }

    /**
     * Predikat SQL "pending masih dalam jendela bayar" (belum lewat tenggat).
     */
    private static function occupancyCutoffSql(string $alias): string
    {
        $minutes = Registration::paymentWindowMinutes();
        $cutoff = now()->subMinutes($minutes)->format('Y-m-d H:i:s');

        return "({$alias}.payment_expires_at > '{$cutoff}' or ({$alias}.payment_expires_at is null and {$alias}.created_at > '{$cutoff}'))";
    }

    protected function getOccupancyRatioExpression(Builder $query): string
    {
        $batchTable = $query->getModel()->getTable();

        return 'coalesce((1.0 * '.$this->getActiveRegistrationsCountSubquery($query).") / nullif({$batchTable}.max_capacity, 0), 0)";
    }
}
