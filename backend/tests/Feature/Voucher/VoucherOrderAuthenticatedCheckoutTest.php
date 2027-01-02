<?php

use App\Models\PriceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use Laravel\Sanctum\Sanctum;

it('creates a voucher order from the authenticated mitra session without asking for name phone or pin', function () {
    $mitra = User::factory()->mitra()->create(['phone_number' => '6281200000999']);
    $reguler = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');

    Sanctum::actingAs($mitra, ['mitra']);

    $this->postJson('/api/mitra/voucher-orders/authenticated', [
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY],
        ],
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.created_user', false)
        ->assertJsonPath('data.status', VoucherOrder::STATUS_MENUNGGU)
        ->assertJsonPath('data.items.0.price_category_slug', 'reguler')
        ->assertJsonPath('data.items.0.unit_price', $reguler);

    $order = VoucherOrder::query()->latest('id')->firstOrFail();

    expect($order->user_id)->toBe($mitra->id)
        ->and($order->quantity)->toBe(Setting::DEFAULT_MIN_VOUCHER_QTY)
        ->and($order->total_amount)->toBe(
            Setting::DEFAULT_MIN_VOUCHER_QTY * ($reguler - Setting::DEFAULT_CASHBACK_PER_VOUCHER),
        );
});

it('rejects an authenticated participant who is not a mitra', function () {
    $participant = User::factory()->create(['role' => 'peserta']);

    Sanctum::actingAs($participant, ['peserta']);

    $this->postJson('/api/mitra/voucher-orders/authenticated', [
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY],
        ],
    ])->assertForbidden();

    expect(VoucherOrder::query()->where('user_id', $participant->id)->exists())->toBeFalse();
});

it('requires a bearer session for authenticated checkout', function () {
    $this->postJson('/api/mitra/voucher-orders/authenticated', [
        'items' => [
            ['price_category_slug' => 'reguler', 'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY],
        ],
    ])->assertUnauthorized();
});

it('returns voucher metadata after payment for order display and printing', function () {
    $mitra = User::factory()->mitra()->create();
    $order = VoucherOrder::factory()->paid()->create([
        'user_id' => $mitra->id,
        'quantity' => 1,
    ]);

    $voucher = Voucher::factory()->create([
        'mitra_id' => $mitra->id,
        'voucher_order_id' => $order->id,
        'price_category_slug' => 'reguler',
        'expired_at' => now()->addYear(),
    ]);

    $this->getJson("/api/mitra/voucher-orders/{$order->order_code}")
        ->assertOk()
        ->assertJsonPath('data.vouchers.0.code', $voucher->code)
        ->assertJsonPath('data.vouchers.0.status', $voucher->status)
        ->assertJsonPath('data.vouchers.0.price_category_slug', 'reguler')
        ->assertJsonStructure([
            'data' => [
                'vouchers' => [
                    ['code', 'status', 'price_category_slug', 'price_category_name', 'expired_at', 'used_at', 'payment'],
                ],
            ],
        ]);
});
