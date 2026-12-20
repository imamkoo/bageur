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
 */
class ImportBandungSchools extends Command
{
    protected $signature = 'school:import-bandung
        {--jenjang=SD,SMP : Jenjang yang diimpor (pisahkan koma)}
        {--dry-run : Unduh & parse tanpa menulis ke database}';

    protected $description = 'Impor saran sekolah Kota Bandung dari Open Data resmi (SD & SMP).';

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

            if (! is_string($url) || $url === '') {
                $this->warn("Sumber untuk jenjang {$level} tidak ditemukan. Dilewati.");

                continue;
            }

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
