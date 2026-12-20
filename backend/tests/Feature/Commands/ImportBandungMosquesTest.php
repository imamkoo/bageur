<?php

use App\Models\Mosque;
use Illuminate\Support\Facades\Http;

// Reuse helper dari ImportDmiMosquesTest.php (didefinisikan di file terpisah,
// pemanggilan berurutan dalam sesi Pest yang sama). Untuk keamanan, definisikan
// ulang bila belum ada.
if (! function_exists('dmiImportHtml')) {
    function dmiImportHtml(string $name = 'Masjid Contoh', string $address = 'Jl. Contoh No. 1', int $total = 2, string $region = 'Sawah Besar, Jakarta Pusat, DKI Jakarta'): string
    {
        return <<<HTML
<html>
<body>
<p>Menampilkan 1 dari {$total} masjid</p>
<table class="masjid-dmi-table">
    <tbody>
        <tr>
            <td>M-1</td>
            <td>{$name}</td>
            <td>{$address}</td>
            <td>{$region}</td>
            <td>021 123456</td>
        </tr>
    </tbody>
</table>
</body>
</html>
HTML;
    }
}

it('removes non-bandung dmi mosques before importing', function () {
    // Masjid DKI yang salah kota
    Mosque::query()->create([
        'dmi_code' => 'M-DKI',
        'name' => 'Masjid DKI',
        'city' => 'Jakarta Barat',
        'province' => 'DKI Jakarta',
        'source' => 'dmi',
        'is_active' => true,
    ]);

    Http::fake([
        'https://dmi.or.id/*' => Http::response(
            dmiImportHtml('Masjid Bandung', 'Jl. Merdeka', 1, 'Sumur Bandung, Bandung, Jawa Barat'),
            200
        ),
    ]);

    $this->artisan('mosque:import-bandung')->assertSuccessful();

    // DKI dihapus
    expect(Mosque::query()->where('dmi_code', 'M-DKI')->exists())->toBeFalse();

    // Masjid Bandung diimpor
    $bandung = Mosque::query()->where('dmi_code', 'M-1')->firstOrFail();

    expect($bandung->city)->toBe('Bandung')
        ->and($bandung->province)->toBe('Jawa Barat');
});

it('dry-run does not modify database', function () {
    Mosque::query()->create([
        'dmi_code' => 'M-DKI',
        'name' => 'Masjid DKI',
        'city' => 'Jakarta Barat',
        'province' => 'DKI Jakarta',
        'source' => 'dmi',
        'is_active' => true,
    ]);

    Http::fake([
        'https://dmi.or.id/*' => Http::response(
            dmiImportHtml('Masjid Bandung', 'Jl. Merdeka', 1, 'Sumur Bandung, Bandung, Jawa Barat'),
            200
        ),
    ]);

    $this->artisan('mosque:import-bandung', ['--dry-run' => true])->assertSuccessful();

    expect(Mosque::query()->where('dmi_code', 'M-DKI')->exists())->toBeTrue()
        ->and(Mosque::query()->where('dmi_code', 'M-1')->exists())->toBeFalse();
});
