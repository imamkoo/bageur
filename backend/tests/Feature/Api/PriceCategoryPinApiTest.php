<?php

use App\Models\PriceCategory;

it('exposes requires_pin but never the access pin', function () {
    PriceCategory::query()->where('slug', 'uji_coba')->firstOrFail()->update([
        'access_pin' => 'rahasia123',
    ]);

    $data = $this->getJson('/api/price-categories')
        ->assertSuccessful()
        ->json('data');

    $trial = collect($data)->firstWhere('slug', 'uji_coba');
    $reguler = collect($data)->firstWhere('slug', 'reguler');

    expect($trial)->toHaveKey('requires_pin')
        ->and($trial['requires_pin'])->toBeTrue()
        ->and($trial)->not->toHaveKey('access_pin')
        ->and($reguler['requires_pin'])->toBeFalse()
        ->and(json_encode($data))->not->toContain('rahasia123');
});
