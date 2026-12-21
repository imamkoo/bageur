<?php

namespace App\Console\Commands;

use App\Models\District;
use App\Models\SchoolSuggestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Impor katalog saran sekolah Kota Bandung dari Open Data resmi (Dinas
 * Pendidikan), yang menyertakan NPSN, alamat, lintang/bujur, dan kecamatan.
 *
 * Menggantikan SchoolSuggestionSeeder untuk Kota Bandung: API direktori
 * nasional (api-sekolah-indonesia) tidak menyediakan data Kota Bandung yang
 * lengkap, sedangkan Open Data Bandung resmi dan mencakup seluruh SD/SMP
 * (dengan koordinat) di 30 kecamatan.
 *
 * Untuk jenjang yang tidak ada di Open Data (mis. SMA), command ini dapat
 * mengambil dari API Data Sekolah Indonesia (apiindonesia.id) bilamana
 * `INDONESIA_SCHOOL_API_KEY` terisi.
 */
class ImportBandungSchools extends Command
{
    protected $signature = 'school:import-bandung
        {--jenjang=SD,SMP,SMA : Jenjang yang diimpor (pisahkan koma)}
        {--dry-run : Unduh & parse tanpa menulis ke database}';

    protected $description = 'Impor saran sekolah Kota Bandung dari Open Data resmi (SD/SMP) + apiindonesia.id (SMA).';

    /** @var array<string, int> */
    private array $districtByKecamCode = [];

    /** @var array<string, int> */
    private array $districtByKecamName = [];

