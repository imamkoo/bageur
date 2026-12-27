<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoucherOrder extends Model
{
    use HasFactory;

    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_LUNAS = 'lunas';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_KEDALUWARSA = 'kedaluwarsa';

    /** Harga nominal satu voucher. Voucher tetap bernilai penuh walau ada cashback. */
    public const UNIT_PRICE = 35000;

    protected $fillable = [
        'order_code',
        'user_id',
        'quantity',
        'unit_price',
        'cashback_per_voucher',
        'total_amount',
        'status',
        'snap_token',
        'snap_token_expires_at',
        'paid_at',
        'expires_at',
        'midtrans_transaction_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'cashback_per_voucher' => 'integer',
            'total_amount' => 'integer',
            'snap_token_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VoucherOrderItem::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_LUNAS;
    }

    public function isPayable(): bool
    {
        return $this->status === self::STATUS_MENUNGGU
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Menunggu bayar tetapi batas bayar sudah lewat. Status di database baru
     * diubah oleh scheduler / saat pesanan diperiksa.
     */
    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_MENUNGGU
            && $this->expires_at !== null
            && ! $this->expires_at->isFuture();
    }

    public function grossAmount(): int
    {
        return $this->items->sum(fn (VoucherOrderItem $item): int => $item->grossSubtotal());
    }

    public function discountAmount(): int
    {
        return $this->items->sum(
            fn (VoucherOrderItem $item): int => $item->quantity * $item->cashback_per_voucher
        );
    }

    /**
     * Jumlah voucher per jenis, mis. ['reguler' => 3, 'vip' => 2].
     *
     * @return array<string, int>
     */
    public function voucherCountByType(): array
    {
        return $this->items->mapWithKeys(fn (VoucherOrderItem $item): array => [
            $item->price_category_slug => $item->quantity,
        ])->all();
    }

    public function midtransOrderId(): string
    {
        return $this->order_code;
    }
}
