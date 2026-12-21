<?php

use App\Models\District;
use App\Models\Mosque;
use App\Services\MosqueCatalogSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function configureBageurMosqueSources(array $dmi = []): void
{
    config(['services.mosque_sources' => [
        'dmi' => array_merge([
            'province' => '9',
            'scope_cities' => ['Kota Bandung', 'Bandung'],
            'delay_ms' => 0,
            'retries' => 1,
            'retry_delay_ms' => 0,
            'timeout' => 5,
        ], $dmi),
    ]]);
}

/**
 * @param  array<int, array{code: string, name: string, address?: string|null, region: string, lat?: float, lng?: float}>  $rows
 */
function bageurDmiPage(int $total, array $rows): string
{
    $html = '';

    foreach ($rows as $row) {
        $map = isset($row['lat'], $row['lng'])
            ? '<a href="https://www.google.com/maps/search/?api=1&amp;query='.$row['lat'].','.$row['lng'].'">(lokasi)</a>'
            : '';
        $address = htmlspecialchars((string) ($row['address'] ?? ''), ENT_QUOTES);
        $name = htmlspecialchars($row['name'], ENT_QUOTES);
        $region = htmlspecialchars($row['region'], ENT_QUOTES);
        $html .= "<tr><td>{$row['code']}</td><td>{$name}</td><td>{$address} {$map}</td><td>{$region}</td><td></td></tr>";
    }

    return '<div>Menampilkan '.count($rows).' dari '.$total.' masjid</div>'
        .'<table class="masjid-dmi-table"><tbody>'.$html.'</tbody></table>';
}

/**
 * @param  array<int, string|int|Closure>  $pages
 */
function fakeBageurDmiPages(array $pages): void
{
    Http::fake(function (Request $request) use ($pages) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $page = (int) ($query['mdmi_page'] ?? 1);
        $response = $pages[$page] ?? 404;

        if ($response instanceof Closure) {
            return $response($request);
        }

        if (is_int($response)) {
            return Http::response('error', $response);
        }

        return Http::response($response, 200);
    });
}

it('syncs DMI rows for Kota Bandung, maps compact district names, and ignores out-of-scope rows', function () {
    $sukasari = District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);
    $ujungBerung = District::query()->create(['name' => 'Ujung Berung', 'code' => '3273080']);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(4, [
            ['code' => 'M-100', 'name' => 'Masjid Sukasari', 'address' => 'Jl. Sukasari No. 1', 'region' => 'KOTA BANDUNG, Jawa Barat', 'lat' => -6.8741, 'lng' => 107.5732],
            ['code' => 'M-101', 'name' => 'Masjid Ujungberung', 'address' => 'Jl. Ujungberung Raya', 'region' => 'KOTA BANDUNG, Jawa Barat'],
            ['code' => 'M-102', 'name' => 'Masjid Soreang', 'address' => 'Jl. Soreang No. 2', 'region' => 'KAB. BANDUNG, Jawa Barat'],
            ['code' => 'M-103', 'name' => 'Masjid Tanpa Kecamatan', 'address' => 'Jl. Merdeka', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
    ]);

    $this->artisan('mosque:sync')->assertSuccessful();

    expect(Mosque::query()->count())->toBe(2);

    $first = Mosque::query()->where('dmi_code', 'M-100')->firstOrFail();
    expect($first->name)->toBe('Masjid Sukasari')
        ->and($first->district_name)->toBe('Sukasari')
        ->and($first->city)->toBe('KOTA BANDUNG')
        ->and($first->province)->toBe('Jawa Barat')
        ->and($first->source)->toBe('dmi')
        ->and($first->source_url)->toContain('mdmi_page=1')
        ->and((float) $first->latitude)->toBe(-6.8741)
        ->and((float) $first->longitude)->toBe(107.5732)
        ->and($first->last_synced_at)->not->toBeNull()
        ->and($first->is_active)->toBeTrue();

    $second = Mosque::query()->where('dmi_code', 'M-101')->firstOrFail();
    expect($second->district_name)->toBe($ujungBerung->name)
        ->and($sukasari->name)->toBe('Sukasari');

    expect(Mosque::query()->where('dmi_code', 'M-102')->exists())->toBeFalse()
        ->and(Mosque::query()->where('dmi_code', 'M-103')->exists())->toBeFalse();
});

