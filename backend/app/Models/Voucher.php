<?php

namespace App\Models;

use App\Exceptions\VoucherException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Voucher extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_TERSEDIA = 'tersedia';

    public const STATUS_TERBIT = 'terbit';

    public const STATUS_TERPAKAI = 'terpakai';

    public const STATUS_BATAL = 'batal';

    /**
     * Alfabet kode voucher: huruf besar tanpa I, L, O dan angka tanpa 0, 1
     * agar tidak ambigu saat relawan mengetik ulang dari kertas.
     */
    public const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 6;

    protected $fillable = [
        'code',
        'mitra_id',
        'voucher_order_id',
        'batch_id',
        'price_category_slug',
        'amount',
        'status',
        'used_by_registration_id',
        'used_at',
        'expired_at',
        'created_by',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'used_at' => 'datetime',
            'expired_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Kode acak kriptografis, tidak berurutan, dan dijamin belum dipakai
     * (termasuk voucher yang sudah di-soft-delete).
     */
    public static function generateCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;

        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= $alphabet[random_int(0, $max)];
            }
        } while (self::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    public function isRedeemed(): bool
    {
        return $this->status === self::STATUS_TERPAKAI;
    }

    public function isAvailable(?string $edition = null): bool
    {
        if ($this->status !== self::STATUS_TERSEDIA) {
            return false;
        }

        if ($this->expired_at !== null && ! $this->expired_at->isFuture()) {
            return false;
        }

        return $edition === null
            || $this->price_category_slug === null
            || $this->price_category_slug === $edition;
    }

    public function markAsIssued(?User $mitra = null): void
    {
        $attributes = ['status' => self::STATUS_TERBIT];

        if ($mitra !== null) {
            $attributes['mitra_id'] = $mitra->id;
        }

        $this->update($attributes);
    }

    public function markAsRedeemed(Registration $registration, ?User $user = null): void
    {
        $this->update([
            'status' => self::STATUS_TERPAKAI,
            'used_by_registration_id' => $registration->id,
            'used_at' => now(),
        ]);

        $this->uses()->create([
            'registration_id' => $registration->id,
            'used_by' => $user?->id,
            'used_at' => now(),
        ]);
    }

    /**
     * Buka kembali voucher yang terpakai menjadi tersedia (koreksi admin).
     * Melepas tautan ke pendaftaran dan menghapus riwayat pemakaian voucher
     * ini; pendaftaran yang sudah dibuat tetap tersimpan.
     */
    public function resetRedemption(): void
    {
        if (! $this->isRedeemed()) {
            throw new VoucherException('VOUCHER_NOT_USED', 'Voucher ini belum terpakai.');
        }

        $registration = $this->usedByRegistration;

        $this->uses()->delete();

        $this->update([
            'status' => self::STATUS_TERBIT,
            'used_by_registration_id' => null,
            'used_at' => null,
        ]);

        if ($registration !== null && $registration->voucher_id === $this->id) {
            $registration->update(['voucher_id' => null]);
        }
    }

    public function markAsCancelled(?string $notes = null): void
    {
        if ($this->isRedeemed()) {
            throw new VoucherException('VOUCHER_ALREADY_USED', 'Voucher sudah terpakai dan tidak bisa dibatalkan.');
        }

        $this->update(array_filter([
            'status' => self::STATUS_BATAL,
            'notes' => $notes ?? $this->notes,
        ], fn ($value) => $value !== null));
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }

    public function voucherOrder(): BelongsTo
    {
        return $this->belongsTo(VoucherOrder::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function usedByRegistration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'used_by_registration_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(VoucherUse::class);
    }

    /**
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_TERSEDIA);
    }

    /**
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public function scopeIssued(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_TERBIT);
    }

    /**
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public function scopeRedeemed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_TERPAKAI);
    }

    /**
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_BATAL);
    }

    /**
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNull('expired_at')->orWhere('expired_at', '>', now());
        });
    }
}
