<?php

use App\Filament\Exports\VoucherExporter;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Widgets\VoucherCashflowByMitraWidget;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::fake();
    $this->actingAs(User::factory()->create(['role' => 'admin']));
});

function perMitraDistrict(string $suffix): District
{
    return District::query()->create([
        'name' => 'District '.$suffix,
        'code' => $suffix,
    ]);
}

function perMitraMitra(string $name, string $phone): User
{
    return User::factory()->create([
        'name' => $name,
        'phone_number' => $phone,
        'pin_hash' => '123456',
    ]);
}

it('shows cashflow detail per mitra', function () {
    $district = perMitraDistrict('pv');

    $mitraA = perMitraMitra('Mitra A', '628120000201');
    $mitraB = perMitraMitra('Mitra B', '628120000202');

    // Mitra A: 2 tersedia + 1 terpakai (registration total_payment 35000).
    Voucher::factory()->count(2)->create(['mitra_id' => $mitraA->id]);

    $voucherA = Voucher::factory()->redeemed()->create([
        'mitra_id' => $mitraA->id,
        'amount' => 40000,
    ]);

    $registrationA = Registration::query()->create([
        'name' => 'Peserta PV A',
        'phone_number' => '628120000211',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN PV',
        'total_payment' => 35000,
    ]);

    $voucherA->forceFill(['used_by_registration_id' => $registrationA->id])->save();

    // Mitra B: 1 tersedia.
    Voucher::factory()->create(['mitra_id' => $mitraB->id]);

    Livewire::test(VoucherCashflowByMitraWidget::class)
        ->assertSee('Mitra A')
        ->assertSee('Mitra B')
        ->assertSee('35.000');
});

it('labels vouchers without a mitra as unassigned', function () {
    Voucher::factory()->create(['mitra_id' => null]);

    Livewire::test(VoucherCashflowByMitraWidget::class)
        ->assertSee('Tanpa Mitra');
});

it('renders the printable voucher view with QR codes', function () {
    $voucher = Voucher::factory()->create([
        'code' => 'AB2C3D',
        'amount' => 35000,
        'price_category_slug' => 'reguler',
    ]);

    $html = view('filament.vouchers.print', ['vouchers' => [$voucher]])->render();

    expect($html)
        ->toContain('AB2C3D')
        ->toContain('data-qr="AB2C3D"')
        ->toContain('qrcode-generator')
        // Grid 4 kolom (20 voucher per A4) dan quiet zone QR 4 modul (16px).
        ->toContain('grid-template-columns: repeat(4, 1fr)')
        ->toContain('size: A4 portrait')
        ->toContain('margin: 16')
        ->not->toContain('margin: 2 }');
});

it('offers a print action on each voucher row', function () {
    Voucher::factory()->create();

    Livewire::test(ListVouchers::class)->assertSee('Cetak');
});

it('exports voucher rows including relation columns', function () {
    $district = perMitraDistrict('exp');
    $mitra = perMitraMitra('Mitra Export', '628120000301');

    $registration = Registration::query()->create([
        'name' => 'Peserta Export',
        'phone_number' => '628120000311',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Export',
        'total_payment' => 35000,
    ]);

    $voucher = Voucher::factory()->redeemed()->create([
        'mitra_id' => $mitra->id,
        'amount' => 35000,
    ]);
    $voucher->forceFill(['used_by_registration_id' => $registration->id])->save();

    $row = VoucherExporter::test()->export($voucher);

    expect($row)->toContain('Mitra Export')->toContain('Peserta Export');
});

it('returns the registration payment for redeemed vouchers', function () {
    $district = perMitraDistrict('pay');
    $mitra = perMitraMitra('Mitra Bayar', '628120000401');

    $registration = Registration::query()->create([
        'name' => 'Peserta Bayar',
        'phone_number' => '628120000411',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Bayar',
        'total_payment' => 40000,
    ]);

    $voucher = Voucher::factory()->redeemed()->create([
        'mitra_id' => $mitra->id,
        'amount' => null,
    ]);
    $voucher->forceFill(['used_by_registration_id' => $registration->id])->save();

    $response = $this->postJson('/api/mitra/my-vouchers', [
        'phone' => '628120000401',
        'pin' => '123456',
    ])->assertOk();

    expect($response->json('data.0.payment'))->toBe(40000);
});
