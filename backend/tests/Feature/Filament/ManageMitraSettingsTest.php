<?php

use App\Filament\Pages\ManageMitraSettings;
use App\Models\Setting;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

it('fills the settings form with the stored values', function () {
    Setting::put(Setting::KEY_MIN_VOUCHER_QTY, 7);
    Setting::put(Setting::KEY_CASHBACK_PER_VOUCHER, 1500);
    Setting::put(Setting::KEY_MIN_CASHBACK_QTY, 4);

    Livewire::test(ManageMitraSettings::class)
        ->assertOk()
        ->assertFormSet([
            'min_voucher_qty' => 7,
            'cashback_per_voucher' => 1500,
            'min_cashback_qty' => 4,
        ]);
});

it('saves the mitra minimum quantity and cashback', function () {
    Livewire::test(ManageMitraSettings::class)
        ->fillForm([
            'min_voucher_qty' => 3,
            'cashback_per_voucher' => 1000,
            'min_cashback_qty' => 2,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Setting::minVoucherQty())->toBe(3)
        ->and(Setting::cashbackPerVoucher())->toBe(1000)
        ->and(Setting::minCashbackQty())->toBe(2);
});

it('rejects a minimum quantity below one', function () {
    Livewire::test(ManageMitraSettings::class)
        ->fillForm([
            'min_voucher_qty' => 0,
            'cashback_per_voucher' => 1000,
            'min_cashback_qty' => 5,
        ])
        ->call('save')
        ->assertHasFormErrors(['min_voucher_qty']);

    expect(Setting::minVoucherQty())->toBe(Setting::DEFAULT_MIN_VOUCHER_QTY);
});

it('rejects a cashback minimum below one', function () {
    Livewire::test(ManageMitraSettings::class)
        ->fillForm([
            'min_voucher_qty' => 5,
            'cashback_per_voucher' => 1000,
            'min_cashback_qty' => 0,
        ])
        ->call('save')
        ->assertHasFormErrors(['min_cashback_qty']);

    expect(Setting::minCashbackQty())->toBe(Setting::DEFAULT_MIN_CASHBACK_QTY);
});
