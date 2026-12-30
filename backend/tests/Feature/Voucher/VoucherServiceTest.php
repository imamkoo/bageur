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
        'email' => 'peserta@example.com',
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

it('rejects a voucher type for a different participant edition', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);

    expect(fn () => app(VoucherService::class)->validateVoucher($voucher->code, 'reguler'))
        ->toThrow(VoucherException::class, 'Voucher jenis VIP hanya bisa dipakai untuk peserta Reguler.');
});

it('accepts a voucher whose amount differs from the current category price', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'reguler', 'amount' => 1]);

    expect(app(VoucherService::class)->validateVoucher($voucher->code, 'reguler')->is($voucher))->toBeTrue();
});

it('requires a type when creating vouchers', function () {
    expect(fn () => app(VoucherService::class)->createVouchers(['quantity' => 1]))
        ->toThrow(InvalidArgumentException::class, 'Jenis voucher wajib dipilih.');
});

it('creates vouchers with the category type, price, and prefix', function () {
    $price = (int) PriceCategory::query()->where('slug', 'vip')->value('amount');

    $vouchers = app(VoucherService::class)->createVouchers([
        'quantity' => 2,
        'price_category_slug' => 'vip',
    ]);

    expect($vouchers)->toHaveCount(2)
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->price_category_slug === 'vip'))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->amount === $price))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => str_starts_with($voucher->code, Voucher::codePrefixFor('vip'))))->toBeTrue();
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
