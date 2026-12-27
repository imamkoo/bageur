<?php

use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Widgets\VoucherCashflowWidget;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::fake();
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function cashflowMitra(string $phone): User
{
    return User::factory()->create([
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($phone),
        'pin_hash' => '123456',
    ]);
}

function cashflowDistrict(string $suffix): District
{
    return District::query()->create([
        'name' => 'District '.$suffix,
        'code' => $suffix,
    ]);
}

it('returns all mitra vouchers beyond fifty', function () {
    $mitra = cashflowMitra('6281200000061');

    Voucher::factory()->count(60)->create(['mitra_id' => $mitra->id]);

    $this->postJson('/api/mitra/my-vouchers', [
        'phone' => '6281200000061',
        'pin' => '123456',
    ])->assertOk()->assertJsonCount(60, 'data');
});

it('shows the Universitas institution type instead of the legacy label', function () {
    $district = cashflowDistrict('univ');

    Registration::query()->create([
        'name' => 'Peserta Universitas',
        'phone_number' => '6281200000071',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UNIVERSITAS',
        'school_name' => 'Universitas Test',
        'total_payment' => 35000,
    ]);

    Livewire::test(ListRegistrations::class)->assertSee('Universitas');
});

it('accepts a voucher quantity above five hundred', function () {
    Livewire::test(CreateVoucher::class)
        ->fillForm(['quantity' => 1000, 'price_category_slug' => 'reguler'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Voucher::query()->count())->toBe(1000);
});

it('uses the Jakarta timezone for the application', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta');
});

it('totals the expected cash from redeemed vouchers', function () {
    $district = cashflowDistrict('cash');

    foreach ([[35000], [40000]] as [$amount]) {
        $voucher = Voucher::factory()->redeemed()->create();
        $registration = Registration::query()->create([
            'name' => 'Peserta Cash '.$amount,
            'phone_number' => '62812'.random_int(10000000, 99999999),
            'edition' => 'reguler',
            'district_id' => $district->id,
            'education_level' => 'SMA',
            'school_name' => 'SMAN Cash',
            'total_payment' => $amount,
        ]);
        $registration->forceFill(['total_payment' => $amount, 'payment_status' => 'success'])->save();
        $voucher->forceFill(['used_by_registration_id' => $registration->id])->save();
    }

    Livewire::test(VoucherCashflowWidget::class)
        ->assertSee('75.000');
});

it('shifts legacy datetimes by seven hours to WIB', function () {
    $district = cashflowDistrict('mig');
    $registration = Registration::query()->create([
        'name' => 'Peserta Migrasi',
        'phone_number' => '6281200000091',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Migrasi',
        'total_payment' => 35000,
    ]);
    $registration->forceFill(['created_at' => '2026-12-23 04:23:00'])->save();

    $migration = require database_path('migrations/2026_12_23_000000_shift_legacy_datetimes_to_wib.php');
    $migration->up();

    expect($registration->fresh()->created_at->format('H:i'))->toBe('11:23');
});

it('shows the participant who used each voucher', function () {
    $district = cashflowDistrict('usedby');
    $registration = Registration::query()->create([
        'name' => 'Peserta Dipakai',
        'phone_number' => '6281200000081',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Dipakai',
        'total_payment' => 35000,
    ]);

    $voucher = Voucher::factory()->redeemed()->create();
    $voucher->forceFill(['used_by_registration_id' => $registration->id])->save();

    Livewire::test(ListVouchers::class)->assertSee('Peserta Dipakai');
});
