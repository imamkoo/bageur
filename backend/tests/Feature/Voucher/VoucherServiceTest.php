<?php

use App\Exceptions\VoucherException;
use App\Models\District;
use App\Models\PriceCategory;
use App\Models\Registration;
use App\Models\Voucher;
use App\Models\VoucherUse;
use App\Services\Voucher\VoucherService;

function voucherTestDistrict(): District
{
    $suffix = (string) random_int(100000, 999999);

    return District::query()->create([
        'name' => 'Voucher District '.$suffix,
        'code' => $suffix,
    ]);
}

function voucherTestRegistration(): Registration
{
    test()->postJson('/api/register', [
        'district_id' => voucherTestDistrict()->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta Voucher',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'school_name' => 'SMAN Voucher',
    ])->assertCreated();

    return Registration::query()->latest('id')->firstOrFail();
}

it('rejects an expired voucher even at the exact boundary', function () {
    $voucher = Voucher::factory()->create(['expired_at' => now()]);

    expect(fn () => app(VoucherService::class)->validateVoucher($voucher->code))
        ->toThrow(VoucherException::class, 'Voucher sudah kedaluwarsa');
});

it('rejects an unknown code', function () {
    expect(fn () => app(VoucherService::class)->validateVoucher('ZZZZZZ'))
        ->toThrow(VoucherException::class);
});

it('rejects a voucher whose amount is below the edition price', function () {
    PriceCategory::query()->where('slug', 'reguler')->update(['amount' => 50000]);
    $voucher = Voucher::factory()->create(['amount' => 35000]);

    expect(fn () => app(VoucherService::class)->validateVoucher($voucher->code, 'reguler'))
        ->toThrow(VoucherException::class);
});

it('redeems a voucher once and records the audit trail', function () {
    $voucher = Voucher::factory()->create();
    $registration = voucherTestRegistration();

    app(VoucherService::class)->redeemVoucher($voucher->code, $registration);

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI)
        ->and($voucher->fresh()->used_by_registration_id)->toBe($registration->id)
        ->and(VoucherUse::query()->where('voucher_id', $voucher->id)->count())->toBe(1);

    expect(fn () => app(VoucherService::class)->redeemVoucher($voucher->code, voucherTestRegistration()))
        ->toThrow(VoucherException::class, 'Voucher sudah digunakan');
});
