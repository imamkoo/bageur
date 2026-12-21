<?php

use App\Models\District;
use App\Models\SchoolSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function fakeBageurSchoolSources(array $overrides = []): void
{
    Http::fake(array_merge([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response(
            "npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n"
            ."111,SDN SUKASARI,3273010,SUKASARI,JL A,-6.8,107.5\n", 200),
        'opendata.bandung.go.id/*sekolah_menengah_pertama*' => Http::response(
            "npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n", 200),
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [[
            'npsn' => '111', 'sekolah' => 'SD NEGERI SUKASARI', 'bentuk' => 'SD',
            'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari',
            'alamat_jalan' => 'JL B', 'lintang' => '-6.8', 'bujur' => '107.5',
        ]], 'total_data' => 1], 200),
        'api-sekolah-indonesia.vercel.app/sekolah/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ], $overrides));
}

it('merges sources and dedupes by npsn, keeping the official name', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeBageurSchoolSources();

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1)
        ->and(SchoolSuggestion::first()->name)->toBe('SDN SUKASARI')
        ->and(SchoolSuggestion::first()->npsn)->toBe('111');
});

it('writes nothing on dry run', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeBageurSchoolSources();

    $this->artisan('school:sync', ['--dry-run' => true])->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(0);
});

it('keeps existing data when a source fails', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    SchoolSuggestion::create(['district_id' => $district->id, 'education_level' => 'SD', 'name' => 'SD LAMA']);
    fakeBageurSchoolSources(['opendata.bandung.go.id/*sekolah_dasar*' => Http::response('', 500)]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::where('name', 'SD LAMA')->exists())->toBeTrue();
});

it('fails when every source fails', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    Http::fake(['*' => Http::response('', 500)]);

    $this->artisan('school:sync')->assertFailed();
});

it('falls back to normalized name when npsn is missing', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeBageurSchoolSources([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n,SDN SUKASARI,3273010,SUKASARI,JL A,,\n", 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1)
        ->and(SchoolSuggestion::first()->npsn)->toBe('111');
});

it('never creates a duplicate when the unique name is taken', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    SchoolSuggestion::create(['district_id' => $district->id, 'education_level' => 'SD', 'name' => 'SDN SUKASARI']);
    fakeBageurSchoolSources([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n222,SDN SUKASARI,3273010,SUKASARI,JL A,,\n", 200),
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync', ['--refresh' => true])->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(1)
        ->and(SchoolSuggestion::first()->npsn)->toBe('222');
});

it('reports rows whose district cannot be matched', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    fakeBageurSchoolSources([
        'opendata.bandung.go.id/*sekolah_dasar*' => Http::response("npsn,nama_sekolah,bps_kode_kecamatan,bps_nama_kecamatan,alamat,latitude,longitude\n333,SD ANTAPANI,9999999,ANTAPANI,JL X,,\n", 200),
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(0);
});

it('keeps paging until every reported row is fetched even if the api caps the page size', function () {
    District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    config(['services.school_sources.per_page' => 1000]);
    Http::fake([
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::sequence()
            ->push(['dataSekolah' => [
                ['npsn' => '1', 'sekolah' => 'SD A', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari'],
                ['npsn' => '2', 'sekolah' => 'SD B', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari'],
            ], 'total_data' => 5], 200)
            ->push(['dataSekolah' => [
                ['npsn' => '3', 'sekolah' => 'SD C', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari'],
                ['npsn' => '4', 'sekolah' => 'SD D', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari'],
            ], 'total_data' => 5], 200)
            ->push(['dataSekolah' => [
                ['npsn' => '5', 'sekolah' => 'SD E', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Sukasari'],
            ], 'total_data' => 5], 200),
        'api-sekolah-indonesia.vercel.app/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(5);
});

it('matches legacy district spellings that differ only by spacing', function () {
    $ujung = District::create(['code' => '3273260', 'name' => 'Ujung Berung', 'slug' => 'ujung-berung']);
    District::create(['code' => '3273160', 'name' => 'Bojongloa Kidul', 'slug' => 'bojongloa-kidul']);
    Http::fake([
        'api-sekolah-indonesia.vercel.app/sekolah/sd*' => Http::response(['dataSekolah' => [
            ['npsn' => '10', 'sekolah' => 'SD UJUNG', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Ujungberung'],
            ['npsn' => '11', 'sekolah' => 'SD BOJONG', 'bentuk' => 'SD', 'kabupaten_kota' => 'Kota Bandung', 'kecamatan' => 'Kec. Bojong Loa Kidul'],
        ], 'total_data' => 2], 200),
        'api-sekolah-indonesia.vercel.app/*' => Http::response(['dataSekolah' => [], 'total_data' => 0], 200),
    ]);

    $this->artisan('school:sync')->assertSuccessful();

    expect(SchoolSuggestion::count())->toBe(2)
        ->and(SchoolSuggestion::where('name', 'SD UJUNG')->first()->district_id)->toBe($ujung->id);
});

it('prunes rows that are no longer in any source', function () {
    $district = District::create(['code' => '3273010', 'name' => 'Sukasari', 'slug' => 'sukasari']);
    SchoolSuggestion::create(['district_id' => $district->id, 'education_level' => 'SD', 'name' => 'SD HILANG']);
    fakeBageurSchoolSources();

    $this->artisan('school:sync', ['--prune' => true])->assertSuccessful();

    expect(SchoolSuggestion::where('name', 'SD HILANG')->exists())->toBeFalse()
        ->and(SchoolSuggestion::count())->toBe(1);
});
