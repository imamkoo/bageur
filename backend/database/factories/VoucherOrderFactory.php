<?php

namespace Database\Factories;

use App\Models\PriceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<VoucherOrder>
 */
class VoucherOrderFactory extends Factory
{
    protected $model = VoucherOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_code' => 'TEST-VCH-'.Str::upper(Str::random(8)),
            'user_id' => User::factory()->mitra(),
            'quantity' => fake()->numberBetween(5, 10),
            'total_amount' => 0,
            'status' => VoucherOrder::STATUS_MENUNGGU,
            'expires_at' => now()->addHour(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (VoucherOrder $order): void {
            if ($order->items()->exists()) {
                return;
            }

            $price = (int) (PriceCategory::query()->where('slug', 'reguler')->value('amount') ?? 35000);
            $cashback = max(0, min(Setting::DEFAULT_CASHBACK_PER_VOUCHER, $price - 1));

            $order->items()->create([
                'price_category_slug' => 'reguler',
                'quantity' => $order->quantity,
                'unit_price' => $price,
                'cashback_per_voucher' => $cashback,
            ]);

            $order->update(['total_amount' => $order->quantity * ($price - $cashback)]);
        });
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VoucherOrder::STATUS_LUNAS,
            'paid_at' => now(),
        ]);
    }
}
