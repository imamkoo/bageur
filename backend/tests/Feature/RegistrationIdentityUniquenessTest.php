<?php

use App\Filament\Resources\Registrations\Pages\CreateRegistration;
use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Support\RegistrationIdentity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => Http::fake());

function identityDistrict(): District
{
    $suffix = (string) random_int(100000, 999999);

    return District::query()->create([
        'name' => 'Kecamatan Identitas '.$suffix,
        'code' => $suffix,
    ]);
}

function identityNik(): string
{
    $nik = '';

    for ($i = 0; $i < 16; $i++) {
        $nik .= (string) random_int(0, 9);
    }

    return $nik;
}

/** @param array<string, mixed> $extra */
function identityPayload(District $district, array $extra = []): array
{
    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta Identitas',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'email' => 'peserta@example.com',
        'school_name' => 'SMAN Identitas',
    ], $extra);
}

/** @param array<string, mixed> $extra */
function identityRegister(District $district, array $extra = [])
{
    return test()->postJson('/api/register', identityPayload($district, $extra));
}

it('blocks a second registration in a different edition', function () {
    $district = identityDistrict();
    $identity = [
        'name' => 'Peserta Lintas Edisi',
        'phone_number' => '6281200000001',
    ];

    $first = identityRegister($district, $identity)->assertCreated();
    $code = $first->json('data.registration_code');

    identityRegister($district, [...$identity, 'edition' => 'vip'])
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $code);
});

it('blocks a second registration with the same NIK even when name and phone differ', function () {
    $district = identityDistrict();
    $nik = identityNik();
    $docs = ['education_level' => 'UMUM', 'nik' => $nik, 'address' => 'Jl. Identitas No. 1'];

    $first = identityRegister($district, [...$docs, 'name' => 'Nama Pertama', 'phone_number' => '6281200000002'])->assertCreated();
    $code = $first->json('data.registration_code');

    identityRegister($district, [...$docs, 'name' => 'Nama Kedua', 'phone_number' => '6281200000003'])
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $code);
});

it('blocks when phone and name match even though one registration has no NIK', function () {
    $district = identityDistrict();
    $shared = ['name' => 'Peserta Satu NIK', 'phone_number' => '6281200000004'];

    $first = identityRegister($district, $shared)->assertCreated();
    $code = $first->json('data.registration_code');

    identityRegister($district, [
        ...$shared,
        'education_level' => 'UMUM',
        'nik' => identityNik(),
        'address' => 'Jl. Identitas No. 2',
    ])
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $code);
});

it('allows the same phone number with a different name', function () {
    $district = identityDistrict();
    $phone = '6281200000005';

    identityRegister($district, ['name' => 'Kakak', 'phone_number' => $phone])->assertCreated();
    identityRegister($district, ['name' => 'Adik', 'phone_number' => $phone])->assertCreated();
});

it('returns the old code while a pending registration is still inside its payment window', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Pending', 'phone_number' => '6281200000006'];

    $first = identityRegister($district, $identity)->assertCreated();
    $code = $first->json('data.registration_code');

    identityRegister($district, $identity)
        ->assertOk()
        ->assertJsonPath('duplicate', true)
        ->assertJsonPath('data.registration_code', $code);
});

it('returns 409 with the old code when the identity is already paid', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Lunas', 'phone_number' => '6281200000007'];

    $first = identityRegister($district, $identity)->assertCreated();
    $code = $first->json('data.registration_code');

    Registration::query()->where('registration_code', $code)->firstOrFail()
        ->update(['payment_status' => 'success']);

    identityRegister($district, $identity)
        ->assertStatus(409)
        ->assertJsonPath('data.registration_code', $code)
        ->assertJsonPath('data.payment_status', 'success');
});

it('does not consume the voucher when the identity is already registered', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Voucher Gagal', 'phone_number' => '6281200000008'];
    $voucher = Voucher::factory()->create();

    identityRegister($district, $identity)->assertCreated();

    identityRegister($district, [...$identity, 'voucher_code' => $voucher->code])
        ->assertStatus(409);

    expect($voucher->fresh()->status)->toBe(Voucher::STATUS_TERSEDIA)
        ->and(DB::table('voucher_uses')->count())->toBe(0);
});

it('frees the identity after the expiry job cancels an unpaid registration', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Kedaluwarsa', 'phone_number' => '6281200000009'];

    $first = identityRegister($district, $identity)->assertCreated();
    $registration = Registration::query()
        ->where('registration_code', $first->json('data.registration_code'))
        ->firstOrFail();

    DB::table('registrations')->where('id', $registration->id)->update(['created_at' => now()->subHours(2)]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    expect($registration->fresh()->payment_status)->toBe('canceled');

    identityRegister($district, $identity)->assertCreated();
});

it('ignores soft-deleted registrations', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Dihapus', 'phone_number' => '6281200000010'];

    $first = identityRegister($district, $identity)->assertCreated();
    Registration::query()
        ->where('registration_code', $first->json('data.registration_code'))
        ->firstOrFail()
        ->delete();

    identityRegister($district, $identity)->assertCreated();
});

it('rejects a duplicate identity created from the admin panel', function () {
    $district = identityDistrict();
    $identity = ['name' => 'Peserta Admin', 'phone_number' => '6281200000011'];

    identityRegister($district, $identity)->assertCreated();

    $this->actingAs(User::factory()->create(['role' => 'admin']));

    Livewire::test(CreateRegistration::class)
        ->fillForm([
            'edition' => 'reguler',
            'name' => $identity['name'],
            'phone_number' => $identity['phone_number'],
            'district_id' => $district->id,
            'education_level' => 'SMA',
            'school_name' => 'SMAN Identitas',
        ])
        ->call('create')
        ->assertHasFormErrors(['name']);

    expect(Registration::query()->count())->toBe(1);
});

it('enforces identity uniqueness with a database index', function () {
    $district = identityDistrict();

    identityRegister($district, ['name' => 'Pemilik Hash', 'phone_number' => '6281200000012'])->assertCreated();
    $other = identityRegister($district, ['name' => 'Penyusup Hash', 'phone_number' => '6281200000013'])->assertCreated();

    $owner = Registration::query()->where('name', 'Pemilik Hash')->firstOrFail();
    $intruder = Registration::query()->where('registration_code', $other->json('data.registration_code'))->firstOrFail();

    expect(fn () => DB::table('registrations')
        ->where('id', $intruder->id)
        ->update(['phone_name_hash' => $owner->phone_name_hash]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('backfills legacy rows without failing on duplicates and keeps one canonical hash', function () {
    $district = identityDistrict();

    identityRegister($district, ['name' => 'Legacy Pertama', 'phone_number' => '6281200000014'])->assertCreated();
    identityRegister($district, ['name' => 'Legacy Kedua', 'phone_number' => '6281200000015'])->assertCreated();

    $first = Registration::query()->where('name', 'Legacy Pertama')->firstOrFail();

    // Simulasikan data lama: hash kosong dan satu baris duplikat identitas.
    DB::table('registrations')->update(['nik_hash' => null, 'phone_name_hash' => null]);
    DB::table('registrations')
        ->where('name', 'Legacy Kedua')
        ->update(['name' => $first->name, 'phone_number' => $first->phone_number]);

    $stats = RegistrationIdentity::backfill();

    expect($stats['hashed'])->toBe(1)
        ->and($stats['skipped'])->toBe(1)
        ->and(Registration::query()->whereNotNull('phone_name_hash')->count())->toBe(1);
});
