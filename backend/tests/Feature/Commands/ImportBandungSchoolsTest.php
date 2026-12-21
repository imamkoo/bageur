<?php

use App\Models\District;
use App\Models\SchoolSuggestion;
use Illuminate\Support\Facades\Http;

function bandungSchoolCsv(): string
{
    return <<<'CSV'
id,kode_provinsi,nama_provinsi,bps_kode_kabupaten_kota,bps_nama_kabupaten_kota,bps_kode_kecamatan,bps_nama_kecamatan,bps_kode_desa_kelurahan,bps_desa_kelurahan,kemendagri_kode_kecamatan,kemendagri_nama_kecamatan,kemendagri_kode_desa_kelurahan,kemendagri_nama_desa_kelurahan,npsn,nama_sekolah,status_sekolah,alamat,latitude,longitude,no_telepon,semester_ajaran,tahun_ajaran,tahun
1,32,JAWA BARAT,3273,KOTA BANDUNG,3273170,SUMUR BANDUNG,3273170001,BRAGA,32.73.19,SUMUR BANDUNG,32.73.19.1001,BRAGA,20245231,SDN 001 MERDEKA KOTA BANDUNG,NEGERI,JL. MERDEKA NO. 9,-6.9156,107.61,224231251,1,2020/2021,2020
2,32,JAWA BARAT,3273,KOTA BANDUNG,3273250,SUKASARI,3273250003,GEGERKALONG,32.73.01,SUKASARI,32.73.01.1002,GEGERKALONG,20219185,SMP BINA DHARMA 3,SWASTA,JL GEGER KALONG HILIR NO. 18,-6.8696,107.5925,222013882,1,2020/2021,2020
3,32,JAWA BARAT,3273,KOTA BANDUNG,3273110,CIBIRU,3273110005,PALASARI,32.73.25,CIBIRU,32.73.25.1001,PALASARI,20219186,SMP BANDUNG INSTITUT,SWASTA,JL. MANGLAYANG I NO. 7,-6.9123,107.7242,227802208,1,2020/2021,2020
CSV;
}

it('imports bandung schools with location mapping to districts', function () {
    Http::fake([
        'https://opendata.bandung.go.id/*' => Http::response(bandungSchoolCsv(), 200),
    ]);

    $district = District::query()->create([
        'name' => 'Sumur Bandung',
        'code' => '3273170',
    ]);

    District::query()->create([
        'name' => 'Sukasari',
        'code' => '3273250',
    ]);

    District::query()->create([
        'name' => 'Cibiru',
        'code' => '3273110',
    ]);

    $this->artisan('school:import-bandung', [
        '--jenjang' => 'SD,SMP',
    ])->assertSuccessful();

    $sd = SchoolSuggestion::query()
        ->where('education_level', 'SD')
        ->firstOrFail();

    expect($sd->district_id)->toBe($district->id)
        ->and($sd->name)->toBe('SDN 001 MERDEKA KOTA BANDUNG')
        ->and($sd->npsn)->toBe('20245231')
        ->and($sd->address)->toBe('JL. MERDEKA NO. 9')
        ->and((string) $sd->latitude)->toStartWith('-6.9')
        ->and((string) $sd->longitude)->toStartWith('107.6');

    expect(SchoolSuggestion::query()->count())->toBe(3);
});

it('skips rows without a matching district', function () {
    Http::fake([
        'https://opendata.bandung.go.id/*' => Http::response(bandungSchoolCsv(), 200),
    ]);

    // Tidak ada kecamatan di DB -> semua dilewati.
    $this->artisan('school:import-bandung', [
        '--jenjang' => 'SD,SMP',
    ])->assertSuccessful();

    expect(SchoolSuggestion::query()->count())->toBe(0);
});

