<?php

use App\Models\District;
use App\Models\PriceCategory;
use Illuminate\Support\Facades\Http;

function trialPayload(District $district, array $extra = []): array
{
    return array_merge([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'uji_coba',
        'name' => 'Peserta Uji Coba',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'email' => 'peserta@example.com',
        'school_name' => 'Lembaga Uji Coba',
        'nik' => '3273010101010001',
        'address' => 'Jl. Uji Coba No. 1',
    ], $extra);
}

it('requires the correct pin to register for the trial edition', function () {
    Http::fake();
    $district = District::query()->create(['name' => 'Uji District', 'code' => '3273']);
    PriceCategory::query()->where('slug', 'uji_coba')->firstOrFail()->update([
        'access_pin' => 'PIN123',
    ]);

    $this->postJson('/api/register', trialPayload($district))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['edition_pin']);

    $this->postJson('/api/register', trialPayload($district, ['edition_pin' => 'SALAH']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.edition_pin.0', 'PIN salah.');

    $this->postJson('/api/register', trialPayload($district, ['edition_pin' => 'PIN123']))
        ->assertCreated();
});

it('rejects trial registration while the pin is not configured', function () {
    Http::fake();
    $district = District::query()->create(['name' => 'Uji District', 'code' => '3273']);

    $this->postJson('/api/register', trialPayload($district, ['edition_pin' => 'apa saja']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.edition_pin.0', 'PIN belum diatur panitia.');
});

it('does not change registration for editions without a pin', function () {
    Http::fake();
    $district = District::query()->create(['name' => 'Uji District', 'code' => '3273']);

    $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'SEKOLAH',
        'edition' => 'reguler',
        'name' => 'Peserta Reguler',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMA Uji Coba',
    ])->assertCreated();
});
