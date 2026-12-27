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
     * Label tampilan status. `terbit` (voucher diserahkan ke Mitra) dan
     * `tersedia` sama-sama "Tersedia" agar teks konsisten di seluruh aplikasi.
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_TERSEDIA, self::STATUS_TERBIT => 'Tersedia',
            self::STATUS_TERPAKAI => 'Terpakai',
            self::STATUS_BATAL => 'Batal',
            default => $status,
        };
    }

    /**
     * Kode acak kriptografis, tidak berurutan, dan dijamin belum dipakai
     * (termasuk voucher yang sudah di-soft-delete). Prefix jenis voucher
     * hanya penanda; jenis yang tersimpan tetap penjaga utama.
     */
    public static function generateCode(?string $prefix = null): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $prefix = $prefix === null ? '' : strtoupper($prefix);

        do {
            $code = $prefix;
            while (strlen($code) < self::CODE_LENGTH) {
                $code .= $alphabet[random_int(0, $max)];
            }
        } while (self::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /**
     * Prefix kode per jenis voucher, diambil dari huruf awal nama kategori.
     * Bila dua kategori berawalan sama, prefix diperpanjang sampai unik
     * (maksimal empat huruf).
     *
     * @return array<string, string>
     */
    public static function codePrefixes(): array
    {
        $categories = PriceCategory::query()
            ->voucherEligible()
            ->orderBy('sort_order')
            ->orderBy('slug')
            ->get(['slug', 'name']);

        $bases = $categories->mapWithKeys(fn (PriceCategory $category): array => [
            $category->slug => self::prefixBase(filled($category->name) ? $category->name : $category->slug),
        ]);

        return $categories->mapWithKeys(function (PriceCategory $category) use ($bases): array {
            $base = $bases[$category->slug];
            $others = $bases->except($category->slug)->values();
            $length = 1;

            while ($length < 4 && $others->contains(
                fn (string $other): bool => str_starts_with($other, substr($base, 0, $length))
            )) {
                $length++;
            }

            return [$category->slug => substr($base, 0, $length)];
        })->all();
    }

    public static function codePrefixFor(string $slug): string
    {
        return self::codePrefixes()[$slug] ?? substr(self::prefixBase($slug), 0, 1);
    }

    private static function prefixBase(string $value): string
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($value)) ?? '';

        return $letters !== '' ? $letters : 'X';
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

        // Voucher lama tanpa jenis diperlakukan sebagai Reguler.
        return $edition === null || ($this->price_category_slug ?? 'reguler') === $edition;
    }

    public function typeLabel(): string
    {
        return $this->priceCategory?->name ?? ucfirst($this->price_category_slug ?? 'reguler');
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

    public function priceCategory(): BelongsTo
    {
        return $this->belongsTo(PriceCategory::class, 'price_category_slug', 'slug');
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