    public function handle(): int
    {
        $jenjang = array_values(array_filter(array_map(
            fn (string $item): string => strtoupper(trim($item)),
            explode(',', (string) $this->option('jenjang'))
        )));

        $sources = config('services.bandung_school_sources', []);

        $this->loadDistricts();

        $created = 0;
        $skippedNoDistrict = 0;
        $skippedJenjang = 0;

        foreach ($jenjang as $level) {
            $url = $sources[$level] ?? null;

            if (is_string($url) && $url !== '') {
                $rows = $this->fetchCsv($url);

                if ($rows === null) {
                    $this->error("Gagal mengambil data {$level}: {$url}");

                    return self::FAILURE;
                }

                $this->info("{$level}: {$this->humanCount(count($rows))} baris dari Open Data Bandung.");

                foreach ($rows as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $bentuk = $this->inferJenjang($row, $level);

                    if ($bentuk !== $level) {
                        $skippedJenjang++;

                        continue;
                    }

                    $districtId = $this->districtForRow($row);

                    if ($districtId === null) {
                        $skippedNoDistrict++;

                        continue;
                    }

                    $name = trim((string) ($row['nama_sekolah'] ?? $row['nama_sekolah'] ?? ''));

                    if ($name === '') {
                        continue;
                    }

                    if (! $this->option('dry-run')) {
                        SchoolSuggestion::firstOrCreate(
                            [
                                'district_id' => $districtId,
                                'education_level' => $level,
                                'name' => $name,
                            ],
                            $this->suggestionAttributes($row),
                        );

                        $created++;
                    }
                }

                continue;
            }

            // Open Data Bandung tidak menyediakan jenjang ini (mis. SMA).
            // Coba dari API Data Sekolah Indonesia (apiindonesia.id) bila key ada.
            $apiRows = $this->fetchFromIndonesiaSchoolApi($level);

            // apiindonesia.id tidak memuat data Kota Bandung (3273) untuk
            // beberapa jenjang: respons sukses tapi data kosong ([]) atau
            // gagal/tanpa key (null). Bila tidak ada baris, ambil dari API
            // nasional api-sekolah-indonesia (tanpa key, filter klien per kota).
            if (empty($apiRows)) {
                $apiRows = $this->fetchFromNationalSchoolApi($level);
            }

            if (empty($apiRows)) {
                $this->warn("Sumber untuk jenjang {$level} tidak ditemukan. Dilewati.");

                continue;
            }

            $this->info("{$level}: {$this->humanCount(count($apiRows))} baris dari apiindonesia.id.");

            foreach ($apiRows as $row) {
                $districtId = $this->districtForApiRow($row);

                if ($districtId === null) {
                    $skippedNoDistrict++;

                    continue;
                }

                $name = trim((string) ($row['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                if (! $this->option('dry-run')) {
                    SchoolSuggestion::firstOrCreate(
                        [
                            'district_id' => $districtId,
                            'education_level' => $level,
                            'name' => $name,
                        ],
                        $this->apiSuggestionAttributes($row),
                    );

                    $created++;
                }
            }
        }

        $this->table(
            ['Hasil', 'Jumlah'],
            [
                [$this->option('dry-run') ? 'Terbaca (dry-run)' : 'Disimpan', $created],
                ['Tanpa kecocokan kecamatan', $skippedNoDistrict],
                ['Baris jenjang diabaikan', $skippedJenjang],
            ]
        );

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function suggestionAttributes(array $row): array
    {
        return [
            'npsn' => $this->nullIfEmpty($row['npsn'] ?? null),
            'address' => $this->nullIfEmpty($row['alamat'] ?? $row['alamat_jalan'] ?? null),
            'latitude' => $this->coordinate($row['latitude'] ?? null),
            'longitude' => $this->coordinate($row['longitude'] ?? null),
        ];
    }

    private function loadDistricts(): void
    {
        foreach (District::query()->get(['id', 'code', 'name']) as $district) {
            $code = preg_replace('/\D/', '', (string) $district->code);

            if ($code !== '') {
                $this->districtByKecamCode[$code] = $district->id;
            }

            $nameKey = Str::slug((string) $district->name, '');

            if ($nameKey !== '') {
                $this->districtByKecamName[$nameKey] = $district->id;
            }
        }
    }

    private function districtForRow(array $row): ?int
    {
        $code = preg_replace('/\D/', '', (string) ($row['bps_kode_kecamatan'] ?? ''));

        if ($code !== '' && isset($this->districtByKecamCode[$code])) {
            return $this->districtByKecamCode[$code];
        }

        $nameKey = Str::slug($this->cleanDistrictName((string) ($row['bps_nama_kecamatan'] ?? '')), '');

        return $nameKey !== '' ? ($this->districtByKecamName[$nameKey] ?? null) : null;
    }

    private function cleanDistrictName(string $value): string
    {
        return trim((string) preg_replace('/^kec\\.\s*/iu', '', $value));
    }

    private function inferJenjang(array $row, string $expected): string
    {
        $nama = mb_strtolower((string) ($row['nama_sekolah'] ?? ''));

        if (str_contains($nama, 'smp') || str_contains($nama, 'mts')) {
            return 'SMP';
        }

        if (str_contains($nama, 'sma') || str_contains($nama, 'smk') || str_contains($nama, 'ma ')) {
            return 'SMA';
        }

        if (str_contains($nama, 'sd')) {
            return 'SD';
        }

        return $expected;
    }

    /**
     * Ambil sekolah jenjang tertentu dari API Data Sekolah Indonesia
     * (apiindonesia.id) untuk Kota Bandung (regency_id 3273).
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function fetchFromIndonesiaSchoolApi(string $level): ?array
    {
        $config = config('services.indonesia_school_api', []);
        $url = $config['url'] ?? '';
        $key = $config['key'] ?? '';
        $regencyId = $config['regency_id'] ?? '3273';

        if ($url === '' || $key === '') {
            $this->warn('INDONESIA_SCHOOL_API_KEY belum diisi — lewati sumber API untuk jenjang ini.');

            return null;
        }

        $jenis = match ($level) {
            'SD' => 'SD',
            'SMP' => 'SMP',
            'SMA', 'SMK' => 'SMA',
            default => null,
        };

        if ($jenis === null) {
            return null;
        }

        $rows = [];
        $page = 1;

        while (true) {
            try {
                $response = Http::withoutVerifying()
                    ->withHeaders(['x-api-key' => $key])
                    ->timeout(60)
                    ->retry(2, 1000)
                    ->get($url, [
                        'kabupaten_id' => $regencyId,
                        'jenis' => $jenis,
                        'page' => $page,
                        'per_page' => 200,
                    ]);
            } catch (Throwable $exception) {
                $this->error("Gagal menghubungi apiindonesia.id: {$exception->getMessage()}");

                return null;
            }

            if (! $response->successful()) {
                $this->error("apiindonesia.id HTTP {$response->status()}.");

                return null;
            }

            $payload = $response->json() ?? [];
            $items = $payload['data'] ?? [];

            if (! is_array($items) || $items === []) {
                break;
            }

            foreach ($items as $item) {
                if (is_array($item)) {
                    $rows[] = $item;
                }
            }

            $meta = $payload['meta'] ?? [];
            $totalPages = (int) ($meta['total_pages'] ?? 0);

            if ($page >= $totalPages) {
                break;
            }

            $page++;
        }

        return $rows;
    }

    /**
     * Ambil sekolah jenjang tertentu dari API nasional api-sekolah-indonesia
     * (tanpa key) untuk Kota Bandung. API ini memakai kode wilayah yang tidak
     * konsisten (mis. 026000 untuk Bandung), sehingga kota difilter klien
     * berdasarkan `kabupaten_kota` dan jenjang via `bentuk`.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function fetchFromNationalSchoolApi(string $level): ?array
    {
        $bentuk = match ($level) {
            'SD' => 'SD',
            'SMP' => 'SMP',
            'SMA', 'SMK' => 'SMA',
            default => null,
        };

        if ($bentuk === null) {
            return null;
        }

        $rows = [];
        $page = 1;
        // Data Bandung tersebar di beberapa halaman (mis. halaman 7-9 utk
        // SMA). Jangan berhenti saat satu halaman kosong — pindai sampai
        // batas aman, atau sampai beberapa halaman berturut-turut kosong.
        $maxPages = 30;
        $consecutiveEmpty = 0;

        while ($page <= $maxPages) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(30)
                    ->retry(2, 1000)
                    ->get('https://api-sekolah-indonesia.vercel.app/sekolah/'.strtolower($bentuk), [
                        'provinsi' => '020000', // Jawa Barat
                        'perPage' => 100,
                        'page' => $page,
                    ]);
            } catch (Throwable $exception) {
                $this->error("Gagal menghubungi api-sekolah-indonesia: {$exception->getMessage()}");

                return null;
            }

            if (! $response->successful()) {
                $this->error("api-sekolah-indonesia HTTP {$response->status()}.");

                return null;
            }

            $payload = $response->json() ?? [];
            $items = $payload['dataSekolah'] ?? [];

            if (! is_array($items) || $items === []) {
                $consecutiveEmpty++;

                if ($consecutiveEmpty >= 3) {
                    break;
                }

                $page++;

                continue;
            }

            $consecutiveEmpty = 0;

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                if (($item['kabupaten_kota'] ?? '') !== 'Kota Bandung') {
                    continue;
                }

                $districtName = trim((string) preg_replace('/^Kec\.\s*/iu', '', (string) ($item['kecamatan'] ?? '')));

                $rows[] = [
                    'npsn' => $item['npsn'] ?? null,
                    'name' => $item['sekolah'] ?? null,
                    'address' => $item['alamat_jalan'] ?? null,
                    'lat' => isset($item['lintang']) ? $this->coordinate($item['lintang']) : null,
                    'lng' => isset($item['bujur']) ? $this->coordinate($item['bujur']) : null,
                    'district_name' => $districtName !== '' ? $districtName : null,
                ];
            }

            $page++;
        }

        return $rows;
    }

