<?php

namespace App\Services;

use App\Models\District;
use App\Models\SchoolSuggestion;
use App\Support\SchoolNameNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Menyatukan katalog saran sekolah dari beberapa sumber (Open Data daerah,
 * inventaris lokal, API direktori nasional), memetakan semua jenis sekolah
 * ke jenjang form (SD/SMP/SMA), lalu melakukan upsert berdasarkan NPSN.
 */
class SchoolCatalogSynchronizer
{
    /** @var array<string, string> */
    private const LEVEL_MAP = [
        'SD' => 'SD',
        'MI' => 'SD',
        'SMP' => 'SMP',
        'MTS' => 'SMP',
        'SMA' => 'SMA',
        'MA' => 'SMA',
        'SMK' => 'SMA',
    ];

    /** @var array<string, string> */
    private const NATIONAL_SEGMENTS = [
        'SD' => 'sd',
        'SMP' => 'smp',
        'SMA' => 'sma',
        'SMK' => 'smk',
    ];

    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param  array<string, mixed>|null  $config
     */
    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('services.school_sources', []);
    }

    /**
     * @return array<string, int>
     */
    public function sync(bool $dryRun = false, bool $prune = false, bool $refresh = false): array
    {
        $stats = [
            'sources_ok' => 0,
            'sources_failed' => 0,
            'rows' => 0,
            'inserted' => 0,
            'updated' => 0,
            'unmapped_district' => 0,
            'unmapped_level' => 0,
            'merged_duplicates' => 0,
            'conflicts' => 0,
            'pruned' => 0,
        ];

        $districts = District::query()->get(['id', 'code', 'name']);

        if ($districts->isEmpty()) {
            throw new RuntimeException('Belum ada kecamatan di database. Jalankan DistrictSeeder lebih dulu.');
        }

        /** @var Collection<string, District> $districtByCode */
        $districtByCode = $districts->keyBy(fn (District $district): string => (string) $district->code);
        /** @var Collection<string, District> $districtByName */
        $districtByName = $districts->keyBy(fn (District $district): string => $this->districtSlug((string) $district->name));

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        /** @var array<string, string> $nameIndex */
        $nameIndex = [];
        /** @var array<string, string> $npsnIndex */
        $npsnIndex = [];

        foreach ($this->collectSources($stats) as $record) {
            $stats['rows']++;

            $level = self::LEVEL_MAP[strtoupper(trim((string) ($record['level'] ?? '')))] ?? null;

            if ($level === null) {
                $stats['unmapped_level']++;

                continue;
            }

            $district = $this->resolveDistrict($record, $districtByCode, $districtByName);

            if ($district === null) {
                $stats['unmapped_district']++;

                continue;
            }

            $name = $this->cleanName((string) ($record['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $normalized = SchoolNameNormalizer::normalize($name) ?? Str::lower($name);
            $nameKey = $district->id.'|'.$level.'|'.$normalized;
            $npsn = $this->cleanNpsn($record['npsn'] ?? null);

            $key = $nameIndex[$nameKey] ?? ($npsn !== null ? ($npsnIndex[$npsn] ?? null) : null);

            $item = [
                'district_id' => $district->id,
                'education_level' => $level,
                'name' => $name,
                'npsn' => $npsn,
                'address' => $this->cleanString($record['address'] ?? null),
                'latitude' => $this->coordinate($record['latitude'] ?? null),
                'longitude' => $this->coordinate($record['longitude'] ?? null),
                'priority' => (int) ($record['priority'] ?? 0),
                'source' => (string) ($record['source'] ?? 'unknown'),
            ];

            if ($key === null) {
                $key = $npsn !== null ? 'npsn:'.$npsn : 'name:'.$nameKey;
                $records[$key] = $item;
            } else {
                $records[$key] = $this->mergeRecord($records[$key], $item);
                $stats['merged_duplicates']++;
            }

            $nameIndex[$nameKey] = $key;

            if ($npsn !== null) {
                $npsnIndex[$npsn] = $key;
            }
        }

        foreach ($records as $record) {
            $existing = null;

            if ($record['npsn'] !== null) {
                $existing = SchoolSuggestion::query()->where('npsn', $record['npsn'])->first();
            }

            if ($existing === null) {
                $existing = SchoolSuggestion::query()
                    ->where('district_id', $record['district_id'])
                    ->where('education_level', $record['education_level'])
                    ->where('school_name_normalized', SchoolNameNormalizer::normalize($record['name']))
                    ->first();
            }

            if ($existing === null) {
                if (! $dryRun) {
                    SchoolSuggestion::query()->create([
                        'district_id' => $record['district_id'],
                        'education_level' => $record['education_level'],
                        'name' => $record['name'],
                        'npsn' => $record['npsn'],
                        'address' => $record['address'],
                        'latitude' => $record['latitude'],
                        'longitude' => $record['longitude'],
                    ]);
                }

                $stats['inserted']++;

                continue;
            }

            $changes = [];

            foreach (['npsn', 'address', 'latitude', 'longitude'] as $field) {
                if ($record[$field] !== null && ($refresh || blank($existing->{$field}))) {
                    $changes[$field] = $record[$field];
                }
            }

            if ($refresh && $record['name'] !== $existing->name) {
                $nameTaken = SchoolSuggestion::query()
                    ->where('district_id', $existing->district_id)
                    ->where('education_level', $existing->education_level)
                    ->where('name', $record['name'])
                    ->whereKeyNot($existing->getKey())
                    ->exists();

                if ($nameTaken) {
                    $stats['conflicts']++;
                } else {
                    $changes['name'] = $record['name'];
                }
            }

            if ($changes !== []) {
                if (! $dryRun) {
                    $existing->update($changes);
                }

                $stats['updated']++;
            }
        }

        if ($prune) {
            $keptNpsn = [];
            $keptNames = [];

            foreach ($records as $record) {
                if ($record['npsn'] !== null) {
                    $keptNpsn[$record['npsn']] = true;
                }

                $keptNames[$record['district_id'].'|'.$record['education_level'].'|'.SchoolNameNormalizer::normalize($record['name'])] = true;
            }

            $toDelete = SchoolSuggestion::query()->get()->filter(function (SchoolSuggestion $row) use ($keptNpsn, $keptNames): bool {
                $npsn = $this->cleanNpsn($row->npsn);

                if ($npsn !== null && isset($keptNpsn[$npsn])) {
                    return false;
                }

                $normalized = $row->school_name_normalized ?? SchoolNameNormalizer::normalize($row->name);

                return ! isset($keptNames[$row->district_id.'|'.$row->education_level.'|'.$normalized]);
            });

            $stats['pruned'] = $toDelete->count();

            if (! $dryRun && $toDelete->isNotEmpty()) {
                SchoolSuggestion::query()->whereKey($toDelete->modelKeys())->delete();
            }
        }

        return $stats;
    }

    /**
     * @param  array<string, int>  $stats
     * @return iterable<int, array<string, mixed>>
     */
    private function collectSources(array &$stats): iterable
    {
        foreach ((array) ($this->config['open_data'] ?? []) as $level => $url) {
            if (! is_string($url) || $url === '') {
                continue;
            }

            try {
                $rows = $this->fetchOpenData(strtoupper((string) $level), $url);
                $stats['sources_ok']++;
                yield from $rows;
            } catch (Throwable $exception) {
                $stats['sources_failed']++;
                Log::warning('School sync: sumber Open Data gagal', [
                    'level' => $level,
                    'url' => $url,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $localJson = $this->config['local_json'] ?? null;

        if (is_string($localJson) && $localJson !== '') {
            try {
                $rows = $this->fetchLocalJson($localJson);
                $stats['sources_ok']++;
                yield from $rows;
            } catch (Throwable $exception) {
                $stats['sources_failed']++;
                Log::warning('School sync: inventaris lokal gagal', [
                    'path' => $localJson,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        try {
            $rows = $this->fetchNationalApi();
            $stats['sources_ok']++;
            yield from $rows;
        } catch (Throwable $exception) {
            $stats['sources_failed']++;
            Log::warning('School sync: API nasional gagal', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchOpenData(string $level, string $url): array
    {
        $response = Http::withoutVerifying()->timeout(120)->retry(2, 1000)->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()} untuk {$url}");
        }

        $lines = preg_split('/\r?\n/', trim($response->body())) ?: [];
        $header = str_getcsv((string) array_shift($lines));
        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $values = str_getcsv($line);

            if (count($values) !== count($header)) {
                continue;
            }

            $row = array_combine($header, $values) ?: [];

            $rows[] = [
                'name' => $row['nama_sekolah'] ?? '',
                'level' => $level,
                'npsn' => $row['npsn'] ?? null,
                'district_code' => $row['bps_kode_kecamatan'] ?? null,
                'district_name' => $row['bps_nama_kecamatan'] ?? null,
                'address' => $row['alamat'] ?? null,
                'latitude' => $row['latitude'] ?? null,
                'longitude' => $row['longitude'] ?? null,
                'source' => 'open-data',
                'priority' => 20,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchLocalJson(string $path): array
    {
        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);

        if (! is_file($fullPath)) {
            throw new RuntimeException("File inventaris tidak ditemukan: {$fullPath}");
        }

        $items = json_decode((string) file_get_contents($fullPath), true);

        if (! is_array($items)) {
            throw new RuntimeException("Format JSON tidak valid: {$fullPath}");
        }

        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $rows[] = [
                'name' => $item['name'] ?? '',
                'level' => $item['education_level'] ?? '',
                'npsn' => $item['npsn'] ?? null,
                'district_code' => $item['district_code'] ?? null,
                'district_name' => null,
                'address' => $item['address'] ?? null,
                'latitude' => $item['latitude'] ?? null,
                'longitude' => $item['longitude'] ?? null,
                'source' => 'inventory',
                'priority' => 20,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchNationalApi(): array
    {
        $baseUrl = rtrim((string) ($this->config['national_api_url'] ?? 'https://api-sekolah-indonesia.vercel.app'), '/');
        $province = (string) ($this->config['province_code'] ?? '');
        $city = $this->config['city'] ?? null;
        $perPage = max(10, (int) ($this->config['per_page'] ?? 1000));
        $maxPages = max(1, (int) ($this->config['max_pages'] ?? 50));
        $rows = [];

        foreach (self::NATIONAL_SEGMENTS as $level => $segment) {
            $page = 1;
            $total = 0;
            $fetched = 0;
            $seen = [];

            while ($page <= $maxPages) {
                $response = Http::withoutVerifying()
                    ->timeout(120)
                    ->retry(2, 1000)
                    ->get("{$baseUrl}/sekolah/{$segment}", [
                        'provinsi' => $province,
                        'perPage' => $perPage,
                        'page' => $page,
                    ]);

                if (! $response->successful()) {
                    throw new RuntimeException("HTTP {$response->status()} untuk {$segment} halaman {$page}");
                }

                $payload = $response->json() ?? [];
                $items = $payload['dataSekolah'] ?? [];

                if (! is_array($items) || $items === []) {
                    break;
                }

                $total = (int) ($payload['total_data'] ?? $total);
                $fresh = 0;

                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $identity = trim((string) ($item['npsn'] ?? ''))
                        ?: trim((string) ($item['sekolah'] ?? '')).'|'.trim((string) ($item['kecamatan'] ?? ''));

                    if (isset($seen[$identity])) {
                        continue;
                    }

                    $seen[$identity] = true;
                    $fresh++;
                    $fetched++;

                    if (is_string($city) && $city !== '' && ! $this->sameLabel($item['kabupaten_kota'] ?? '', $city)) {
                        continue;
                    }

                    $rows[] = [
                        'name' => $item['sekolah'] ?? '',
                        'level' => $item['bentuk'] ?? '',
                        'npsn' => $item['npsn'] ?? null,
                        'district_code' => null,
                        'district_name' => $item['kecamatan'] ?? null,
                        'address' => $item['alamat_jalan'] ?? null,
                        'latitude' => $item['lintang'] ?? null,
                        'longitude' => $item['bujur'] ?? null,
                        'source' => 'national-api',
                        'priority' => 10,
                    ];
                }

                // Halaman berulang (API mengabaikan parameter page) atau data habis.
                if ($fresh === 0 || ($total > 0 && $fetched >= $total)) {
                    break;
                }

                $page++;
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<string, District>  $byCode
     * @param  Collection<string, District>  $byName
     */
    private function resolveDistrict(array $record, $byCode, $byName): ?District
    {
        $code = trim((string) ($record['district_code'] ?? ''));

        if ($code !== '' && $byCode->has($code)) {
            return $byCode->get($code);
        }

        $name = $this->districtSlug((string) ($record['district_name'] ?? ''));

        if ($name !== '' && $byName->has($name)) {
            return $byName->get($name);
        }

        return null;
    }

    /**
     * Kunci nama kecamatan tanpa prefix umum ("Kec.", "Kecamatan") dan tanpa
     * tanda hubung, agar penulisan lama tetap cocok: "Ujungberung" dengan
     * "Ujung Berung", atau "Bojong Loa Kidul" dengan "Bojongloa Kidul".
     */
    private function districtSlug(string $name): string
    {
        $slug = (string) preg_replace('/^(kec|kecamatan)-/', '', Str::slug($name));

        return str_replace('-', '', $slug);
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeRecord(array $existing, array $incoming): array
    {
        $fields = ['npsn', 'address', 'latitude', 'longitude'];

        if ($incoming['priority'] > $existing['priority']) {
            foreach ($fields as $field) {
                if ($incoming[$field] === null) {
                    $incoming[$field] = $existing[$field];
                }
            }

            return $incoming;
        }

        foreach ($fields as $field) {
            if ($existing[$field] === null && $incoming[$field] !== null) {
                $existing[$field] = $incoming[$field];
            }
        }

        return $existing;
    }

    private function sameLabel(?string $left, ?string $right): bool
    {
        return Str::lower(trim((string) $left)) === Str::lower(trim((string) $right));
    }

    private function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private function cleanNpsn(mixed $npsn): ?string
    {
        $value = trim((string) $npsn);

        return $value === '' ? null : $value;
    }

    private function cleanString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function coordinate(mixed $value): ?float
    {
        $value = trim((string) $value);

        return is_numeric($value) ? round((float) $value, 7) : null;
    }
}