it('keeps existing fields by default while refresh updates source fields and resets verification only when data changes', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    $existing = Mosque::query()->create([
        'dmi_code' => 'M-200',
        'name' => 'Masjid Lama',
        'address' => 'Alamat Lama',
        'district_name' => 'Sukasari',
        'city' => 'Kota Bandung',
        'province' => 'Jawa Barat',
        'phone' => '022-123456',
        'source' => 'dmi',
        'source_url' => 'https://old.example',
        'is_verified' => true,
        'is_active' => false,
    ]);

    $manual = Mosque::query()->create([
        'name' => 'Masjid Manual',
        'address' => 'Alamat Manual',
        'district_name' => 'Sukasari',
        'city' => 'Kota Bandung',
        'province' => 'Jawa Barat',
        'source' => 'manual',
        'is_verified' => true,
        'is_active' => true,
    ]);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(1, [
            ['code' => 'M-200', 'name' => 'Masjid Baru', 'address' => 'Alamat Baru, Kecamatan Sukasari', 'region' => 'KOTA BANDUNG, Jawa Barat', 'lat' => -6.9, 'lng' => 107.6],
        ]),
    ]);

    $this->artisan('mosque:sync')->assertSuccessful();

    $existing->refresh();
    expect($existing->name)->toBe('Masjid Lama')
        ->and($existing->address)->toBe('Alamat Lama')
        ->and($existing->phone)->toBe('022-123456')
        ->and($existing->is_verified)->toBeTrue()
        ->and($existing->is_active)->toBeFalse()
        ->and($existing->last_synced_at)->not->toBeNull();

    $this->artisan('mosque:sync', ['--refresh' => true])->assertSuccessful();

    $existing->refresh();
    expect($existing->name)->toBe('Masjid Baru')
        ->and($existing->address)->toBe('Alamat Baru, Kecamatan Sukasari')
        ->and((float) $existing->latitude)->toBe(-6.9)
        ->and((float) $existing->longitude)->toBe(107.6)
        ->and($existing->is_verified)->toBeFalse()
        ->and($existing->is_active)->toBeFalse()
        ->and($existing->phone)->toBe('022-123456');

    $existing->update(['is_verified' => true]);
    $this->artisan('mosque:sync', ['--refresh' => true])->assertSuccessful();
    expect($existing->refresh()->is_verified)->toBeTrue();

    $manual->refresh();
    expect($manual->trashed())->toBeFalse()
        ->and($manual->name)->toBe('Masjid Manual')
        ->and($manual->is_verified)->toBeTrue();
});

it('fills blank fields by default and prunes only managed stale rows when requested', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    $active = Mosque::query()->create([
        'dmi_code' => 'M-300',
        'name' => 'Masjid Diisi',
        'address' => null,
        'district_name' => 'Sukasari',
        'city' => 'Kota Bandung',
        'province' => 'Jawa Barat',
        'source' => 'dmi',
        'is_active' => true,
    ]);
    $stale = Mosque::query()->create([
        'dmi_code' => 'M-301',
        'name' => 'Masjid Stale',
        'district_name' => 'Sukasari',
        'city' => 'Kota Bandung',
        'province' => 'Jawa Barat',
        'source' => 'dmi',
        'is_active' => true,
    ]);
    $manual = Mosque::query()->create([
        'name' => 'Masjid Manual',
        'district_name' => 'Sukasari',
        'source' => 'manual',
        'is_active' => true,
    ]);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(1, [
            ['code' => 'M-300', 'name' => 'Nama Sumber Tidak Menimpa', 'address' => 'Alamat Terisi, Kecamatan Sukasari', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
    ]);

    $this->artisan('mosque:sync')->assertSuccessful();

    $active->refresh();
    expect($active->address)->toBe('Alamat Terisi, Kecamatan Sukasari')
        ->and($active->name)->toBe('Masjid Diisi')
        ->and($stale->fresh()->trashed())->toBeFalse()
        ->and($manual->fresh()->trashed())->toBeFalse();

    $this->artisan('mosque:sync', ['--prune' => true])->assertSuccessful();

    expect($active->fresh()->trashed())->toBeFalse()
        ->and($stale->fresh()->trashed())->toBeTrue()
        ->and($manual->fresh()->trashed())->toBeFalse();
});