    private function districtForApiRow(array $row): ?int
    {
        $districtId = $row['district_id'] ?? null;
        $code = preg_replace('/\D/', '', (string) $districtId);

        if ($code !== '' && isset($this->districtByKecamCode[$code])) {
            return $this->districtByKecamCode[$code];
        }

        $nameKey = Str::slug((string) ($row['district_name'] ?? ''), '');

        return $nameKey !== '' ? ($this->districtByKecamName[$nameKey] ?? null) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function apiSuggestionAttributes(array $row): array
    {
        return [
            'npsn' => $this->nullIfEmpty($row['npsn'] ?? null),
            'address' => $this->nullIfEmpty($row['address'] ?? null),
            'latitude' => $this->coordinate($row['lat'] ?? null),
            'longitude' => $this->coordinate($row['lng'] ?? null),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function fetchCsv(string $url): ?array
    {
        try {
            $response = Http::withoutVerifying()
                ->timeout(120)
                ->retry(3, 1000)
                ->get($url);
        } catch (Throwable $exception) {
            $this->error("Gagal mengambil {$url}: {$exception->getMessage()}");

            return null;
        }

        if (! $response->successful()) {
            $this->error("HTTP {$response->status()} untuk {$url}");

            return null;
        }

        $lines = explode("\n", trim($response->body()));
        $header = str_getcsv(array_shift($lines) ?? '');

        $rows = [];

        foreach ($lines as $line) {
            $values = str_getcsv($line);

            if (count($values) !== count($header)) {
                continue;
            }

            $rows[] = array_combine($header, $values);
        }

        return $rows;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function coordinate(mixed $value): ?float
    {
        $value = trim((string) $value);

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function humanCount(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }
}
