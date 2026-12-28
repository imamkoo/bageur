<?php

use App\Filament\Exports\RegistrationExporter;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Filament\Resources\Registrations\Pages\ViewRegistration;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function adminVoucherRegistration(Voucher $voucher): Registration
{
    $suffix = (string) random_int(100000, 999999);

    return Registration::query()->create([
        'name' => 'Peserta Voucher Admin',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'edition' => 'reguler',
        'education_level' => 'SMA',
        'school_name' => 'SMAN Admin',
        'registration_code' => 'ADM-VCH-'.$suffix,
        'total_payment' => 35000,
        'payment_status' => 'pending',
        'voucher_id' => $voucher->id,
    ]);
}

it('shows the voucher code and mitra in the registrations table', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Mitra Voucher Admin']);
    $voucher = Voucher::factory()->create(['mitra_id' => $mitra->id]);
    $registration = adminVoucherRegistration($voucher);

    Livewire::test(ListRegistrations::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$registration])
        ->assertTableColumnStateSet('voucher.code', $voucher->code, $registration)
        ->assertTableColumnStateSet('voucher.mitra.name', $mitra->name, $registration);
});

it('shows the voucher detail and use history on the registration page', function () {
    $mitra = User::factory()->mitra()->create(['name' => 'Mitra Riwayat Voucher']);
    $voucher = Voucher::factory()->create(['mitra_id' => $mitra->id]);
    $registration = adminVoucherRegistration($voucher);

    $voucher->markAsRedeemed($registration);

    Livewire::test(ViewRegistration::class, ['record' => $registration->getRouteKey()])
        ->assertOk()
        ->assertSee($voucher->code)
        ->assertSee('Reguler')
        ->assertSee($mitra->name)
        ->assertSee('Riwayat Pemakaian Voucher');
});

it('shows the registration code of the voucher user in the vouchers table', function () {
    $voucher = Voucher::factory()->create();
    $registration = adminVoucherRegistration($voucher);
    $voucher->update([
        'status' => Voucher::STATUS_TERPAKAI,
        'used_by_registration_id' => $registration->id,
        'used_at' => now(),
    ]);

    Livewire::test(ListVouchers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$voucher])
        ->assertTableColumnStateSet('usedByRegistration.registration_code', $registration->registration_code, $voucher);
});

it('filters both available voucher statuses with one Tersedia option', function () {
    $available = Voucher::factory()->create(['status' => Voucher::STATUS_TERSEDIA]);
    $issued = Voucher::factory()->create(['status' => Voucher::STATUS_TERBIT]);
    $used = Voucher::factory()->redeemed()->create();

    Livewire::test(ListVouchers::class)
        ->filterTable('status', 'available')
        ->assertCanSeeTableRecords([$available, $issued])
        ->assertCanNotSeeTableRecords([$used]);
});

it('exports the voucher code with registrations', function () {
    $names = collect(RegistrationExporter::getColumns())
        ->map(fn ($column): string => (string) $column->getName())
        ->all();

    expect($names)->toContain('voucher.code');
});
