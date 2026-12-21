<?php

namespace App\Services\Mosques;

use App\Support\DmiMosqueParser;
use App\Support\SchoolNameNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Mengambil seluruh halaman katalog DMI untuk satu provinsi, memvalidasi
 * kelengkapan hasil, lalu memfilter dan memetakan baris ke kecamatan lokal.
 */
class DmiMosqueSource
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly MosqueDistrictMatcher $matcher,
    ) {}

    /**
     * @return array{records: array<int, array<string, mixed>>, stats: array{rows: int, out_of_scope: int, unmapped_district: int, merged_duplicates: int, pages: int}}
     */
    public function fetch(): array
    {
        $province = trim((string) ($this->config['province'] ?? ''));

        if ($province === '') {
            throw new RuntimeException('Kode provinsi DMI belum dikonfigurasi.');
        }

        $firstHtml = $this->fetchPage($province, 1);
        $total = $this->totalFromHtml($firstHtml);

        if ($total <= 0) {
            throw new RuntimeException('Jumlah masjid pada halaman pertama DMI tidak ditemukan atau nol.');
        }

        $firstRows = DmiMosqueParser::parse($firstHtml);

        if ($firstRows === []) {
            throw new RuntimeException('Tidak ada baris masjid yang bisa diparse dari halaman pertama DMI.');
        }

        $pages = (int) ceil($total / count($firstRows));
        $delayMs = max(0, (int) ($this->config['delay_ms'] ?? 250));
        $allRows = [];
        $firstUrl = $this->pageUrl($province, 1);

        foreach ($firstRows as $row) {
            $row['_source_url'] = $firstUrl;
            $allRows[] = $row;
        }

        for ($page = 2; $page <= $pages; $page++) {
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            $url = $this->pageUrl($province, $page);
            $html = $this->fetchPage($province, $page);
            $rows = DmiMosqueParser::parse($html);

            if ($rows === []) {
                throw new RuntimeException("Halaman DMI {$page} tidak berisi baris masjid yang valid.");
            }

            foreach ($rows as $row) {
                $row['_source_url'] = $url;
                $allRows[] = $row;
            }
        }

        if (count($allRows) !== $total) {
            throw new RuntimeException(sprintf(
                'Jumlah baris DMI tidak lengkap: terbaca %d dari %d masjid.',
                count($allRows),
                $total
            ));
        }

        $stats = [
            'rows' => 0,
            'out_of_scope' => 0,
            'unmapped_district' => 0,
            'merged_duplicates' => 0,
            'pages' => $pages,
        ];
        $records = [];
        $seenCodes = [];
        $seenKeys = [];

        foreach ($allRows as $row) {
            $stats['rows']++;

            if (! $this->inScope($row)) {
                $stats['out_of_scope']++;

                continue;
            }

            $districtName = $this->matcher->matchDmi($row);

            if ($districtName === null) {
                $stats['unmapped_district']++;

                continue;
            }

            $code = trim((string) ($row['dmi_code'] ?? ''));
            $name = $this->nullableString($row['name'] ?? null);

            if ($code === '' || $name === null) {
                $stats['unmapped_district']++;

                continue;
            }

            if (isset($seenCodes[$code])) {
                $stats['merged_duplicates']++;

                continue;
            }

            $seenCodes[$code] = true;
            $address = $this->nullableString($row['address'] ?? null);
            $dedupeKey = $this->nameAddressKey($name, $address);

            if ($dedupeKey !== null && isset($seenKeys[$dedupeKey])) {
                $stats['merged_duplicates']++;

                continue;
            }

            if ($dedupeKey !== null) {
                $seenKeys[$dedupeKey] = true;
            }

            $records[] = [
                'dmi_code' => $code,
                'name' => $name,
                'address' => $address,
                'village' => $this->nullableString($row['village'] ?? null),
                'district_name' => $districtName,
                'city' => $this->nullableString($row['city'] ?? null),
                'province' => $this->nullableString($row['province'] ?? null),
                'latitude' => $row['latitude'] ?? null,
                'longitude' => $row['longitude'] ?? null,
                'source' => 'dmi',
                'source_url' => $this->nullableString($row['_source_url'] ?? null),
            ];
        }

        return ['records' => $records, 'stats' => $stats];
    }

    private function pageUrl(string $province, int $page): string
    {
        return 'https://dmi.or.id/data-masjid/?'.http_build_query([
            'mdmi_prov' => $province,
            'mdmi_q' => '',
            'mdmi_page' => $page,
        ]);
    }

    private function fetchPage(string $province, int $page): string
    {
        $url = $this->pageUrl($province, $page);
        $retries = max(1, (int) ($this->config['retries'] ?? 3));
        $retryDelayMs = max(0, (int) ($this->config['retry_delay_ms'] ?? 1000));
        $timeout = max(1, (int) ($this->config['timeout'] ?? 30));
        $lastError = 'kesalahan tidak diketahui';

        for ($attempt = 1; $attempt <= $retries; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'SaveGoldenAge/1.0 (+https://savegoldenage.vercel.app)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])->timeout($timeout)->get($url);

                if ($response->successful()) {
                    return $response->body();
                }

                $lastError = 'HTTP '.$response->status();
            } catch (Throwable $exception) {
                $lastError = $exception->getMessage();
            }

            if ($attempt < $retries && $retryDelayMs > 0) {
                usleep($retryDelayMs * 1000);
            }
        }

        throw new RuntimeException("Gagal mengambil halaman DMI {$page} ({$url}): {$lastError}");
    }

    private function totalFromHtml(string $html): int
    {
        if (! preg_match('/Menampilkan\s+\d+\s+dari\s+([\d.]+)\s+masjid/u', $html, $matches)) {
            return 0;
        }

        return (int) str_replace('.', '', $matches[1]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function inScope(array $row): bool
    {
        if (! array_key_exists('scope_cities', $this->config) || $this->config['scope_cities'] === null) {
            return true;
        }

        $accepted = [];

        foreach ((array) $this->config['scope_cities'] as $city) {
            $key = $this->matcher->compact((string) $city);

            if ($key !== '') {
                $accepted[$key] = true;
            }
        }

        $city = $this->nullableString($row['city'] ?? null);

        if ($city === null) {
            return false;
        }

        return isset($accepted[$this->matcher->compact($city)]);
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nameAddressKey(?string $name, ?string $address): ?string
    {
        $normalizedName = SchoolNameNormalizer::normalize($name);
        $normalizedAddress = $this->compactAddress($address);

        if ($normalizedName === null || $normalizedAddress === null) {
            return null;
        }

        return $normalizedName.'|'.$normalizedAddress;
    }

    private function compactAddress(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $compact = preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($address)));

        return $compact === null || $compact === '' ? null : $compact;
    }
}
