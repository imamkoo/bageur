<?php

namespace Database\Factories;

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
        $quantity = fake()->numberBetween(5, 10);
        $unitPrice = VoucherOrder::UNIT_PRICE;
        $cashback = Setting::DEFAULT_CASHBACK_PER_VOUCHER;

        return [
            'order_code' => 'TEST-VCH-'.Str::upper(Str::random(8)),
            'user_id' => User::factory()->mitra(),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'cashback_per_voucher' => $cashback,
            'total_amount' => $quantity * ($unitPrice - $cashback),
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

            $order->items()->create([
                'price_category_slug' => 'reguler',
                'quantity' => $order->quantity,
                'unit_price' => $order->unit_price,
                'cashback_per_voucher' => $order->cashback_per_voucher ?? 0,
            ]);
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
