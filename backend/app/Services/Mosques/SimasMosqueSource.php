<?php

namespace App\Services\Mosques;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Sumber pelengkap SIMAS Kemenag untuk kecamatan yang tidak tercakup DMI.
 */
class SimasMosqueSource
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly MosqueDistrictMatcher $matcher,
    ) {}

    /**
     * @param  array<int, string>  $uncoveredDistrictNames
     * @return array{records: array<int, array<string, mixed>>, stats: array{rows: int, unmapped_district: int, merged_duplicates: int, out_of_scope: int, districts: int}}
     */
    public function fetch(array $uncoveredDistrictNames): array
    {
        $stats = [
            'rows' => 0,
            'unmapped_district' => 0,
            'merged_duplicates' => 0,
            'out_of_scope' => 0,
            'districts' => 0,
        ];

        if ($uncoveredDistrictNames === []) {
            return ['records' => [], 'stats' => $stats];
        }

        $baseUrl = rtrim((string) ($this->config['base_url'] ?? 'https://simas.kemenag.go.id'), '/');
        $provinceId = trim((string) ($this->config['province_id'] ?? ''));
        $kabupatenCode = trim((string) ($this->config['kabupaten_code'] ?? ''));

        if ($provinceId === '' || $kabupatenCode === '') {
            throw new RuntimeException('Konfigurasi provinsi/kabupaten SIMAS belum lengkap.');
        }

        $kabupatenId = $this->resolveKabupatenId($baseUrl, $provinceId, $kabupatenCode);
        $kecamatanIds = $this->resolveKecamatanIds($baseUrl, $kabupatenId, $uncoveredDistrictNames);
        $delayMs = max(0, (int) ($this->config['delay_ms'] ?? 150));
        $eligible = array_fill_keys($uncoveredDistrictNames, true);
        $records = [];
        $seenCards = [];
        $firstRequest = true;

        foreach ($uncoveredDistrictNames as $districtName) {
            $kecamatanId = $kecamatanIds[$districtName] ?? null;

            if ($kecamatanId === null) {
                throw new RuntimeException("Kecamatan SIMAS tidak ditemukan untuk {$districtName}.");
            }

            if (! $firstRequest && $delayMs > 0) {
                usleep($delayMs * 1000);
            }

            $firstRequest = false;
            $pageData = $this->fetchProfilePage($baseUrl, $provinceId, $kabupatenId, $kecamatanId, 1);
            $data = $this->dataList($pageData, "profil masjid kecamatan {$districtName}");
            $meta = is_array($pageData['meta'] ?? null) ? $pageData['meta'] : [];
            $total = (int) ($meta['total'] ?? count($data));
            $totalPages = (int) ($meta['totalPages'] ?? ($total > 0 ? ceil($total / max(1, count($data))) : 0));

            if ($total <= 0 || $data === []) {
                throw new RuntimeException("SIMAS tidak memiliki data masjid untuk kecamatan {$districtName}.");
            }

            if ($totalPages < 1) {
                $totalPages = 1;
            }

            $rows = $data;

            for ($page = 2; $page <= $totalPages; $page++) {
                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }

                $pagePayload = $this->fetchProfilePage($baseUrl, $provinceId, $kabupatenId, $kecamatanId, $page);
                $pageRows = $this->dataList($pagePayload, "profil masjid kecamatan {$districtName} halaman {$page}");

                if ($pageRows === []) {
                    throw new RuntimeException("Halaman {$page} SIMAS untuk kecamatan {$districtName} kosong.");
                }

                $rows = array_merge($rows, $pageRows);
            }

            if (count($rows) < $total) {
                throw new RuntimeException(sprintf(
                    'Data SIMAS kecamatan %s tidak lengkap: terbaca %d dari %d masjid.',
                    $districtName,
                    count($rows),
                    $total
                ));
            }

            $stats['districts']++;

            foreach ($rows as $row) {
                $stats['rows']++;
                $card = trim((string) ($row['card'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));

                if ($card === '' || $name === '') {
                    $stats['unmapped_district']++;

                    continue;
                }

                $rowDistrict = $this->matcher->matchSimasDistrict(
                    isset($row['kecamatan_name']) ? (string) $row['kecamatan_name'] : null
                );

                if ($rowDistrict === null) {
                    $stats['unmapped_district']++;

                    continue;
                }

                if (! isset($eligible[$rowDistrict])) {
                    $stats['out_of_scope']++;

                    continue;
                }

                if (isset($seenCards[$card])) {
                    $stats['merged_duplicates']++;

                    continue;
                }

                $seenCards[$card] = true;

                $records[] = [
                    'external_card' => $card,
                    'external_id' => trim((string) ($row['id'] ?? '')),
                    'name' => $name,
                    'address' => $this->nullableString($row['address'] ?? null),
                    'district_name' => $rowDistrict,
                    'city' => $this->nullableString($row['kabupaten_name'] ?? null)
                        ?? $this->nullableString($this->config['city'] ?? null),
                    'province' => $this->nullableString($row['provinsi_name'] ?? null)
                        ?? $this->nullableString($this->config['province'] ?? null),
                    'source' => 'simas',
                    'source_url' => $baseUrl.'/profil/masjid/'.$card,
                ];
            }
        }

        return ['records' => $records, 'stats' => $stats];
    }

    private function resolveKabupatenId(string $baseUrl, string $provinceId, string $kabupatenCode): int
    {
        $payload = $this->getJson("{$baseUrl}/api/simas/wilayah/kab/{$provinceId}");
        $list = $this->dataList($payload, 'daftar kabupaten');

        foreach ($list as $row) {
            $codes = [
                trim((string) ($row['kabupaten_kode'] ?? '')),
                trim((string) ($row['kode_kemendagri'] ?? '')),
            ];

            if (in_array($kabupatenCode, $codes, true)) {
                $id = (int) ($row['kabupaten_id'] ?? 0);

                if ($id > 0) {
                    return $id;
                }
            }
        }

        throw new RuntimeException("Kabupaten SIMAS dengan kode {$kabupatenCode} tidak ditemukan.");
    }

    /**
     * @param  array<int, string>  $uncoveredDistrictNames
     * @return array<string, int> canonical district name => SIMAS kecamatan id
     */
    private function resolveKecamatanIds(string $baseUrl, int $kabupatenId, array $uncoveredDistrictNames): array
    {
        $payload = $this->getJson("{$baseUrl}/api/simas/wilayah/kec/{$kabupatenId}");
        $list = $this->dataList($payload, 'daftar kecamatan');
        $wanted = array_fill_keys($uncoveredDistrictNames, true);
        $map = [];

        foreach ($list as $row) {
            $name = $this->matcher->matchSimasDistrict(
                isset($row['kecamatan_name']) ? (string) $row['kecamatan_name'] : null
            );
            $id = (int) ($row['kecamatan_id'] ?? 0);

            if ($name === null || $id <= 0 || ! isset($wanted[$name]) || isset($map[$name])) {
                continue;
            }

            $map[$name] = $id;
        }

        foreach ($uncoveredDistrictNames as $districtName) {
            if (! isset($map[$districtName])) {
                throw new RuntimeException("Kecamatan SIMAS untuk {$districtName} tidak ditemukan.");
            }
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchProfilePage(
        string $baseUrl,
        string $provinceId,
        int $kabupatenId,
        int $kecamatanId,
        int $page,
    ): array {
        $perPage = max(1, min(36, (int) ($this->config['per_page'] ?? 36)));
        $query = http_build_query([
            'page' => $page,
            'perPage' => $perPage,
            'prov' => $provinceId,
            'kab' => $kabupatenId,
            'kec' => $kecamatanId,
        ]);

        return $this->getJson("{$baseUrl}/api/simas/wilayah/profil/masjid?{$query}");
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(string $url): array
    {
        $retries = max(1, (int) ($this->config['retries'] ?? 4));
        $retryDelayMs = max(0, (int) ($this->config['retry_delay_ms'] ?? 1500));
        $timeout = max(1, (int) ($this->config['timeout'] ?? 30));
        $lastError = 'kesalahan tidak diketahui';

        for ($attempt = 1; $attempt <= $retries; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'SaveGoldenAge/1.0 (+https://savegoldenage.vercel.app)',
                    'Accept' => 'application/json',
                ])->timeout($timeout)->get($url);

                if ($response->successful()) {
                    $json = $response->json();

                    if (is_array($json)) {
                        return $json;
                    }

                    $lastError = 'respons bukan JSON objek';
                } else {
                    $lastError = 'HTTP '.$response->status();
                }
            } catch (Throwable $exception) {
                $lastError = $exception->getMessage();
            }

            if ($attempt < $retries && $retryDelayMs > 0) {
                usleep($retryDelayMs * 1000);
            }
        }

        throw new RuntimeException("Gagal mengambil data SIMAS ({$url}): {$lastError}");
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function dataList(array $payload, string $context): array
    {
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            throw new RuntimeException("Respons SIMAS ({$context}) tidak memiliki daftar data.");
        }

        return array_values(array_filter($data, 'is_array'));
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
