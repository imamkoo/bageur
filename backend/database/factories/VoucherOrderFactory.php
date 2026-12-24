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

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VoucherOrder::STATUS_LUNAS,
            'paid_at' => now(),
        ]);
    }
}
