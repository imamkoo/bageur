<?php

use App\Models\PriceCategory;

it('hashes the access pin and verifies it', function () {
    $category = PriceCategory::query()->create([
        'slug' => 'pin_test',
        'name' => 'PIN Test',
        'amount' => 1000,
        'is_active' => true,
        'sort_order' => 99,
    ]);

    $category->update(['access_pin' => 'rahasia123']);

    $fresh = $category->fresh();

    expect($fresh->access_pin)->not->toBe('rahasia123')
        ->and($fresh->verifyPin('rahasia123'))->toBeTrue()
        ->and($fresh->verifyPin('salah'))->toBeFalse();
});

it('reports whether a pin is configured', function () {
    $category = PriceCategory::query()->create([
        'slug' => 'pin_test_2',
        'name' => 'PIN Test 2',
        'amount' => 1000,
        'is_active' => true,
        'sort_order' => 99,
    ]);

    expect($category->pinIsConfigured())->toBeFalse();

    $category->update(['access_pin' => 'rahasia123']);

    expect($category->fresh()->pinIsConfigured())->toBeTrue();
});

it('seeds the uji coba category with a separate pin requirement', function () {
    $category = PriceCategory::query()->where('slug', 'uji_coba')->first();

    expect($category)->not->toBeNull()
        ->and($category->name)->toBe('Mushaf Uji Coba')
        ->and($category->amount)->toBe(35000)
        ->and($category->requires_pin)->toBeTrue()
        ->and($category->access_pin)->toBeNull()
        ->and($category->is_active)->toBeTrue();
});
