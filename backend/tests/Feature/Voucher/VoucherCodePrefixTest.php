<?php

use App\Models\PriceCategory;
use App\Models\Voucher;

it('builds a prefix for every active non-pin category', function () {
    $categories = PriceCategory::query()->voucherEligible()->get();
    $prefixes = Voucher::codePrefixes();

    expect(array_keys($prefixes))->toEqualCanonicalizing($categories->pluck('slug')->all());
    collect($prefixes)->each(fn (string $prefix) => expect($prefix)->toMatch('/^[A-Z]{1,4}$/'));
});

it('generates a six character code that starts with the type prefix', function () {
    $code = Voucher::generateCode('V');

    expect($code)->toStartWith('V')->toHaveLength(Voucher::CODE_LENGTH);
});

it('extends the prefix when two categories share the first letter', function () {
    PriceCategory::query()->create([
        'slug' => 'vokal',
        'name' => 'Vokal',
        'amount' => 10000,
        'is_active' => true,
        'requires_pin' => false,
        'sort_order' => 99,
    ]);

    $prefixes = Voucher::codePrefixes();

    expect($prefixes['vip'])->toBe('VI')
        ->and($prefixes['vokal'])->toBe('VO');
});
