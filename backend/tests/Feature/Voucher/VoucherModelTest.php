<?php

use App\Exceptions\VoucherException;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;

it('generates a six character code from the unambiguous alphabet', function () {
    $code = Voucher::generateCode();

    expect(strlen($code))->toBe(6)
        ->and($code)->toMatch('/^[A-Z2-9]+$/')
        ->and($code)->not->toMatch('/[ILO01]/');
});

it('labels terbit and tersedia the same so status text is consistent', function () {
    expect(Voucher::statusLabel(Voucher::STATUS_TERSEDIA))->toBe('Tersedia')
        ->and(Voucher::statusLabel(Voucher::STATUS_TERBIT))->toBe('Tersedia')
        ->and(Voucher::statusLabel(Voucher::STATUS_TERPAKAI))->toBe('Terpakai')
        ->and(Voucher::statusLabel(Voucher::STATUS_BATAL))->toBe('Batal')
        ->and(Voucher::statusLabel('lainnya'))->toBe('lainnya');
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

it('deletes a used voucher and creates one replacement code via voucher:replace-used', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Farzain']);
    $district = District::query()->create(['name' => 'District Reset', 'code' => 'reset']);
    $voucher = Voucher::factory()->redeemed()->create([
        'mitra_id' => $mitra->id,
        'amount' => 35000,
        'expired_at' => now()->addMonth(),
    ]);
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

    $this->artisan('voucher:replace-used', ['--mitra' => 'Farzain', '--dry-run' => true])
        ->expectsOutputToContain('Dry run: 1 voucher terpakai')
        ->assertSuccessful();

    expect(Voucher::withTrashed()->whereKey($voucher->id)->exists())->toBeTrue();

    $this->artisan('voucher:replace-used', ['--mitra' => 'Farzain'])
        ->expectsOutputToContain('dibuat kode baru')
        ->assertSuccessful();

    expect(Voucher::withTrashed()->whereKey($voucher->id)->exists())->toBeFalse()
        ->and(Voucher::where('mitra_id', $mitra->id)->count())->toBe(1)
        ->and(Voucher::where('mitra_id', $mitra->id)->firstOrFail()->status)->toBe(Voucher::STATUS_TERSEDIA)
        ->and(Voucher::where('mitra_id', $mitra->id)->firstOrFail()->code)->not->toBe($voucher->code)
        ->and(Registration::find($registration->id)->voucher_id)->toBeNull();
});

it('refuses to replace several used vouchers at once without --all', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Farzain']);
    Voucher::factory()->redeemed()->count(2)->create(['mitra_id' => $mitra->id]);

    $this->artisan('voucher:replace-used', ['--mitra' => 'Farzain'])
        ->expectsOutputToContain('--all')
        ->assertFailed();

    expect(Voucher::where('mitra_id', $mitra->id)->where('status', Voucher::STATUS_TERPAKAI)->count())->toBe(2)
        ->and(Voucher::where('mitra_id', $mitra->id)->whereIn('status', [Voucher::STATUS_TERSEDIA, Voucher::STATUS_TERBIT])->count())->toBe(0);
});

it('replaces every used voucher only when --all is passed', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Farzain']);
    Voucher::factory()->redeemed()->count(2)->create(['mitra_id' => $mitra->id]);

    $this->artisan('voucher:replace-used', ['--mitra' => 'Farzain', '--all' => true])
        ->expectsOutputToContain('2 voucher Tersedia')
        ->assertSuccessful();

    expect(Voucher::where('mitra_id', $mitra->id)->count())->toBe(2)
        ->and(Voucher::where('mitra_id', $mitra->id)->whereIn('status', [Voucher::STATUS_TERSEDIA, Voucher::STATUS_TERBIT])->count())->toBe(2);
});

it('refuses to cancel a redeemed voucher', function () {
    $voucher = Voucher::factory()->redeemed()->create();

    expect(fn () => $voucher->markAsCancelled())
        ->toThrow(VoucherException::class, 'Voucher sudah terpakai dan tidak bisa dibatalkan.');

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERPAKAI);
});

it('rejects a voucher type for another edition', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);

    expect($voucher->isAvailable('vip'))->toBeTrue()
        ->and($voucher->isAvailable('reguler'))->toBeFalse();
});

it('treats a legacy voucher without type as reguler', function () {
    $voucher = Voucher::factory()->create();
    DB::table('vouchers')->where('id', $voucher->id)->update(['price_category_slug' => null]);

    expect($voucher->fresh()->isAvailable('reguler'))->toBeTrue()
        ->and($voucher->fresh()->isAvailable('vip'))->toBeFalse();
});

it('labels a voucher with its category name', function () {
    $voucher = Voucher::factory()->create(['price_category_slug' => 'vip']);

    expect($voucher->typeLabel())->toBe('VIP');
});
