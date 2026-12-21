<?php

use App\Models\Batch;
use App\Models\District;
use App\Models\Registration;
use App\Services\RegistrationService;

function makeTrialDistrict(string $name, string $code): District
{
    return District::query()->create([
        'name' => $name,
        'code' => $code,
    ]);
}

function registerTrial(District $district, array $extra = []): Registration
{
    return RegistrationService::register(array_merge([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'uji_coba',
        'name' => 'Peserta Uji',
        'phone_number' => '628'.random_int(1_000_000_000, 9_999_999_999),
        'school_name' => 'Lembaga Uji',
        'nik' => '3273010101010001',
        'address' => 'Jl. Uji No. 1',
    ], $extra));
}

it('places trial registrations in their own global batch', function () {
    $district = makeTrialDistrict('Trial District', '3273010');

    $reguler = RegistrationService::register([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'SEKOLAH',
        'edition' => 'reguler',
        'name' => 'Peserta Reguler',
        'phone_number' => '6281111111111',
        'school_name' => 'SMA Trial District',
    ]);

    $trial = registerTrial($district);

    expect($trial->batch_id)->not->toBe($reguler->batch_id);

    $batch = Batch::query()->findOrFail($trial->batch_id);

    expect($batch->name)->toBe('Mushaf Uji Coba I')
        ->and($batch->batch_number)->toBe('U1')
        ->and($batch->district_id)->toBeNull()
        ->and($batch->education_level)->toBeNull();
});

it('mixes institution types in the same trial batch', function () {
    $a = makeTrialDistrict('Trial A', '3273010');
    $b = makeTrialDistrict('Trial B', '3273020');

    $sekolah = registerTrial($a, [
        'education_level' => 'SMA',
        'institution_type' => 'SEKOLAH',
        'school_name' => 'SMA Uji Coba',
        'nik' => null,
        'address' => null,
    ]);

    $masjid = registerTrial($b, [
        'education_level' => 'UMUM',
        'institution_type' => 'MASJID',
        'school_name' => 'Masjid Uji Coba',
    ]);

    expect($sekolah->batch_id)->toBe($masjid->batch_id)
        ->and(Batch::query()->where('name', 'like', 'Mushaf Uji Coba%')->count())->toBe(1);
});
