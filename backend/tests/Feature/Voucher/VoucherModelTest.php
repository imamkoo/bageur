<?php

use App\Models\Voucher;

it('generates a six character code from the unambiguous alphabet', function () {
    $code = Voucher::generateCode();

    expect(strlen($code))->toBe(6)
        ->and($code)->toMatch('/^[A-Z2-9]+$/')
        ->and($code)->not->toMatch('/[ILO01]/');
});

it('generates distinct codes', function () {
    $codes = collect(range(1, 500))->map(fn () => Voucher::generateCode());

    expect($codes->unique())->toHaveCount(500);
});

it('is not available when expired, cancelled or redeemed', function () {
    expect(Voucher::factory()->available()->make()->isAvailable())->toBeTrue()
        ->and(Voucher::factory()->expired()->make()->isAvailable())->toBeFalse()
        ->and(Voucher::factory()->cancelled()->make()->isAvailable())->toBeFalse()
        ->and(Voucher::factory()->redeemed()->make()->isAvailable())->toBeFalse();
});
