<?php

use App\Models\District;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUse;
use App\Support\IndonesianPhone;

function participantMitraUser(string $name = 'Mitra Peserta', string $localPhone = '081200000201'): User
{
    return User::factory()->create([
        'name' => $name,
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($localPhone),
        'pin_hash' => '123456',
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 */
function participantRegistration(Voucher $voucher, array $extra = []): Registration
{
    $suffix = (string) random_int(100000, 999999);
    $district = District::query()->create([
        'name' => 'District Peserta '.$suffix,
        'code' => $suffix,
    ]);

    return Registration::query()->create(array_merge([
        'name' => 'Peserta Voucher',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'nik' => '3273'.random_int(100000000000, 999999999999),
        'email' => 'peserta'.random_int(1, 999).'@example.test',
        'address' => 'Jalan Rahasia No. 1',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Peserta',
        'registration_code' => 'REG-'.$suffix,
        'total_payment' => 35000,
        'payment_status' => 'pending',
        'voucher_id' => $voucher->id,
    ], $extra));
}

function participantToken(User $user, string $localPhone = '081200000201'): string
{
    return test()->postJson('/api/mitra/login', [
        'phone' => $localPhone,
        'pin' => '123456',
    ])->assertOk()->json('data.token');
}

it('lists participants that used the mitra voucher with voucher details only', function () {
    $mitra = participantMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $mitra->id, 'price_category_slug' => 'reguler']);
    $registration = participantRegistration($voucher, ['name' => 'Aisyah Peserta']);

    $token = participantToken($mitra);

    $this->withToken($token)
        ->getJson('/api/mitra/participants')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $registration->id)
        ->assertJsonPath('data.0.name', 'Aisyah Peserta')
        ->assertJsonPath('data.0.registration_code', $registration->registration_code)
        ->assertJsonPath('data.0.edition', 'reguler')
        ->assertJsonPath('data.0.education_level', 'SMA')
        ->assertJsonPath('data.0.payment_status', 'pending')
        ->assertJsonPath('data.0.voucher_code', $voucher->code)
        ->assertJsonPath('data.0.voucher_type', 'Reguler')
        ->assertJsonMissingPath('data.0.nik')
        ->assertJsonMissingPath('data.0.phone_number')
        ->assertJsonMissingPath('data.0.email')
        ->assertJsonMissingPath('data.0.address');
});

it('does not show participants of another mitra', function () {
    $mitra = participantMitraUser();
    $other = participantMitraUser('Mitra Lain', '081200000202');
    participantRegistration(Voucher::factory()->create(['mitra_id' => $other->id]));

    $this->withToken(participantToken($mitra))
        ->getJson('/api/mitra/participants')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('keeps a participant visible through voucher uses history', function () {
    $mitra = participantMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $mitra->id]);
    $registration = participantRegistration($voucher, ['voucher_id' => null]);

    VoucherUse::query()->create([
        'voucher_id' => $voucher->id,
        'registration_id' => $registration->id,
        'used_at' => now(),
    ]);

    $this->withToken(participantToken($mitra))
        ->getJson('/api/mitra/participants')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $registration->id)
        ->assertJsonPath('data.0.voucher_code', $voucher->code);
});

it('rejects an invalid bearer token', function () {
    $this->withToken('token-tidak-valid')
        ->getJson('/api/mitra/participants')
        ->assertUnauthorized();
});

it('accepts phone and pin for legacy clients', function () {
    $mitra = participantMitraUser();
    $registration = participantRegistration(Voucher::factory()->create(['mitra_id' => $mitra->id]));

    $this->getJson('/api/mitra/participants?phone=081200000201&pin=123456')
        ->assertOk()
        ->assertJsonPath('data.0.id', $registration->id);
});
