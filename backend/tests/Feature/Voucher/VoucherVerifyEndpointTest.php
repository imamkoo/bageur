<?php

use App\Models\User;
use App\Models\Voucher;

it('verifies a valid voucher', function () {
    $voucher = Voucher::factory()->create();

    $this->postJson('/api/vouchers/verify', ['code' => $voucher->code])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.code', $voucher->code);
});

it('reports an invalid voucher with a clear message', function () {
    $this->postJson('/api/vouchers/verify', ['code' => 'ZZZZZZ'])
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('does not leak personal data', function () {
    $voucher = Voucher::factory()->create();

    $response = $this->postJson('/api/vouchers/verify', ['code' => $voucher->code]);

    expect($response->json('data'))
        ->not->toHaveKeys(['used_by_registration_id', 'mitra_id', 'created_by']);
});

it('returns the voucher type on verify', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);

    $this->postJson('/api/vouchers/verify', ['code' => $voucher->code])
        ->assertOk()
        ->assertJsonPath('data.price_category_slug', 'vip')
        ->assertJsonPath('data.price_category_name', 'VIP');
});

it('returns the voucher type in the mitra voucher list', function () {
    $mitra = User::factory()->mitra()->create(['pin_hash' => '4321']);
    Voucher::factory()->create(['mitra_id' => $mitra->id, 'price_category_slug' => 'reguler']);

    $this->postJson('/api/mitra/my-vouchers', ['phone' => $mitra->phone_number, 'pin' => '4321'])
        ->assertOk()
        ->assertJsonPath('data.0.price_category_slug', 'reguler')
        ->assertJsonPath('data.0.price_category_name', 'Reguler');
});
