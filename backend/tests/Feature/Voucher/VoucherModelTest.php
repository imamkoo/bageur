<?php

use App\Exceptions\VoucherException;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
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

it('resets a redeemed voucher back to available and detaches its registration link', function () {
    $mitra = User::factory()->mitra()->create();
    $district = District::query()->create(['name' => 'District Reset', 'code' => 'reset']);
    $voucher = Voucher::factory()->redeemed()->create(['mitra_id' => $mitra->id]);
    $registration = Registration::query()->create([
        'name' => 'Peserta Reset',
        'phone_number' => '6281200000999',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Reset',
        'total_payment' => 35000,
        'voucher_id' => $voucher->id,
    ]);
    $voucher->update(['used_by_registration_id' => $registration->id]);
    $voucher->uses()->create(['registration_id' => $registration->id, 'used_at' => now()]);

    $voucher->resetRedemption();

    $fresh = $voucher->fresh();
    expect($fresh->status)->toBe(Voucher::STATUS_TERBIT)
        ->and($fresh->used_at)->toBeNull()
        ->and($fresh->used_by_registration_id)->toBeNull()
        ->and($fresh->uses()->count())->toBe(0)
        ->and($registration->fresh()->voucher_id)->toBeNull()
        ->and($registration->fresh()->id)->toBe($registration->id);
});

it('restores a mitra voucher via the voucher:reset command', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Farzain']);
    $voucher = Voucher::factory()->redeemed()->create(['mitra_id' => $mitra->id]);

    $this->artisan('voucher:reset', ['--mitra' => 'Farzain', '--dry-run' => true])
        ->expectsOutputToContain('Dry run: 1 voucher terpakai')
        ->assertSuccessful();

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);

    $this->artisan('voucher:reset', ['--mitra' => 'Farzain'])
        ->expectsOutputToContain('dikembalikan menjadi tersedia')
        ->assertSuccessful();

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERBIT);
});

it('refuses to reset a voucher that is not redeemed', function () {
    $voucher = Voucher::factory()->available()->create();

    expect(fn () => $voucher->resetRedemption())
        ->toThrow(VoucherException::class, 'Voucher ini belum terpakai.');
});

it('refuses to cancel a redeemed voucher', function () {
    $voucher = Voucher::factory()->redeemed()->create();

    expect(fn () => $voucher->markAsCancelled())
        ->toThrow(VoucherException::class, 'Voucher sudah terpakai dan tidak bisa dibatalkan.');

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});