it('restores soft-deleted DMI rows and merges different codes sharing name and address', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    $trashed = Mosque::query()->create([
        'dmi_code' => 'M-400',
        'name' => 'Masjid Al-Furqon',
        'address' => 'Jl. Sukasari No. 7',
        'district_name' => 'Sukasari',
        'source' => 'dmi',
        'is_active' => true,
    ]);
    $trashed->delete();

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(2, [
            ['code' => 'M-400', 'name' => 'Masjid Al-Furqon', 'address' => 'Jl. Sukasari No. 7', 'region' => 'KOTA BANDUNG, Jawa Barat'],
            ['code' => 'M-401', 'name' => 'MASJID AL FURQON', 'address' => 'Jl. Sukasari No.7', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
    ]);

    $stats = app(MosqueCatalogSynchronizer::class)->sync();

    expect($stats['restored'])->toBe(1)
        ->and($stats['merged_duplicates'])->toBe(1)
        ->and($stats['inserted'])->toBe(0)
        ->and(Mosque::withTrashed()->where('source', 'dmi')->count())->toBe(1)
        ->and($trashed->fresh()->trashed())->toBeFalse()
        ->and(Mosque::query()->where('dmi_code', 'M-401')->exists())->toBeFalse();
});

it('aborts without writing anything when a DMI page fails after retries', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(3, [
            ['code' => 'M-500', 'name' => 'Masjid Satu', 'address' => 'Jl. Sukasari No. 1', 'region' => 'KOTA BANDUNG, Jawa Barat'],
            ['code' => 'M-501', 'name' => 'Masjid Dua', 'address' => 'Jl. Sukasari No. 2', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
        2 => 500,
    ]);

    $this->artisan('mosque:sync')->assertFailed();

    expect(Mosque::query()->count())->toBe(0);
});

it('aborts when parsed DMI row total does not match the reported total', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(3, [
            ['code' => 'M-510', 'name' => 'Masjid Satu', 'address' => 'Jl. Sukasari No. 1', 'region' => 'KOTA BANDUNG, Jawa Barat'],
            ['code' => 'M-511', 'name' => 'Masjid Dua', 'address' => 'Jl. Sukasari No. 2', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
        2 => bageurDmiPage(3, []),
    ]);

    $this->artisan('mosque:sync')->assertFailed();

    expect(Mosque::query()->count())->toBe(0);
});

it('does not write anything during a dry run even with refresh and prune', function () {
    District::query()->create(['name' => 'Sukasari', 'code' => '3273010']);

    $existing = Mosque::query()->create([
        'dmi_code' => 'M-600',
        'name' => 'Masjid Lama',
        'district_name' => 'Sukasari',
        'source' => 'dmi',
        'is_active' => true,
    ]);
    $stale = Mosque::query()->create([
        'dmi_code' => 'M-601',
        'name' => 'Masjid Stale',
        'district_name' => 'Sukasari',
        'source' => 'dmi',
        'is_active' => true,
    ]);

    configureBageurMosqueSources();
    fakeBageurDmiPages([
        1 => bageurDmiPage(2, [
            ['code' => 'M-600', 'name' => 'Masjid Baru', 'address' => 'Jl. Sukasari', 'region' => 'KOTA BANDUNG, Jawa Barat'],
            ['code' => 'M-602', 'name' => 'Masjid Baru Sekali', 'address' => 'Jl. Sukajadi', 'region' => 'KOTA BANDUNG, Jawa Barat'],
        ]),
    ]);

    $this->artisan('mosque:sync', ['--dry-run' => true, '--refresh' => true, '--prune' => true])->assertSuccessful();

    expect(Mosque::query()->count())->toBe(2)
        ->and($existing->fresh()->name)->toBe('Masjid Lama')
        ->and($stale->fresh()->trashed())->toBeFalse()
        ->and(Mosque::query()->where('dmi_code', 'M-602')->exists())->toBeFalse();
});
