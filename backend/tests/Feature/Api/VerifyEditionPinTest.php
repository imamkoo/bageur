<?php

use App\Models\PriceCategory;

it('verifies the pin for a protected edition', function () {
    PriceCategory::query()->where('slug', 'uji_coba')->firstOrFail()->update([
        'access_pin' => 'PIN123',
    ]);

    $this->postJson('/api/price-categories/uji_coba/verify-pin', ['pin' => 'PIN123'])
        ->assertSuccessful()
        ->assertJson(['success' => true, 'data' => null]);

    $this->postJson('/api/price-categories/uji_coba/verify-pin', ['pin' => 'SALAH'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.pin.0', 'PIN salah.');
});

it('rejects verification while no pin is configured', function () {
    $this->postJson('/api/price-categories/uji_coba/verify-pin', ['pin' => 'apa saja'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.pin.0', 'PIN belum diatur panitia.');
});

it('does not require a pin for an unprotected edition', function () {
    $this->postJson('/api/price-categories/reguler/verify-pin')
        ->assertSuccessful()
        ->assertJson(['success' => true, 'data' => null]);
});

it('returns not found for an unknown edition', function () {
    $this->postJson('/api/price-categories/tidak_ada/verify-pin', ['pin' => 'x'])
        ->assertNotFound();
});
