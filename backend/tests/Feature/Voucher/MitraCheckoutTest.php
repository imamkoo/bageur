<?php

use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherOrder;
use Illuminate\Support\Facades\Hash;

it('creates a mitra account and voucher order at checkout', function () {
    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.quantity', 5)
        ->assertJsonPath('data.created_user', true)
        ->assertJsonPath('data.total_amount', 5 * (VoucherOrder::UNIT_PRICE - Setting::DEFAULT_CASHBACK_PER_VOUCHER));

    $mitra = User::query()->where('phone_number', '6281200000099')->firstOrFail();

    expect($mitra->role)->toBe('mitra')
        ->and(Hash::check('4321', $mitra->pin_hash))->toBeTrue();

    $this->assertDatabaseHas('voucher_orders', [
        'user_id' => $mitra->id,
        'quantity' => 5,
        'total_amount' => 5 * (VoucherOrder::UNIT_PRICE - Setting::DEFAULT_CASHBACK_PER_VOUCHER),
        'status' => VoucherOrder::STATUS_MENUNGGU,
    ]);

    $this->postJson('/api/mitra/login', [
        'phone' => '081200000099',
        'pin' => '4321',
    ])->assertOk()->assertJsonPath('data.name', 'Mitra Baru');
});

it('rejects a first purchase below the mitra minimum', function () {
    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY - 1,
    ])->assertStatus(422)->assertJsonValidationErrors('quantity');

    expect(User::query()->where('phone_number', '6281200000099')->exists())->toBeFalse();
});

it('rejects a purchase below the mitra minimum for an existing account', function () {
    $mitra = User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => Setting::minVoucherQty() - 1,
    ])->assertStatus(422)->assertJsonValidationErrors('quantity');

    expect(VoucherOrder::query()->where('user_id', $mitra->id)->exists())->toBeFalse();
});

it('applies the configured minimum to existing accounts', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 7);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 6,
    ])->assertStatus(422)->assertJsonValidationErrors('quantity');

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 7,
    ])->assertCreated()->assertJsonPath('data.quantity', 7);
});

it('exposes the mitra settings for the checkout form', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 6);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 1500);
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 4);

    $this->getJson('/api/mitra/settings')
        ->assertOk()
        ->assertJsonPath('data.min_voucher_qty', 6)
        ->assertJsonPath('data.cashback_per_voucher', 1500)
        ->assertJsonPath('data.min_cashback_qty', 4);
});

it('rejects checkout with a wrong pin for an existing account', function () {
    User::factory()->mitra()->create(['phone_number' => '6281200000099']);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '0000',
        'quantity' => Setting::DEFAULT_MIN_VOUCHER_QTY,
    ])->assertStatus(401);
});

it('uses the configured minimum and cashback for new orders', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 3);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 1000);
    Setting::put('mitra.min_cashback_qty', 3);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Baru',
        'phone' => '081200000098',
        'pin' => '4321',
        'quantity' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.total_amount', 3 * (VoucherOrder::UNIT_PRICE - 1000));
});

it('gives no cashback below the cashback minimum', function () {
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 6);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.cashback_per_voucher', 0)
        ->assertJsonPath('data.total_amount', 5 * VoucherOrder::UNIT_PRICE);

    $this->assertDatabaseHas('voucher_orders', [
        'quantity' => 5,
        'cashback_per_voucher' => 0,
        'total_amount' => 5 * VoucherOrder::UNIT_PRICE,
    ]);
});

it('gives cashback from the configured cashback minimum', function () {
    Setting::put('mitra.min_cashback_qty', 5);

    User::factory()->mitra()->create([
        'phone_number' => '6281200000099',
        'pin_hash' => '4321',
    ]);

    $this->postJson('/api/mitra/voucher-orders', [
        'name' => 'Mitra Lama',
        'phone' => '081200000099',
        'pin' => '4321',
        'quantity' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.cashback_per_voucher', Setting::DEFAULT_CASHBACK_PER_VOUCHER)
        ->assertJsonPath('data.total_amount', 5 * (VoucherOrder::UNIT_PRICE - Setting::DEFAULT_CASHBACK_PER_VOUCHER));
});
