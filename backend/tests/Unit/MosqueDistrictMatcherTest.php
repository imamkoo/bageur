<?php

use App\Models\District;
use App\Services\Mosques\MosqueDistrictMatcher;

it('matches districts with compact spacing and explicit aliases', function () {
    $districts = collect([
        new District(['name' => 'Ujung Berung', 'code' => '3273080']),
        new District(['name' => 'Setia Budi', 'code' => '3171040']),
        new District(['name' => 'Tanjung Priok', 'code' => '3175030']),
        new District(['name' => 'Sumedang Selatan', 'code' => '3211050']),
    ]);

    $matcher = new MosqueDistrictMatcher($districts, [
        'Tanjung Priuk' => 'Tanjung Priok',
        'Setiabudi' => 'Setia Budi',
    ], [
        'M-46430' => 'Sumedang Selatan',
    ]);

    expect($matcher->matchSimasDistrict('Ujungberung'))->toBe('Ujung Berung')
        ->and($matcher->matchSimasDistrict('Setiabudi'))->toBe('Setia Budi')
        ->and($matcher->matchSimasDistrict('Tanjung Priuk'))->toBe('Tanjung Priok')
        ->and($matcher->matchSimasDistrict('Kecamatan Lain'))->toBeNull()
        ->and($matcher->matchDmi([
            'dmi_code' => 'M-46430',
            'district_name' => null,
            'address' => 'Alamat tanpa nama kecamatan',
            'village' => null,
        ]))->toBe('Sumedang Selatan')
        ->and($matcher->matchDmi([
            'dmi_code' => 'M-800',
            'district_name' => null,
            'address' => 'Jl. Ujungberung Raya',
            'village' => null,
        ]))->toBe('Ujung Berung')
        ->and($matcher->matchDmi([
            'dmi_code' => 'M-801',
            'district_name' => null,
            'address' => 'Jl. Setiabudi No. 1',
            'village' => null,
        ]))->toBe('Setia Budi');
});

it('returns null when the address matches more than one district ambiguously', function () {
    $districts = collect([
        new District(['name' => 'Sukasari', 'code' => '1']),
        new District(['name' => 'Sukajadi', 'code' => '2']),
    ]);

    $matcher = new MosqueDistrictMatcher($districts);

    expect($matcher->matchDmi([
        'dmi_code' => 'M-900',
        'district_name' => null,
        'address' => 'Perbatasan Sukasari dan Sukajadi',
        'village' => null,
    ]))->toBeNull()
        ->and($matcher->matchDmi([
            'dmi_code' => 'M-901',
            'district_name' => 'Sukasari',
            'address' => 'Perbatasan Sukasari dan Sukajadi',
            'village' => null,
        ]))->toBe('Sukasari');
});
