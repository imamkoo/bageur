<?php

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
        ->not->toHaveKeys(['used_by_registration_id', 'volunteer_id', 'created_by']);
});
