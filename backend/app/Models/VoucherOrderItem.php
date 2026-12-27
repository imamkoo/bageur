<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'voucher_order_id',
        'price_category_slug',
        'quantity',
        'unit_price',
        'cashback_per_voucher',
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
        ];
    }

    public function voucherOrder(): BelongsTo
    {
        return $this->belongsTo(VoucherOrder::class);
    }

    public function priceCategory(): BelongsTo
    {
        return $this->belongsTo(PriceCategory::class, 'price_category_slug', 'slug');
    }

    public function grossSubtotal(): int
    {
        return $this->quantity * $this->unit_price;
    }

    public function subtotal(): int
    {
        return $this->quantity * ($this->unit_price - $this->cashback_per_voucher);
    }

    public function categoryName(): ?string
    {
        return $this->priceCategory?->name;
    }
}
