<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Voucher::generateCode(),
            'price_category_slug' => 'reguler',
            'status' => Voucher::STATUS_TERSEDIA,
            'amount' => 35000,
            'expired_at' => now()->addMonth(),
        ];
    }

    public function available(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Voucher::STATUS_TERSEDIA,
            'expired_at' => now()->addMonth(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expired_at' => now()->subDay(),
        ]);
    }

    public function redeemed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Voucher::STATUS_TERPAKAI,
            'used_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Voucher::STATUS_BATAL,
        ]);
    }
}