it('falls back to national school api when indonesia school api returns empty data', function () {
    config()->set('services.indonesia_school_api.key', 'test-key');
    config()->set('services.indonesia_school_api.url', 'https://use.apiindonesia.id/api/v1/sekolah');

    District::query()->create([
        'name' => 'Lengkong',
        'code' => '3273070',
    ]);

    $national = [
        [
            'kode_prop' => '020000',
            'propinsi' => 'Prov. Jawa Barat',
            'kode_kab_kota' => '026000',
            'kabupaten_kota' => 'Kota Bandung',
            'kode_kec' => '026007',
            'kecamatan' => 'Kec. Lengkong',
            'id' => 'X',
            'npsn' => '20219800',
            'sekolah' => 'SMA NEGERI 3 BANDUNG',
            'bentuk' => 'SMA',
            'status' => 'N',
            'alamat_jalan' => 'Jl. Belitung No. 8',
            'lintang' => '-6.9106',
            'bujur' => '107.6183',
        ],
        [
            'kode_prop' => '020000',
            'propinsi' => 'Prov. Jawa Barat',
            'kode_kab_kota' => '026000',
            'kabupaten_kota' => 'Kabupaten Bogor',
            'kode_kec' => '026009',
            'kecamatan' => 'Kec. Contoh',
            'id' => 'Y',
            'npsn' => '99999999',
            'sekolah' => 'SMA BUKAN BANDUNG',
            'bentuk' => 'SMA',
            'status' => 'N',
            'alamat_jalan' => 'Jl. Contoh',
            'lintang' => '-6.0000',
            'bujur' => '106.0000',
        ],
    ];

    Http::fake([
        // apiindonesia.id sukses tapi TANPA data Kota Bandung.
        'use.apiindonesia.id/*' => Http::response([
            'success' => true,
            'data' => [],
            'meta' => ['total' => 0, 'page' => 1, 'per_page' => 200, 'total_pages' => 0],
        ], 200),
        // Halaman 1 kosong (tidak ada Bandung); halaman 2 memuat Bandung;
        // halaman berikutnya kosong & tidak gagal saat kehabisan respons.
        'api-sekolah-indonesia.vercel.app/*' => Http::sequence()
            ->dontFailWhenEmpty()
            ->push(['status' => 'success', 'dataSekolah' => []], 200)
            ->push(['status' => 'success', 'dataSekolah' => $national], 200)
            ->push(['status' => 'success', 'dataSekolah' => []], 200),
    ]);

    $this->artisan('school:import-bandung', [
        '--jenjang' => 'SMA',
    ])->assertSuccessful();

    $sma = SchoolSuggestion::query()->where('education_level', 'SMA')->firstOrFail();

    expect($sma->name)->toBe('SMA NEGERI 3 BANDUNG')
        ->and($sma->npsn)->toBe('20219800')
        ->and($sma->address)->toBe('Jl. Belitung No. 8')
        ->and((string) $sma->latitude)->toStartWith('-6.9')
        ->and(SchoolSuggestion::query()->where('education_level', 'SMA')->count())->toBe(1);
});

it('imports SMA from indonesia school api when configured', function () {
    config()->set('services.indonesia_school_api.key', 'test-key');
    config()->set('services.indonesia_school_api.url', 'https://use.apiindonesia.id/api/v1/sekolah');

    Http::fake([
        'use.apiindonesia.id/*' => Http::response([
            'data' => [
                [
                    'npsn' => '20219557',
                    'name' => 'SMA NEGERI 3 BANDUNG',
                    'jenis' => 'SMA',
                    'address' => 'Jl. Belitung No. 8',
                    'district_id' => '3273190',
                    'district_name' => 'Sumur Bandung',
                    'lat' => -6.9106,
                    'lng' => 107.6183,
                ],
            ],
            'meta' => ['total' => 1, 'page' => 1, 'per_page' => 200, 'total_pages' => 1],
        ], 200),
    ]);

    District::query()->create([
        'name' => 'Sumur Bandung',
        'code' => '3273190',
    ]);

    $this->artisan('school:import-bandung', [
        '--jenjang' => 'SMA',
    ])->assertSuccessful();

    $sma = SchoolSuggestion::query()->where('education_level', 'SMA')->firstOrFail();

    expect($sma->name)->toBe('SMA NEGERI 3 BANDUNG')
        ->and($sma->npsn)->toBe('20219557')
        ->and((string) $sma->latitude)->toStartWith('-6.9');
});

it('supports dry-run without writing', function () {
    Http::fake([
        'https://opendata.bandung.go.id/*' => Http::response(bandungSchoolCsv(), 200),
    ]);

    District::query()->create([
        'name' => 'Sumur Bandung',
        'code' => '3273170',
    ]);

    $this->artisan('school:import-bandung', [
        '--jenjang' => 'SD,SMP',
        '--dry-run' => true,
    ])->assertSuccessful();

    expect(SchoolSuggestion::query()->count())->toBe(0);
});
