<?php

namespace Database\Factories;

use App\Models\PriceCategory;
use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoucherOrderItem>
 */
class VoucherOrderItemFactory extends Factory
{
    protected $model = VoucherOrderItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'voucher_order_id' => VoucherOrder::factory(),
            'price_category_slug' => 'reguler',
            'quantity' => 5,
            'unit_price' => (int) (PriceCategory::query()->where('slug', 'reguler')->value('amount') ?? 35000),
            'cashback_per_voucher' => 0,
        ];
    }
}
